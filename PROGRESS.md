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
- [ ] Keyboard pass, responsive check, Bangla pass, README, final verification
- [ ] Commit "Phase 11"

## Known issues
(none yet)
