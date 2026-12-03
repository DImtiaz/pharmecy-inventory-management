import { Head, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ExpiryBadge } from '@/components/badges';
import { Field, NativeSelect } from '@/components/field';
import InputError from '@/components/input-error';
import { MedicineAutocomplete } from '@/components/medicine-autocomplete';
import { Page, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { jsonFetch } from '@/lib/http';
import { useT } from '@/lib/i18n';
import { adjustmentTypeLabel } from '@/pages/adjustments/index';
import type { MedicineSearchResult } from '@/types/models';

type BatchOption = {
    id: number;
    medicine: string;
    batch_no: string;
    expiry_date: string;
    is_expired: boolean;
    qty_on_hand: number;
    stock_text: string;
    piece_label: string;
};

type Line = BatchOption & { quantity: number };

type Props = { type: string; preset: BatchOption | null; expiredBatches: BatchOption[] };

export default function AdjustmentCreate({ type, preset, expiredBatches }: Props) {
    const t = useT();
    const [lines, setLines] = useState<Line[]>(() => {
        if (type === 'expired_writeoff') {
            const list = preset ? expiredBatches.filter((b) => b.id === preset.id) : expiredBatches;

            return list.map((b) => ({ ...b, quantity: b.qty_on_hand }));
        }

        return preset ? [{ ...preset, quantity: 1 }] : [];
    });
    const [choices, setChoices] = useState<BatchOption[]>([]);
    const form = useForm({ type, reason: type === 'expired_writeoff' ? t('Expired stock written off') : '', items: [] as { batch_id: number; quantity: number }[] });

    const pickMedicine = async (m: MedicineSearchResult) => {
        const batches = await jsonFetch<BatchOption[]>(`/adjustments/batches/${m.id}`);
        if (batches.length === 1) {
            addLine(batches[0]);
        } else {
            setChoices(batches);
        }
    };

    const addLine = (b: BatchOption) => {
        setChoices([]);
        setLines((ls) => (ls.some((l) => l.id === b.id) ? ls : [...ls, { ...b, quantity: 1 }]));
    };

    const submit = () => {
        form.transform((d) => ({ ...d, items: lines.map((l) => ({ batch_id: l.id, quantity: l.quantity })) }));
        form.post('/adjustments');
    };

    return (
        <Page>
            <Head title={t('New adjustment')} />
            <PageHeader title={t('New adjustment')} description={t('Removes stock with a reason. Every change is recorded in the stock ledger.')} />
            <Card>
                <CardContent className="grid gap-4 md:grid-cols-3">
                    <Field label={t('Type')} error={form.errors.type}>
                        <NativeSelect value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>
                            {['damage', 'lost', 'expired_writeoff'].map((ty) => (
                                <option key={ty} value={ty}>{t(adjustmentTypeLabel[ty])}</option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('Reason')} error={form.errors.reason} className="md:col-span-2">
                        <Input value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder={t('e.g. strips torn by rats')} />
                    </Field>
                    {form.data.type !== 'expired_writeoff' && (
                        <div className="md:col-span-3">
                            <MedicineAutocomplete onSelect={pickMedicine} placeholder={t('Search medicine to add')} />
                            {choices.length > 0 && (
                                <div className="mt-2 flex flex-wrap gap-2">
                                    {choices.map((b) => (
                                        <Button key={b.id} variant="outline" size="sm" onClick={() => addLine(b)}>
                                            {b.batch_no} · {b.stock_text}
                                        </Button>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}
                </CardContent>
            </Card>

            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('Medicine')}</TableHead>
                        <TableHead>{t('Batch')}</TableHead>
                        <TableHead>{t('Expiry')}</TableHead>
                        <TableHead>{t('In stock')}</TableHead>
                        <TableHead className="w-40">{t('Remove qty (pieces)')}</TableHead>
                        <TableHead />
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {lines.length === 0 && (
                        <TableRow>
                            <TableCell colSpan={6} className="text-center text-muted-foreground">{t('No items yet.')}</TableCell>
                        </TableRow>
                    )}
                    {lines.map((l, i) => (
                        <TableRow key={l.id}>
                            <TableCell>{l.medicine}</TableCell>
                            <TableCell>{l.batch_no}</TableCell>
                            <TableCell><ExpiryBadge date={l.expiry_date} /></TableCell>
                            <TableCell>{l.stock_text}</TableCell>
                            <TableCell>
                                <Input
                                    type="number"
                                    min={1}
                                    max={l.qty_on_hand}
                                    value={l.quantity}
                                    onChange={(e) => setLines((ls) => ls.map((x, j) => (j === i ? { ...x, quantity: Math.min(l.qty_on_hand, Math.max(0, Number(e.target.value))) } : x)))}
                                />
                            </TableCell>
                            <TableCell>
                                <Button variant="ghost" size="icon" onClick={() => setLines((ls) => ls.filter((_, j) => j !== i))} aria-label={t('Remove')}>
                                    <Trash2 />
                                </Button>
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
            <InputError message={(form.errors as Record<string, string | undefined>).general ?? form.errors.items} />
            <div>
                <Button onClick={submit} disabled={form.processing || lines.length === 0}>{t('Save adjustment')}</Button>
            </div>
        </Page>
    );
}

AdjustmentCreate.layout = { breadcrumbs: [{ title: 'Stock adjustments', href: '/adjustments' }, { title: 'New', href: '/adjustments/create' }] };
