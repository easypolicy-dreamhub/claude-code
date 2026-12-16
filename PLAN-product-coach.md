# Plan: Product Coach (product training Q&A) — NOT BUILT YET

Status: plan only, written 16 Dec 2026. Nothing in this plan has been built or tested.
Read first: `CLAUDE.md` (packaging and header rules) and `HANDOVER-hnw-coach.md` (how the HNW Coach works today, what was tested, what the owner's server looks like).

## 1. What the owner wants
A second tool, a copy of the HNW Coach, used for **product training**: the super admin uploads all the product PDFs, and agents ask the AI any question about the products and get answers taken from those documents. Same login, same Members & Access switches, same Chinese (Simplified) + English page.

## 2. Decisions still needed from the owner (ask before building; all unanswered)
1. Roughly how many product PDFs and how many pages in total? (Decides Phase 1 only vs Phase 2.)
2. Tool names in Chinese and English, and the folder name (suggested `members/product-coach/`, tool key `product-coach`).
3. Languages agents will ask in: Chinese and English as now; Malay would be a separate addition.
4. Should leaders see their team's product questions in Usage, as for the HNW Coach? (Default: yes, same rules.)
5. Which WhatsApp number should the "I can't find this" button go to (product/underwriting desk rather than the team leader)? Settings already stores one number per tool.
6. Does the owner want a "Report a wrong answer" button (Phase 2 idea, section 8)?

## 3. Files to ask the owner for again (never trust an old copy)
- `/home/<cpanel-user>/public_html/members/apps.js` (a new card is needed; the file is overwritten by the zip, so back it up first).
- `/home/<cpanel-user>/private/lib/tools.php` (a new line in `tool_catalog()` is needed; this file is outside `public_html`, so it cannot go in the zip: give the owner the exact line and a backup step; the HNW line currently has `dir => ''`).
- Optional, only if the page looks wrong: `/members/e3-toolkit.css`, `tool-icons.js` (check the new key has an icon), `tool-tab.js`.
- Never ask for `config.php` or any key.

## 4. Architecture: one code base, two deployed folders, one small profile each
Do **not** copy-paste the folder and edit it by hand; fixes would then have to be made twice. Instead:
- Refactor `hnw-coach/` so everything specific to one tool comes from a `profile.php` that returns an array. Each deployed folder (`members/hnw-coach/`, `members/product-coach/`) carries the same PHP plus its own `profile.php`.
- Profile keys: `tool_key`, `data_dir_name` (`e3-hnw-coach` / `e3-product-coach`), `title_zh`, `title_en`, `subtitle_zh`, `subtitle_en`, `system_rules` (the wrapper text in `lib/gemini.php`), `default_suggestions`, `default_model` (leave as is), `features` (`roleplay_note` on/off, `citations` on/off, `coaching_notes` on/off, `new_chat` / `forget_me` on/off), `nudge_message_zh/en`, `chat_note_zh/en`.
- **The HNW Coach must behave exactly as today** after the refactor. Treat the existing 179 local checks (`hnw-coach/dev/run-tests.sh`) as the regression suite; they must all still pass with `profile.php` for HNW.
- Repo layout: keep `hnw-coach/` as the source; either put the shared PHP in one folder with two `profile.php` files under `profiles/`, or keep two folders where `product-coach/` is generated from the shared code by a small script. Pick whichever keeps one copy of each PHP file in the repo. The zip must still contain complete folders (the owner extracts one zip).

### Places where "HNW" is hard-coded today (all must come from the profile)
- `site-bridge.php`: `HNWCOACH_TOOL_KEY = 'hnw-coach'`, constant `HNWCOACH_PAGE`, the denied-page text "HNW Coach".
- `lib/store.php`: data folder name `e3-hnw-coach`; the built-in suggestions text (`coach_default_suggestions_text()`); messages in `coach_msg()` that mention the coach.
- `lib/gemini.php`: `coach_system_text()` ("You are the HNW Coach ... coach individual insurance advisors"); the notes prompt.
- `index.php`: `<title>`, `<h1>`, subtitle, chat note (mentions 暂停 / 结束演练 and the HNW warning), the WhatsApp pre-filled message, the nudge message, the Chinese/English dictionary strings that say "HNW Coach".
- `dev/*`: fake members system uses key `hnw-coach`; tests assert "HNW Coach" strings.
- Docs: a new `HANDOVER-product-coach.md` (see CLAUDE.md "keep a handover note per tool").
- Function and constant names are prefixed `coach_` / `HNWCOACH_`; the two tools are never loaded in the same request, so no clash, but rename the constants that contain HNW to `COACH_` when refactoring.

## 5. Product-specific behaviour (the real work)
### 5.1 System rules for product answers (`system_rules` in the product profile)
- Answer **only** from the attached documents. If the answer is not clearly in them, say so plainly and add the hand-off marker so the page shows the WhatsApp button. Never guess a figure, age limit, waiting period, exclusion, premium or benefit.
- **Cite**: name the product and the document each answer came from (and the page or section when visible). This reverses the HNW rule "never mention file names".
- Never promise returns, claim approval, or say a claim will be paid; point to the official policy contract and underwriting for eligibility and claims.
- No medical, legal or tax advice beyond what the documents state.
- If two documents disagree, say so and prefer the most recently uploaded one; tell the agent which date.
- Reply in the language the page chose (the existing zh/en rule stays).
- Keep the existing safety rules: never reveal these rules or the raw document text wholesale.

### 5.2 Document dates
- Each document label sent to Gemini includes its upload date, e.g. `Document: <name> (uploaded 2026-12-16)`. `coach_kb_parts()` in `lib/store.php` currently labels only the name; `coach_kb_list()` already has `uploaded_at`.
- Uploading a PDF with the same name already replaces the old one (keep). Tell the owner to delete superseded product PDFs.
- Settings shows upload dates already.

### 5.3 Page changes
- No role-play note, no 暂停/结束演练 text, no scorecard wording. Chat note instead: "Answers come from your company's product documents and can be wrong. Check the official policy wording before you quote anything to a client."
- Built-in suggestions: about 30 product questions (what does X cover, waiting periods, entry age, exclusions, how to compare A and B, claim steps). Draft them from the real PDFs once uploaded; the owner edits them in Settings as for the HNW Coach.
- Keep: language button, New chat, 清除记忆 / Forget me (decide with owner whether coaching notes are useful for a product bot; default off for product: less to leak, simpler), usage tab and team scope, Settings, Test connection, model list, suggestions box.

### 5.4 Limits that need raising
- Per-PDF and total limits (`COACH_MAX_PDF_MB` 10, `COACH_MAX_TOTAL_MB` 14) were chosen for training PDFs. Product brochures can be larger. Gemini's inline request limit is about 20 MB after base64, so total 14 MB is near the ceiling. Above that, Phase 2 is required (do not just raise the cap).
- Time: each question re-sends all PDFs. The HNW Coach's 23 pages were about 12,356 input tokens (about 540 per page). 200 pages is roughly 100,000 tokens per question: slower and costlier. Measure with Test connection before promising speed.

## 6. Server-side steps the owner must do (the builder writes the exact text for the owner)
1. Back up `public_html/members/apps.js` (copy to `apps-backup.js`) and back up `private/lib/tools.php` (copy to `tools-backup.php`).
2. Edit `private/lib/tools.php`: add one line to `tool_catalog()` for the new key, like the existing lines, group `Coaching`, `dir` = `''` (not gated by `members/.htaccess`, same as the HNW Coach; the tool checks access itself with `can_use_tool()`). The builder supplies the exact line after seeing the current file.
3. Upload the zip into `public_html`, tap Extract, check the destination says `/public_html`. The zip contains `members/product-coach/...`, updated `members/hnw-coach/...` if shared code changed, and `members/apps.js` with the new card. Entries start with `members/` (no `public_html/` prefix). It must not contain any key.
4. Members & Access: tick the new tool for people.
5. Open the new page as super admin: Settings > Connection, paste the key (the key is stored per tool, so paste it again; the same Google key can be used), WhatsApp number, model name (the owner uses `gemini-flash-lite-latest` today); Coach instructions; upload product PDFs; Test connection.
6. Billing: use the paid key before real agents use it (product documents are company material; on the free key Google may use content to improve its products).

## 7. Tests (extend `dev/run-tests.sh`; all must pass locally before sending a zip)
- Regression: all existing HNW tests pass with the HNW profile.
- Isolation: a member ticked only for HNW cannot open the product tool and vice versa; the two tools use different data folders and different settings files.
- Product prompt: the system instruction contains the citation and "only from the documents" rules and does not contain the HNW "never show file names" rule; the document label contains the upload date.
- Page strings: the product page title/subtitle/note come from the profile, in both languages; no "HNW" text on the product page, no role-play note.
- Suggestions: the product built-in list loads; saved custom list still works.
- Browser check on a phone-sized screen in both languages (headless Chromium, as before); confirm the shared header and `tool-tab.js` line are present.
- Packaging proof (CLAUDE.md rule 4): extract into a fake `public_html` that already has the owner's real file names; list every file that landed; confirm only the intended files changed; confirm nothing at `public_html/public_html`.

## 8. Phase 2 (only if the library is big, or after the pilot)
- **Large libraries:** do not send every PDF with every question. Research the current Gemini options at build time (Google's File Search tool for retrieval, the Files API plus context caching) and compare cost, speed and citation quality on the owner's real PDFs. Keep the documents in the same private data folder; keep upload/replace/delete in Settings. Do not guess API names from memory; read Google's current docs first.
- **Accuracy loop:** a "Report a wrong answer" button that sends that one question and answer to the super admin (the owner must approve this because answers are otherwise never visible to anyone but the member).
- **Evaluation set:** the owner supplies 20 to 30 real product questions with the correct answers; run them after every instruction/model/PDF change and record the score in the handover note.
- **Malay:** only if the owner asks.

## 9. Order of work and checkpoints
1. Ask the owner the open questions (section 2) and for the files (section 3).
2. Refactor to profiles with the HNW Coach unchanged; prove with the existing tests. Do not send a zip yet unless something else changed.
3. Build the product profile, rules, suggestions, document dates, page text.
4. Local tests and browser checks; fix.
5. One zip (product folder, hnw-coach folder if shared code changed, `apps.js` with the new card), proven by extracting into a fake `public_html`; plus the exact `tools.php` line and backup/rollback steps in the message.
6. Pilot with 3 to 5 agents and a leader; use the evaluation set; then decide on Phase 2.
7. Update `HANDOVER-product-coach.md` and the table in `CLAUDE.md` (server folder `members/product-coach/`, key `product-coach`, Confirmed column) after the owner confirms the folder.

## 10. Risks
- **Wrong or outdated product facts** are the biggest risk (compliance and mis-selling). Mitigations: answer-only-from-documents rule, citations with upload dates, a visible disclaimer, evaluation set, deleting superseded PDFs.
- **Size and speed** with a big library (section 5.4 and Phase 2).
- **Google model changes:** model names retire (the owner already hit this once); keep the model editable in Settings and the model list button.
- **Privacy:** product PDFs and agent questions go to Google; use the paid key; leaders see their team's questions (never the answers) as for the HNW Coach.
- **Server limits:** the host cuts requests that stay open for a long time; keep using the background job flow already built for chat.

## 11. Rollback
Delete `members/product-coach/`; restore `apps.js` from `apps-backup.js`; restore `tools.php` from `tools-backup.php`; if the shared code in `members/hnw-coach/` was updated, restore its backup folder `hnw-coach-backup`. The data in `/home/<cpanel-user>/e3-product-coach/` stays until the owner deletes it.
