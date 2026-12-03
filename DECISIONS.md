# Decisions made on the owner's behalf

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
| 66 | MedEx catalog import is a separate artisan command (`catalog:import`) and service (`MedexCatalogImporter`), not the owner's CSV import screen. | 21k rows of a fixed third-party format; needs chunked inserts and its own upsert/protection rules. |
| 67 | Prices in the dataset are never read into the database; the package text is used only to extract the pack count. Imported medicines keep `latest_mrp = 0` until their first purchase. | Instructed; 2022 prices are stale. |
| 68 | `pieces_per_pack` = N from the first "N's pack" in the package text; 1 for single containers (bottle, drop, tube, vial, ampoule, syringe, bag, sachet, cartridge, container, jar, pen, spray, doses, can …); otherwise null. It is stored separately and does not set `units_per_strip`/`strips_per_box`. | The dataset gives a pack count but not the strip structure; guessing strips would make the POS units wrong. |
| 69 | Dosage forms go into a `dosage_forms` table (original name + mapped enum). Mapping is by keyword in priority order: inhal/nebuli/respirator → inhaler; inject/infusion → injection; suppository/pessary → suppository; capsule; tablet; syrup; suspension/emulsion; ointment; cream; drop/ophthalmic → drops; everything else → other. Medicines store the original name in `dosage_form_name`. | Keeps the app's 11 forms while losing no detail ("Tablet (Extended Release)"). |
| 70 | Upsert key = brand + strength + dosage form name + manufacturer, compared case-insensitively. In-file duplicates keep the first row and are reported (65 in the 2022 file). | Instructed; the original form name tells e.g. a tablet and an ER tablet apart. |
| 71 | `edited_by_user` is set when the owner saves a change to an existing medicine (form or owner CSV import). The MedEx import only updates rows with `source = medex_2022` and `edited_by_user = false`; hand-added medicines with the same key are left alone and counted as "kept". | Re-runs must never overwrite the owner's corrections. |
| 72 | Manufacturers come from manufacturer.csv plus any extra names used by imported medicine rows; makers used only by skipped herbal rows are not created unless `--include-herbal`. | Avoids empty manufacturer entries. |
| 73 | The whole import runs in one outer transaction with 500-row chunked inserts; `--dry-run` rolls it back but still writes the skipped-rows report. | Nothing half-imported; the full file imports in about 1 s on SQLite. |
| 74 | The dataset CSVs are committed in `database/data/medex/` (the importer's default `--path`); only `import-report.csv` is git-ignored. | Owner's choice (2026-12-04) so the catalog survives with the repo, made knowing the repo is public and the data is scraped from MedEx. |
