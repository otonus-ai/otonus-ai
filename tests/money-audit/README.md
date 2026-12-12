# Money audit tests (party admin)

17 scenarios that check money and head counts in `public/tamils-christmas/` against SURESH's rules: list total = saved total, people = dollars / price unless a guest chose more, nothing skipped, overwritten or deleted without a flag. Made-up data only; runs on a private copy, never the live site.

Run: `sh tests/money-audit/run.sh` (on payments v3 it also runs t15.js: two admins saving at once, and a double tap on Save) (PHP 8, Node, Playwright). Each line prints PASS or FAIL with what the list said, what the page promised and what was saved.

Written 2026-12-11 by Claude (thread "Audit event money handling"). Findings: the hub, `council/event-money-01/claude.md`.
