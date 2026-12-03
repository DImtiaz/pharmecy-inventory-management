import { Head } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { DataTable } from '@/components/data-table';
import { Page, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { formatDateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types/models';

type Row = { id: number; date: string | null; to: string; message: string; driver: string; status: string };

export default function SmsLog({ logs }: { logs: Paginated<Row> }) {
    const t = useT();
    const columns: ColumnDef<Row, unknown>[] = [
        { header: t('When'), cell: ({ row }) => <span className="whitespace-nowrap">{formatDateTime(row.original.date)}</span> },
        { header: t('To'), accessorKey: 'to' },
        { header: t('Message'), cell: ({ row }) => <span className="text-sm">{row.original.message}</span> },
        { header: t('Status'), cell: ({ row }) => <Badge variant="outline">{row.original.driver} · {row.original.status}</Badge> },
    ];

    return (
        <Page>
            <Head title={t('SMS log')} />
            <PageHeader
                title={t('SMS log')}
                description={t('No SMS gateway is configured, so messages are only recorded here. A real gateway driver can be added later.')}
            />
            <DataTable columns={columns} data={logs.data} page={logs} emptyText={t('No messages yet.')} />
        </Page>
    );
}

SmsLog.layout = { breadcrumbs: [{ title: 'SMS log', href: '/sms-logs' }] };
