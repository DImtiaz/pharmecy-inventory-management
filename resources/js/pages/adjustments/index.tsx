import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { ClipboardList, Plus } from 'lucide-react';
import { DataTable } from '@/components/data-table';
import { NativeSelect } from '@/components/field';
import { Page, PageHeader } from '@/components/page-header';
import { applyFilters } from '@/components/search-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types/models';

type Row = { id: number; adjustment_no: string; date: string; type: string; reason: string; scope: string | null; items_count: number; user: string | null };

export const adjustmentTypeLabel: Record<string, string> = {
    damage: 'Damaged',
    lost: 'Lost',
    count: 'Count correction',
    expired_writeoff: 'Expired write-off',
};

export default function AdjustmentsIndex({ adjustments, filters, types }: { adjustments: Paginated<Row>; filters: { type?: string }; types: string[] }) {
    const t = useT();
    const columns: ColumnDef<Row, unknown>[] = [
        { header: t('No.'), accessorKey: 'adjustment_no' },
        { header: t('Date'), cell: ({ row }) => formatDateTime(row.original.date) },
        { header: t('Type'), cell: ({ row }) => <Badge variant="outline">{t(adjustmentTypeLabel[row.original.type] ?? row.original.type)}</Badge> },
        { header: t('Reason'), cell: ({ row }) => row.original.reason + (row.original.scope ? ` — ${row.original.scope}` : '') },
        { header: t('Items'), accessorKey: 'items_count' },
        { header: t('User'), accessorKey: 'user' },
    ];

    return (
        <Page>
            <Head title={t('Stock adjustments')} />
            <PageHeader
                title={t('Stock adjustments')}
                actions={
                    <>
                        <Button variant="outline" asChild>
                            <Link href="/stock-counts"><ClipboardList /> {t('Stock count')}</Link>
                        </Button>
                        <Button asChild>
                            <Link href="/adjustments/create"><Plus /> {t('New adjustment')}</Link>
                        </Button>
                    </>
                }
            />
            <NativeSelect className="w-52" value={filters.type ?? ''} onChange={(e) => applyFilters({ type: e.target.value })}>
                <option value="">{t('All types')}</option>
                {types.map((ty) => (
                    <option key={ty} value={ty}>{t(adjustmentTypeLabel[ty] ?? ty)}</option>
                ))}
            </NativeSelect>
            <DataTable columns={columns} data={adjustments.data} page={adjustments} onRowClick={(r) => router.visit(`/adjustments/${r.id}`)} />
        </Page>
    );
}

AdjustmentsIndex.layout = { breadcrumbs: [{ title: 'Stock adjustments', href: '/adjustments' }] };
