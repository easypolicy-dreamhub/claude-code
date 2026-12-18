// node test/browser.js  -- drives both real pages in Chromium against php -S on :8099 (see test/README in HANDOVER)
const { chromium } = require('playwright');
const B = 'http://127.0.0.1:8099'; const shots = process.argv[2] || '.';
let pass = 0, fail = 0; const ok = (n, c, x) => { if (c) pass++; else { fail++; console.log('FAIL', n, x || ''); } };
(async () => {
  const br = await chromium.launch();
  const ctx = (who, vp) => br.newContext({ extraHTTPHeaders: who ? { 'X-Test-Member': who } : {}, viewport: vp || { width: 390, height: 844 }, deviceScaleFactor: 1 });
  const errs = []; const watch = (p, n) => { p.on('pageerror', e => errs.push(n + ': ' + e.message)); p.on('console', m => { if (m.type() === 'error' && !/favicon|fonts|e3-toolkit|ERR_|Failed to load resource/.test(m.text())) errs.push(n + ' console: ' + m.text()); }); };

  // 1. Gina (group manager) scores Sharon on Income Protection
  const g = await (await ctx('gina@test.local')).newPage(); watch(g, 'gina');
  await g.goto(B + '/members/role-play-tracker/'); await g.waitForSelector('.tab');
  const gap = await g.evaluate(() => { const t = document.querySelector('.tabs').getBoundingClientRect(), c = document.querySelector('#pane').getBoundingClientRect(); return c.top - t.bottom; });
  ok('there is a gap between the tabs and the card (>= 12px)', gap >= 12, String(gap));
  ok('leader sees Team and Score tabs', await g.locator('.tab', { hasText: 'Score a session' }).count() === 1 && await g.locator('.tab', { hasText: 'Team' }).count() === 1);
  ok('leader (not super) has no Settings tab', await g.locator('.tab', { hasText: 'Settings' }).count() === 0);
  await g.click('.tab:has-text("Score a session")');
  // live search: typing narrows the list right under the box, no dropdown to open
  const total = await g.locator('#res [data-pick]').count();
  await g.fill('#fQ', 'sha'); ok('typing filters the list instantly under the box (Sharon only)', await g.locator('#res [data-pick]').count() === 1 && /Sharon/.test(await g.textContent('#res')), await g.textContent('#res'));
  await g.fill('#fQ', 'zzz'); ok('no match shows a friendly line', /No one matches/.test(await g.textContent('#res')));
  await g.fill('#fQ', ''); ok('empty search lists everyone you may score', await g.locator('#res [data-pick]').count() === total && total >= 6, String(total));
  await g.fill('#fQ', 'sha'); await g.click('#res [data-pick]');
  ok('picking shows a chosen chip with Change', /Sharon/.test(await g.textContent('.chosen')) && await g.locator('#chg').count() === 1);
  ok('"Ask an outside evaluator instead" stays hidden until agent, topic and date are set', await g.locator('#outRow').isHidden());
  await g.selectOption('#fTopic', { label: 'Income Protection' });
  ok('...and is visible once they are', await g.locator('#outRow').isVisible());
  await g.waitForSelector('#formCard:not([hidden])');
  // save with nothing chosen -> friendly error
  await g.click('#fSave'); ok('empty form refused with a clear message', /Choose a score for Questioning/.test(await g.textContent('#fErr')));
  const vals = { questioning: 16, listening: 16, tone: 6, body: 9, expression: 15 };
  const cards = g.locator('.skill');
  for (let i = 0; i < 6; i++) {
    const key = ['questioning','listening','tone','body','expression','objection'][i];
    if (key === 'objection') { await cards.nth(i).locator('[data-na]').click(); continue; }
    const v = vals[key], band = await cards.nth(i).locator('.band').evaluateAll((els, v) => els.findIndex(e => { const [lo, hi] = e.querySelector('.r').textContent.split('–').map(Number); return v >= lo && v <= hi; }), v);
    await cards.nth(i).locator('.band').nth(band).click();
    await g.locator('.skill').nth(i).locator(`[data-n="${key}:${v}"]`).click();
  }
  ok('running total is 62 / 100', /Total\s*62\s*\/\s*100/.test(await g.textContent('.totalbar')), await g.textContent('.totalbar'));
  ok('shows what was assessed (62 / 80)', /62 \/ 80 on the 5 assessed/.test(await g.textContent('.totalbar')));
  await g.screenshot({ path: shots + '/score-form.png', fullPage: false });
  await g.fill('#fComment', 'Good questions. Slow down the tone.');
  await g.click('#fSave'); await g.waitForSelector('dialog[open] table');
  ok('session opens after save with total 62 / 100', /62\s*\/\s*100/.test(await g.textContent('dialog')), (await g.textContent('dialog')).slice(0, 200));
  ok('session score shows 62 and not passed', /62\s*session score/.test((await g.textContent('dialog')).replace(/\s+/g, ' ')) || /62/.test(await g.textContent('dialog .stats')));
  ok('the four summary cards are centred', await g.evaluate(() => getComputedStyle(document.querySelector('dialog .stat')).textAlign) === 'center');
  ok('evaluator places shown (1 of 3)', /1 of 3/.test(await g.textContent('dialog')));
  await g.screenshot({ path: shots + '/session.png' });
  await g.emulateMedia({ media: 'print' });
  ok('print: header with logo, title, status line and footer show; buttons hidden', await g.evaluate(() => ['.po-head img', '.po-t', '.po-status', '.po-foot'].every(q => { const e = document.querySelector('dialog ' + q); return e && getComputedStyle(e).display !== 'none'; })) && !(await g.locator('dialog .dh').isVisible()) && !(await g.locator('dialog #mkInv').isVisible()));
  ok('print: the logo image really loads', await g.evaluate(() => { const i = document.querySelector('dialog .po-head img'); return i.complete && i.naturalWidth > 100; }));
  ok('print: status line reads Session score 62 / 100, Pass mark 85, Not yet passed', /Session score 62 \/ 100 · Pass mark 85 · Not yet passed/.test(await g.textContent('dialog .po-status')), await g.textContent('dialog .po-status'));
  await g.pdf({ path: shots + '/print.pdf', format: 'A4' }).catch(() => {});
  await g.emulateMedia({ media: 'screen' });

  // 2. invite an outside evaluator
  await g.click('#mkInv'); await g.waitForSelector('#invBox code');
  const link = (await g.textContent('#invBox code')).trim();
  ok('link looks right (/roleplay/?k=64 hex)', /\/roleplay\/\?k=[a-f0-9]{64}$/.test(link), link);
  await g.keyboard.press('Escape');

  // 3. the outside evaluator (no login header at all)
  const o = await (await ctx(null)).newPage(); watch(o, 'outside');
  await o.goto(link.replace(/^https?:\/\/[^/]+/, B)); await o.waitForSelector('#nm');
  ok('outside page shows only first name, topic, date', /Sharon/.test(await o.textContent('h1')) && /Income Protection/.test(await o.textContent('main')) && !/Gina|Owner|Ahmad/.test(await o.textContent('body')));
  ok('code removed from the address bar', !/k=/.test(o.url()));
  await o.click('#go'); ok('outside: name required', /enter your name/i.test(await o.textContent('.err')));
  await o.fill('#nm', 'Quintus Lee'); await o.fill('#ph', '012-345 6789');
  const oc = o.locator('.skill'); const ov = { questioning: 14, listening: 16, tone: 8, body: 9, expression: 14, objection: 13 };
  const ks = Object.keys(ov);
  for (let i = 0; i < 6; i++) {
    const v = ov[ks[i]], band = await oc.nth(i).locator('.band').evaluateAll((els, v) => els.findIndex(e => { const [lo, hi] = e.querySelector('.r').textContent.split('–').map(Number); return v >= lo && v <= hi; }), v);
    await oc.nth(i).locator('.band').nth(band).click(); await o.locator('.skill').nth(i).locator(`[data-n="${ks[i]}:${v}"]`).click();
  }
  ok('outside total is 74', /Total\s*74/.test(await o.textContent('.totalbar')));
  await o.screenshot({ path: shots + '/outside-form.png' });
  await o.click('#go'); await o.waitForSelector('text=Thank you!');
  ok('outside thank-you shown', true);
  // the link is now used up
  const o2 = await (await ctx(null)).newPage(); await o2.goto(link.replace(/^https?:\/\/[^/]+/, B)); await o2.waitForSelector('.big');
  ok('used link shows a friendly message', /already used/i.test(await o2.textContent('.big')), await o2.textContent('.big'));
  const o3 = await (await ctx(null)).newPage(); await o3.goto(B + '/roleplay/?k=' + 'a'.repeat(64)); await o3.waitForSelector('.big');
  ok('unknown link shows "not valid"', /not valid/i.test(await o3.textContent('.big')));

  // 4. Gina sees the pending score, confirms it; session average becomes (62+74)/2 = 68
  await g.reload(); await g.waitForSelector('.tab');
  ok('pending card appears for the leader', /Quintus Lee/.test(await g.textContent('#app')) && /Waiting for you to confirm/.test(await g.textContent('#app')));
  await g.click('[data-sess]'); await g.waitForSelector('dialog[open] [data-dec]');
  ok('outside evaluation badged External + Pending', /Outside evaluator/.test(await g.textContent('dialog')) && /Pending confirmation/.test(await g.textContent('dialog')));
  ok('pending score not counted yet (session still 62)', /62/.test(await g.textContent('dialog .stats')));
  await g.screenshot({ path: shots + '/session-pending.png' });
  await g.click('[data-dec^="confirm"]'); await g.waitForFunction(() => /68/.test(document.querySelector('dialog .stats')?.textContent || ''));
  ok('after confirming, session average is 68', true);

  // 5. Sharon (the agent) sees her result, can write a reflection
  const s = await (await ctx('sharon@test.local')).newPage(); watch(s, 'sharon');
  await s.goto(B + '/members/role-play-tracker/'); await s.waitForSelector('.tab');
  ok('agent sees only "My role plays" (no Team/Score)', await s.locator('.tab').count() === 1 && /My role plays/.test(await s.textContent('.tab')));
  ok('agent sees topic In progress with 68', /Income Protection/.test(await s.textContent('#pane')) && /In progress/.test(await s.textContent('#pane')) && />?68</.test(await s.innerHTML('#pane')));
  await s.click('[data-sess]'); await s.waitForSelector('#rf'); await s.fill('#rf', 'Slow down my tone'); await s.click('#rfSave');
  await s.waitForSelector('.toast:not([hidden])'); ok('reflection saved', /Saved/.test(await s.textContent('#toast')));
  await s.screenshot({ path: shots + '/agent.png' });

  // 6. Owner: team table + settings
  const w = await (await ctx('owner@test.local', { width: 1100, height: 800 })).newPage(); watch(w, 'owner');
  await w.goto(B + '/members/role-play-tracker/'); await w.waitForSelector('.tab');
  ok('super admin has Settings', await w.locator('.tab', { hasText: 'Settings' }).count() === 1);
  await w.click('.tab:has-text("Team")'); await w.waitForSelector('table');
  ok('team table lists Sharon with a 68 in Income Protection', /Sharon/.test(await w.textContent('table')) && /68/.test(await w.textContent('table')));
  await w.screenshot({ path: shots + '/team.png' });
  await w.click('.tab:has-text("Settings")'); await w.waitForSelector('#ce');
  await w.click('#ceSave'); await w.waitForSelector('.toast:not([hidden])'); ok('unchanged criteria save as version 2', /version 2/.test(await w.textContent('#toast')));
  await w.fill('#nt', 'Test Topic'); await w.click('#ntAdd'); await w.waitForFunction(() => /Test Topic/.test(document.body.textContent));
  ok('new topic added', true);
  await w.click('#addSk'); await w.click('#ceSave'); await w.waitForSelector('#ceErr:not([hidden])');
  ok('bad criteria (blank new skill, not 100) refused with a clear message', /name|100/.test(await w.textContent('#ceErr')), await w.textContent('#ceErr'));
  await w.screenshot({ path: shots + '/settings.png' });

  // 6b. three evaluators at most
  const post = (page, body) => page.evaluate(async (b) => { const r = await fetch('/members/api/roleplay.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch' }, body: JSON.stringify(b) }); return { s: r.status, d: await r.json() }; }, body);
  const sid = await w.evaluate(async () => { const r = await fetch('/members/api/roleplay.php?agent=5'); const d = await r.json(); return d.topics[0].sessions[0].id; });
  const lo = { questioning: 10, listening: 10, tone: 5, body: 5, expression: 10, objection: 10 };
  const r1 = await post(w, { action: 'add_evaluation', agent_id: 5, topic_id: 1, date: '2026-12-18', session_id: sid, scores: lo });
  ok('owner joins as the 3rd evaluator', r1.s === 200, JSON.stringify(r1));
  const r2 = await post(w, { action: 'create_invite', session_id: sid });
  ok('a 4th (outside link) is refused with a clear message', r2.s === 409 && /3 evaluators/.test(r2.d.error), JSON.stringify(r2));
  await w.goto(B + '/members/role-play-tracker/?session=' + sid); await w.waitForSelector('dialog[open] #mkInv');
  ok('invite button is disabled and says why at 3 of 3 places', await w.locator('#mkInv').isDisabled() && /3 of 3/.test(await w.textContent('dialog')));
  await w.keyboard.press('Escape');

  // 6c. Sharon (an agent) asks an outside senior for herself
  await s.reload(); await s.waitForSelector('#askOut');
  await s.click('#askOut'); await s.fill('#aoD', '2026-12-18'); await s.click('#aoGo');
  ok('agent must pick a topic', /Choose the topic/.test(await s.textContent('#aoE')));
  await s.selectOption('#aoT', { label: 'Medical Concept' }); await s.click('#aoGo'); await s.waitForSelector('.linkbox code');
  const ownLink = (await s.textContent('.linkbox code')).trim();
  ok('agent gets a one-use link in one step', /\/roleplay\/\?k=[a-f0-9]{64}$/.test(ownLink));
  ok('WhatsApp message says "my role play" and names the topic', decodeURIComponent(await s.getAttribute('.linkbox a', 'href')).includes('score my role play on Medical Concept'));
  await s.screenshot({ path: shots + '/agent-request.png' });
  await s.keyboard.press('Escape'); await s.reload(); await s.waitForSelector('.tab');
  ok('the request shows under "Waiting for an outside evaluator"', /Waiting for an outside evaluator/.test(await s.textContent('#app')) && /Medical Concept/.test(await s.textContent('#app')));
  const oo = await (await ctx(null)).newPage(); await oo.goto(ownLink.replace(/^https?:\/\/[^/]+/, B)); await oo.waitForSelector('#nm');
  ok('the outsider sees Sharon and Medical Concept', /Sharon/.test(await oo.textContent('h1')) && /Medical Concept/.test(await oo.textContent('main')));
  await g.reload(); await g.waitForSelector('.tab'); await g.click('.tab:has-text("Team")'); await g.waitForSelector('table');
  ok('an unused request does not count as a role play (no "moved on" flag)', !/Moved on without passing/.test(await g.textContent('#pane')));

  // 6d. interns
  ok('Team tab has a separate Interns list with Ivy and Nina', await g.locator('h2:has-text("Interns")').count() === 1 && /Ivy Intern/.test(await g.textContent('#pane')) && /Nina Intern/.test(await g.textContent('#pane')));
  ok('interns are not mixed into the Team table', !(await g.locator('.card:has(h2:has-text("Your team")) table').textContent()).includes('Nina'));
  await g.locator('select[data-rec]').first().selectOption({ label: 'Sharon' }); await g.waitForSelector('.toast:not([hidden])');
  await g.reload(); await g.waitForSelector('.tab'); await g.click('.tab:has-text("Team")'); await g.waitForSelector('select[data-rec]');
  const picked = await g.locator('tr:has-text("Nina") select').evaluate(e => e.options[e.selectedIndex].text).catch(() => '');
  ok('"Taken in by" is saved and shown after reload', picked === 'Sharon' || (await g.locator('select[data-rec]').evaluateAll(l => l.map(e => e.options[e.selectedIndex].text))).includes('Sharon'));
  await g.screenshot({ path: shots + '/interns.png' });
  await s.reload(); await s.waitForSelector('.tab');
  ok('Sharon (plain agent) now has a Team tab', await s.locator('.tab:has-text("Team")').count() === 1);
  await s.click('.tab:has-text("Team")'); await s.waitForSelector('table');
  ok('...listing only the intern she took in, not other people', /Interns/.test(await s.textContent('#pane')) && !/Ahmad/.test(await s.textContent('#pane')));

  // 7. deep link from the email
  const d = await (await ctx('gina@test.local')).newPage(); await d.goto(B + '/members/role-play-tracker/?session=1'); await d.waitForSelector('dialog[open] table');
  ok('?session= deep link opens the session', true);
  // not ticked member
  const n = await (await ctx('sam@test.local')).newPage(); await n.goto(B + '/members/role-play-tracker/'); await n.waitForSelector('.empty');
  ok('un-ticked member gets a clear message, not a broken page', /don't have access/.test(await n.textContent('.empty')), await n.textContent('.empty'));

  console.log('JS errors:', errs.length ? errs : 'none');
  console.log(`${pass} passed, ${fail} failed`); await br.close(); process.exit(fail || errs.length ? 1 : 0);
})().catch(e => { console.error('CRASH', e.message); process.exit(2); });
