import { Head, Link, usePage } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { ExpiryBadge } from '@/components/badges';
import { DataTable } from '@/components/data-table';
import { Page, PageHeader } from '@/components/page-header';
import { applyFilters } from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { money } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { BatchStockRow } from '@/pages/stock/index';
import type { Auth } from '@/types';

type Row = BatchStockRow & { bucket: string; days: number };

type Props = {
    rows: Row[];
    thresholds: number[];
    counts: Record<string, number>;
    window: string;
};

export default function ExpiryView({ rows, thresholds, counts, window }: Props) {
    const t = useT();
    const { auth } = usePage<{ auth: Auth }>().props;

    const columns: ColumnDef<Row, unknown>[] = [
        { header: t('Medicine'), accessorKey: 'medicine' },
        { header: t('Batch'), accessorKey: 'batch_no' },
        { header: t('Expiry'), cell: ({ row }) => <ExpiryBadge date={row.original.expiry_date} /> },
        {
            header: t('Days left'),
            cell: ({ row }) => (row.original.days < 0 ? <span className="text-destructive">{t('Expired')}</span> : row.original.days),
        },
        { header: t('Rack'), accessorKey: 'rack_location' },
        { header: t('In stock'), accessorKey: 'stock_text' },
        { header: t('MRP'), cell: ({ row }) => money(row.original.mrp) },
        ...(auth.isOwner
            ? ([
                  { header: t('Supplier'), accessorKey: 'supplier' },
                  {
                      id: 'actions',
                      header: '',
                      cell: ({ row }) => (
                          <div className="flex gap-1" onClick={(e) => e.stopPropagation()}>
                              <Button size="sm" variant="outline" asChild>
                                  <Link href={`/supplier-returns/create?batch_id=${row.original.id}${row.original.is_expired ? '&expired=1' : ''}`}>{t('Return')}</Link>
                              </Button>
                              {row.original.is_expired && (
                                  <Button size="sm" variant="destructive" asChild>
                                      <Link href={`/adjustments/create?type=expired_writeoff&batch_id=${row.original.id}`}>{t('Write off')}</Link>
                                  </Button>
                              )}
                          </div>
                      ),
                  },
              ] as ColumnDef<Row, unknown>[])
            : []),
    ];

    const tabs = ['all', 'expired', ...thresholds.map(String)];

    return (
        <Page>
            <Head title={t('Expiry')} />
            <PageHeader title={t('Expiry')} description={t('Batches in stock that are expired or expire soon.')} />
            <div className="flex flex-wrap gap-2">
                {tabs.map((w) => (
                    <Button key={w} size="sm" variant={window === w ? 'default' : 'outline'} onClick={() => applyFilters({ window: w === 'all' ? '' : w })}>
                        {w === 'all' ? t('All') : w === 'expired' ? t('Expired') : t('≤ :d days', { d: w })}
                        {w !== 'all' && <span className="ml-1 rounded bg-muted px-1.5 text-xs text-foreground">{counts[w] ?? 0}</span>}
                    </Button>
                ))}
            </div>
            <DataTable
                columns={columns}
                data={rows}
                rowClassName={(r) => (r.is_expired ? 'bg-destructive/5' : undefined)}
                emptyText={t('No batches in this window.')}
            />
        </Page>
    );
}

ExpiryView.layout = { breadcrumbs: [{ title: 'Expiry', href: '/expiry' }] };
