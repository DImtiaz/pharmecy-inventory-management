import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus } from 'lucide-react';
import { DataTable } from '@/components/data-table';
import { Page, PageHeader } from '@/components/page-header';
import { applyFilters, SearchInput } from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { money, num } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { CustomerRow, Paginated } from '@/types/models';

type Props = {
    customers: Paginated<CustomerRow>;
    filters: { q: string; baki: string };
    totalDue: string;
};

export default function CustomersIndex({ customers, filters, totalDue }: Props) {
    const t = useT();
    const columns: ColumnDef<CustomerRow, unknown>[] = [
        { header: t('Name'), accessorKey: 'name' },
        { header: t('Phone'), accessorKey: 'phone' },
        { header: t('Address'), accessorKey: 'address' },
        {
            header: t('Baki'),
            cell: ({ row }) => (
                <span className={num(row.original.due) > 0 ? 'font-semibold text-red-600' : ''}>{money(row.original.due)}</span>
            ),
        },
    ];

    return (
        <Page>
            <Head title={t('Customers')} />
            <PageHeader
                title={t('Customers')}
                description={`${t('Total baki')}: ${money(totalDue)}`}
                actions={
                    <Button asChild>
                        <Link href="/customers/create"><Plus /> {t('Add')}</Link>
                    </Button>
                }
            />
            <div className="flex flex-wrap items-center gap-4">
                <SearchInput value={filters.q} placeholder={t('Name or phone')} extra={{ baki: filters.baki }} autoFocus />
                <div className="flex items-center gap-2">
                    <Checkbox id="baki" checked={filters.baki === '1'} onCheckedChange={(c) => applyFilters({ q: filters.q, baki: c ? '1' : undefined })} />
                    <Label htmlFor="baki">{t('Only with baki')}</Label>
                </div>
            </div>
            <DataTable columns={columns} data={customers.data} page={customers} onRowClick={(c) => router.visit(`/customers/${c.id}`)} />
        </Page>
    );
}

CustomersIndex.layout = {
    breadcrumbs: [{ title: 'Customers', href: '/customers' }],
};
