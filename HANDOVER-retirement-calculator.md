# Retirement Calculator (handover)

- Repo folder: `retirement-calculator/index.html` (one file). Server folder: `public_html/members/retirement-calculator/` (proposed; confirm). Needs an entry in `/members/apps.js` (category Sales) and a tool key in `private/lib/tools.php` / Members & Access: not done yet, waiting for those two live files.
- Uses the shared header and `/members/e3-toolkit.css`. No server code, no stored data, no passwords or keys.
- Maths (all monthly, deposits at month end): EPF = balance + (employee % + employer %) of salary, salary rises yearly, EPF dividend; other savings and PRS grow at the "before retirement" return. Needed at retirement = sum over every retirement month of (spending - other income) grown with inflation, less fixed policy payout, discounted at the "after retirement" return. Gap = needed - (EPF + savings + PRS + policy lump sum). "Save more each month" = gap spread as level monthly saving at the before-retirement return. "Savings can pay about RM x" = bisection on monthly spending. Defaults: retire 60, plan to 85, inflation 3%, return 5% before / 4% after, EPF dividend 5.5%, EPF 11% + 12%.
- Checked against an independent Python calculation (needed, EPF, savings, total and gap matched to the ringgit).
- Portal: `Send to...` entry `Retirement Calculator` (portal update 46). Age goes in the link; name, advisor and maturing policies go through `localStorage` key `e3.handoff` (tool `retirement`), read once.
- Not done: EPF rate rules are only a hint; no tax relief; no part-time work or lump-sum withdrawals.

## Update 10 Dec 2026
- Money fields show thousand separators while typing and drop leading zeros; every number box selects its content on tap so typing replaces the default 0.
- "Prepared by" fills from the signed-in agent through `whoami.php` (new, same folder). It uses `boot_member_request()` and `can_use_tool()` for the tool key `retirement-calculator`, and reads the name from the members system. No names are listed in the file. If it fails (403, file missing) the box stays empty for typing. A name sent from the Client Portal (Send to...) wins.
- "Start again" button (asks first): restores the starting figures, clears the client name, puts the signed-in agent back in "Prepared by".
- Tested with a stand-in whoami.php and Playwright (1100 and 390 px); not tested against the real members system.
