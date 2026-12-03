import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus } from 'lucide-react';
import { DataTable } from '@/components/data-table';
import { Page, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Row = { id: number; name: string; email: string; role: 'owner' | 'salesman'; is_active: boolean; created_at: string | null };

export default function UsersIndex({ users }: { users: Row[] }) {
    const t = useT();
    const columns: ColumnDef<Row, unknown>[] = [
        { header: t('Name'), accessorKey: 'name' },
        { header: t('Email'), accessorKey: 'email' },
        { header: t('Role'), cell: ({ row }) => <Badge variant={row.original.role === 'owner' ? 'default' : 'secondary'}>{t(row.original.role === 'owner' ? 'Owner' : 'Salesman')}</Badge> },
        { header: t('Status'), cell: ({ row }) => (row.original.is_active ? t('Active') : <span className="text-destructive">{t('Deactivated')}</span>) },
        { header: t('Created'), cell: ({ row }) => formatDate(row.original.created_at) },
    ];

    return (
        <Page>
            <Head title={t('Users')} />
            <PageHeader
                title={t('Users')}
                description={t('Salesmen can sell, take returns and baki payments, and see stock and MRP. They never see purchase prices, profit or reports.')}
                actions={
                    <Button asChild>
                        <Link href="/users/create"><Plus /> {t('New user')}</Link>
                    </Button>
                }
            />
            <DataTable columns={columns} data={users} onRowClick={(u) => router.visit(`/users/${u.id}/edit`)} />
        </Page>
    );
}

UsersIndex.layout = { breadcrumbs: [{ title: 'Users', href: '/users' }] };
