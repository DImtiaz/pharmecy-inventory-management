import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus, Upload } from 'lucide-react';
import { ControlledBadge, RxBadge } from '@/components/badges';
import { DataTable } from '@/components/data-table';
import { NativeSelect } from '@/components/field';
import { Page, PageHeader } from '@/components/page-header';
import { applyFilters, SearchInput } from '@/components/search-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { money } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { IdName, MedicineRow, Paginated } from '@/types/models';

type Filters = {
    q?: string;
    form?: string;
    manufacturer_id?: string;
    rx?: string;
    low_stock?: string;
    inactive?: string;
};

type Props = {
    medicines: Paginated<MedicineRow>;
    filters: Filters;
    forms: string[];
    manufacturers: IdName[];
};

export default function MedicinesIndex({
    medicines,
    filters,
    forms,
    manufacturers,
}: Props) {
    const t = useT();
    const { auth } = usePage().props;
    const set = (patch: Filters) => applyFilters({ ...filters, ...patch });

    const columns: ColumnDef<MedicineRow, unknown>[] = [
        {
            header: t('Medicine'),
            cell: ({ row: { original: m } }) => (
                <div className="min-w-48">
                    <div className="flex items-center gap-1.5 font-medium">
                        {m.brand_name}
                        <span className="text-muted-foreground">
                            {m.strength}
                        </span>
                        {m.prescription_required && <RxBadge />}
                        {m.controlled && <ControlledBadge />}
                        {!m.is_active && (
                            <Badge variant="outline">{t('Inactive')}</Badge>
                        )}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {m.generic_name} · {m.dosage_form}
                    </div>
                </div>
            ),
        },
        { header: t('Manufacturer'), accessorKey: 'manufacturer' },
        { header: t('Rack'), accessorKey: 'rack_location' },
        {
            header: t('MRP'),
            cell: ({ row }) => money(row.original.latest_mrp),
        },
        {
            header: t('Stock'),
            cell: ({ row: { original: m } }) => (
                <div className="flex items-center gap-2">
                    <span className={m.is_low ? 'font-semibold text-red-600' : ''}>
                        {m.stock_text}
                    </span>
                    {m.is_low && (
                        <Badge variant="destructive">{t('Low stock')}</Badge>
                    )}
                </div>
            ),
        },
    ];

    return (
        <Page>
            <Head title={t('Medicines')} />
            <PageHeader
                title={t('Medicines')}
                actions={
                    auth.isOwner && (
                        <>
                            <Button variant="ghost" asChild>
                                <Link href="/lookups/manufacturers">
                                    {t('Manufacturers')}
                                </Link>
                            </Button>
                            <Button variant="ghost" asChild>
                                <Link href="/lookups/categories">
                                    {t('Categories')}
                                </Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href="/medicines/import">
                                    <Upload /> {t('Catalog import')}
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href="/medicines/create">
                                    <Plus /> {t('Add')}
                                </Link>
                            </Button>
                        </>
                    )
                }
            />

            <div className="flex flex-wrap items-center gap-3">
                <SearchInput
                    value={filters.q ?? ''}
                    placeholder={t('Search medicine (name, generic, barcode)')}
                    extra={{ ...filters, q: undefined }}
                    autoFocus
                />
                <NativeSelect
                    className="w-40"
                    value={filters.form ?? ''}
                    onChange={(e) => set({ form: e.target.value })}
                    aria-label={t('Dosage form')}
                >
                    <option value="">{t('All forms')}</option>
                    {forms.map((f) => (
                        <option key={f} value={f}>
                            {f}
                        </option>
                    ))}
                </NativeSelect>
                <NativeSelect
                    className="w-52"
                    value={filters.manufacturer_id ?? ''}
                    onChange={(e) => set({ manufacturer_id: e.target.value })}
                    aria-label={t('Manufacturer')}
                >
                    <option value="">{t('All manufacturers')}</option>
                    {manufacturers.map((m) => (
                        <option key={m.id} value={m.id}>
                            {m.name}
                        </option>
                    ))}
                </NativeSelect>
                {(
                    [
                        ['rx', 'Rx only'],
                        ['low_stock', 'Low stock'],
                        ['inactive', 'Show inactive'],
                    ] as const
                ).map(([key, label]) => (
                    <div key={key} className="flex items-center gap-2">
                        <Checkbox
                            id={key}
                            checked={filters[key] === '1'}
                            onCheckedChange={(c) =>
                                set({ [key]: c ? '1' : undefined })
                            }
                        />
                        <Label htmlFor={key}>{t(label)}</Label>
                    </div>
                ))}
            </div>

            <DataTable
                columns={columns}
                data={medicines.data}
                page={medicines}
                onRowClick={(m) => router.visit(`/medicines/${m.id}`)}
            />
        </Page>
    );
}

MedicinesIndex.layout = {
    breadcrumbs: [{ title: 'Medicines', href: '/medicines' }],
};
