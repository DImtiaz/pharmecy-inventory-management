import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ExpiryBadge } from '@/components/badges';
import { NativeSelect } from '@/components/field';
import InputError from '@/components/input-error';
import { Page, PageHeader } from '@/components/page-header';
import { applyFilters } from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatExpiry, money, num, round2 } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { IdName } from '@/types/models';

type BatchOption = {
    id: number;
    medicine: string;
    batch_no: string;
    expiry_date: string;
    is_expired: boolean;
    qty_on_hand: number;
    stock_text: string;
    purchase_price: string;
    supplier_id: number | null;
    supplier: string | null;
};

type Props = {
    suppliers: IdName[];
    batches: BatchOption[];
    filters: { supplier_id: string; expired: string };
    reasons: string[];
};

export default function SupplierReturnCreate({ suppliers, batches, filters, reasons }: Props) {
    const t = useT();
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [supplierId, setSupplierId] = useState(filters.supplier_id);
    const [rows, setRows] = useState<Record<number, { qty: string; reason: string }>>({});
    const [note, setNote] = useState('');

    const set = (id: number, patch: Partial<{ qty: string; reason: string }>, expired: boolean) =>
        setRows((r) => ({ ...r, [id]: { qty: r[id]?.qty ?? '', reason: r[id]?.reason ?? (expired ? 'expired' : 'damaged'), ...patch } }));

    const total = round2(batches.reduce((s, b) => s + Math.min(num(rows[b.id]?.qty), b.qty_on_hand) * num(b.purchase_price), 0));

    const submit = () =>
        router.post('/supplier-returns', {
            supplier_id: supplierId,
            note,
            items: Object.entries(rows)
                .filter(([, r]) => num(r.qty) > 0)
                .map(([id, r]) => ({ batch_id: Number(id), quantity: Math.floor(num(r.qty)), reason: r.reason })),
        });

    return (
        <Page>
            <Head title={t('Supplier return')} />
            <PageHeader title={t('Return stock to supplier')} description={t('Reduces stock and the supplier due at purchase price.')} />
            <div className="flex flex-wrap items-end gap-4">
                <div className="grid gap-1.5">
                    <Label htmlFor="supplier">{t('Supplier')}</Label>
                    <NativeSelect
                        id="supplier"
                        className="w-64"
                        value={supplierId}
                        onChange={(e) => {
                            setSupplierId(e.target.value);
                            applyFilters({ supplier_id: e.target.value, expired: filters.expired });
                        }}
                    >
                        <option value="">— {t('Choose')} —</option>
                        {suppliers.map((s) => (
                            <option key={s.id} value={s.id}>{s.name}</option>
                        ))}
                    </NativeSelect>
                    <InputError message={errors.supplier_id} />
                </div>
                <div className="flex items-center gap-2 pb-2">
                    <Checkbox
                        id="expired"
                        checked={filters.expired === '1'}
                        onCheckedChange={(c) => applyFilters({ supplier_id: supplierId, expired: c ? '1' : undefined })}
                    />
                    <Label htmlFor="expired">{t('Only expired batches')}</Label>
                </div>
            </div>
            <Card>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Medicine')}</TableHead>
                                <TableHead>{t('Batch')}</TableHead>
                                <TableHead>{t('Expiry')}</TableHead>
                                <TableHead>{t('In stock')}</TableHead>
                                <TableHead>{t('Bought from')}</TableHead>
                                <TableHead>{t('Return qty (pieces)')}</TableHead>
                                <TableHead>{t('Reason')}</TableHead>
                                <TableHead className="text-right">{t('Value')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {batches.length === 0 && (
                                <TableRow><TableCell colSpan={8} className="text-center text-muted-foreground">{t('No records found.')}</TableCell></TableRow>
                            )}
                            {batches.map((b) => (
                                <TableRow key={b.id} className={b.is_expired ? 'bg-red-50 dark:bg-red-950/30' : ''}>
                                    <TableCell>{b.medicine}</TableCell>
                                    <TableCell>{b.batch_no}</TableCell>
                                    <TableCell>{formatExpiry(b.expiry_date)} <ExpiryBadge date={b.expiry_date} /></TableCell>
                                    <TableCell>{b.stock_text}</TableCell>
                                    <TableCell>{b.supplier ?? '—'}</TableCell>
                                    <TableCell>
                                        <Input className="w-24" type="number" min={0} max={b.qty_on_hand} value={rows[b.id]?.qty ?? ''} onChange={(e) => set(b.id, { qty: e.target.value }, b.is_expired)} />
                                    </TableCell>
                                    <TableCell>
                                        <NativeSelect className="w-32" value={rows[b.id]?.reason ?? (b.is_expired ? 'expired' : 'damaged')} onChange={(e) => set(b.id, { reason: e.target.value }, b.is_expired)}>
                                            {reasons.map((r) => (
                                                <option key={r} value={r}>{t(r.replace('_', ' '))}</option>
                                            ))}
                                        </NativeSelect>
                                    </TableCell>
                                    <TableCell className="text-right">{money(Math.min(num(rows[b.id]?.qty), b.qty_on_hand) * num(b.purchase_price))}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
            <div className="flex flex-wrap items-center justify-end gap-3">
                <Input className="max-w-sm" placeholder={t('Note')} value={note} onChange={(e) => setNote(e.target.value)} />
                <span className="text-lg font-semibold">{money(total)}</span>
                <Button disabled={!supplierId || total <= 0} onClick={submit}>{t('Save return')}</Button>
            </div>
            <InputError message={errors.general} />
        </Page>
    );
}

SupplierReturnCreate.layout = {
    breadcrumbs: [{ title: 'Supplier returns', href: '/supplier-returns' }],
};
