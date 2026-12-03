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
