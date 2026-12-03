import { Head, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { StatusBadge } from '@/components/badges';
import { DataTable } from '@/components/data-table';
import { NativeSelect } from '@/components/field';
import { Page, PageHeader } from '@/components/page-header';
import { applyFilters, SearchInput } from '@/components/search-input';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { formatDateTime, money, num } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { IdName, Paginated } from '@/types/models';

type Row = {
    id: number;
    invoice_no: string;
    sold_at: string;
    customer: string | null;
    user: string | null;
    total: string;
    due_amount: string;
    methods: string[];
    status: string;
};

type Filters = { q?: string; from?: string; to?: string; method?: string; user_id?: string; status?: string };

export default function SalesIndex({
    sales,
    filters,
    users,
    summary,
}: {
    sales: Paginated<Row>;
    filters: Filters;
    users: IdName[];
    summary: { count: number; total: string };
}) {
    const t = useT();
    const set = (patch: Filters) => applyFilters({ ...filters, ...patch });
    const columns: ColumnDef<Row, unknown>[] = [
        { header: t('Invoice no'), accessorKey: 'invoice_no' },
        { header: t('Date'), cell: ({ row }) => formatDateTime(row.original.sold_at) },
        { header: t('Customer'), cell: ({ row }) => row.original.customer ?? '—' },
        { header: t('Salesman'), accessorKey: 'user' },
        {
            header: t('Payment'),
            cell: ({ row }) => (
                <div className="flex gap-1">
                    {row.original.methods.map((m) => (
                        <Badge key={m} variant={m === 'baki' ? 'destructive' : 'secondary'}>{t(m)}</Badge>
                    ))}
                </div>
            ),
        },
        { header: t('Total'), cell: ({ row }) => money(row.original.total) },
        {
            header: t('Due'),
            cell: ({ row }) => (num(row.original.due_amount) > 0 ? <span className="text-red-600">{money(row.original.due_amount)}</span> : '—'),
        },
        { header: t('Status'), cell: ({ row }) => <StatusBadge status={row.original.status} /> },
    ];

    return (
        <Page>
            <Head title={t('Sales')} />
            <PageHeader title={t('Sales')} description={`${summary.count} ${t('sales')} · ${money(summary.total)}`} />
            <div className="flex flex-wrap items-center gap-3">
                <SearchInput value={filters.q ?? ''} placeholder={t('Invoice no or phone')} extra={{ ...filters, q: undefined }} autoFocus />
                <Input type="date" className="w-40" value={filters.from ?? ''} onChange={(e) => set({ from: e.target.value })} aria-label={t('From')} />
                <Input type="date" className="w-40" value={filters.to ?? ''} onChange={(e) => set({ to: e.target.value })} aria-label={t('To')} />
                <NativeSelect className="w-36" value={filters.method ?? ''} onChange={(e) => set({ method: e.target.value })}>
                    <option value="">{t('All payments')}</option>
                    {['cash', 'bkash', 'nagad', 'card', 'baki'].map((m) => (
                        <option key={m} value={m}>{t(m)}</option>
                    ))}
                </NativeSelect>
                <NativeSelect className="w-40" value={filters.user_id ?? ''} onChange={(e) => set({ user_id: e.target.value })}>
                    <option value="">{t('All users')}</option>
                    {users.map((u) => (
                        <option key={u.id} value={u.id}>{u.name}</option>
                    ))}
                </NativeSelect>
                <NativeSelect className="w-36" value={filters.status ?? ''} onChange={(e) => set({ status: e.target.value })}>
                    <option value="">{t('All')}</option>
                    <option value="completed">{t('completed')}</option>
                    <option value="voided">{t('Voided')}</option>
                </NativeSelect>
            </div>
            <DataTable columns={columns} data={sales.data} page={sales} onRowClick={(s) => router.visit(`/sales/${s.id}`)} />
        </Page>
    );
}

SalesIndex.layout = {
    breadcrumbs: [{ title: 'Sales', href: '/sales' }],
};
