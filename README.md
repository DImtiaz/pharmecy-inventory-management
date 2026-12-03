# Pharmacy Inventory Management System

![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)
![React 19](https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=black)
![TypeScript](https://img.shields.io/badge/TypeScript-5-3178C6?logo=typescript&logoColor=white)
![Inertia.js](https://img.shields.io/badge/Inertia.js-3-9553E9)
![Tailwind CSS 4](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![MySQL 8](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)
![Tests: Pest](https://img.shields.io/badge/tests-Pest-F28D1A)

Stock, purchase and sales software for small retail medicine shops in Bangladesh.

**Live demo:** _add the URL here once it is deployed_ · **Demo logins:** `owner@demo.test` / `password` and `salesman@demo.test` / `password`

![Dashboard](docs/screenshots/dashboard.png)

## The problem

Most neighbourhood pharmacies in Bangladesh run on a paper *khata*, the owner's memory and, at best, an Excel sheet. That leads to the same problems in every shop:

- **Nobody knows what is in stock**, what is about to expire, or what to reorder before the MR visits.
- **Expired medicine gets sold**, or quietly thrown away and never counted as a loss.
- **Stock entry is slow and full of mistakes**: typos in names, wrong batch numbers, wrong expiry dates, a box price typed as a strip price.
- **Money owed is on paper**: supplier dues and customer *baki* (credit) are scattered across notebooks.

This system fixes those four problems first. It is built for a single shop with a counter PC, a cheap USB barcode scanner and an 80 mm thermal printer.

## Features

**Selling (POS)**
- Keyboard-first counter screen that works on a 1366×768 laptop: search or scan, Enter adds, `+`/`−` change quantity, F4 holds the bill, F8 starts a new one, F9 pays.
- Sell by box, strip or loose piece; the price comes from the batch MRP.
- **FEFO**: the batch that expires first is picked automatically, and one line can draw from two batches. Expired batches can never be sold.
- Rx badge on prescription items, and a confirmation for controlled (narcotic/psychotropic) items.
- Discounts per line or per bill, in percent or taka, with a maximum % for salesmen.
- Split payments across cash (with change), bKash, Nagad, card and baki. Bills can be held and resumed.
- 80 mm (or 58 mm) thermal receipt from the browser, or an A5 PDF. Invoice numbers look like `INV-2026-000001`.

**Stock entry that is hard to get wrong**
- Load the medicine catalog once from CSV/Excel, then *pick* medicines instead of typing them.
- Picking a medicine pre-fills its last purchase price, MRP, pack size and supplier.
- Enter "3 boxes" or "5 strips"; the system converts to pieces and shows the result.
- MM/YY expiry with a mask. Past dates are rejected, and short expiry gets a warning.
- Yellow warnings (they don't block saving): price higher than MRP, more than a 15% price change since last time, the same batch with a different expiry, a duplicate row.
- A review step before saving, automatic draft saving (survives a power cut), and an optional photo of the paper invoice.
- Corrections only through reversing entries, never by silently overwriting.

**Stock control**
- Stock by medicine and by batch, an expiry view (expired / ≤30 / ≤60 / ≤90 days), adjustments with a required reason, and a stock-count mode that posts all differences at once.
- Opening stock import with a preview and error report.
- A reorder list grouped by supplier, with a suggested quantity from the last 30 days' sales (print, CSV, PDF).

**Money**
- Supplier dues (purchases − payments − returns) and customer baki, with partial payments and printable receipts.
- Customer returns (back to the same batch, refunded in cash or against baki) and returns to suppliers.

**Owner tools**
- Role-aware dashboard with alerts for low stock, near expiry, expired stock, supplier dues and overdue baki.
- Ten reports with CSV and PDF export: sales by day/month, profit (by each batch's purchase price), stock valuation, expiry, top sellers, slow movers, purchases by supplier, supplier dues, customer dues, and sales per salesman.
- User management, shop settings, an activity log of who did what, nightly database backups the owner can download, and an SMS log (reminders are only logged until a real SMS gateway is added).

**Bangla and English**: each user picks their language, and the Bangla font is bundled locally, so no internet font CDN is needed.

| | |
|---|---|
| ![POS](docs/screenshots/pos.png) | ![Purchase entry](docs/screenshots/purchase-entry.png) |
| ![Expiry](docs/screenshots/expiry.png) | ![Profit report](docs/screenshots/profit-report.png) |
| ![Salesman view in Bangla](docs/screenshots/salesman-bangla.png) | ![Reorder list](docs/screenshots/reorder.png) |

## Architecture notes

### The stock ledger

Every change to stock is a row in `stock_movements`: opening, purchase, sale, customer return, supplier return, damage, lost, count correction, expired write-off and the two void types. Each row records the batch, a signed quantity in pieces, a polymorphic reference to the purchase/sale/adjustment, the user and the balance after the move.

`batches.qty_on_hand` is only a cache of the sum of those rows. One class, `App\Services\Stock\StockLedger`, is allowed to change it. It does so in the same database transaction as the movement, after locking the batch row (`SELECT … FOR UPDATE`). The cached column is guarded on the model, so nothing else can write it by accident. `php artisan stock:verify` recomputes every batch from the ledger and reports any mismatch; it also runs every night.

A concurrency test forks two real PHP processes that try to sell the last strip at the same moment, and exactly one of them succeeds.

### FEFO

`FefoAllocator` takes a medicine and a number of pieces and returns the batches to draw from: non-expired batches ordered by expiry, earliest first (or a batch chosen by hand first). When one batch runs short, the line splits across two batches. The ledger also refuses any `sale` movement on an expired batch, so the "never sell expired stock" rule is enforced twice.

### Unit conversion

Quantities are stored as integers in the **smallest unit** (tablet, capsule, vial, bottle). Each medicine has `units_per_strip` and `strips_per_box`, both nullable:

| Medicine | `units_per_strip` | `strips_per_box` | 1 box = |
|---|---|---|---|
| Tablet, 10 × 10 | 10 | 10 | 100 tablets |
| Injection, box of 10 vials | – | 10 | 10 vials |
| Syrup | – | – | sold by the bottle |

`UnitConverter` converts box/strip/piece quantities both ways and prints stock as "2 box, 3 strip, 4 tablet".

### How purchase entry prevents mistakes

There is no free typing of medicine names: everything comes from the catalog through an autocomplete or a scanned barcode. Prices are entered per pack as printed on the depot invoice and converted to per-piece on the server. `PurchaseWarnings` runs the sanity checks on the server, both live while typing and again on the review step, so the rules are in one place and covered by tests.

### Role enforcement

There are two roles, owner and salesman. Owner-only routes sit behind a `can:owner` gate. Purchase prices, cost and profit are **left out of the Inertia props** for salesmen, so they never reach the browser, rather than being hidden with CSS. Tests check the actual props, and a smoke test goes through every screen with the full demo data and asserts that no cost or profit field appears in a salesman's responses.

### Code layout

Business logic lives in service classes under `app/Services` (Stock, Purchasing, Sales, Returns, Accounts, Reports, Sms, Import). Controllers only validate input and shape props. Every Inertia page has TypeScript types for its props, and the UI uses shadcn/ui only. Decisions made while building are recorded in [DECISIONS.md](DECISIONS.md).

## Local setup

Requirements: PHP 8.3+ (with `pdo_sqlite` or `pdo_mysql`), Composer, Node 20+.

```bash
git clone <this repo> pharmacy && cd pharmacy
composer install
npm install
cp .env.example .env
php artisan key:generate
```

**Database.** For a quick demo, SQLite works out of the box (`touch database/database.sqlite`). For a real shop, use MySQL 8:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pharmacy
DB_USERNAME=pharmacy
DB_PASSWORD=secret
```

**Demo data or a real shop.**

```bash
# Demo: set DEMO_MODE=true in .env, then
php artisan migrate --seed          # GreenLife Pharmacy: ~300 medicines, 3 months of sales, takes ~15 s

# Real shop: keep DEMO_MODE=false, set OWNER_EMAIL / OWNER_PASSWORD, then
php artisan migrate --seed          # creates only the shop and the owner account
```

Run it:

```bash
composer run dev                    # Laravel server, queue and Vite together
# or: npm run build && php artisan serve
```

Open http://localhost:8000 and log in.

**Scheduled jobs.** Add the usual cron entry (`* * * * * php /path/artisan schedule:run`). It runs:
- `alerts:daily` at 08:00
- the database backup at 02:00
- `stock:verify` at 03:00
- `demo:reset` at 04:00, only when `DEMO_MODE=true`

**Installing on the shop's own PC (offline).** The same steps work on a Windows or Linux PC with [Laragon](https://laragon.org/) or XAMPP. Use MySQL, run `npm run build` once, and open the site from the counter's browser. Fonts and all assets are bundled, so no internet connection is needed. Copy a backup from the Backups screen to a pen drive regularly.

## Medicine catalog

The app does not ship with Bangladesh's medicine list. You can load about 21,000 registered brands from a public dataset scraped from MedEx in 2022.

1. Download the **"Assorted Medicine Dataset of Bangladesh"** from Kaggle (search for that name). Check the dataset's licence and MedEx's terms before using it commercially.
2. Put these three files in `storage/app/catalog/`: `medicine.csv`, `manufacturer.csv` and `dosage form.csv`. They are git-ignored and never committed.
3. Run:

```bash
php artisan catalog:import --dry-run        # check first: prints the summary, saves nothing
php artisan catalog:import                  # allopathic medicines only (~21,300 rows, about a second)
php artisan catalog:import --include-herbal # also the ~350 herbal products
php artisan catalog:import --path=/other/folder
```

What it imports:
- brand name, generic name, strength, dosage form and manufacturer, plus allopathic/herbal type
- the pack size (for example "10's pack" becomes 10; a bottle, tube or vial becomes 1)
- the original dosage form name, mapped to the app's own forms (tablet, capsule, syrup and so on)

What it does **not** import is any price. MRP and purchase price come only from purchase entries in the app, because 2022 prices are out of date.

Each imported medicine is marked with source `medex_2022`, so it can be told apart from medicines added by hand. Rows without a strength are still imported.

Re-running the import is safe:
- Rows are matched on brand + strength + dosage form + manufacturer, so no duplicates are created.
- Unedited medicines are updated if the file changed.
- A medicine the owner has edited in the app, or added by hand, is never overwritten.

Duplicates within the file (the first row is kept), herbal rows and incomplete rows are listed with their line number and reason in `storage/app/catalog/import-report.csv`.

## Catalog CSV format

Download the template from **Medicines → Import** (or see `resources/samples/catalog-template.csv`). CSV and XLSX are both accepted.

| Column | Required | Notes |
|---|---|---|
| `brand_name` | yes | As printed on the pack |
| `generic_name` | yes | |
| `strength` | – | e.g. `500 mg`, `120 mg/5 ml` |
| `dosage_form` | yes | tablet, capsule, syrup, suspension, injection, cream, ointment, drops, inhaler, suppository, other (`tab`, `cap`, `syp`, `inj` also work) |
| `manufacturer`, `category` | – | Created automatically if new |
| `barcode` | – | Several barcodes separated by `;` (or a vertical bar) |
| `units_per_strip`, `strips_per_box` | – | See *Unit conversion* above |
| `mrp` | – | Per piece, in taka |
| `reorder_level` | – | In pieces |
| `rack_location` | – | e.g. `A1` |
| `prescription_required`, `controlled` | – | `yes`/`no` |

Valid rows are imported and invalid rows are listed with the reason. A file is never half-imported. Re-importing a file updates existing medicines, matched by barcode, or else by brand + strength + form.

Opening stock uses `medicine, strength, batch_no, expiry (MM/YY), quantity (pieces), purchase_price (per piece), mrp (per piece)`. See `resources/samples/opening-stock-template.csv`.

## Tests

```bash
php artisan test          # Pest: ledger, units, FEFO, concurrency, purchases, POS, returns, permissions, imports, reports, smoke test
./vendor/bin/pint --test  # code style
npm run types:check       # TypeScript
```

GitHub Actions runs Pint, the frontend build and the Pest suite on every push.

## Privacy and scope

This is an inventory and sales system, not a medical record system. It stores no prescriptions, diagnoses or patient health information. For customers it keeps only name, phone, address and baki. "Prescription required" and "controlled" are warnings only: the system does not decide whether a sale is legal.

All demo brand names, manufacturers, people and phone numbers are fictional. Generic names and strengths are real so the demo looks realistic.
