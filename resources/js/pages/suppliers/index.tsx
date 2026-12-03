import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus } from 'lucide-react';
import { DataTable } from '@/components/data-table';
import { Page, PageHeader } from '@/components/page-header';
import { SearchInput } from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { money, num } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated, SupplierRow } from '@/types/models';

type Props = {
    suppliers: Paginated<SupplierRow>;
    filters: { q: string };
    totalDue: string;
};

export default function SuppliersIndex({ suppliers, filters, totalDue }: Props) {
    const t = useT();
    const columns: ColumnDef<SupplierRow, unknown>[] = [
        { header: t('Name'), accessorKey: 'name' },
        { header: t('Company'), accessorKey: 'company' },
        { header: t('Phone'), accessorKey: 'phone' },
        {
            header: t('Due'),
            cell: ({ row }) => (
                <span className={num(row.original.due) > 0 ? 'font-semibold text-red-600' : ''}>
                    {money(row.original.due)}
                </span>
            ),
        },
    ];

    return (
        <Page>
            <Head title={t('Suppliers')} />
            <PageHeader
                title={t('Suppliers')}
                description={`${t('Total due')}: ${money(totalDue)}`}
                actions={
                    <Button asChild>
                        <Link href="/suppliers/create">
                            <Plus /> {t('Add')}
                        </Link>
                    </Button>
                }
            />
            <SearchInput value={filters.q} placeholder={t('Search')} />
            <DataTable
                columns={columns}
                data={suppliers.data}
                page={suppliers}
                onRowClick={(s) => router.visit(`/suppliers/${s.id}`)}
            />
        </Page>
    );
}

SuppliersIndex.layout = {
    breadcrumbs: [{ title: 'Suppliers', href: '/suppliers' }],
};
