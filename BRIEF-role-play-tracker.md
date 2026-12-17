# Build Brief: Role Play Tracker (Coaching category, E3 members toolkit)

Written 17 Dec 2026 from a photo of the paper form the team uses now. Hand this to the developer session. Read `CLAUDE.md` first: packaging, header and members-system rules apply.

Items marked **OPEN** wait on the owner. Build the default shown and keep it easy to change.

## 1. What the paper form is

A score sheet for sales role plays. A leader watches an agent present a topic to a mock client and scores six skills against a written rubric. The same sheet is reused across several evaluations so progress shows side by side.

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

### What the filled-in example shows

Each skill has a 2×2 box: four scores. The total box is also 2×2. The arithmetic checks out:

| Cell | Q | L | Tone | Body | Expr | Obj | Total |
|---|---|---|---|---|---|---|---|
| Top left | 16 | 16 | 6 | 9 | 15 | not scored (13 crossed out) | 62 |
| Top right | 16 | 16 | 7 | 9 | 15 | — | 63 |
| Bottom left | 14 | 16 | 8 | 9 | 14 | 13 | 74 |
| Bottom right | 15 | 16 | 8 | 9 | 16 | 16 | 80 |

Lessons for the build:
- **A skill can be "not assessed"** (the role play never reached objections). The paper counts it as 0 but still totals out of 100. That is why the first two scores are low. **OPEN:** keep that, or show the total out of the assessed maximum (62/80) as well? Default: show both, e.g. `62 / 100 (objections not assessed)`.
- **The four cells are most likely 2 dates × 2 evaluators** (rows 14/3 and 21/3, columns Quintus and SL). The later row scores higher. **OPEN:** confirm.
- Scores get corrected (13→14, crossed-out values). Editing must be easy.
- Nobody passed (best 80, pass 85). The tool should show the gap to pass, not just fail.

### Comments seen on the sheet (what the free-text needs to hold)

- Notes next to a skill: Tone "same tone throughout, varying it would be better". Body language "fluent, makes the client want to…".
- Comment box (評語), two blocks split by a line (likely one per evaluator or per date):
  - Started relaxed and did a fact find. Brought in income protection naturally. Gave the customer extra information.
  - Moved into the IP/insurance topic naturally. Agreed with the client, no confrontation. The hot button can be dug deeper. Turn the paper to face the client.
- Footer, the headline lesson: 再好的P都是 Info Sharing，顺畅度到 Feeling Transfer ("even the best presentation is only info sharing; the flow has to reach feeling transfer").

So the tool needs: a note per skill, a general comment per evaluation, and one "key takeaway" line.

## 2. What to build

New toolkit **Role Play Tracker**, folder `members/role-play-tracker/`, tool key `role-play-tracker`, card in the **Coaching** category.

### Screens

1. **Evaluate** (main use, on a phone during the role play)
   - Presenter (pick from the list or type a new name), Topic (pick from earlier topics or type), Date (today), Evaluator (signed-in member's name).
   - Six skill cards. Each shows its bands. Tap a band, then tap a number inside it (e.g. tap "16-20", then 16 17 18 19 20). Plus a "Not assessed" button. Show the band text under the chosen score.
   - Optional note per skill.
   - Live total, pass mark 85, gap to pass, assessed-max total when a skill is skipped.
   - Comments box and a "Key takeaway" line.
   - Save. Later edits allowed and marked as edited.
2. **Presenter history**
   - Pick a presenter: every evaluation, newest first, grouped by topic.
   - Comparison table like the paper grid: one column per evaluation (date + evaluator), one row per skill, total row. Highlight the weakest skill relative to its max.
   - Simple trend of totals with the 85 line.
3. **Share**
   - Copy a WhatsApp text summary of one evaluation (scores, total, comments, takeaway).
   - Print / Save as PDF of the comparison, laid out like the paper sheet so it can still be filed.

### Data model (one evaluation)

```
id, presenter, topic, date (YYYY-MM-DD), evaluator_email, evaluator_name,
scores: { questioning, listening, tone, body, expression, objection }  // number or null = not assessed
notes:  { same keys: string }
comments, takeaway, created_at, updated_at, updated_by
```

Keep the rubric (skills, max, bands, pass mark) in one constant at the top of the page so it can be changed without touching the logic.

## 3. Storage and access

**OPEN, biggest decision:** where results are kept.

- **A. Shared on the server (recommended).** Evaluations are saved through a PHP endpoint, so two evaluators' scores for the same presenter land together, history survives a phone change, and the leader sees the whole team. Follow `agency-report/drafts.php`: start with `boot_member_request()`, check `can_use_tool(..., 'role-play-tracker')`, prefix every function and constant (`rp_`, `RP_`), POST for writes, data in the private folder outside `public_html` and never reachable by URL, atomic writes. No email lists or keys in the file.
- **B. Browser only.** No server code, but each evaluator's scores stay on their own phone, and the side-by-side comparison only works if one person does all the scoring.

**Who sees what comes from the owner's team tree, not from this tool.** The tree is `private/lib/tree.php` on cPanel (not in this repo). The owner pasted it on 17 Dec 2026. What it offers:

- `load_member_map(PDO $pdo): array` returns every member as `id => row`, inactive ones included. Each row has `id`, `upline_id` (null at the top), `is_admin`, `is_active`, `is_team_admin`, plus the `members` table's other columns (`email`, `name`, as used by `drafts.php`).
- `visible_member_ids(array $map, int $viewerId): int[]` returns the viewer plus their whole downline at any depth. Returns `[]` if the viewer is not in the map.
- `can_view_owner(array $map, int $viewerId, int $ownerId): bool`.
- `downline_ids(array $map, int $id): int[]` and `upline_chain(array $map, int $id): int[]` (self first, then each upline).
- The rule in the file's own words: rank labels play no part. A member sees their own data and the data of everyone below them in the upline chain, nothing else.

How the tracker uses it:
- In `api.php`: `list($config, $pdo, $me) = boot_member_request();`, then `can_use_tool($pdo, $me, 'role-play-tracker')`, then `$map = load_member_map($pdo);` and the viewer is `(int)$me['id']`. Load `tree.php` the same way `drafts.php` loads the other `private/lib` files, if `boot_member_request()` does not already.
- Store each evaluation by **member id**: `presenter_id` and `evaluator_id`. Keep the names only for display, refreshed from the map.
- **Read:** return an evaluation only if `can_view_owner($map, $viewer, $presenter_id)`. A presenter sees their own scores, and every upline above them sees them too.
- **Write (new evaluation):** the presenter must be in `visible_member_ids($map, $viewer)` and not the viewer themselves, so a leader scores people in their own downline. Presenter must be an active member.
- **Edit or delete:** only the evaluator who wrote it, while the presenter is still visible to them.
- **Presenter picker:** active members from `visible_member_ids` minus self, sorted by name.
- **OPEN:** the tree has no super-admin override. Should `is_admin` (and `is_team_admin`) see and score everyone? Default: follow the tree only, like the file says. Ask the owner.
- **OPEN:** two leaders score together (Quintus and SL on the example). If SL is not above Sharon in the tree, SL cannot score her under this rule. Ask the owner whether a co-evaluator outside the line is allowed. Default: no.
- Do not copy the tree logic into the tool, do not cache the visible list in the page, and never trust a presenter id or member list sent by the browser.
- Option B (browser only) cannot respect the tree, which is another reason to use A.

## 4. Look and packaging

- Standard header from `CLAUDE.md`: load `/members/e3-toolkit.css`, `e3-bar`, `topbar` with `<h1>Role Play Tracker<small>…</small></h1>`. Copy from `agency-report/index.html`. Do not restyle the header.
- Phone-first. Large tap targets for scoring. Rubric text in Traditional Chinese as on the paper. **OPEN:** UI labels in English, Chinese or both? Default: English labels, Chinese rubric.
- Zip rooted at `public_html` (`members/role-play-tracker/index.html`, plus `api.php` for option A). Prove it by extracting into a fake `public_html`. New folder, nothing overwritten.
- The owner adds the Coaching entry in `/members/apps.js` and the key in Members & Access and `private/lib/tools.php` by hand. Those files are only on cPanel, so give the exact lines and ask the owner to paste the current files if the format is needed.
- Write `HANDOVER-role-play-tracker.md`.

## 5. Tests the developer must run and report

- Total arithmetic matches the example sheet (62, 63, 74, 80) with the same inputs, including "not assessed".
- A score outside a skill's range is refused in the page and on the server.
- Option A: a request without a signed-in member, or without the tool, is refused by the server.
- Page works at 375 px wide.

## 6. Not in scope

AI scoring, recording audio or video, and changing the rubric from inside the page.
