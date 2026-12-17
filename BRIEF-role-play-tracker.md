# Build Brief: Role Play Tracker (Coaching category, E3 members toolkit)

Written 17 Dec 2026 from a photo of the paper form the team uses now, updated the same day with the owner's design decisions. Hand this to the developer session. Read `CLAUDE.md` first: packaging, header and members-system rules apply.

Items marked **OPEN** wait on the owner. Build the default shown and keep it easy to change.

## 1. What the paper form is

A score sheet for sales role plays. A leader watches an agent present a topic to a mock client and scores six skills against a written rubric. The paper has 2×2 boxes because the plan was four role plays per topic. The system drops that: a topic simply has as many sessions as it needs.

Example sheet: Presenter **Sharon**, Topic **Income protection**, evaluated by **Quintus / SL** on **14/3 and 21/3**.

Header fields: Presenter, Topic, Evaluate by, Date.

### Rubric (keep the Chinese text exactly; English is for the developer only)

| # | Skill | Max | Bands |
|---|---|---|---|
| 1 | 提問 Questioning | 20 | 1-5 沒有提問，只是單向溝通而已。 · 6-10 問題勉強相關，但不吸引人。 · 11-15 問題相關，但可以更有深度。 · 16-20 問題精準有深度，有啟發性，能引發思考。 |
| 2 | 聆聽 Listening | 20 | 1-5 有聽，自顧自說，回應較少。 · 6-10 能專注聆聽，有簡單回應。 · 11-15 認真聆聽，有適當反饋。 · 16-20 完全專注，並給予高質量回應。 |
| 3 | 語調 Tone | 10 | 0-2 聲音清楚但平淡單調。 · 3-5 語氣適中，有些變化。 · 6-8 語速得當，有些感染力。 · 9-10 語調豐富且具感染力和吸引力，讓對方很想繼續聽。 |
| 4 | 肢體語言 Body language | 10 | 0-2 少量肢體語言，但不自然。 · 3-5 有一些自然的手勢。 · 6-8 眼神和手勢得當，增強表達能力。 · 9-10 充滿自信，肢體語言完美配合。 |
| 5 | 表達 Expression | 20 | 1-5 言詞清楚，但缺乏重點。 · 6-10 言詞清楚，有一定的條理。 · 11-15 表達流暢，但偏向單向溝通。 · 16-20 邏輯清晰，生動有力，極具說服力。 |
| 6 | 反對意見處理 Objection handling | 20 | 1-5 迴避或忽視反對意見。 · 6-10 回應模糊，無法有效處理。 · 11-15 能夠部分處理，但說服力不夠。 · 16-20 從容應對，化解反對意見，並強化自身觀點。 |

Total out of **100**. Pass mark (合格分) **85**.

### Example to test with (from the paper sheet)

Four evaluations of Sharon, topic Income protection:

| Q | L | Tone | Body | Expr | Obj | Total |
|---|---|---|---|---|---|---|
| 16 | 16 | 6 | 9 | 15 | not assessed | 62 |
| 16 | 16 | 7 | 9 | 15 | not assessed | 63 |
| 14 | 16 | 8 | 9 | 14 | 13 | 74 |
| 15 | 16 | 8 | 9 | 16 | 16 | 80 |

- A skill can be **not assessed** (the role play never reached objections). It counts as 0 and the total stays out of 100, as on paper. Also show the score out of what was assessed, e.g. `62 / 100 (objection handling not assessed, 62/80 on the rest)`.
- Scores get corrected (crossed-out values on paper). Editing must be easy and logged.
- Show the gap to pass ("5 points to pass"), not just "fail".

### Comments seen on the sheet

- A note next to a skill: Tone "same tone throughout, varying it would be better".
- A general comment box (評語) per evaluator, e.g. "started relaxed and did a fact find; brought in income protection naturally; the hot button can be dug deeper; turn the paper to face the client".
- One headline lesson: 再好的P都是 Info Sharing，顺畅度到 Feeling Transfer ("even the best presentation is only info sharing; the flow has to reach feeling transfer").

So each evaluation holds: a note per skill, a general comment, and one key takeaway line.

## 2. How it works (owner's decisions, 17 Dec 2026)

### Structure

```
Agent
 └─ Topic (from the preset list)          e.g. Income protection   → Passed / In progress
     └─ Session (one role play, a date)   e.g. 21 Mar 2026          → session score
         └─ Evaluation (one per evaluator: inside leader or outside leader)
```

- An agent can have **many topics** and each topic **many sessions**. Moving on to a new topic is never blocked.
- A session can have **several evaluators**, a mix of inside leaders and outside leaders. Each fills in their own scores. The session page shows them side by side with the average.
- **Session score** = average of the session's **confirmed** evaluations, rounded to one decimal (owner confirmed).
- **Topic passed** = any session score of 85 or more. **Once passed, always passed**, even if a later session scores lower.

### Warning when starting a new topic with one unpassed

When a session is started on a new topic while the agent has a topic that is not passed, show (not block):
"Income protection is not passed yet (best 80 / 100). We advise passing it first." with Continue / Cancel.
Leaders see the same fact on their team table (section 3), so they can follow up.

### Preset topics

The Super Admin keeps the topic list: add, rename, retire. A topic already used is retired, never deleted, so old sessions keep their topic. Ships with these nine, in this order:

1. Income Protection
2. Medical Concept
3. Debt Cancellation
4. General Concept
5. Business Insurance
6. Child Growing Fund
7. Education Planning
8. Retirement Planning
9. Legacy Planning

## 3. Who can do what

Rules come from the members system in `private/` on cPanel, never from a list in the tool. All checks are on the server.

### The team tree (`private/lib/tree.php`, pasted by the owner on 17 Dec 2026)

- `load_member_map(PDO $pdo): array` returns every member as `id => row`, inactive included. Rows have `id`, `upline_id` (null at the top), `is_admin`, `is_active`, `is_team_admin`, plus `email`, `name` and the other `members` columns.
- `visible_member_ids(array $map, int $viewerId): int[]` returns the viewer plus their whole downline (the people they recruited, and theirs, at any depth).
- `can_view_owner(array $map, int $viewerId, int $ownerId): bool`
- `downline_ids(array $map, int $id): int[]`, `upline_chain(array $map, int $id): int[]` (self first, then each upline).

In `api.php`: `list($config, $pdo, $me) = boot_member_request();`, then `can_use_tool($pdo, $me, 'role-play-tracker')`, then `$map = load_member_map($pdo)`; the viewer is `(int)$me['id']`. Load `tree.php` the same way the other `private/lib` files are loaded if `boot_member_request()` does not already. Do not copy the tree logic into the tool.

### Labels in Members & Access

Members & Access gives each member labels: **team members, admin, training committee, tester, interns**. **OPEN:** the developer does not know where labels are stored (a column, a separate table, a function in `private/lib/members.php` or `tools.php`). Ask the owner to paste the relevant part before writing the label check. Do not guess names.

Owner's decision: **only members with the Team Members label take part.** Admin, training committee, tester and intern labels alone do not let someone score or be scored.
- **Can be scored:** active members with the Team Members label.
- **Can score (inside):** active Team Members who have at least one recruit (a downline in the tree), plus the Super Admin. **OPEN:** confirm "at least one recruit" is the right meaning of leader. A member never scores themselves.
- **Where the label is stored:** ask the owner during the build to paste that part of Members & Access. Do not guess.

### Rules

| Action | Who |
|---|---|
| Score an agent (inside) | An evaluator (see above) in the same team as the agent. Does **not** need to be the agent's upline. |
| View an agent's topics and sessions | The agent; everyone above the agent in the tree (`can_view_owner`); the Super Admin. |
| View a session as a non-upline inside evaluator | Only the sessions they scored themselves, not the agent's other sessions. |
| Outside leader (via link) | Submits scores only. Never sees anything in the system, before or after. |
| Confirm an outside leader's evaluation | The agent's direct leader (`upline_id`) or anyone above in the tree, or the Super Admin. Until confirmed it shows "Pending confirmation" and does not count toward the session score or a pass. They can also reject it. |
| Edit / delete an evaluation | The evaluator who wrote it (inside); the Super Admin. Every edit is logged (who, when, old and new scores). |
| Topics, criteria, pass mark | Super Admin only (section 5). |

"Super Admin" = the existing super-admin check used by the members system (the one `drafts.php` relies on). Not the "admin" label. **OPEN:** confirm.

### Outside leader link

- The agent (or an inside leader) creates the link from a session: "Invite outside evaluator".
- The link opens the same scoring form, without login. It shows only the agent's first name, the topic and the rubric. No history, no other scores.
- The outside leader types their name and phone number before submitting.
- The link is **one use**, **expires after 7 days**, and works for **that one session only**. The token is random (at least 128 bits), stored hashed, and checked on the server. Rate-limit submissions.
- After submitting they see "Thank you, your scores were sent", not the scores of others. The evaluation is marked **External** everywhere and waits for confirmation.
- **Reuse the site's existing public-link pattern.** The owner already sends no-login links from members-only tools: a speaker confirms a sharing topic, a client fills in a nomination form. The outside-evaluator link must work the same way (same public folder, same token handling, same Cloudflare exception). During the build, ask the owner which tools those are and to paste their link-creating and public-form code. Do not create a new public folder or Cloudflare rule. Record the folder in the `CLAUDE.md` table.

## 4. Screens

1. **My role plays** (agent)
   - Topics with status (Passed / In progress), best score, latest score, number of sessions.
   - Per topic: sessions newest first, a small chart of session scores with the 85 line.
   - "Your weakest skill across all sessions" (lowest average as a share of its max).
   - After each session the agent can add one line: "What I will change next time".
2. **Team** (anyone with a downline, and the Super Admin)
   - Table: agents down the side, topics across the top, each cell Passed / best score / not started.
   - Flags: "moved to a new topic without passing", "no role play in 30 days", "outside evaluation waiting for your confirmation".
3. **Score a session** (inside evaluator, on a phone)
   - Pick agent (same-team members), topic (preset list), date. Join an existing session of that agent and topic on that date, or start a new one.
   - Six skill cards: tap a band, then a number inside it, or "Not assessed". Band text shows under the chosen score. Optional note per skill.
   - Live total, gap to 85, comment, key takeaway. Save.
4. **Session page**
   - All evaluations side by side (columns = evaluators, rows = skills, total row), the average, External / Pending badges, comments.
   - Buttons: Invite outside evaluator, Confirm / Reject (for those allowed), Copy WhatsApp summary, Print / Save as PDF.
5. **Settings** (Super Admin): topics, criteria, pass mark (section 5).

## 5. Super Admin can edit topics and criteria

- **Topics:** add, rename, retire.
- **Criteria:** skill names, max points, band text. Each save creates a **new rubric version**. A session stores the version it was scored with and always shows that version, so old scores keep their meaning.
- The maxima must add up to 100. If they do not, refuse to save.
- **Pass mark:** default 85, editable. A pass already earned stays a pass.
- Ship with version 1 = the rubric in section 1. If time is short, ship topics and pass mark first and criteria editing in a second release, but keep the version field in the data from day one.

## 6. Data (server, private folder outside `public_html`)

Follow what the site uses already: MySQL if the members system uses it (it does: `members` table), with new tables prefixed `rp_`. Suggested:

- `rp_topics` (id, name, active, created_at)
- `rp_rubrics` (version, json of skills/max/bands, pass_mark, created_by, created_at)
- `rp_sessions` (id, agent_id, topic_id, date, rubric_version, agent_reflection, created_by, created_at)
- `rp_evaluations` (id, session_id, evaluator_member_id or null, external_name, external_phone, scores json (null = not assessed), notes json, comment, takeaway, status: confirmed / pending / rejected, confirmed_by, confirmed_at, created_at, updated_at)
- `rp_invites` (token_hash, session_id, created_by, expires_at, used_at)
- `rp_edit_log` (evaluation_id, by, at, before json, after json)

Inside evaluations are confirmed at creation. External ones start as pending.

## 7. Look and packaging

- Standard header from `CLAUDE.md`: `/members/e3-toolkit.css`, `e3-bar`, `topbar` with `<h1>Role Play Tracker<small>…</small></h1>`. Copy from `agency-report/index.html`. The public outside-evaluator page uses the same look but no member links.
- Phone-first, big tap targets.
- **Language:** buttons, headings and messages in English, like the other toolkits. Skill names in both (`提問 Questioning`). Rubric band text in Traditional Chinese, exactly as on paper. Comments are free text in any language. The outside-evaluator form uses the same mix. Keep every UI string in one object at the top of the page so a Chinese version can be added later.
- Folder `members/role-play-tracker/` (`index.html`, `api.php`), tool key `role-play-tracker`, Coaching category. PHP functions and constants prefixed `rp_` / `RP_`. Writes are POST.
- Zip rooted at `public_html`, proven by extracting into a fake `public_html`. Include the SQL to create the tables as a separate file to run in phpMyAdmin, not in the zip's web folders.
- The owner adds the card to `/members/apps.js` and the key to Members & Access and `private/lib/tools.php` by hand; give the exact lines.
- Write `HANDOVER-role-play-tracker.md`.

## 8. Tests to run and report

- The four example evaluations total 62, 63, 74, 80, with "not assessed" handled.
- Session average uses confirmed evaluations only; a pending external one changes nothing until confirmed.
- Topic stays passed after a later lower score.
- New-topic warning appears only when another topic is unpassed.
- Server refuses: no login, tool not ticked, a viewer outside the agent's upline chain who did not score the session, a non-evaluator scoring, self-scoring, out-of-range scores, an expired or used invite, confirming by someone not above the agent.
- Outside page never returns other evaluations or history.
- Old sessions still show their own rubric version after the criteria change.
- Works at 375 px wide.

## 9. Not in scope

AI scoring, audio or video recording, leaderboards ranking agents against each other, email or WhatsApp sending (copy-to-clipboard only).
