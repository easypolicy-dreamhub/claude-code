# Handover: Role Play Tracker

Coaching tool in the DreamHub E3 members toolkit. Full rules: `BRIEF-role-play-tracker.md` (repo root).

## What it is
Leaders score an agent's role play against a six-skill rubric (pass mark 85 / 100). Topics are preset. A topic is passed at 85 or more and stays passed. Outside leaders score through a one-use link and wait for confirmation.

## Where things live (after extracting the zip in the HOME folder)
| File | Purpose |
|---|---|
| `private/sql/roleplay_schema.sql` | Six tables, `rp_*`. Run once in phpMyAdmin. Safe to run twice. Not read by the server. |
| `private/sql/roleplay_schema_update1.sql` | Update 1: table `rp_intern_links` (who took an intern in). Run once in phpMyAdmin. If it is missing the tool still works, without that feature. |
| `private/lib/roleplay.php` | All rules and database code. Every function starts `rp_`, every constant `RP_`. |
| `private/lib/tools.php` | Tool catalog. One line added: `role-play-tracker`, Coaching. Not "basic", so tick it per person in Members & Access. |
| `public_html/members/apps.js` | One card added (Coaching). |
| `public_html/members/api/roleplay.php` | Members API. Thin: login, tool tick, then `roleplay.php`. |
| `public_html/members/role-play-tracker/index.html` | Members page (tabs: My role plays, Team, Score a session, Settings for the super admin). |
| `public_html/members/role-play-tracker/logo.png` | DreamHub E3 logo for the print layout (transparent, cropped). |
| `public_html/roleplay/index.html` | Outside evaluator page. No login. Inline CSS, because `/members/e3-toolkit.css` is behind Cloudflare. |
| `public_html/roleplay/api/{info,submit}.php`, `.htaccess` | Public API. Rate limited. `.htaccess` copied from the Mock Exam folder. |

## Rules in one place
- Scored: active Team members and Interns. Scorers: Team leaders (unit/group manager, or anyone with an agent below them) and the super admin (`is_admin`). Nobody scores themselves.
- Seen by: the agent, everyone above them in the tree, the super admin. A leader outside the line who scored a session sees only their own evaluation.
- Session score = average of CONFIRMED evaluations. Outside evaluations are pending until the agent's upline or super admin confirms.
- Criteria: each save is a new version; maxima add up to 100; old sessions keep their version.
- Outside link: 7 days, one use, one session. Only a hash of the code is stored. The link is shown once.
- Email goes to the agent's direct leader, else the super admin. A mail failure never loses scores.

## Update 1 (18 Dec 2026): what changed
- Max **3 evaluators per session**: every score not rejected plus every open outside link counts.
- **Ask an outside evaluator** in one step (session + link), for an agent (My role plays) or a leader (Score a session). Unused requests are listed under "Waiting for an outside evaluator" and do not count as a role play.
- **Interns** have their own list, visible to every leader. **Taken in by** (any leader or the super admin sets it) lets the recruiter and everyone above see the intern and confirm outside scores; none = super admin. It lives only in `rp_intern_links`: interns stay outside the team tree for every other tool. Taking an intern in does not make someone a leader.
- Live search for the agent, tabs gap, centred summary cards, print layout with logo, status line and footer.
- Ship as `role-play-tracker-update1.zip` (only `roleplay.php`, `members/api/roleplay.php`, the members page and `logo.png`). `tools.php`, `apps.js` and the public page did not change, so they are not in it.

## Tested (before handover)
- 160 server checks (122 original + update 1: cap, outside requests, interns, recruiter rules) (`php test/run.php <fake-home>`) on SQLite: the paper examples, permissions, validation, pass-stays-passed, rubric versions, invite rules, rate limit, mail failure.
- 55 browser checks (`node test/browser.js`) in Chromium at phone width against `php -S`: leader scores, invite, outside submit, used and unknown links, confirm, agent view, team table, settings, deep link, un-ticked member. No JavaScript errors.
- Zips extracted into a fake home with existing files: Mock Exam, `photos.php`, `bootstrap.php` untouched; the update zip leaves `tools.php`, `apps.js` and the public page untouched.

## NOT tested (needs the live site)
- Real MySQL (tests used SQLite).
- Cloudflare login, and whether `/roleplay/` is outside the Cloudflare rule. Open an outside link in a private window.
- Real email delivery.
- `tools.php` and `apps.js` were rebuilt from pasted copies, so back them up first.
- The `roleplay/` public folder name was never confirmed by the owner.

## Rollback of update 1
Copy back `roleplay-backup.php` (in `private/lib/` and in `members/api/`) and `index-backup.html` (in `members/role-play-tracker/`). `rp_intern_links` and `logo.png` can stay.

## Rollback of the first install
Copy `tools-backup.php` over `tools.php` and `apps-backup.js` over `apps.js`. Delete `public_html/members/role-play-tracker`, `public_html/members/api/roleplay.php`, `public_html/roleplay`, `private/lib/roleplay.php`. The `rp_*` tables can stay.
