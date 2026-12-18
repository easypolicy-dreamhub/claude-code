# Handover: Role Play Tracker

Coaching tool in the DreamHub E3 members toolkit. Full rules: `BRIEF-role-play-tracker.md` (repo root).

## What it is
Leaders score an agent's role play against a six-skill rubric (pass mark 85 / 100). Topics are preset. A topic is passed at 85 or more and stays passed. Outside leaders score through a one-use link and wait for confirmation.

## Where things live (after extracting the zip in the HOME folder)
| File | Purpose |
|---|---|
| `private/sql/roleplay_schema.sql` | Six tables, `rp_*`. Run once in phpMyAdmin. Safe to run twice. Not read by the server. |
| `private/lib/roleplay.php` | All rules and database code. Every function starts `rp_`, every constant `RP_`. |
| `private/lib/tools.php` | Tool catalog. One line added: `role-play-tracker`, Coaching. Not "basic", so tick it per person in Members & Access. |
| `public_html/members/apps.js` | One card added (Coaching). |
| `public_html/members/api/roleplay.php` | Members API. Thin: login, tool tick, then `roleplay.php`. |
| `public_html/members/role-play-tracker/index.html` | Members page (tabs: My role plays, Team, Score a session, Settings for the super admin). |
| `public_html/roleplay/index.html` | Outside evaluator page. No login. Inline CSS, because `/members/e3-toolkit.css` is behind Cloudflare. |
| `public_html/roleplay/api/{info,submit}.php`, `.htaccess` | Public API. Rate limited. `.htaccess` copied from the Mock Exam folder. |

## Rules in one place
- Scored: active Team members and Interns. Scorers: Team leaders (unit/group manager, or anyone with an agent below them) and the super admin (`is_admin`). Nobody scores themselves.
- Seen by: the agent, everyone above them in the tree, the super admin. A leader outside the line who scored a session sees only their own evaluation.
- Session score = average of CONFIRMED evaluations. Outside evaluations are pending until the agent's upline or super admin confirms.
- Criteria: each save is a new version; maxima add up to 100; old sessions keep their version.
- Outside link: 7 days, one use, one session. Only a hash of the code is stored. The link is shown once.
- Email goes to the agent's direct leader, else the super admin. A mail failure never loses scores.

## Tested (before handover)
- 122 server checks (`php test/run.php <fake-home>`) on SQLite: the paper examples, permissions, validation, pass-stays-passed, rubric versions, invite rules, rate limit, mail failure.
- 29 browser checks (`node test/browser.js`) in Chromium at phone width against `php -S`: leader scores, invite, outside submit, used and unknown links, confirm, agent view, team table, settings, deep link, un-ticked member. No JavaScript errors.
- Zip extracted into a fake home with existing files: only the 10 listed files land; Mock Exam, `photos.php`, `bootstrap.php` untouched.

## NOT tested (needs the live site)
- Real MySQL (tests used SQLite).
- Cloudflare login, and whether `/roleplay/` is outside the Cloudflare rule. Open an outside link in a private window.
- Real email delivery.
- `tools.php` and `apps.js` were rebuilt from pasted copies, so back them up first.
- The `roleplay/` public folder name was never confirmed by the owner.

## Rollback
Copy `tools-backup.php` over `tools.php` and `apps-backup.js` over `apps.js`. Delete `public_html/members/role-play-tracker`, `public_html/members/api/roleplay.php`, `public_html/roleplay`, `private/lib/roleplay.php`. The `rp_*` tables can stay.
