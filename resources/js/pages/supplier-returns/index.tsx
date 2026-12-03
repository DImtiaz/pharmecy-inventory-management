import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus } from 'lucide-react';
import { DataTable } from '@/components/data-table';
import { Page, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { formatDate, money } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types/models';

type Row = { id: number; return_no: string; date: string; supplier: string | null; items_count: number; total: string; user: string | null };

export default function SupplierReturnsIndex({ returns }: { returns: Paginated<Row> }) {
    const t = useT();
    const columns: ColumnDef<Row, unknown>[] = [
        { header: t('Return'), accessorKey: 'return_no' },
        { header: t('Date'), cell: ({ row }) => formatDate(row.original.date) },
        { header: t('Supplier'), accessorKey: 'supplier' },
        { header: t('Items'), accessorKey: 'items_count' },
        { header: t('User'), accessorKey: 'user' },
        { header: t('Total'), cell: ({ row }) => money(row.original.total) },
    ];

    return (
        <Page>
            <Head title={t('Supplier returns')} />
            <PageHeader
                title={t('Supplier returns')}
                actions={
                    <Button asChild>
                        <Link href="/supplier-returns/create"><Plus /> {t('New return')}</Link>
                    </Button>
                }
            />
            <DataTable columns={columns} data={returns.data} page={returns} onRowClick={(r) => router.visit(`/supplier-returns/${r.id}`)} />
        </Page>
    );
}

SupplierReturnsIndex.layout = {
    breadcrumbs: [{ title: 'Supplier returns', href: '/supplier-returns' }],
};
