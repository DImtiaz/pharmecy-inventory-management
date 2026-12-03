import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus, Upload } from 'lucide-react';
import { StatusBadge } from '@/components/badges';
import { DataTable } from '@/components/data-table';
import { NativeSelect } from '@/components/field';
import { Page, PageHeader } from '@/components/page-header';
import { applyFilters, SearchInput } from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, money } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { IdName, Paginated } from '@/types/models';

type Row = {
    id: number;
    purchase_no: string;
    supplier_invoice_no: string | null;
    supplier: string | null;
    date: string;
    items_count: number;
    total: string;
    paid_amount: string;
    status: string;
    user: string | null;
};

type Filters = { q?: string; supplier_id?: string; from?: string; to?: string; status?: string };

export default function PurchasesIndex({
    purchases,
    filters,
    suppliers,
}: {
    purchases: Paginated<Row>;
    filters: Filters;
    suppliers: IdName[];
}) {
    const t = useT();
    const set = (patch: Filters) => applyFilters({ ...filters, ...patch });
    const columns: ColumnDef<Row, unknown>[] = [
        { header: t('Purchase'), accessorKey: 'purchase_no' },
        { header: t('Date'), cell: ({ row }) => formatDate(row.original.date) },
        { header: t('Supplier'), accessorKey: 'supplier' },
        { header: t('Supplier invoice'), accessorKey: 'supplier_invoice_no' },
        { header: t('Items'), accessorKey: 'items_count' },
        { header: t('Total'), cell: ({ row }) => money(row.original.total) },
        { header: t('Paid'), cell: ({ row }) => money(row.original.paid_amount) },
        { header: t('Status'), cell: ({ row }) => <StatusBadge status={row.original.status} /> },
    ];

    return (
        <Page>
            <Head title={t('Purchases')} />
            <PageHeader
                title={t('Purchases')}
                actions={
                    <>
                        <Button variant="outline" asChild>
                            <Link href="/stock/opening"><Upload /> {t('Opening stock')}</Link>
                        </Button>
                        <Button asChild>
                            <Link href="/purchases/create"><Plus /> {t('New purchase')}</Link>
                        </Button>
                    </>
                }
            />
            <div className="flex flex-wrap items-center gap-3">
                <SearchInput value={filters.q ?? ''} placeholder={t('Purchase or invoice no')} extra={{ ...filters, q: undefined }} />
                <NativeSelect className="w-48" value={filters.supplier_id ?? ''} onChange={(e) => set({ supplier_id: e.target.value })}>
                    <option value="">{t('All suppliers')}</option>
                    {suppliers.map((s) => (
                        <option key={s.id} value={s.id}>{s.name}</option>
                    ))}
                </NativeSelect>
                <Input type="date" className="w-40" value={filters.from ?? ''} onChange={(e) => set({ from: e.target.value })} aria-label={t('From')} />
                <Input type="date" className="w-40" value={filters.to ?? ''} onChange={(e) => set({ to: e.target.value })} aria-label={t('To')} />
                <NativeSelect className="w-36" value={filters.status ?? ''} onChange={(e) => set({ status: e.target.value })}>
                    <option value="">{t('All')}</option>
                    <option value="completed">{t('completed')}</option>
                    <option value="voided">{t('Voided')}</option>
                </NativeSelect>
            </div>
            <DataTable columns={columns} data={purchases.data} page={purchases} onRowClick={(p) => router.visit(`/purchases/${p.id}`)} />
        </Page>
    );
}

PurchasesIndex.layout = {
    breadcrumbs: [{ title: 'Purchases', href: '/purchases' }],
};
