import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { ClipboardList, Upload } from 'lucide-react';
import { ExpiryBadge } from '@/components/badges';
import { DataTable } from '@/components/data-table';
import { NativeSelect } from '@/components/field';
import { Page, PageHeader } from '@/components/page-header';
import { applyFilters, SearchInput } from '@/components/search-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { money } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Auth } from '@/types';
import type { IdName, Paginated } from '@/types/models';

type MedicineStockRow = {
    id: number;
    medicine: string;
    generic_name: string;
    category: string | null;
    rack_location: string | null;
    stock_qty: number;
    stock_text: string;
    reorder_level: number;
    is_low: boolean;
    mrp_value: string;
    cost_value: string | null;
};

export type BatchStockRow = {
    id: number;
    medicine_id: number;
    medicine: string;
    rack_location: string | null;
    batch_no: string;
    expiry_date: string;
    is_expired: boolean;
    qty_on_hand: number;
    stock_text: string;
    mrp: string;
    supplier: string | null;
    purchase_price: string | null;
};

type Filters = { q?: string; form?: string; category_id?: string; rack?: string; status?: string };

type Props = {
    view: 'medicine' | 'batch';
    rows: Paginated<MedicineStockRow> | Paginated<BatchStockRow>;
    filters: Filters;
    forms: string[];
    categories: IdName[];
    racks: string[];
    totals: { mrp_value: string; cost_value: string | null };
};

export default function StockIndex({ view, rows, filters, forms, categories, racks, totals }: Props) {
    const t = useT();
    const { auth } = usePage<{ auth: Auth }>().props;
    const set = (patch: Partial<Filters & { view: string }>) => applyFilters({ ...filters, view, ...patch });

    const medicineColumns: ColumnDef<MedicineStockRow, unknown>[] = [
        {
            header: t('Medicine'),
            cell: ({ row }) => (
                <div>
                    <div className="font-medium">{row.original.medicine}</div>
                    <div className="text-xs text-muted-foreground">{row.original.generic_name}</div>
                </div>
            ),
        },
        { header: t('Category'), accessorKey: 'category' },
        { header: t('Rack'), accessorKey: 'rack_location' },
        {
            header: t('In stock'),
            cell: ({ row }) => (
                <div className="flex items-center gap-2">
                    <span>{row.original.stock_text}</span>
                    {row.original.stock_qty === 0 ? (
                        <Badge variant="destructive">{t('Out')}</Badge>
                    ) : row.original.is_low ? (
                        <Badge variant="secondary">{t('Low')}</Badge>
                    ) : null}
                </div>
            ),
        },
        { header: t('Value (MRP)'), cell: ({ row }) => money(row.original.mrp_value) },
        ...(auth.isOwner ? [{ header: t('Value (cost)'), cell: ({ row }) => money(row.original.cost_value ?? '0') } as ColumnDef<MedicineStockRow, unknown>] : []),
    ];

    const batchColumns: ColumnDef<BatchStockRow, unknown>[] = [
        { header: t('Medicine'), accessorKey: 'medicine' },
        { header: t('Batch'), accessorKey: 'batch_no' },
        { header: t('Expiry'), cell: ({ row }) => <ExpiryBadge date={row.original.expiry_date} /> },
        { header: t('Rack'), accessorKey: 'rack_location' },
        { header: t('In stock'), accessorKey: 'stock_text' },
        { header: t('MRP'), cell: ({ row }) => money(row.original.mrp) },
        ...(auth.isOwner
            ? ([
                  { header: t('Purchase price'), cell: ({ row }) => money(row.original.purchase_price ?? '0') },
                  { header: t('Supplier'), accessorKey: 'supplier' },
              ] as ColumnDef<BatchStockRow, unknown>[])
            : []),
    ];

    return (
        <Page>
            <Head title={t('Stock')} />
            <PageHeader
                title={t('Stock')}
                actions={
                    auth.isOwner && (
                        <>
                            <Button variant="outline" asChild>
                                <Link href="/stock-counts"><ClipboardList /> {t('Stock count')}</Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href="/stock/opening"><Upload /> {t('Opening stock')}</Link>
                            </Button>
                        </>
                    )
                }
            />

            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Card className="py-3">
                    <CardContent className="px-4">
                        <div className="text-xs text-muted-foreground">{t('Stock value at MRP')}</div>
                        <div className="text-lg font-semibold">{money(totals.mrp_value)}</div>
                    </CardContent>
                </Card>
                {totals.cost_value !== null && (
                    <Card className="py-3">
                        <CardContent className="px-4">
                            <div className="text-xs text-muted-foreground">{t('Stock value at cost')}</div>
                            <div className="text-lg font-semibold">{money(totals.cost_value)}</div>
                        </CardContent>
                    </Card>
                )}
            </div>

            <div className="flex flex-wrap items-center gap-2">
                <div className="inline-flex rounded-md border p-0.5">
                    {(['medicine', 'batch'] as const).map((v) => (
                        <Button key={v} size="sm" variant={view === v ? 'default' : 'ghost'} onClick={() => applyFilters({ ...filters, view: v })}>
                            {v === 'medicine' ? t('By medicine') : t('By batch')}
                        </Button>
                    ))}
                </div>
                <SearchInput value={filters.q ?? ''} placeholder={t('Search brand, generic or batch')} extra={{ ...filters, view }} />
                <NativeSelect className="w-36" value={filters.form ?? ''} onChange={(e) => set({ form: e.target.value })}>
                    <option value="">{t('All forms')}</option>
                    {forms.map((f) => (
                        <option key={f} value={f}>{t(f)}</option>
                    ))}
                </NativeSelect>
                <NativeSelect className="w-40" value={filters.category_id ?? ''} onChange={(e) => set({ category_id: e.target.value })}>
                    <option value="">{t('All categories')}</option>
                    {categories.map((c) => (
                        <option key={c.id} value={c.id}>{c.name}</option>
                    ))}
                </NativeSelect>
                <NativeSelect className="w-32" value={filters.rack ?? ''} onChange={(e) => set({ rack: e.target.value })}>
                    <option value="">{t('All racks')}</option>
                    {racks.map((r) => (
                        <option key={r} value={r}>{r}</option>
                    ))}
                </NativeSelect>
                <NativeSelect className="w-36" value={filters.status ?? ''} onChange={(e) => set({ status: e.target.value })}>
                    <option value="">{t('Any status')}</option>
                    {view === 'medicine' ? (
                        <>
                            <option value="low">{t('Low stock')}</option>
                            <option value="out">{t('Out of stock')}</option>
                        </>
                    ) : (
                        <option value="expired">{t('Expired')}</option>
                    )}
                </NativeSelect>
            </div>

            {view === 'medicine' ? (
                <DataTable
                    columns={medicineColumns}
                    data={(rows as Paginated<MedicineStockRow>).data}
                    page={rows as Paginated<MedicineStockRow>}
                    onRowClick={(r) => router.visit(`/medicines/${r.id}`)}
                />
            ) : (
                <DataTable
                    columns={batchColumns}
                    data={(rows as Paginated<BatchStockRow>).data}
                    page={rows as Paginated<BatchStockRow>}
                    rowClassName={(r) => (r.is_expired ? 'bg-destructive/5' : undefined)}
                    onRowClick={(r) => router.visit(`/medicines/${r.medicine_id}`)}
                />
            )}
        </Page>
    );
}

StockIndex.layout = { breadcrumbs: [{ title: 'Stock', href: '/stock' }] };
