# Handover: HNW Coach (Gemini)

Replaces the HNW Coach Gemini Gem. Folder in repo: `hnw-coach/`. Server folder: `public_html/members/hnw-coach/` (tool key `hnw-coach`).
Built from the earlier `ai-coach/` (which uses Claude); `ai-coach/` is untouched.

## What it does
- **Chat** (any member with the HNW Coach tool ticked): the coach answers using the leader's instructions plus the PDFs, replies in Traditional Chinese, role-play with 「暫停」 / 「結束演練」 and the scorecard. Two quick-start chips on the page.
- **Settings** (super admin only): edit the instructions any time (last 5 versions kept, restore any), add / replace / delete PDFs any time (same name replaces). The next message uses the new set.
- **Usage** (super admin only): questions only, never the coach's answers.
- Private memory per signed-in member (keyed by their login email, never by anything the browser sends). WhatsApp hand-off button when the answer is not in the PDFs.
- Limits per member: 30 messages an hour, 120 a day (`COACH_RATE_PER_HOUR`, `COACH_RATE_PER_DAY`).

## Language
- The page is in **Simplified Chinese** by default. A button in the top bar switches to English and remembers the choice in the browser. Every page text, the quick-start chips, the WhatsApp pre-filled message and the member-facing error messages exist in both languages (`index.php` dictionary `T`, `coach_msg()` in `lib/store.php`). Traditional Chinese is not offered (the owner asked for Simplified).
- The page sends `X-Coach-Lang` (`zh` or `en`) with every request. The coach is told (system instruction, after the leader's instructions) to reply in Simplified Chinese for `zh`, and in English for `en`, overriding any language line in the leader's instructions. It accepts 暂停 / 结束演练 (and the traditional forms) in Chinese mode, and "pause" / "end drill" in English mode. A request with no header counts as English.
- Admin-only error messages (for example a badly shaped key) are still English.
- Instructions: `starter-instructions-simplified.txt` is the Simplified version of the Gem instructions (converted automatically, then fixed by hand where the converter picked the wrong word, e.g. 核心, 建立). `starter-instructions.txt` is the original Traditional text. Either works; the language button overrides their language line.

## Choosing the model
- Settings > Connection > **Show available models** asks Google (`GET /v1beta/models`, with the saved key, server side) which models the key can use, keeps only those that support `generateContent`, lists them with a **Use** button that fills the Model box (the owner then taps Save connection). The key never reaches the browser.
- The list opens as a panel under the Model box with a **Close** button (it also closes after Use, and the link toggles it). It leads with a **Recommended** group (Gemini Flash-Lite, Flash, Pro; `-latest` names first, then newest version first), each labelled fastest and cheapest / balanced / strongest but slower and costlier. Agents, deep research, computer use, voice, image, embedding and experimental models sit behind "Show the other N models". The panel always states the current model, with a note when Google's list does not show it (aliases are often missing).
- Settings > Connection layout: key, WhatsApp number, model, hint, "Show available models" link, then Save connection and Test connection side by side, then the test results, then a small red "Remove saved key" link at the bottom.
- Test connection's tiny-question step now also says which model actually answered (an alias such as `-latest` resolves to a real model).
- The built-in default is now `gemini-flash-lite-latest` (it answered in 1.1 s on the owner's key; `gemini-3.8-flash` was very slow that day). A model saved in Settings always wins over the default.
- Adding or removing PDFs needs no test: the PDFs are read fresh on every message. Run Test connection only after a big change in size, or when replies get slow.

## Finding problems
- Settings > Connection has a **Test connection** button (super admin only). It checks PHP version, cURL, PHP limits, the private data folder, the PDFs, that a key is saved, then makes a tiny real call to Google and a second one with all PDFs attached, and shows HTTP status and Google's own message for any failure. It never shows the key.
- Test connection runs as two short requests (quick checks + a tiny Google call, then one call with all the PDFs) so a slow Google answer cannot kill one long request, and the first result still shows if the second fails.
- **Replies are prepared in the background.** A reply with all the PDFs attached took Gemini about a minute and the owner's host or CDN cut the long request ("Load failed" in the browser). Now `chat` answers at once with a job number, keeps working after the response (`coach_respond_then_continue`, up to 300 s, Gemini call up to 240 s), stores the result in `e3-hnw-coach/jobs/<id>.json`, and the page asks `chat_result` every 2 seconds. Only the member who started a job can read it; jobs are deleted after a day; a job still "working" after 10 minutes reads as failed. `history` no longer waits on the member lock. If the host does not let a script keep running after the response is sent, replies would not finish: Test connection / chat would then show the failure.
- Replies ask Gemini for low "thinking" (`thinkingConfig.thinkingLevel = low`; setting `COACH_THINKING`, `off` to disable). If the model rejects that field (HTTP 400 mentioning thinking), the call is repeated without it. The exact field name for the current model has NOT been verified against Google.
- Test connection: one try, 45 s cap per call, so it ends with a clear message before the host cuts it.
- Server-side errors are sent as HTTP 424 with the message (and the real code in `status`), not 5xx: the owner's host/CDN replaced the body of 500 and 502 answers with an empty page ("Error (502)", "Error (500)" with no reason). 4xx answers pass through untouched.
- If PHP dies with a fatal error during a request, the API answers with JSON (the technical reason only for the super admin) and writes it to the PHP error log; JSON error bodies can no longer come out empty because of bad UTF-8.

## How it is built
| Part | Notes |
|---|---|
| Access | `site-bridge.php`. The page uses `boot_member_page()` and `render_denied()` from `private/lib/gate.php` (same friendly pages as every tool); the API uses `boot_member_request()`. Both then call `can_use_tool($pdo, $me, 'hnw-coach')`. Nobody is listed in any file. |
| Super admin | Same rule as `tool_is_super()`: `is_admin` and `is_active`. Team admins (`is_team_admin`) do not pass. Settings, Usage and every admin action are checked on the server. |
| Member id | Private memory is keyed on the member's numeric `id` from the members row. |
| Gate | `hnw-coach` is NOT in the folder list in `members/.htaccess` and `tool_catalog()` still has `dir => ''` for it, so `/members/hnw-coach/` is served directly and enforces access itself. `tools.php`, `.htaccess`, `gate.php`, `config.php` are not edited. |
| Settings | The super admin pastes the Gemini key and the leader's WhatsApp number in Settings > Connection. They are saved in `e3-hnw-coach/settings.json` (private data folder, owner-only, outside `public_html`). The key check only needs 20 to 300 visible characters with no spaces or line breaks (Google's newer key formats contain dots; an earlier stricter check wrongly refused a real key). The key is never sent back to the browser (only "set" and its last 4 characters) and never to members. Optional: `private/hnw-coach-config.php` (see `config.sample.php`, not in the zip) can set the key and tuning instead; if it sets the key, the page says so and cannot change it. `config.php` is never edited. |
| Writes | JSON only with `X-Requested-With: fetch`. PDFs travel as base64 inside JSON, one request per file. |
| Gemini | `lib/gemini.php`, plain cURL to `generativelanguage.googleapis.com`, key in the `x-goog-api-key` header. All PDFs are sent with every question. |
| Storage | `/home/<cpanel user>/e3-hnw-coach/` (above `public_html`). Refuses to run if inside `public_html`. Back it up: instructions, PDFs, chats. |
| Page | Shared `/members/e3-toolkit.css`, standard `e3-bar` and `topbar` header, and the same `/members/tool-tab.js` line the gate adds to other tools. |
| Card | `members/apps.js`: only the HNW Coach entry changed (url `/members/hnw-coach/`, new grey note). |

## Setup on the server (in this order)
1. Copy `members/apps.js` to `members/apps-backup.js`. Upload the zip into `public_html`, tap Extract, destination `/public_html`.
2. cPanel: PHP 8.1 or newer with the `curl` extension. MultiPHP INI Editor: `post_max_size` at least 16M and `memory_limit` at least 256M.
3. Google AI Studio: API billing as a prepaid balance with auto-reload off; create an API key.
4. Members & Access: tick HNW Coach for the people who should use it (the super admin always has it).
5. Sign in as super admin, open `/members/hnw-coach/`, Settings: paste the key and the WhatsApp number under Connection and Save; paste `starter-instructions.txt` under Coach instructions and Save; upload the six PDFs; test in Chat.
7. Optional, later: in `private/lib/tools.php` the `hnw-coach` line still says "Opens in Gemini" and `link_only`. That only affects the label in Members & Access.

## Tested (local, `hnw-coach/dev/run-tests.sh`, 179 checks)
Against a fake Gemini and a stand-in for the members system (same shapes as the real `boot_member_request`, `boot_member_page`, `can_use_tool`, member row): sign-in, tool ticks, unknown/inactive members, admin actions refused for members and team admins, writes refused without the header / JSON / same origin, 5-version history and restore, same-name replace, bad PDFs refused, per-member privacy, questions-only usage, request shape sent to Gemini, safety block, cut-off reply, hourly and daily limits, key and WhatsApp number read from the optional settings file with no constants, key pasted in Settings > Connection (admin only, never echoed back, owner-only file outside the web folder, coach answers with it, can be removed), API key never in page or responses, data folder must be outside the web folder, standard no-access page, tool-tab.js line present. The six real PDFs were accepted by the upload code (23 pages, 0.86 MB).

## NOT tested
- A real chat answer from Gemini through the coach. Lesson: the first default model (`gemini-2.5-flash`) was refused by Google ("no longer available to new users"), found with the Test connection button. The default is now `gemini-3.8-flash`, taken from Google's own error message, and the super admin can change the model name in Settings > Connection when Google retires one. Google's message also recommended its newer "Interactions API"; the coach still uses `generateContent` (Test connection shows whether Google accepts it).
- The real members system end to end (tests used stand-ins built from the real files you pasted: bootstrap.php, auth.php, db.php, tools.php, gate.php, members/gate.php, members/.htaccess, apps.js, members/index.html).
- `/members/e3-toolkit.css` (never seen): my page's own styles (`.card`, `.chip`, `.btn`, `.tabs`) could clash with it.
- `/members/tool-icons.js` and `tool-tab.js` (never seen): the card icon for key `hnw-coach`, and the back link closing the tab.
- Your real header styling (`e3-toolkit.css` was never seen). The page was checked in a headless browser on a phone-sized screen, in Chinese and English, without that file.
- Whether the host lets the reply finish after it is sent (the coaching-notes update runs after the reply).

## Chinese wording chosen by the owner
- "Leader" is **主管** (团队主管 for "team leader"), not 领袖. The Forget me button is **清除记忆** in Chinese (the English button still says "Forget me"). Apply the same words to any new Chinese text.

## Who sees what
| Who | Chat | Usage | Settings |
|---|---|---|---|
| Member with HNW Coach ticked, nobody below them in the team | their own | no (403, tab hidden) | no |
| Leader: anyone with active people below them in the upline chain (any depth) | their own | **their own questions + everyone below them**, nobody else | no |
| Team admin with nobody below | their own | no | no |
| Super admin (`is_admin` and active) | their own | everyone, including people who have the tool but never asked | yes |
- Usage shows names, counts, last activity, questions, and which were handed to the leader. **Never the coach's answers**, for anyone (they stay in each member's own chat file on the server).
- Team = `downline_ids()` from `private/lib/tree.php` over `load_member_map()`; only active members count. The roster for "people who never asked" = active team members who have HNW Coach ticked (`tool_access`) or are super admins. If the tree cannot be read, a leader gets nothing (fails closed). `me` returns `can_usage` so the page knows whether to show the Usage tab.
- **Super admin switch:** Usage has **My team / Everyone** pills (admin only, default My team). `scope=team` limits the API answer to the admin's own downline (plus self); `scope=all` (the API default, used by the tests) shows everyone. A leader who sends `scope=all` is ignored: leaders always get their team.
- **People table:** the old separate "Needs a nudge" list is gone. Above the table, **All / Not active in 7 days** filters the rows (never asked counts as idle and shows "never asked"). Each row has a **Nudge** button (not on your own row, `people[].self`): it opens `https://wa.me/?text=<message>` so WhatsApp opens with the message typed and the leader picks the chat and taps send. No phone numbers are used or stored. Message (zh / en) is in the page dictionary (`nudge_msg`); the leader can edit it in WhatsApp before sending.
- The note under the chat box tells members that the leaders above them in their team and the super admin can see the questions they ask, but not the coach's answers (both languages).

## New chat and Forget me (any member, own data only)
- **New chat** (`new_chat`): sets `session_from` in the member's `chat.json` to the current message count. The page and the coach then see only messages from that point on. Older messages stay stored on the server (hidden). The private coaching summary is kept and, in the background, brought up to date with what the old conversation taught (one Gemini call). Rate limits are not affected.
- **Forget me** (`forget_me`): really deletes the member's chat messages and their private coaching summary from the server. The questions they already asked stay in the usage log (what leaders see), and the confirmation says so, in both languages.
- Both buttons sit top right above the chat (not shown to people without the tool, who cannot open the page anyway) and are disabled while a reply is being prepared.
- The private coaching summary ("coaching notes"): a short English bullet list per member (goals, strengths, recurring struggles, follow-ups, under 350 words), written by Gemini from older messages, stored in the member's `chat.json`, sent to Google with each question. Never shown in the page to anyone; readable by anyone with cPanel access.

## Quick-start suggestions
- The chips under the chat box come from a list the super admin edits in Settings > Quick-start suggestions: one per line, `中文 | English` (a line without `|` is used in both languages; max 200 lines of 400 characters). Saved in `e3-hnw-coach/settings.json` key `SUGGESTIONS`. An empty list means the built-in list of 30 (`coach_default_suggestions_text()` in `lib/store.php`; the same text is kept in `hnw-coach/starter-suggestions.txt`, drafted from the six PDFs: 14 industry objections, 6 theme questions, 10 role-play starters).
- The page shows 3 random suggestions each time it opens and a "More ideas" chip that shows the next 3. The list comes with the `me` call and is never sent to Google. Only the super admin can save it.

## Roll back
Only `members/apps.js` is overwritten: copy `apps-backup.js` back over it. To remove the tool: delete `public_html/members/hnw-coach/`. Chats and PDFs stay in `e3-hnw-coach/` until you delete that folder.
