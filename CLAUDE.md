# OkayNAuto: instructions for Claude

OkayNAuto is a local, single-store inventory, purchasing, sales and billing system for
FJP Auto Supply & General Merchandise (Laravel 13, PostgreSQL, Blade, Bootstrap 5, JavaScript, Chart.js).
Read `README.md` and `docs/CONVENTIONS.md` before changing code.

## Current scope

- Frontend-first phase: pages use sample data from `app/Services/*`; nothing is saved and no database is needed.
- Built: Dashboard, Login (stub) and the reusable components/layout.
- Placeholders: Inventory, Purchasing, Suppliers, Sales, Customers & Billing, Reports, Administration.
  Each is owned by another team member; do not build them unless the person asks.

## Team docs

| Doc | Link | Holds |
|---|---|---|
| Module Checklist and Status | https://claude.ai/artifact/8BdSTDh9u54w3uMWbY8nba | Status dropdown per module, owners, per-module checklists, what works on the site |
| Team Briefing: Project Setup and Status | https://claude.ai/artifact/TPEx3hBtCsBq6fmDwvA6nm | Setup steps, known errors, where files are, team rules, next steps |

Both are Claude Docs: edit them with the Claude Docs connector, and read them first, since teammates edit them too.

## Rule: always update the docs, and say so in chat

After every change (code, setup, scope or status), before ending the turn:

1. Update every doc the change affects:
   - **Module Checklist and Status**: tick finished items, add new ones, set the Status dropdown, update "Website status".
   - **Team Briefing**: when setup steps, errors and fixes, file locations, rules or next steps change.
   - **`README.md` / `docs/CONVENTIONS.md`**: when the code structure, conventions or module status change.
2. End the reply with a **"Docs updated"** list: each doc's name as a link and one line on what changed in it.
   If a doc did not need changing, say "No doc changes needed" and why.

Everyone using this account reads the chat, so the chat summary is how the team learns what changed.

## Checks before committing

- `php artisan test`: all tests pass. New screens go in `tests/Feature/PageRenderTest.php`,
  component changes in `tests/Feature/ComponentRenderTest.php`.
- `vendor/bin/pint`
- `npm run build`
