import { Head, Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { DataTable } from '@/components/data-table';
import { NativeSelect } from '@/components/field';
import { Page, PageHeader } from '@/components/page-header';
import { applyFilters } from '@/components/search-input';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { IdName, Paginated } from '@/types/models';

type Row = {
    id: number;
    date: string | null;
    user: string | null;
    action: string;
    subject: string | null;
    subject_url: string | null;
    properties: Record<string, string | number | boolean | null>;
};

type Filters = { user_id?: string; action?: string; from?: string; to?: string };

export default function ActivityIndex({ activities, filters, users, actions }: { activities: Paginated<Row>; filters: Filters; users: IdName[]; actions: string[] }) {
    const t = useT();
    const columns: ColumnDef<Row, unknown>[] = [
        { header: t('When'), cell: ({ row }) => <span className="whitespace-nowrap">{formatDateTime(row.original.date)}</span> },
        { header: t('Who'), cell: ({ row }) => row.original.user ?? t('System') },
        { header: t('Action'), cell: ({ row }) => <Badge variant="outline">{row.original.action}</Badge> },
        {
            header: t('On'),
            cell: ({ row }) =>
                row.original.subject_url ? (
                    <Link href={row.original.subject_url} className="hover:underline">{row.original.subject}</Link>
                ) : (
                    row.original.subject
                ),
        },
        {
            header: t('Details'),
            cell: ({ row }) => (
                <span className="text-xs text-muted-foreground">
                    {Object.entries(row.original.properties)
                        .map(([k, v]) => `${k}: ${v}`)
                        .join(' · ')}
                </span>
            ),
        },
    ];

    return (
        <Page>
            <Head title={t('Activity log')} />
            <PageHeader title={t('Activity log')} description={t('Who sold, edited, voided or adjusted what, and when.')} />
            <div className="flex flex-wrap gap-2">
                <NativeSelect className="w-44" value={filters.user_id ?? ''} onChange={(e) => applyFilters({ ...filters, user_id: e.target.value })}>
                    <option value="">{t('All users')}</option>
                    {users.map((u) => (
                        <option key={u.id} value={u.id}>{u.name}</option>
                    ))}
                </NativeSelect>
                <NativeSelect className="w-44" value={filters.action ?? ''} onChange={(e) => applyFilters({ ...filters, action: e.target.value })}>
                    <option value="">{t('All actions')}</option>
                    {actions.map((a) => (
                        <option key={a} value={a}>{a}</option>
                    ))}
                </NativeSelect>
                <Input type="date" className="w-40" value={filters.from ?? ''} onChange={(e) => applyFilters({ ...filters, from: e.target.value })} />
                <Input type="date" className="w-40" value={filters.to ?? ''} onChange={(e) => applyFilters({ ...filters, to: e.target.value })} />
            </div>
            <DataTable columns={columns} data={activities.data} page={activities} />
        </Page>
    );
}

ActivityIndex.layout = { breadcrumbs: [{ title: 'Activity log', href: '/activity' }] };
