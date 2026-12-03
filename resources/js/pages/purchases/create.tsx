import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Check, Save, Trash2 } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Field, NativeSelect } from '@/components/field';
import InputError from '@/components/input-error';
import { MedicineAutocomplete } from '@/components/medicine-autocomplete';
import type { MedicineAutocompleteHandle } from '@/components/medicine-autocomplete';
import { Page, PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { money, num, round2 } from '@/lib/format';
import { jsonFetch } from '@/lib/http';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { MedicineSearchResult, UnitOption } from '@/types/models';

type PickedMedicine = {
    id: number;
    brand_name: string;
    generic_name: string;
    strength: string | null;
    piece_label: string;
    units: UnitOption[];
};

type Row = {
    key: string;
    medicine: PickedMedicine;
    batch_no: string;
    expiry: string;
    mfg_date: string;
    pack_unit: string;
    pack_qty: string;
    bonus_qty: string;
    pack_price: string;
    mrp: string;
};

type Header = {
    supplier_id: string;
    supplier_invoice_no: string;
    purchase_date: string;
    discount: string;
    paid_amount: string;
    payment_method: string;
    note: string;
};

type Draft = Header & { items: Row[] };

type Supplier = { id: number; name: string; company: string | null };

type Props = {
    suppliers: Supplier[];
    draft: Draft | null;
    draftSavedAt: string | null;
    editing: { id: number; purchase_no: string; paid_amount: string } | null;
    settings: { expiry_warning_months: number };
};

type LastValues = {
    pack_unit: string;
    pack_price: string;
    mrp: string;
    supplier_id: number;
} | null;

const today = () => new Date().toISOString().slice(0, 10);

const emptyHeader = (): Header => ({
    supplier_id: '',
    supplier_invoice_no: '',
    purchase_date: today(),
    discount: '0',
    paid_amount: '0',
    payment_method: 'cash',
    note: '',
});

/** "0827" → "08/27" while typing. */
function maskExpiry(value: string): string {
    const digits = value.replace(/\D/g, '').slice(0, 4);

    return digits.length > 2 ? `${digits.slice(0, 2)}/${digits.slice(2)}` : digits;
}

/** Returns 'invalid' | 'past' | 'soon' | 'ok'. */
function expiryState(value: string, warnMonths: number): 'invalid' | 'past' | 'soon' | 'ok' | 'empty' {
    if (!value) {
        return 'empty';
    }

    const m = value.match(/^(0[1-9]|1[0-2])\/(\d{2})$/);

    if (!m) {
        return 'invalid';
    }

    const month = Number(m[1]);
    const year = 2000 + Number(m[2]);
    const lastDay = new Date(year, month, 0);
    const now = new Date();
    now.setHours(0, 0, 0, 0);

    if (lastDay < now) {
        return 'past';
    }

    const limit = new Date(now);
    limit.setMonth(limit.getMonth() + warnMonths);

    return lastDay <= limit ? 'soon' : 'ok';
}

function piecesPer(row: Row): number {
    return row.medicine.units.find((u) => u.unit === row.pack_unit)?.pieces ?? 1;
}

function rowPieces(row: Row): number {
    return Math.max(0, Math.floor(num(row.pack_qty))) * piecesPer(row) + Math.max(0, Math.floor(num(row.bonus_qty)));
}

function rowTotal(row: Row): number {
    return round2(num(row.pack_price) * Math.floor(num(row.pack_qty)));
}

export default function PurchaseCreate({ suppliers, draft, draftSavedAt, editing, settings }: Props) {
    const t = useT();
    const [header, setHeader] = useState<Header>(() => (draft ? { ...emptyHeader(), ...draft } : emptyHeader()));
    const [rows, setRows] = useState<Row[]>(() => draft?.items ?? []);
    const [step, setStep] = useState<'entry' | 'review'>('entry');
    const [warnings, setWarnings] = useState<Record<string, string[]>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [photo, setPhoto] = useState<File | null>(null);
    const [saving, setSaving] = useState(false);
    const [savedAt, setSavedAt] = useState<string | null>(draftSavedAt);
    const dirty = useRef(false);
    const searchRef = useRef<MedicineAutocompleteHandle>(null);
    const focusKey = useRef<string | null>(null);

    const setH = <K extends keyof Header>(key: K, value: Header[K]) => {
        dirty.current = true;
        setHeader((h) => ({ ...h, [key]: value }));
    };

    const updateRow = (key: string, patch: Partial<Row>) => {
        dirty.current = true;
        setRows((rs) => rs.map((r) => (r.key === key ? { ...r, ...patch } : r)));
    };

    const removeRow = (key: string) => {
        dirty.current = true;
        setRows((rs) => rs.filter((r) => r.key !== key));
    };

    const addMedicine = useCallback(async (m: MedicineSearchResult) => {
        const key = `r${Date.now()}${Math.random().toString(36).slice(2, 6)}`;
        const defaultUnit = m.units[0]?.unit ?? 'piece';
        const row: Row = {
            key,
            medicine: {
                id: m.id,
                brand_name: m.brand_name,
                generic_name: m.generic_name,
                strength: m.strength,
                piece_label: m.piece_label,
                units: m.units,
            },
            batch_no: '',
            expiry: '',
            mfg_date: '',
            pack_unit: defaultUnit,
            pack_qty: '1',
            bonus_qty: '0',
            pack_price: '',
            mrp: String(round2(num(m.latest_mrp) * (m.units[0]?.pieces ?? 1))),
        };

        focusKey.current = key;
        dirty.current = true;
        setRows((rs) => [...rs, row]);

        try {
            const last = await jsonFetch<LastValues>(`/purchases/last-values/${m.id}`);

            if (last) {
                updateRow(key, {
                    pack_unit: m.units.some((u) => u.unit === last.pack_unit) ? last.pack_unit : defaultUnit,
                    pack_price: last.pack_price,
                    mrp: last.mrp,
                });
                setHeader((h) => (h.supplier_id ? h : { ...h, supplier_id: String(last.supplier_id) }));
            }
        } catch {
            // no previous purchase: keep defaults
        }
    }, []);

    // Focus the batch field of a newly added row.
    useEffect(() => {
        if (focusKey.current) {
            document.getElementById(`batch-${focusKey.current}`)?.focus();
            focusKey.current = null;
        }
    }, [rows.length]);

    const payloadItems = useMemo(
        () =>
            rows.map((r) => ({
                medicine_id: r.medicine.id,
                batch_no: r.batch_no,
                expiry: r.expiry,
                mfg_date: r.mfg_date,
                pack_unit: r.pack_unit,
                pack_qty: Math.floor(num(r.pack_qty)),
                bonus_qty: Math.floor(num(r.bonus_qty)),
                pack_price: num(r.pack_price),
                mrp: num(r.mrp),
            })),
        [rows],
    );

    // Server-side sanity warnings (debounced).
    useEffect(() => {
        if (rows.length === 0) {
            setWarnings({});

            return;
        }

        const controller = new AbortController();
        const id = setTimeout(async () => {
            try {
                const res = await jsonFetch<{ warnings: Record<string, string[]> }>('/purchases/check', {
                    method: 'POST',
                    body: { items: payloadItems },
                    signal: controller.signal,
                });
                setWarnings(res.warnings);
            } catch {
                // ignore
            }
        }, 400);

        return () => {
            clearTimeout(id);
            controller.abort();
        };
    }, [payloadItems, rows.length]);

    // Draft autosave every 5 seconds (not while editing a saved purchase).
    useEffect(() => {
        if (editing) {
            return;
        }

        const id = setInterval(async () => {
            if (!dirty.current) {
                return;
            }

            dirty.current = false;

            try {
                const res = await jsonFetch<{ saved_at: string }>('/purchases/draft', {
                    method: 'PUT',
                    body: { data: { ...header, items: rows } },
                });
                setSavedAt(res.saved_at);
            } catch {
                dirty.current = true;
            }
        }, 5000);

        return () => clearInterval(id);
    }, [editing, header, rows]);

    const subtotal = round2(rows.reduce((s, r) => s + rowTotal(r), 0));
    const total = round2(subtotal - num(header.discount));
    const due = round2(total - num(header.paid_amount));
    const warningCount = Object.keys(warnings).length;

    const rowProblems = (r: Row): string[] => {
        const p: string[] = [];

        if (!r.batch_no.trim()) {
            p.push(t('Batch no is required.'));
        }

        const es = expiryState(r.expiry, settings.expiry_warning_months);

        if (es === 'empty' || es === 'invalid') {
            p.push(t('Use MM/YY for expiry.'));
        }

        if (es === 'past') {
            p.push(t('Expiry is in the past.'));
        }

        if (rowPieces(r) <= 0) {
            p.push(t('Quantity must be more than zero.'));
        }

        if (r.pack_price === '') {
            p.push(t('Purchase price is required.'));
        }

        return p;
    };

    const blocking = rows.some((r) => rowProblems(r).length > 0);
    const headerProblems = [
        !header.supplier_id && t('Choose a supplier.'),
        rows.length === 0 && t('Add at least one item.'),
        num(header.discount) > subtotal && t('Discount cannot be more than the subtotal.'),
        num(header.paid_amount) > total && t('Paid amount cannot be more than the total.'),
    ].filter(Boolean) as string[];

    const save = () => {
        setSaving(true);
        const data: Record<string, string | Blob> = {
            ...header,
            items: JSON.stringify(payloadItems),
        };

        if (photo) {
            data.invoice_photo = photo;
        }

        router.post(editing ? `/purchases/${editing.id}` : '/purchases', data, {
            forceFormData: true,
            onError: (errs) => {
                setErrors(errs);
                setStep('review');
            },
            onFinish: () => setSaving(false),
        });
    };

    const rowError = (i: number, field: string) => errors[`items.${i}.${field}`];

    const rowWarnings = (i: number) => warnings[String(i)] ?? [];

    return (
        <Page>
            <Head title={editing ? t('Edit purchase') : t('New purchase')} />
            <PageHeader
                title={editing ? `${t('Edit purchase')} ${editing.purchase_no}` : t('New purchase')}
                description={
                    editing
                        ? t('Saving will reverse the original entry and record this corrected one.')
                        : savedAt
                          ? `${t('Draft saved')} ${new Date(savedAt).toLocaleTimeString()}`
                          : t('Drafts save automatically every few seconds.')
                }
                actions={
                    !editing &&
                    rows.length > 0 && (
                        <Button variant="ghost" onClick={() => router.delete('/purchases/draft')}>
                            <Trash2 /> {t('Discard draft')}
                        </Button>
                    )
                }
            />

            <Card>
                <CardContent className="grid gap-4 md:grid-cols-4">
                    <Field label={t('Supplier')} htmlFor="supplier_id" error={errors.supplier_id}>
                        <NativeSelect id="supplier_id" value={header.supplier_id} onChange={(e) => setH('supplier_id', e.target.value)}>
                            <option value="">— {t('Choose')} —</option>
                            {suppliers.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name}
                                    {s.company ? ` (${s.company})` : ''}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('Supplier invoice no')} htmlFor="supplier_invoice_no" error={errors.supplier_invoice_no}>
                        <Input id="supplier_invoice_no" value={header.supplier_invoice_no} onChange={(e) => setH('supplier_invoice_no', e.target.value)} />
                    </Field>
                    <Field label={t('Date')} htmlFor="purchase_date" error={errors.purchase_date}>
                        <Input id="purchase_date" type="date" max={today()} value={header.purchase_date} onChange={(e) => setH('purchase_date', e.target.value)} />
                    </Field>
                    <Field label={t('Invoice photo')} htmlFor="invoice_photo" error={errors.invoice_photo} hint={t('Optional: photo of the paper invoice.')}>
                        <Input id="invoice_photo" type="file" accept="image/*" capture="environment" onChange={(e) => setPhoto(e.target.files?.[0] ?? null)} />
                    </Field>
                </CardContent>
            </Card>

            {step === 'entry' && (
                <>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between gap-4">
                            <CardTitle>{t('Items')}</CardTitle>
                            <MedicineAutocomplete ref={searchRef} onSelect={addMedicine} autoFocus showStock={false} className="max-w-md" />
                        </CardHeader>
                        <CardContent className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead className="min-w-44">{t('Medicine')}</TableHead>
                                        <TableHead>{t('Batch no')}</TableHead>
                                        <TableHead>{t('Expiry')} (MM/YY)</TableHead>
                                        <TableHead>{t('Qty')}</TableHead>
                                        <TableHead>{t('Unit')}</TableHead>
                                        <TableHead>{t('Bonus pcs')}</TableHead>
                                        <TableHead>{t('Price / unit')}</TableHead>
                                        <TableHead>{t('MRP / unit')}</TableHead>
                                        <TableHead className="text-right">{t('Total')}</TableHead>
                                        <TableHead />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {rows.length === 0 && (
                                        <TableRow>
                                            <TableCell colSpan={10} className="h-20 text-center text-muted-foreground">
                                                {t('Search or scan a medicine above to add it.')}
                                            </TableCell>
                                        </TableRow>
                                    )}
                                    {rows.map((r, i) => {
                                        const es = expiryState(r.expiry, settings.expiry_warning_months);
                                        const w = rowWarnings(i);

                                        return (
                                            <TableRow key={r.key} className={cn('align-top', w.length > 0 && 'bg-amber-50 dark:bg-amber-950/30')}>
                                                <TableCell className="whitespace-normal">
                                                    <div className="font-medium">
                                                        {r.medicine.brand_name} {r.medicine.strength}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">{r.medicine.generic_name}</div>
                                                    <div className="text-xs text-emerald-700 dark:text-emerald-400">
                                                        = {rowPieces(r)} {r.medicine.piece_label}
                                                    </div>
                                                    {w.map((msg) => (
                                                        <div key={msg} className="mt-1 flex items-start gap-1 text-xs text-amber-700 dark:text-amber-400">
                                                            <AlertTriangle className="mt-0.5 size-3 shrink-0" /> {msg}
                                                        </div>
                                                    ))}
                                                </TableCell>
                                                <TableCell>
                                                    <Input
                                                        id={`batch-${r.key}`}
                                                        className="w-28 uppercase"
                                                        value={r.batch_no}
                                                        onChange={(e) => updateRow(r.key, { batch_no: e.target.value.toUpperCase() })}
                                                    />
                                                    <InputError message={rowError(i, 'batch_no')} />
                                                </TableCell>
                                                <TableCell>
                                                    <Input
                                                        className={cn(
                                                            'w-20',
                                                            (es === 'past' || es === 'invalid') && 'border-red-500',
                                                            es === 'soon' && 'border-amber-500',
                                                        )}
                                                        inputMode="numeric"
                                                        placeholder="MM/YY"
                                                        value={r.expiry}
                                                        onChange={(e) => updateRow(r.key, { expiry: maskExpiry(e.target.value) })}
                                                    />
                                                    {es === 'past' && <p className="text-xs text-red-600">{t('Expired')}</p>}
                                                    {es === 'invalid' && <p className="text-xs text-red-600">MM/YY</p>}
                                                    <InputError message={rowError(i, 'expiry')} />
                                                </TableCell>
                                                <TableCell>
                                                    <Input
                                                        className="w-20"
                                                        type="number"
                                                        min={0}
                                                        value={r.pack_qty}
                                                        onChange={(e) => updateRow(r.key, { pack_qty: e.target.value })}
                                                    />
                                                    <InputError message={rowError(i, 'pack_qty')} />
                                                </TableCell>
                                                <TableCell>
                                                    <NativeSelect
                                                        className="w-24"
                                                        value={r.pack_unit}
                                                        onChange={(e) => {
                                                            const oldPieces = piecesPer(r);
                                                            const newPieces = r.medicine.units.find((u) => u.unit === e.target.value)?.pieces ?? 1;
                                                            const factor = newPieces / oldPieces;
                                                            updateRow(r.key, {
                                                                pack_unit: e.target.value,
                                                                pack_price: r.pack_price === '' ? '' : String(round2(num(r.pack_price) * factor)),
                                                                mrp: String(round2(num(r.mrp) * factor)),
                                                            });
                                                        }}
                                                    >
                                                        {r.medicine.units.map((u) => (
                                                            <option key={u.unit} value={u.unit}>
                                                                {t(u.unit)} ({u.pieces})
                                                            </option>
                                                        ))}
                                                    </NativeSelect>
                                                </TableCell>
                                                <TableCell>
                                                    <Input
                                                        className="w-20"
                                                        type="number"
                                                        min={0}
                                                        value={r.bonus_qty}
                                                        onChange={(e) => updateRow(r.key, { bonus_qty: e.target.value })}
                                                    />
                                                </TableCell>
                                                <TableCell>
                                                    <Input
                                                        className="w-24"
                                                        type="number"
                                                        step="0.01"
                                                        min={0}
                                                        value={r.pack_price}
                                                        onChange={(e) => updateRow(r.key, { pack_price: e.target.value })}
                                                    />
                                                    <InputError message={rowError(i, 'pack_price')} />
                                                </TableCell>
                                                <TableCell>
                                                    <Input
                                                        className="w-24"
                                                        type="number"
                                                        step="0.01"
                                                        min={0}
                                                        value={r.mrp}
                                                        onChange={(e) => updateRow(r.key, { mrp: e.target.value })}
                                                    />
                                                    <InputError message={rowError(i, 'mrp')} />
                                                </TableCell>
                                                <TableCell className="text-right font-medium">{money(rowTotal(r))}</TableCell>
                                                <TableCell>
                                                    <Button variant="ghost" size="icon" aria-label={t('Remove')} onClick={() => removeRow(r.key)}>
                                                        <Trash2 />
                                                    </Button>
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>

                    <Totals
                        header={header}
                        setH={setH}
                        subtotal={subtotal}
                        total={total}
                        due={due}
                        editing={editing}
                        errors={errors}
                    />

                    <div className="flex flex-wrap items-center justify-end gap-3">
                        {warningCount > 0 && (
                            <span className="flex items-center gap-1 text-sm text-amber-700 dark:text-amber-400">
                                <AlertTriangle className="size-4" /> {t(':n row(s) with warnings', { n: warningCount })}
                            </span>
                        )}
                        <Button variant="outline" asChild>
                            <Link href={editing ? `/purchases/${editing.id}` : '/purchases'}>{t('Cancel')}</Link>
                        </Button>
                        <Button disabled={blocking || headerProblems.length > 0} onClick={() => setStep('review')} data-test="review-button">
                            {t('Review')} <Check />
                        </Button>
                    </div>
                    {(blocking || headerProblems.length > 0) && rows.length > 0 && (
                        <p className="text-right text-sm text-muted-foreground">
                            {[...headerProblems, ...rows.flatMap((r) => rowProblems(r).map((p) => `${r.medicine.brand_name}: ${p}`))].slice(0, 4).join(' · ')}
                        </p>
                    )}
                </>
            )}

            {step === 'review' && (
                <>
                    {Object.keys(errors).length > 0 && (
                        <Alert variant="destructive">
                            <AlertTitle>{t('Please fix these problems')}</AlertTitle>
                            <AlertDescription>
                                <ul className="list-disc pl-5">
                                    {Object.entries(errors).map(([k, v]) => (
                                        <li key={k}>{v}</li>
                                    ))}
                                </ul>
                            </AlertDescription>
                        </Alert>
                    )}
                    {warningCount > 0 && (
                        <Alert className="border-amber-400 bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                            <AlertTriangle />
                            <AlertTitle>{t('Check the highlighted rows before saving')}</AlertTitle>
                            <AlertDescription>{t('Warnings do not block saving.')}</AlertDescription>
                        </Alert>
                    )}
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                {t('Review')} — {suppliers.find((s) => String(s.id) === header.supplier_id)?.name}{' '}
                                {header.supplier_invoice_no && `· ${t('Invoice')} ${header.supplier_invoice_no}`}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>#</TableHead>
                                        <TableHead>{t('Medicine')}</TableHead>
                                        <TableHead>{t('Batch no')}</TableHead>
                                        <TableHead>{t('Expiry')}</TableHead>
                                        <TableHead>{t('Quantity')}</TableHead>
                                        <TableHead className="text-right">{t('Price / unit')}</TableHead>
                                        <TableHead className="text-right">{t('MRP / unit')}</TableHead>
                                        <TableHead className="text-right">{t('Total')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {rows.map((r, i) => {
                                        const w = rowWarnings(i);

                                        return (
                                            <TableRow key={r.key} className={cn('align-top', w.length > 0 && 'bg-amber-50 dark:bg-amber-950/30')}>
                                                <TableCell>{i + 1}</TableCell>
                                                <TableCell className="whitespace-normal">
                                                    <div className="font-medium">
                                                        {r.medicine.brand_name} {r.medicine.strength}
                                                    </div>
                                                    {w.map((msg) => (
                                                        <div key={msg} className="flex items-start gap-1 text-xs text-amber-700 dark:text-amber-400">
                                                            <AlertTriangle className="mt-0.5 size-3 shrink-0" /> {msg}
                                                        </div>
                                                    ))}
                                                </TableCell>
                                                <TableCell>{r.batch_no}</TableCell>
                                                <TableCell>{r.expiry}</TableCell>
                                                <TableCell>
                                                    {r.pack_qty} {t(r.pack_unit)}
                                                    {num(r.bonus_qty) > 0 && ` + ${r.bonus_qty} ${t('bonus')}`}
                                                    <div className="text-xs text-muted-foreground">
                                                        = {rowPieces(r)} {r.medicine.piece_label}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-right">{money(r.pack_price)}</TableCell>
                                                <TableCell className="text-right">{money(r.mrp)}</TableCell>
                                                <TableCell className="text-right">{money(rowTotal(r))}</TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                                <TableFooter>
                                    <TableRow>
                                        <TableCell colSpan={7} className="text-right">{t('Subtotal')}</TableCell>
                                        <TableCell className="text-right">{money(subtotal)}</TableCell>
                                    </TableRow>
                                    <TableRow>
                                        <TableCell colSpan={7} className="text-right">{t('Discount')}</TableCell>
                                        <TableCell className="text-right">− {money(header.discount)}</TableCell>
                                    </TableRow>
                                    <TableRow>
                                        <TableCell colSpan={7} className="text-right font-semibold">{t('Invoice total')}</TableCell>
                                        <TableCell className="text-right font-semibold">{money(total)}</TableCell>
                                    </TableRow>
                                    <TableRow>
                                        <TableCell colSpan={7} className="text-right">{t('Paid now')}</TableCell>
                                        <TableCell className="text-right">{money(header.paid_amount)}</TableCell>
                                    </TableRow>
                                    <TableRow>
                                        <TableCell colSpan={7} className="text-right">{t('Added to supplier due')}</TableCell>
                                        <TableCell className="text-right text-red-600">{money(due)}</TableCell>
                                    </TableRow>
                                </TableFooter>
                            </Table>
                        </CardContent>
                    </Card>
                    <div className="flex justify-end gap-3">
                        <Button variant="outline" onClick={() => setStep('entry')}>
                            <ArrowLeft /> {t('Back to edit')}
                        </Button>
                        <Button onClick={save} disabled={saving} data-test="save-purchase">
                            <Save /> {editing ? t('Save correction') : t('Save purchase')}
                        </Button>
                    </div>
                </>
            )}
        </Page>
    );
}

function Totals({
    header,
    setH,
    subtotal,
    total,
    due,
    editing,
    errors,
}: {
    header: Header;
    setH: <K extends keyof Header>(key: K, value: Header[K]) => void;
    subtotal: number;
    total: number;
    due: number;
    editing: Props['editing'];
    errors: Record<string, string>;
}) {
    const t = useT();

    return (
        <Card>
            <CardContent className="grid gap-4 md:grid-cols-6">
                <div className="grid gap-1.5">
                    <span className="text-sm text-muted-foreground">{t('Subtotal')}</span>
                    <span className="text-lg font-semibold">{money(subtotal)}</span>
                </div>
                <Field label={t('Discount')} htmlFor="discount" error={errors.discount}>
                    <Input id="discount" type="number" step="0.01" min={0} value={header.discount} onChange={(e) => setH('discount', e.target.value)} />
                </Field>
                <div className="grid gap-1.5">
                    <span className="text-sm text-muted-foreground">{t('Total')}</span>
                    <span className="text-lg font-semibold">{money(total)}</span>
                </div>
                <Field
                    label={t('Paid now')}
                    htmlFor="paid_amount"
                    error={errors.paid_amount}
                    hint={editing ? t('Earlier payment of :amount stays recorded.', { amount: money(editing.paid_amount) }) : undefined}
                >
                    <Input id="paid_amount" type="number" step="0.01" min={0} value={header.paid_amount} onChange={(e) => setH('paid_amount', e.target.value)} />
                </Field>
                <Field label={t('Payment method')} htmlFor="payment_method">
                    <NativeSelect id="payment_method" value={header.payment_method} onChange={(e) => setH('payment_method', e.target.value)}>
                        {['cash', 'bkash', 'nagad', 'card', 'bank'].map((m) => (
                            <option key={m} value={m}>{t(m)}</option>
                        ))}
                    </NativeSelect>
                </Field>
                <div className="grid gap-1.5">
                    <span className="text-sm text-muted-foreground">{t('Due')}</span>
                    <span className={cn('text-lg font-semibold', due > 0 && 'text-red-600')}>{money(due)}</span>
                </div>
                <Field label={t('Note')} htmlFor="note" className="md:col-span-6">
                    <Input id="note" value={header.note} onChange={(e) => setH('note', e.target.value)} />
                </Field>
            </CardContent>
        </Card>
    );
}

PurchaseCreate.layout = {
    breadcrumbs: [
        { title: 'Purchases', href: '/purchases' },
        { title: 'New purchase', href: '/purchases/create' },
    ],
};
