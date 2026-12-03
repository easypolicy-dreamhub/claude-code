# Handover: Action Plan missions (stages, badges, rewards)

Built 22 Nov 2026 on top of the LIVE `actionplan.php` and `index.html` the owner pasted into the chat that day (not the repo copies).
It adds to the Action Plan described in `HANDOVER-action-plan.md` (on branch `claude/youthful-mayer-ff43p6`); where this note differs, this note wins for the features below.

## What it does
- **Stage** = a template section. Agents see "Stage N · name". N counts only active sections that have items on that plan. Nothing is locked.
- **Stage complete** = every item in the stage that is not skipped is approved. Extra items for one person do not count.
- **Badge**: each stage has a badge title (super admin, Template screen, same for everyone). Earned = stage complete. The plan shows a Badges strip (earned in gold, others greyed with the title visible). The Day-90 review prints "Badges earned".
- **Pop-up**: when a stage is complete the agent sees a congratulations pop-up (badge, reward, confetti; confetti off for "reduce motion") the next time they open "My plan". Once per stage (`seen_at`). Re-opening and re-completing a stage does not pop up again. Stages completed BEFORE go-live (`ap_settings.missions_from`, set by the SQL to the day it was run) never pop up.
- **Reward**: super admin sets a template reward (title + description) per stage. The plan's coach (or super admin) can replace it for that one person ("Rewards and badges" panel on the person's plan; blank = back to the template). Team admins who are not the coach cannot.
- **Show or hide upcoming rewards**: default on the Template screen (checkbox). Per plan the coach or super admin chooses Follow default / Show / Hide. The agent always sees the reward of a COMPLETED stage. When hidden, the server does not send the upcoming reward at all (not only hidden on screen).
- **Reward given**: the coach / super admin ticks "Reward given ✓" (only on a completed stage that has a reward). The new **Rewards** tab (super admin and coaches) lists "To give" and "Given" with a Mark as given button. A coach sees only the plans they coach; the super admin sees all.
- **Skipping**: the plan's coach can now skip a task (button Skip / Bring back on the person's plan) with a REQUIRED reason, recorded in the audit log. Weeks and targets stay super-admin only. The super admin also needs a reason now (was optional). **At most half of a stage's tasks can be skipped, for everyone including the super admin** (5 tasks: 2, 4 tasks: 2, 1 task: 0). A task that suits nobody should be removed from the template instead.
- Internship is unchanged.

## Files (zip root = the home folder, which holds `public_html` and `private`)
| In the zip | Server location |
|---|---|
| `private/lib/actionplan.php` | next to `public_html`, in `private/lib/` |
| `private/schema_phase17.sql` | run once in phpMyAdmin (copy of the text is also in this folder) |
| `public_html/members/action-plan/index.html` | `public_html/members/action-plan/` |

Not in the zip and not changed: `api/actionplan.php` (a pass-through to `ap_dispatch()`), `tools.php`, `apps.js`, `.htaccess`, the toolkit `index.html`, `actionplan_auto.php`, `actionplan_seed.php`.

## Database (schema_phase17.sql, run BEFORE uploading)
Only adds. `ap_sections`: `badge_title`, `reward_title`, `reward_desc`. `ap_plans`: `reveal_rewards` (NULL = follow default). New tables `ap_settings` (`reveal_default`, `missions_from`) and `ap_plan_stage` (per plan and stage: the coach's own reward, `given_at`, `given_by`, `seen_at`). Suggested badge titles are filled in for the 7 starting sections only where empty. Running it twice gives "Duplicate column name": harmless.
If the page is uploaded before the SQL: reads fall back safely (no stages data), but saving a reward / given / template change will fail until the SQL is run.

## New API
GET `view=rewards`. POST `stage_reward`, `stage_given`, `plan_reveal` (plan's coach or super admin), `stage_seen` (the agent), `reveal_default` (super admin). `section_update` also takes `badge_title`, `reward_title`, `reward_desc`. `override` is now allowed for the plan's coach for skip / un-skip only. Errors are 4xx (never 502/504).

## Tested / not tested
Tested here: PHP syntax; the new stage / reward / reveal / pop-up-once / skip-limit logic with a sqlite test (35 checks); the page in a real browser with a simulated server (30 checks: pop-up, confetti, badges, hidden and shown rewards, coach panel, skip needing a reason, Rewards tab, Template screen), no script errors.
NOT tested: against the real database and the real members system (`members.php`, `boot_member_request()` etc. are not in the repo), so the existing `tests/actionplan.php` could not be run: run it on a copy. The only existing behaviour deliberately changed that old tests may assert: skip note is now required, and `override` by a non-super now needs to be the plan's coach.
Day-90 review logo: the pasted logo line was too long to copy exactly, so the logo data in `index.html` was taken from the repo copy (a complete PNG whose first 2,218 characters matched the pasted line). Check the review's print preview; if the logo differs, send the live line.

## Roll back
Before extracting, in cPanel File Manager copy `private/lib/actionplan.php` to `actionplan-backup.php` and `public_html/members/action-plan/index.html` to `index-backup.html` (same folders). To roll back, delete the new file and rename the backup. The database additions can stay; the old code ignores them.

## Update 22 Nov 2026 (later): badge icons and the icon picker (schema_phase18.sql)
- Each stage has a **badge icon**, chosen on the Template screen (✎ on a stage > "Badge icon", 12 choices: leap, book, bolt, flag, scout, shield, cup, star, rocket, team, target, heart). Style A: a solid gold medal with a white line icon; unearned badges are grey with the title still visible.
- Shown on: the Badges strip, the congratulations pop-up, the Rewards tab, the Template stage headers, and the Day-90 review ("Badges earned"). No icon, or an unknown one, shows the star.
- Stored in `ap_sections.badge_icon` (`schema_phase18.sql` adds the column and sets the starting icons for the seven original sections). The server accepts only the 12 keys in `AP_BADGE_ICONS` (`actionplan.php`); the drawings live in `ICONS` in `index.html`. **Keep the two lists the same** when adding an icon.
- Built from the live files pasted by the owner on 22 Nov (checked against the previous zip; 12 distinctive lines matched). Files in the zip: `private/lib/actionplan.php`, `private/schema_phase18.sql`, `public_html/members/action-plan/index.html`. Upload: run the SQL first; zip into the HOME folder (holds `public_html` and `private`).
- Tested: PHP syntax; stage / reward / icon logic with sqlite (43 checks, including: unlisted icon refused and a refused save changes nothing); the page in a browser with a simulated server (35 checks, picker included). Not tested against the real database.

## Update 22 Nov 2026 (later still): links for resources and work (schema_phase19.sql)
- **Resources** (from the supervisor): a link on a task (ebook, video, folder, document, other). The super admin adds them on the **Template** screen (button **Links** on each task) for everyone; the plan's coach (or the super admin) can add more for ONE person on that person's plan ("+ Add a resource for <name>"). Agents see them as buttons that open in a new tab. Up to 15 per task (template, and again per person).
- **Work** (from the agent): on each task the agent presses "+ Share a link to my work" (a title is optional; a short note is optional). Up to 10 per task. Not allowed on a skipped task or once the task is approved (the coach can reopen it). The agent can remove their own links until the task is approved; the super admin can remove any. Plus one optional **work folder** link per plan ("My work folder").
- **Who sees the work and the folder:** the agent, the plan's coach and the super admin ONLY (checked on the server in `ap_can_see_work()`; the data is not sent to anyone else). Buddies and team admins who are not the coach get resources but never work. The coach sees the work under the task and also in the **Approvals** list.
- **Links only.** Only `https://` web addresses are accepted (`ap_clean_url()`: a real website name, no spaces, no user name or password, up to 500 characters). Nothing is uploaded and nothing is fetched. The page never turns a non-https address into a link, and every link opens with `rel="noopener noreferrer"`. The system cannot know whether a Google link is shared with the coach: the share dialog tells the agent to set "Anyone with the link" (view) or add the coach.
- **Data:** table `ap_links` (kind `resource` or `work`; `plan_id` empty = template) and `ap_plans.folder_url`. Links on a task that is deleted (never started, or an extra item) are deleted with it; an archived task keeps its links.
- **API:** POST `resource_add` (with `plan` = one person, coach or super admin; without `plan` = template, super admin), `work_add` and `folder_set` (the agent), `link_remove` (rules as above). The Template and plan payloads carry `resources`; plan items also carry `work`, `can_see_work`, `folder_url`.
- Files in the zip: `private/lib/actionplan.php`, `private/schema_phase19.sql`, `public_html/members/action-plan/index.html`. Run the SQL first; zip into the HOME folder. Built from the live files pasted on 22 Nov (12 distinctive lines matched the previous zip).
- Tested: PHP syntax; link rules with sqlite (58 checks: address safety, limits, who can see work, clean-up); stage/reward/icon logic (43); the page in a browser with a simulated server (31 for links, 35 for the rest). Not tested against the real database or with real Google links.

## Update 22 Nov 2026 (last): preview shows where "Share a link to my work" will be
- In "What <name> sees" (the read-only agent preview) each open task now shows a greyed-out "+ Share a link to my work" button (tooltip "Preview only: the agent shares their work here"), the same way the "Open <tool> ›" button is greyed out. It is not shown on skipped or approved tasks, does nothing when clicked, and does not appear in "Your view". Real agents are unaffected.
- Page-only change: the zip holds just `public_html/members/action-plan/index.html`. No SQL, no server file.
- Tested: page syntax; 4 new browser checks (greyed button on the 2 open tasks, not on the approved one, tooltip, click does nothing, absent in your own view); all earlier browser (35 + 35) and server (58 + 43) checks still pass.

## Update 22 Nov 2026 (very last): the preview also shows the "My work folder" card
- In "What <name> sees", when the agent has NOT saved a folder, the preview shows the "My work folder" card with a switched-off box and Save and the note "Preview only: the agent saves their work folder here." (same idea as the greyed share button). If the agent has saved a folder, the preview shows the real Open link as before. It is not shown in "Your view" or in "What <coach> sees" (they only see a folder once one is saved). Real agents are unaffected.
- Page-only change: the zip holds just `public_html/members/action-plan/index.html`. No SQL, no server file.
- Tested: page syntax; 7 new browser checks (greyed card, switched-off box and Save do nothing, position on the page, not in the other views, real link when a folder is saved); all earlier browser (42 + 35) and server (58 + 43) checks pass.

## Preview cleanup (2026-11-22)
Removed two greyed items from the "What <name> sees" preview only: the greyed "+ Share a link to my work" button and the greyed "My work folder" card. Real agent share button, dialog and My work folder card are unchanged. If a folder is saved, the preview still shows the real "Open the folder" link. Page-only: `public_html/members/action-plan/index.html`. No SQL. Zip: `e3-action-plan-preview-cleanup_2026-11-22.zip`. Rollback: rename `index-backup.html` back to `index.html`.

## Restore (2026-11-28)
The owner's live `actionplan.php` and `index.html` had been replaced (in another chat) by an older version without coach, stages, badges, links or folder. All function names of the old files exist in this build, so the full build was shipped again: `e3-action-plan-restore-all_2026-11-28.zip` (private/lib/actionplan.php + public_html/members/action-plan/index.html). No SQL (phases 16 to 19 are in the database). Needs `rank_level()` and `nearest_leader()` in the live `private/lib/team.php`. Rollback: `actionplan-backup.php` and `index-backup.html`.

## Badges on phones (2026-12-03)
Page-only change (`public_html/members/action-plan/index.html`), CSS only. Badges now sit 3 per row on phones, the last row centred; from 560px wide they keep the old fixed size. Also kept the owner's live CSS tweaks (no dotted background, button weight 500, card shadow `0 4px 18px`). Whole file could not be diffed against the live paste; only those differences were found.
Tested: JS syntax, both browser suites (35 + 38 pass), phone screenshots at 320/360/390/768 px (no sideways scroll). Not tested: on a real phone.

Note: the first badges zip was wrongly rooted with a public_html/ folder inside it (created public_html/public_html). Replaced by the -FIXED zip, rooted at public_html (members/action-plan/index.html).
