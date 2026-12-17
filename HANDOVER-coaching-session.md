# Handover: Coaching Session Planner

Built 17 Dec 2026. The owner did not describe what the Coaching toolkit should do, so this is an assumed first version. Change it freely.

- What: single page, no server code. An agent leader plans and records a 1:1 (goal, wins, challenges, notes, action items), saves it in the browser (localStorage, key `e3_coaching_sessions_v1`) and copies a WhatsApp-style summary.
- Server folder: `public_html/members/coaching-session/` (new, under `members/`). Not yet confirmed against `/members/apps.js`.
- Uses the shared `/members/e3-toolkit.css` header (`e3-bar` + `topbar`).
- No passwords, keys or email lists. Data never leaves the browser, so it is per device.
- Still to do by the owner: add the entry to `/members/apps.js` in the Coaching category with a `key`, and add that key to Members & Access and `private/lib/tools.php`. Neither file is in this repo.
