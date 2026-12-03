# PROGRESS

Read this file and DECISIONS.md first after a restart. `[x]` = done.

## Phase 1 — Setup
- [x] Laravel 13 React starter kit (Inertia 3, React 19, TS, Tailwind 4, shadcn) + Pest
- [x] Packages: mpdf, spatie/simple-excel, spatie/laravel-activitylog, spatie/laravel-backup, recharts, @tanstack/react-table v8, @fontsource/hind-siliguri
- [x] Roles (owner/salesman) on users, Gates, `owner` middleware, registration disabled
- [x] Base layout + role-aware sidebar, local fonts (no CDN)
- [x] Language toggle (en/bn) + `t()` helper via shared props
- [x] GitHub Actions: Pest + Pint
- [x] Commit "Phase 1"

## Phase 2 — Database
- [x] Migrations: shops, settings, users(role/shop/locale), manufacturers, categories, medicines, medicine_barcodes, suppliers, customers, batches, stock_movements, purchases, purchase_items, purchase_drafts, supplier_payments, supplier_returns(+items), sales, sale_items, sale_item_batches, sale_payments, held_bills, customer_payments, customer_returns(+items), stock_adjustments(+items), number_sequences, sms_logs
- [x] Models + relations + factories
- [x] Commit "Phase 2"

## Phase 3 — Stock ledger
- [x] StockLedger service (row lock, movement + cached qty in one transaction)
- [x] UnitConverter
- [x] FefoAllocator
- [x] `stock:verify` command
- [x] Tests: ledger, units, FEFO, concurrency, verify
- [x] NumberGenerator (INV-2026-000001) + SettingsService
- [x] Commit "Phase 3"

## Phase 4 — Master data
- [x] Medicines CRUD + search endpoint + list filters + detail
- [x] Manufacturers, categories, suppliers CRUD
- [x] Catalog import (CSV/XLSX) + sample template + tests
- [x] Commit "Phase 4"

## Phase 5 — Purchases
- [x] Guided purchase entry (autocomplete, last values, packs, MM/YY expiry, warnings, review, drafts, photo)
- [x] Purchase list/detail, void/edit by owner via reversing movements
- [x] Supplier payments 
- [x] Opening stock import (preview + errors, all-or-nothing)
- [x] Tests
- [x] Commit "Phase 5"

## Phase 6 — POS
- [x] PDF service (mPDF) + purchase PDF + supplier payment receipt (links already in UI)
- [x] POS screen (keyboard-first, scanner, FEFO, units, discounts w/ cap, split payments, hold bill)
- [x] Sales list/detail, thermal receipt + A5 PDF, void
- [x] Tests
- [x] Commit "Phase 6"

## Phase 7 — Customers & returns
- [x] Customers CRUD, baki, payments
- [x] Customer returns, supplier returns
- [x] Tests
- [x] Commit "Phase 7"

## Phase 8 — Stock
- [x] Stock views (by medicine / batch), expiry view
- [x] Adjustments, stock count, expired write-off
- [x] Reorder list (print/export)
- [x] Commit "Phase 8"

## Phase 9 — Dashboard & reports
- [x] Role-aware dashboard + alerts + bell
- [x] Reports + CSV/PDF export
- [x] Commit "Phase 9"

## Phase 10 — Ops
- [x] Activity log, SMS log service, scheduled jobs, backups, demo:reset, full demo seeders
- [x] Users management, shop settings (logo, licence, thresholds, printer width)
- [x] Commit "Phase 10"

## Phase 11 — Polish
- [x] Keyboard pass, responsive check, Bangla pass, README, final verification
- [x] Commit "Phase 11"

## Known issues
- **MySQL not exercised on the build machine.** No MySQL server was reachable, so development, tests and CI run on SQLite. Migrations are written to be MySQL-compatible, and the FULLTEXT index on medicines is only created on MySQL. Run the suite once against MySQL 8 before going live (`DB_CONNECTION=mysql php artisan test`).
- **POS search speed on 10,000 medicines** was not benchmarked on MySQL (prefix indexes + FULLTEXT are in place). On the 284-item demo it is instant.
- **Live demo URL** is a placeholder in the README until it is deployed.
- **No real SMS gateway** (by design): reminders go to the SMS log. A gateway driver only needs to implement `App\Services\Sms\SmsService`.
- **Backups** need the `mysqldump` binary (MySQL) or `sqlite3` (SQLite) on the server; spatie/laravel-backup calls them.
- **PDF Bangla font** is mPDF's bundled FreeSerif, not Hind Siliguri (mPDF cannot read the woff2 files FontSource ships). The web UI uses Hind Siliguri.
- **Phones:** every screen works at 390 px wide (wide tables scroll inside their card), but the POS is designed for a laptop at the counter.

## Final summary

### What was built
All 11 phases from CLAUDE.md:
1. Starter kit (Laravel 13, Inertia 3, React 19, TS, Tailwind 4, shadcn/ui), Pest, Pint, GitHub Actions, owner/salesman roles, sidebar layout, en/bn toggle.
2. Full schema (30+ tables, `shop_id` on core tables), models, factories.
3. Stock ledger (`StockLedger`), `UnitConverter`, `FefoAllocator`, `stock:verify`, real two-process concurrency test.
4. Medicines, manufacturers, categories, suppliers CRUD; catalog CSV/XLSX import with template.
5. Guided purchase entry (pick-don't-type, last values, packs → pieces, MM/YY expiry, server-side warnings, review step, autosaved drafts, invoice photo), void/edit via reversing movements, supplier payments, opening-stock import.
6. Keyboard-first POS: scanner input, FEFO with batch split, box/strip/piece, discounts with salesman cap, split payments incl. baki, hold/resume, 80/58 mm thermal receipt + A5 PDF, sales list/detail/void.
7. Customers and baki payments, customer returns (same batch, cash or baki), supplier returns.
8. Stock by medicine/batch, expiry view, adjustments, stock count, expired write-off, reorder list (print/CSV/PDF).
9. Role-aware dashboard with 30-day chart, alert cards and bell; ten reports with CSV/PDF export.
10. Users, shop settings (logo, licence, footer, thresholds, printer width), activity log, SMS log service, scheduled jobs (alerts, backup, stock verify, demo reset), downloadable backups, `demo:reset`, full demo seeder.
11. Keyboard shortcuts, phone check, complete Bangla translation, README with screenshots, final verification.

Final check on a fresh database: `migrate:fresh --seed` → 284 medicines, 1,520 sales, 67 purchases, 40 customers, 8 suppliers; `stock:verify` → no mismatches; 148 Pest tests + 2 concurrency tests pass; Pint passes; `tsc` and `npm run build` pass.

### How to run locally
```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite        # or set DB_CONNECTION=mysql and its credentials
# set DEMO_MODE=true in .env for the demo data
php artisan migrate --seed
composer run dev                       # then open http://localhost:8000
```
Tests: `php artisan test` · Style: `./vendor/bin/pint --test` · Types: `npm run types:check`

### Demo logins
- Owner: `owner@demo.test` / `password`
- Salesman: `salesman@demo.test` / `password` (Bangla UI)
- Second salesman: `rafiq@demo.test` / `password`

### Every decision made on the owner's behalf
(Same table as DECISIONS.md.)

| # | Decision | Reason |
|---|----------|--------|
| 1 | Open decisions use spec defaults: online hosting, single shop with `shop_id` on core tables, 80 mm receipts. | Instructed for this run. |
| 2 | Dev and tests run on **SQLite**; migrations stay MySQL-compatible (FULLTEXT index only added when driver is mysql). | No MySQL server was reachable on the build machine. |
| 3 | Project got its own git repo (`git init` in the project folder). | The enclosing git repo was the whole home directory. |
| 4 | Roles are a `role` column (`owner`/`salesman`) + Gates, not spatie/laravel-permission. | Only two fixed roles; a column is simpler and fully testable. |
| 5 | Spreadsheets: `spatie/simple-excel` (CSV + XLSX) instead of maatwebsite/excel. | Allowed by the spec; lighter, streams large files. |
| 6 | PDF Bangla font: mPDF's bundled **FreeSerif** (covers Bengali, shipped locally inside mPDF). Web UI uses **Hind Siliguri** via `@fontsource/hind-siliguri` (bundled by Vite). | Both local, no CDN; FontSource ships only woff/woff2 which mPDF cannot read. |
| 7 | `@tanstack/react-table` pinned to v8. | v9 changed its API; v8 is what the shadcn data-table pattern targets. |
| 8 | Extra Radix primitives (`tabs`, `popover`, `switch`, `radio-group`) added. | They are the dependencies of the matching shadcn/ui components. |
| 9 | Public registration is disabled; the owner creates salesmen. | A shop system should not allow self sign-up. |
| 10 | Starter kit's Bunny-CDN font removed. | Spec: no font CDN. |
| 11 | Email verification disabled; root URL redirects to dashboard; starter-kit welcome page removed. | Users are created by the owner, there is no mail setup in a shop. |
| 12 | Shop settings screen lives at `/shop-settings` (kit already uses `/settings/*` for the personal profile). | Avoid route clash. |
| 13 | Unit model: `units_per_strip` = pieces per strip; `strips_per_box` = strips per box, or pieces per box when there is no strip level (e.g. a box of 10 vials). Both null = single unit (bottle). | Covers tablets, vials and syrups with the two spec'd columns. |
| 14 | Extra movement types `purchase_void` and `sale_void` for reversals. | Keeps reversals visible in the ledger and distinct from returns. |
| 15 | `stock_movements.balance_after` column stored per movement. | Makes movement history readable and `stock:verify` checks easy. |
| 16 | Purchase items keep a `bonus_qty` (free pieces) column. | Common BD practice ("10+1" bonus); costs spread over paid pieces only when entered. |
| 17 | Sale lines store the batches they drew from in `sale_item_batches` (with cost). | One line may split across two batches (FEFO); returns and profit need the exact batch. |
| 18 | Running numbers (INV/PUR/SR/CR/ADJ) come from a locked `number_sequences` table, reset yearly. | Gap-free, concurrency-safe numbering like `INV-2026-000001`. |
| 19 | Purchase/sale per-piece prices stored at 2 decimals as the spec says; line totals are computed from pack price × packs, so invoice totals stay exact. | Spec fixes money at decimal(12,2). |
| 20 | SQLite connection uses `transaction_mode = IMMEDIATE` (+ WAL, busy timeout). | SQLite ignores `FOR UPDATE`; IMMEDIATE takes the write lock at BEGIN so concurrent sales serialise like MySQL row locks. |
| 21 | The concurrency test forks two real PHP processes (pcntl) against a file SQLite DB; it lives in its own `tests/Concurrency` suite without RefreshDatabase. | A transaction-wrapped in-memory DB cannot show real concurrency. |
| 22 | Restocking an existing batch sets its purchase price to the weighted average of old stock and new stock; MRP takes the new value. | Keeps profit (cost by batch purchase price) correct when the same batch is bought twice at different prices. |
| 23 | Ledger itself hard-blocks `sale` movements on expired batches (in addition to FEFO). | Defence in depth for the "expired can never be sold" rule. |
| 24 | Date columns use a `DateOnly` cast (stored `Y-m-d`). | Laravel's `date` cast stores a time part, which broke batch identity lookups on SQLite. |
| 25 | Catalog import: valid rows are imported in one transaction, invalid rows are listed and skipped; any exception rolls back everything. Re-importing updates a medicine matched by barcode, else by brand + strength + form. | Matches "valid rows import, bad rows reported, nothing half-imported"; lets the owner refresh prices/racks from a new list. |
| 26 | Import accepts common short dosage forms (`tab`, `cap`, `syp`, `inj` …). | Real BD price lists use these abbreviations. |
| 27 | Manufacturers and categories share one simple "lookups" screen (`/lookups/{type}`), linked from Medicines. | They are name-only tables; avoids two identical screens. |
| 28 | Tests run with `withoutVite()`. | Page tests must not need a frontend build. |
| 29 | Purchase entry prices (purchase price and MRP) are typed **per chosen pack unit** (box/strip/piece), as printed on the invoice; the server converts to per-piece. Changing the unit rescales both prices. | Matches how depots invoice; fewer mental conversions. |
| 30 | Purchase warnings are computed on the server (`PurchaseWarnings`) and fetched live (debounced) plus shown again on the review step. | One source of truth for the rules; testable. |
| 31 | Owner "edit" of a saved purchase = void (reversing `purchase_void` movements) + new corrected purchase linked by `replaces_purchase_id`, in one transaction. A purchase whose stock was already sold cannot be voided/edited. | Spec: edits only via reversing movements, never silent overwrite. |
| 32 | Voiding a purchase keeps any payment made with it; that money then shows as supplier credit (negative due). | Money really was paid; owner settles it with the supplier. |
| 33 | Opening stock import matches medicines by barcode, else brand name (+ strength when given); ambiguous names are reported. Valid rows import in one transaction, others are reported. Expired batches are allowed (they exist on shelves) and flagged in the preview. | Practical for first-day setup. |
| 34 | Draft = one per user, autosaved every 5 s while dirty, restored on the create page, deleted when the purchase is saved. Photos are not part of the draft. | Survives reloads/power cuts as the spec asks. |
| 35 | Salesman discount cap is checked per line **and** on the whole bill (total discount ÷ MRP total ≤ max %). Owner has no cap. | Stops splitting a big discount across lines. |
| 36 | A bill discount is spread over the lines in proportion (last line takes the rounding), so each sale line stores its exact net amount. | Customer returns refund the exact paid price. |
| 37 | Payments: only cash can exceed the bill (gives change); bKash/Nagad/card/baki together may not exceed the total. Stored payment rows are net (cash minus change), so they sum to the bill total. | Correct cash-drawer and method reports. |
| 38 | A sale is voidable by the owner only while it has no returns (otherwise use a return). | Keeps return and void maths simple and auditable. |
| 39 | POS default sale unit is strip when the medicine has strips, else the smallest unit. Out-of-stock picks auto-search the generic name to offer other brands. | Most common counter sale in BD; spec's "generic shows all brands". |
| 40 | Thermal receipt is an HTML page (`/sales/{id}/receipt`) styled for 80 mm (58 mm if set) that calls `window.print()`; A5 PDF via mPDF. | Spec: browser print for thermal; PDF for A5. |
| 41 | POS uses its own full-screen layout (no sidebar) and native selects for speed/keyboard use. Shortcuts: F2 search, +/− qty, Del remove, Alt+↑/↓ select line, F4 hold, F7 reprint last, F8 new, F9 pay. | Keyboard-first at a 1366×768 counter. |
| 42 | Customer return quantities are entered in pieces; stock goes back to the batches the line was sold from (newest-expiry first). Damaged returns are recorded as `customer_return` (+) then `adjustment_damage` (−) on the same batch. | Exact "same batch" rule with a full ledger trail. |
| 43 | Refund = the line's net paid price per piece; the last return of a line refunds the exact remainder. "Adjust against baki" is only allowed up to the customer's current baki. | Refunds never exceed what was paid; no negative baki. |
| 44 | Salesmen may create/edit customers and receive baki payments; only the owner can delete a customer, and not while baki remains. | Spec gives salesmen baki collection; deletion is destructive. |
| 45 | Supplier returns are valued at the batch purchase price and reduce the supplier due by that amount. | Matches how depots credit returns. |
| 46 | Stock and expiry screens are open to salesmen (they need stock and near-expiry), but purchase price, supplier and cost valuation are stripped from their props. Adjustments, counts and the reorder list are owner-only. | Spec role split. |
| 47 | Damage/lost/write-off quantities are entered in pieces; a stock count posts `adjustment_count` movements (+ or −) only for batches whose count differs, as one ADJ document with the rack/category as scope. | Pieces are exact; one document per count is easy to audit. |
| 48 | Reorder suggested qty = (reorder level − stock) + last 30 days' net sales, at least the reorder level, rounded up to whole largest packs. | Covers a month of demand plus the safety level. |
| 49 | Profit = (sales total − customer-return refunds) − (sale cost − returned cost), where cost is the sum of each sold batch's purchase price. Voided sales are excluded. | Spec: profit by batch purchase price; returns undo both sides. |
| 50 | "Baki overdue" = customer with baki and no payment for 30 days (or, if never paid, oldest credit sale older than 30 days). | Spec does not define overdue; 30 days is the common monthly khata cycle. |
| 51 | All reports share one tabular shape (columns/rows/totals/chart) so one screen, one CSV writer and one PDF template serve all ten. Default range: last 30 days. | Less code, consistent exports. |
| 52 | Reports are owner-only as a whole; the salesman dashboard shows bill counts and alerts but no money totals, profit or supplier dues. | Spec role split. |
| 53 | `db:seed` runs the full demo (DemoSeeder) when DEMO_MODE is on or the app is local/testing; otherwise InitialSeeder creates only the shop and one owner (OWNER_EMAIL/OWNER_PASSWORD or a printed random password). | A real shop must never get fake data; development always has some. |
| 54 | Demo data is produced by the real services while the clock is moved back day by day (90 days), not by inserting rows. | The ledger, invoice numbers, profit and activity log are then exactly what the app would create; `stock:verify` passes on it. |
| 55 | Demo brand and manufacturer names are generated from syllables / Bangladeshi river names (all fictional); generic names, strengths and price ranges are realistic. | Spec: fictional brands, realistic generics. |
| 56 | Backups are database-only (`backup:run --only-db`) nightly at 02:00, kept on the local disk under `pharmacy-backups/`, downloadable by the owner from /backups; "Back up now" button too. | Code is in git; the shop's data is what needs saving. |
| 57 | `demo:reset` refuses to run unless DEMO_MODE is on (or `--force`); `DB::prohibitDestructiveCommands` is relaxed only in demo mode. | Protects a real shop's data from a mistaken reset. |
| 58 | Daily `alerts:daily` (08:00) writes the alert summary to the activity log and, only if the owner turns it on in Settings, queues baki reminders for overdue customers through the SMS service (log driver). Nightly `stock:verify` at 03:00. | Safe by default: no SMS leaves the system. |
| 59 | Baki reminder text is Bangla first with an English line after it in the same message. | Spec: "Bangla with English fallback". |
| 60 | Owner cannot demote or deactivate their own account. Deactivated users are logged out on their next request. | Avoids locking the shop out. |
| 61 | App-wide shortcuts: Alt+1…8 jump to the main screens, `/` focuses the page's search box, `?` shows a help dialog; clickable table rows are focusable and open with Enter. The POS keeps its own F-key set. | Spec: keyboard pass; Alt+digit does not clash with browser or POS keys. |
| 62 | Breadcrumb titles and report column labels go through `t()` too; `lang/bn.json` covers every UI string (≈560 keys). Medicine names stay English. | Spec: Bangla toggle; medicine names as printed on packs. |
| 63 | Charts render without animation. | Faster on low-end shop PCs and steady for screenshots. |
| 64 | A smoke test seeds the full demo and opens every screen as owner and salesman, and scans salesman responses for cost/profit fields. | Catches leaks and 500s that unit tests miss. |
| 65 | README screenshots were taken with a throwaway Playwright install outside the project (no new project dependency). | Spec asks for screenshots; no package added. |
