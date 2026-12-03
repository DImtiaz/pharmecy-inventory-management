import { Head, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { DataTable } from '@/components/data-table';
import { Page, PageHeader } from '@/components/page-header';
import { SearchInput } from '@/components/search-input';
import { formatDate, money } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types/models';

type Row = {
    id: number;
    return_no: string;
    date: string;
    invoice_no: string | null;
    sale_id: number;
    customer: string | null;
    refund_method: string;
    total: string;
    user: string | null;
};

export default function CustomerReturnsIndex({ returns, filters }: { returns: Paginated<Row>; filters: { q: string } }) {
    const t = useT();
    const columns: ColumnDef<Row, unknown>[] = [
        { header: t('Return'), accessorKey: 'return_no' },
        { header: t('Date'), cell: ({ row }) => formatDate(row.original.date) },
        { header: t('Invoice no'), accessorKey: 'invoice_no' },
        { header: t('Customer'), cell: ({ row }) => row.original.customer ?? '—' },
        { header: t('Refund'), cell: ({ row }) => t(row.original.refund_method === 'cash' ? 'Cash refund' : 'Adjusted against baki') },
        { header: t('User'), accessorKey: 'user' },
        { header: t('Total'), cell: ({ row }) => money(row.original.total) },
    ];

    return (
        <Page>
            <Head title={t('Customer returns')} />
            <PageHeader title={t('Customer returns')} description={t('To make a return, open the sale and press Return.')} />
            <SearchInput value={filters.q} placeholder={t('Return or invoice no')} />
            <DataTable columns={columns} data={returns.data} page={returns} onRowClick={(r) => router.visit(`/customer-returns/${r.id}`)} />
        </Page>
    );
}

CustomerReturnsIndex.layout = {
    breadcrumbs: [{ title: 'Customer returns', href: '/customer-returns' }],
};
