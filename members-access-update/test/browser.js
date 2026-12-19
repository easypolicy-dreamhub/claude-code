const { chromium } = require('playwright'); const fs = require('fs');
const html = fs.readFileSync(__dirname + '/../home/public_html/members/access/index.html', 'utf8');
let pass = 0, fail = 0; const ok = (n, c) => { c ? pass++ : fail++; console.log((c ? 'ok   ' : 'FAIL ') + n); };
const state = { me: { id: 1, name: 'Boss' }, people: [{ id: 2, email: 'um@x.com', name: 'Ann UM', type: 'team', super: false, active: true, in_cloudflare: true, suspended: false, tools: [], status: 'ok' }],
  catalog: [], groups: [], types: { team: 'Team member', admin: 'Admin', tester: 'Tester', intern: 'Intern', training: 'Training committee' }, basic: ['a'],
  uplines: [{ id: 2, name: 'Ann UM', rank: 'unit_manager', super: false }, { id: 1, name: 'Boss', rank: 'group_manager', super: true }],
  ranks: { agent: 'Agent', unit_manager: 'Unit Manager', group_manager: 'Group Manager' }, cloudflare: { connected: true, configured: true, error: null, other_rules: false } };
(async () => {
  const b = await chromium.launch(); const p = await b.newPage(); const errs = []; const posts = [];
  p.on('pageerror', e => errs.push(e.message));
  await p.route('**/*', async r => { const u = r.request().url();
    if (u.endsWith('/members/access/')) return r.fulfill({ contentType: 'text/html', body: html });
    if (u.includes('api/access.php')) { if (r.request().method() === 'POST') { posts.push(JSON.parse(r.request().postData())); return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ result: { cloudflare: 'ok', cloudflare_added: true }, ...state }) }); } return r.fulfill({ contentType: 'application/json', body: JSON.stringify(state) }); }
    if (u.endsWith('.css') || u.endsWith('.js')) return r.fulfill({ contentType: u.endsWith('.css') ? 'text/css' : 'application/javascript', body: u.includes('apps.js') ? 'window.E3_APPS=[];' : '' });
    r.fulfill({ status: 200, body: '' }); });
  await p.goto('http://t.test/members/access/'); await p.waitForSelector('text=Signed in as Boss');
  const addBtn = p.locator('button:has-text("+ Add person")'); await addBtn.click();
  await p.waitForSelector('#aRank');
  ok('Team default shows Rank + Upline', await p.locator('#aRank').isVisible() && await p.locator('#aUpline').isVisible());
  ok('Rank default agent, Upline blank', await p.inputValue('#aRank') === 'agent' && await p.inputValue('#aUpline') === '');
  await p.fill('#aEmail', 'new@x.com'); await p.fill('#aName', 'New');
  ok('Add disabled until upline chosen', await p.locator('dialog button.primary:text-is("Add person")').isDisabled());
  ok('no Team link before saving', await p.locator('dialog a[href="/members/team/"]').count() === 0);
  ok('upline label has rank', (await p.locator('#aUpline option').allTextContents()).includes('Ann UM (Unit Manager)'));
  await p.click('button.type:has-text("Admin")'); ok('Admin hides Rank/Upline', await p.locator('#aRank').count() === 0);
  await p.click('button.type:has-text("Team member")'); ok('Team shows them again', await p.locator('#aRank').count() === 1);
  await p.selectOption('#aRank', 'unit_manager'); await p.selectOption('#aUpline', '2');
  ok('Add enabled after choosing', await p.locator('dialog button.primary:text-is("Add person")').isEnabled()); await p.click('dialog button.primary:text-is("Add person")');
  await p.waitForTimeout(300);
  const t = posts.find(x => x.action === 'add');
  ok('confirmation stays open', await p.locator('dialog[open]').count() === 1 && await p.locator('dialog:has-text("New is added")').count() === 1);
  ok('confirmation names rank + upline', await p.locator('dialog:has-text("Unit Manager under Ann UM")').count() === 1);
  ok('Open Team page link now present', await p.locator('dialog a[href="/members/team/"]:text-is("Open Team page")').count() === 1);
  await p.click('dialog button:text-is("Done")'); ok('Done closes it', await p.locator('dialog[open]').count() === 0);
  ok('payload has rank + upline_id', t && t.rank === 'unit_manager' && t.upline_id === 2 && t.type === 'team');
  await p.locator('button:has-text("+ Add person")').click(); await p.waitForSelector('#aEmail');
  await p.click('button.type:has-text("Intern")'); ok('Intern: Add enabled with no upline', await p.locator('dialog button.primary:text-is("Add person")').isEnabled()); await p.fill('#aEmail', 'i@x.com'); await p.fill('#aName', 'I'); await p.click('dialog button.primary:text-is("Add person")'); await p.waitForTimeout(300);
  const i = posts.filter(x => x.action === 'add')[1];
  ok('intern closes straight away, no confirmation', await p.locator('dialog[open]').count() === 0);
  ok('intern payload has no rank/upline', i && i.type === 'intern' && !('rank' in i) && !('upline_id' in i));
  // edit dialog: Tester -> Team member
  state.people.push({ id: 9, email: 't@x.com', name: 'Tess', type: 'tester', rank: '', super: false, active: true, in_cloudflare: true, suspended: false, tools: [], status: 'ok' });
  await p.reload(); await p.waitForSelector('text=Tess'); await p.click('text=Tess'); await p.waitForSelector('#pType');
  ok('edit: no Rank/Upline while Tester', await p.locator('#pUpline').count() === 0);
  await p.selectOption('#pType', 'team'); await p.waitForSelector('#pUpline');
  ok('edit: Upline blank + Rank shown after choosing Team member', await p.inputValue('#pUpline') === '' && await p.inputValue('#pRank') === 'agent');
  ok('edit: Save disabled until upline', await p.locator('dialog button:text-is("Save")').first().isDisabled());
  await p.selectOption('#pUpline', '2'); await p.selectOption('#pRank', 'unit_manager');
  await p.click('dialog button:text-is("Save")'); await p.waitForTimeout(300);
  const u = posts.filter(x => x.action === 'update').pop();
  ok('edit: payload has type, rank, upline', u && u.type === 'team' && u.rank === 'unit_manager' && u.upline_id === 2 && u.id === 9);
  ok('edit: confirmation shown', await p.locator('dialog:has-text("Tess is a Team member now")').count() === 1 && await p.locator('dialog:has-text("Unit Manager under Ann UM")').count() === 1);
  ok('edit: Open Team page + Keep editing + Done', await p.locator('dialog a:text-is("Open Team page")').count() === 1 && await p.locator('dialog button:text-is("Keep editing")').count() === 1 && await p.locator('dialog button:text-is("Done")').count() === 1);
  await p.click('dialog button:text-is("Keep editing")'); await p.waitForSelector('#pType'); ok('edit: Keep editing returns to the person', true);
  // a plain rename must not ask for anything
  await p.fill('#pName', 'Tess2'); await p.click('dialog button:text-is("Save")'); await p.waitForTimeout(300);
  const r = posts.filter(x => x.action === 'update').pop();
  ok('edit: plain rename sends no rank/upline', r && r.name === 'Tess2' && !('upline_id' in r));
  ok('no JS errors', errs.length === 0); if (errs.length) console.log(errs);
  console.log(`\n${pass} passed, ${fail} failed`); await b.close(); process.exit(fail ? 1 : 0);
})();
