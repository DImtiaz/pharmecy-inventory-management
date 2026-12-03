import { Head, router, usePage } from '@inertiajs/react';
import {
    Banknote,
    CheckCircle2,
    FileDown,
    Minus,
    Pause,
    Plus,
    Printer,
    RotateCcw,
    Trash2,
    UserPlus,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import { ControlledBadge, RxBadge } from '@/components/badges';
import { NativeSelect } from '@/components/field';
import InputError from '@/components/input-error';
import { MedicineAutocomplete } from '@/components/medicine-autocomplete';
import type { MedicineAutocompleteHandle } from '@/components/medicine-autocomplete';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatExpiry, money, num, round2 } from '@/lib/format';
import { jsonFetch } from '@/lib/http';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { MedicineSearchResult } from '@/types/models';

type PosBatch = {
    id: number;
    batch_no: string;
    expiry_date: string;
    mrp: string;
    qty_on_hand: number;
    days_to_expiry: number;
};

type DiscountType = 'percent' | 'fixed';

type CartLine = {
    key: string;
    medicine: MedicineSearchResult;
    batches: PosBatch[];
    unit: string;
    unit_qty: number;
    batch_id: number | null;
    discount_type: DiscountType;
    discount_value: string;
};

type Customer = { id: number; name: string; phone: string; due: string };

type Payments = { cash: string; bkash: string; nagad: string; card: string; baki: string };

type HeldBill = {
    id: number;
    label: string | null;
    created_at: string;
    data: BillState;
};

type BillState = {
    lines: CartLine[];
    customer: Customer | null;
    billDiscountType: DiscountType;
    billDiscountValue: string;
};

type Props = {
    maxDiscountPercent: number | null;
    nearExpiryDays: number;
    heldBills: HeldBill[];
    lastSale: { id: number; invoice_no: string; total: string; change: string; due: string } | null;
};

const emptyPayments: Payments = { cash: '', bkash: '', nagad: '', card: '', baki: '' };

function piecesPerUnit(line: CartLine): number {
    return line.medicine.units.find((u) => u.unit === line.unit)?.pieces ?? 1;
}

/** Client-side FEFO preview; the server re-does this authoritatively. */
function allocate(line: CartLine): { gross: number; short: number; used: { batch: PosBatch; qty: number }[] } {
    let need = line.unit_qty * piecesPerUnit(line);
    const ordered = line.batch_id
        ? [...line.batches.filter((b) => b.id === line.batch_id), ...line.batches.filter((b) => b.id !== line.batch_id)]
        : line.batches;
    const used: { batch: PosBatch; qty: number }[] = [];
    let gross = 0;

    for (const b of ordered) {
        if (need <= 0) {
            break;
        }

        const take = Math.min(need, b.qty_on_hand);

        if (take > 0) {
            used.push({ batch: b, qty: take });
            gross += take * num(b.mrp);
            need -= take;
        }
    }

    return { gross: round2(gross), short: Math.max(0, need), used };
}

function discountAmount(type: DiscountType, value: string, base: number): number {
    const v = num(value);

    if (v <= 0 || base <= 0) {
        return 0;
    }

    return round2(Math.min(type === 'percent' ? (base * Math.min(v, 100)) / 100 : v, base));
}

export default function Pos({ maxDiscountPercent, nearExpiryDays, heldBills, lastSale }: Props) {
    const t = useT();
    const { errors } = usePage().props as { errors: Record<string, string> };
    const searchRef = useRef<MedicineAutocompleteHandle>(null);
    const cashRef = useRef<HTMLInputElement>(null);
    const [lines, setLines] = useState<CartLine[]>([]);
    const [selected, setSelected] = useState(0);
    const [customer, setCustomer] = useState<Customer | null>(null);
    const [billDiscountType, setBillDiscountType] = useState<DiscountType>('percent');
    const [billDiscountValue, setBillDiscountValue] = useState('');
    const [payments, setPayments] = useState<Payments>(emptyPayments);
    const [heldBillId, setHeldBillId] = useState<number | null>(null);
    const [processing, setProcessing] = useState(false);
    const [controlledPending, setControlledPending] = useState<MedicineSearchResult | null>(null);
    const [showLastSale, setShowLastSale] = useState(lastSale !== null);

    useEffect(() => setShowLastSale(lastSale !== null), [lastSale]);

    const focusSearch = () => setTimeout(() => searchRef.current?.focus(), 0);

    const addLine = useCallback(async (m: MedicineSearchResult) => {
        let data: { batches: PosBatch[]; expired_qty: number };

        try {
            data = await jsonFetch(`/pos/batches/${m.id}`);
        } catch {
            toast.error(t('Could not load stock.'));

            return;
        }

        if (data.batches.length === 0) {
            toast.warning(
                data.expired_qty > 0
                    ? t(':name: only expired stock left. It cannot be sold.', { name: m.brand_name })
                    : t(':name is out of stock. Showing other brands of :generic.', { name: m.brand_name, generic: m.generic_name }),
            );
            searchRef.current?.setQuery(m.generic_name);

            return;
        }

        const defaultUnit = m.units.find((u) => u.unit === 'strip')?.unit ?? m.units[m.units.length - 1].unit;

        setLines((ls) => {
            const existing = ls.findIndex((l) => l.medicine.id === m.id && l.unit === defaultUnit && l.batch_id === null);

            if (existing >= 0) {
                setSelected(existing);

                return ls.map((l, i) => (i === existing ? { ...l, unit_qty: l.unit_qty + 1, batches: data.batches } : l));
            }

            setSelected(ls.length);

            return [
                ...ls,
                {
                    key: `${m.id}-${Date.now()}`,
                    medicine: m,
                    batches: data.batches,
                    unit: defaultUnit,
                    unit_qty: 1,
                    batch_id: null,
                    discount_type: 'percent',
                    discount_value: '',
                },
            ];
        });
        focusSearch();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const onPick = (m: MedicineSearchResult) => {
        if (m.controlled) {
            setControlledPending(m);

            return;
        }

        void addLine(m);
    };

    const update = (index: number, patch: Partial<CartLine>) =>
        setLines((ls) => ls.map((l, i) => (i === index ? { ...l, ...patch } : l)));

    const remove = (index: number) => {
        setLines((ls) => ls.filter((_, i) => i !== index));
        setSelected((s) => Math.max(0, Math.min(s, lines.length - 2)));
    };

    const computed = useMemo(
        () =>
            lines.map((l) => {
                const a = allocate(l);
                const disc = discountAmount(l.discount_type, l.discount_value, a.gross);

                return { ...a, discount: disc, net: round2(a.gross - disc) };
            }),
        [lines],
    );

    const gross = round2(computed.reduce((s, c) => s + c.gross, 0));
    const subtotal = round2(computed.reduce((s, c) => s + c.net, 0));
    const billDiscount = discountAmount(billDiscountType, billDiscountValue, subtotal);
    const total = round2(subtotal - billDiscount);
    const discountTotal = round2(gross - total);
    const received = round2(num(payments.cash) + num(payments.bkash) + num(payments.nagad) + num(payments.card) + num(payments.baki));
    const change = round2(Math.max(0, received - total));
    const remaining = round2(Math.max(0, total - received));

    const problems: string[] = [];

    computed.forEach((c, i) => {
        if (c.short > 0) {
            problems.push(t(':name: not enough stock (short :n).', { name: lines[i].medicine.brand_name, n: c.short }));
        }

        if (maxDiscountPercent !== null && c.gross > 0 && (c.discount / c.gross) * 100 > maxDiscountPercent + 0.001) {
            problems.push(t('Discount on :name is above the allowed :max%.', { name: lines[i].medicine.brand_name, max: maxDiscountPercent }));
        }
    });

    if (maxDiscountPercent !== null && gross > 0 && (discountTotal / gross) * 100 > maxDiscountPercent + 0.001) {
        problems.push(t('Total discount is above the allowed :max%.', { max: maxDiscountPercent }));
    }

    if (num(payments.baki) > 0 && !customer) {
        problems.push(t('Choose a customer for baki.'));
    }

    if (num(payments.bkash) + num(payments.nagad) + num(payments.card) + num(payments.baki) > total + 0.001) {
        problems.push(t('Only cash can give change.'));
    }

    const reset = () => {
        setLines([]);
        setCustomer(null);
        setBillDiscountValue('');
        setPayments(emptyPayments);
        setHeldBillId(null);
        setSelected(0);
        focusSearch();
    };

    const pay = () => {
        if (lines.length === 0 || processing) {
            return;
        }

        const p = { ...payments };

        if (received === 0) {
            p.cash = String(total);
        }

        const totalReceived = num(p.cash) + num(p.bkash) + num(p.nagad) + num(p.card) + num(p.baki);

        if (totalReceived + 0.001 < total) {
            toast.error(t('Payment is short by :amount.', { amount: money(total - totalReceived) }));
            cashRef.current?.focus();

            return;
        }

        if (problems.length > 0) {
            toast.error(problems[0]);

            return;
        }

        setProcessing(true);
        router.post(
            '/pos/sales',
            {
                customer_id: customer?.id ?? null,
                held_bill_id: heldBillId,
                items: lines.map((l) => ({
                    medicine_id: l.medicine.id,
                    unit: l.unit,
                    unit_qty: l.unit_qty,
                    batch_id: l.batch_id,
                    discount_type: num(l.discount_value) > 0 ? l.discount_type : null,
                    discount_value: num(l.discount_value),
                })),
                bill_discount_type: billDiscount > 0 ? billDiscountType : null,
                bill_discount_value: num(billDiscountValue),
                payments: (Object.keys(p) as (keyof Payments)[])
                    .filter((k) => num(p[k]) > 0)
                    .map((k) => ({ method: k, amount: num(p[k]) })),
            },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    if (!(page.props.errors && Object.keys(page.props.errors).length > 0)) {
                        reset();
                    }
                },
                onFinish: () => setProcessing(false),
            },
        );
    };

    const hold = () => {
        if (lines.length === 0) {
            return;
        }

        const data: BillState = { lines, customer, billDiscountType, billDiscountValue };
        router.post(
            '/pos/held',
            {
                label: customer ? customer.name : `${t('Bill')} ${new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`,
                data,
            },
            { onSuccess: () => reset() },
        );

        if (heldBillId) {
            router.delete(`/pos/held/${heldBillId}`, { preserveState: true });
        }
    };

    const resume = (h: HeldBill) => {
        if (lines.length > 0 && !window.confirm(t('Discard the current bill and resume the held one?'))) {
            return;
        }

        setLines(h.data.lines);
        setCustomer(h.data.customer);
        setBillDiscountType(h.data.billDiscountType);
        setBillDiscountValue(h.data.billDiscountValue);
        setPayments(emptyPayments);
        setHeldBillId(h.id);
        setSelected(0);
        // Refresh batches (stock may have changed while held).
        h.data.lines.forEach((l, i) => {
            void jsonFetch<{ batches: PosBatch[] }>(`/pos/batches/${l.medicine.id}`).then((d) => update(i, { batches: d.batches }));
        });
        focusSearch();
    };

    // Keyboard shortcuts.
    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            const target = e.target as HTMLElement;
            const inSearch = target.dataset?.test === 'medicine-search';
            const inOtherInput = !inSearch && ['INPUT', 'SELECT', 'TEXTAREA'].includes(target.tagName);
            const searchEmpty = searchRef.current?.isEmpty() ?? true;

            if (e.key === 'F2') {
                e.preventDefault();
                searchRef.current?.focus();
            } else if (e.key === 'F4') {
                e.preventDefault();
                hold();
            } else if (e.key === 'F8') {
                e.preventDefault();
                reset();
            } else if (e.key === 'F9') {
                e.preventDefault();

                if (document.activeElement === cashRef.current) {
                    pay();
                } else {
                    cashRef.current?.focus();
                    cashRef.current?.select();
                }
            } else if (e.key === 'F7' && lastSale) {
                e.preventDefault();
                window.open(`/sales/${lastSale.id}/receipt`, '_blank');
            } else if (!inOtherInput && (!inSearch || searchEmpty) && lines.length > 0) {
                if (e.key === '+' || e.key === '=') {
                    e.preventDefault();
                    update(selected, { unit_qty: (lines[selected]?.unit_qty ?? 0) + 1 });
                } else if (e.key === '-') {
                    e.preventDefault();
                    update(selected, { unit_qty: Math.max(1, (lines[selected]?.unit_qty ?? 1) - 1) });
                } else if (e.key === 'Delete') {
                    e.preventDefault();
                    remove(selected);
                } else if (e.key === 'ArrowUp' && e.altKey) {
                    e.preventDefault();
                    setSelected((s) => Math.max(0, s - 1));
                } else if (e.key === 'ArrowDown' && e.altKey) {
                    e.preventDefault();
                    setSelected((s) => Math.min(lines.length - 1, s + 1));
                }
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    });

    return (
        <>
            <Head title={t('POS')} />
            <div className="grid h-full grid-cols-1 gap-3 p-3 lg:grid-cols-[1fr_380px]">
                {/* Cart */}
                <section className="flex min-h-0 flex-col gap-3">
                    <MedicineAutocomplete ref={searchRef} onSelect={onPick} autoFocus />

                    {showLastSale && lastSale && (
                        <div className="flex flex-wrap items-center gap-3 rounded-md border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm dark:bg-emerald-950/40">
                            <CheckCircle2 className="size-5 text-emerald-600" />
                            <span>
                                {t('Sale :no saved.', { no: lastSale.invoice_no })} {t('Total')} <b>{money(lastSale.total)}</b>
                                {num(lastSale.change) > 0 && (
                                    <>
                                        {' '}· {t('Change')} <b className="text-lg">{money(lastSale.change)}</b>
                                    </>
                                )}
                                {num(lastSale.due) > 0 && <> · {t('Baki')} {money(lastSale.due)}</>}
                            </span>
                            <Button size="sm" variant="outline" onClick={() => window.open(`/sales/${lastSale.id}/receipt`, '_blank')}>
                                <Printer /> {t('Receipt')} (F7)
                            </Button>
                            <Button size="sm" variant="outline" asChild>
                                <a href={`/sales/${lastSale.id}/pdf`} target="_blank" rel="noreferrer">
                                    <FileDown /> A5 PDF
                                </a>
                            </Button>
                            <Button size="icon" variant="ghost" className="ml-auto size-7" onClick={() => setShowLastSale(false)} aria-label={t('Close')}>
                                <X />
                            </Button>
                        </div>
                    )}

                    <div className="min-h-0 flex-1 overflow-y-auto rounded-md border bg-background">
                        {lines.length === 0 ? (
                            <div className="flex h-full flex-col items-center justify-center gap-2 p-8 text-center text-muted-foreground">
                                <p>{t('Scan a barcode or type a medicine name, then press Enter.')}</p>
                                <p className="text-xs">{t('Search a generic name to see all brands of it.')}</p>
                            </div>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="sticky top-0 z-10 bg-muted text-left text-xs text-muted-foreground">
                                    <tr>
                                        <th className="p-2">#</th>
                                        <th className="p-2">{t('Medicine')}</th>
                                        <th className="p-2">{t('Unit')}</th>
                                        <th className="p-2">{t('Qty')}</th>
                                        <th className="p-2 text-right">{t('Price')}</th>
                                        <th className="p-2">{t('Discount')}</th>
                                        <th className="p-2 text-right">{t('Total')}</th>
                                        <th />
                                    </tr>
                                </thead>
                                <tbody>
                                    {lines.map((l, i) => {
                                        const c = computed[i];
                                        const firstBatch = c.used[0]?.batch;

                                        return (
                                            <tr
                                                key={l.key}
                                                onClick={() => setSelected(i)}
                                                className={cn(
                                                    'border-b align-top',
                                                    i === selected && 'bg-emerald-50 dark:bg-emerald-950/30',
                                                    c.short > 0 && 'bg-red-50 dark:bg-red-950/30',
                                                )}
                                            >
                                                <td className="p-2 text-muted-foreground">{i + 1}</td>
                                                <td className="p-2">
                                                    <div className="flex flex-wrap items-center gap-1 font-medium">
                                                        {l.medicine.brand_name} <span className="text-muted-foreground">{l.medicine.strength}</span>
                                                        {l.medicine.prescription_required && <RxBadge />}
                                                        {l.medicine.controlled && <ControlledBadge />}
                                                        {c.used.some((u) => u.batch.days_to_expiry <= nearExpiryDays) && (
                                                            <Badge className="bg-amber-400 text-[10px] text-black hover:bg-amber-400">
                                                                {t('Near expiry')}
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <div className="flex flex-wrap items-center gap-1 text-xs text-muted-foreground">
                                                        <NativeSelect
                                                            className="h-6 w-auto py-0 text-xs"
                                                            value={l.batch_id ?? ''}
                                                            onChange={(e) => update(i, { batch_id: e.target.value ? Number(e.target.value) : null })}
                                                            aria-label={t('Batch')}
                                                        >
                                                            <option value="">FEFO {firstBatch ? `(${firstBatch.batch_no} · ${formatExpiry(firstBatch.expiry_date)})` : ''}</option>
                                                            {l.batches.map((b) => (
                                                                <option key={b.id} value={b.id}>
                                                                    {b.batch_no} · {formatExpiry(b.expiry_date)} · {b.qty_on_hand} · {money(b.mrp)}
                                                                </option>
                                                            ))}
                                                        </NativeSelect>
                                                        {c.used.length > 1 && <span>{t('from :n batches', { n: c.used.length })}</span>}
                                                        {c.short > 0 && <span className="font-medium text-red-600">{t('Short by :n', { n: c.short })}</span>}
                                                    </div>
                                                </td>
                                                <td className="p-2">
                                                    <NativeSelect className="h-8 w-24" value={l.unit} onChange={(e) => update(i, { unit: e.target.value })}>
                                                        {l.medicine.units.map((u) => (
                                                            <option key={u.unit} value={u.unit}>
                                                                {u.unit === 'piece' ? l.medicine.piece_label : t(u.unit)}
                                                            </option>
                                                        ))}
                                                    </NativeSelect>
                                                </td>
                                                <td className="p-2">
                                                    <div className="flex items-center gap-1">
                                                        <Button size="icon" variant="outline" className="size-7" onClick={() => update(i, { unit_qty: Math.max(1, l.unit_qty - 1) })} aria-label="−">
                                                            <Minus />
                                                        </Button>
                                                        <Input
                                                            className="h-8 w-14 text-center"
                                                            type="number"
                                                            min={1}
                                                            value={l.unit_qty}
                                                            onChange={(e) => update(i, { unit_qty: Math.max(1, Math.floor(num(e.target.value))) })}
                                                        />
                                                        <Button size="icon" variant="outline" className="size-7" onClick={() => update(i, { unit_qty: l.unit_qty + 1 })} aria-label="+">
                                                            <Plus />
                                                        </Button>
                                                    </div>
                                                </td>
                                                <td className="p-2 text-right">{money(c.gross / Math.max(1, l.unit_qty))}</td>
                                                <td className="p-2">
                                                    <div className="flex items-center gap-1">
                                                        <Input
                                                            className="h-8 w-16"
                                                            type="number"
                                                            min={0}
                                                            step="0.01"
                                                            value={l.discount_value}
                                                            onChange={(e) => update(i, { discount_value: e.target.value })}
                                                            aria-label={t('Discount')}
                                                        />
                                                        <NativeSelect
                                                            className="h-8 w-14 px-1"
                                                            value={l.discount_type}
                                                            onChange={(e) => update(i, { discount_type: e.target.value as DiscountType })}
                                                        >
                                                            <option value="percent">%</option>
                                                            <option value="fixed">৳</option>
                                                        </NativeSelect>
                                                    </div>
                                                </td>
                                                <td className="p-2 text-right font-medium">{money(c.net)}</td>
                                                <td className="p-2">
                                                    <Button size="icon" variant="ghost" className="size-7" onClick={() => remove(i)} aria-label={t('Remove')}>
                                                        <Trash2 />
                                                    </Button>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        )}
                    </div>

                    {heldBills.length > 0 && (
                        <div className="flex flex-wrap items-center gap-2 text-sm">
                            <span className="text-muted-foreground">{t('Held bills')}:</span>
                            {heldBills.map((h) => (
                                <span key={h.id} className="flex items-center rounded-md border bg-background">
                                    <button type="button" className="px-2 py-1 hover:bg-muted" onClick={() => resume(h)}>
                                        <RotateCcw className="mr-1 inline size-3" />
                                        {h.label} ({h.data.lines.length})
                                    </button>
                                    <button
                                        type="button"
                                        className="border-l px-1.5 py-1 text-muted-foreground hover:bg-muted"
                                        onClick={() => router.delete(`/pos/held/${h.id}`)}
                                        aria-label={t('Delete')}
                                    >
                                        <X className="size-3" />
                                    </button>
                                </span>
                            ))}
                        </div>
                    )}
                </section>

                {/* Checkout */}
                <aside className="flex min-h-0 flex-col gap-3 overflow-y-auto rounded-md border bg-background p-3">
                    <CustomerPicker customer={customer} onChange={setCustomer} />

                    <div className="space-y-1 text-sm">
                        <Row label={t('Items total (MRP)')} value={money(gross)} />
                        <Row label={t('Line discounts')} value={`− ${money(round2(gross - subtotal))}`} />
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-muted-foreground">{t('Bill discount')}</span>
                            <div className="flex items-center gap-1">
                                <Input
                                    className="h-8 w-20"
                                    type="number"
                                    min={0}
                                    step="0.01"
                                    value={billDiscountValue}
                                    onChange={(e) => setBillDiscountValue(e.target.value)}
                                />
                                <NativeSelect className="h-8 w-14 px-1" value={billDiscountType} onChange={(e) => setBillDiscountType(e.target.value as DiscountType)}>
                                    <option value="percent">%</option>
                                    <option value="fixed">৳</option>
                                </NativeSelect>
                            </div>
                        </div>
                        {maxDiscountPercent !== null && (
                            <p className="text-right text-xs text-muted-foreground">{t('Max discount :n%', { n: maxDiscountPercent })}</p>
                        )}
                    </div>

                    <div className="rounded-md bg-emerald-600 p-3 text-white">
                        <div className="text-xs opacity-80">{t('Total')}</div>
                        <div className="text-3xl font-semibold" data-test="pos-total">{money(total)}</div>
                    </div>

                    <div className="grid grid-cols-2 gap-2">
                        {(['cash', 'bkash', 'nagad', 'card'] as const).map((m) => (
                            <div key={m} className="grid gap-1">
                                <Label htmlFor={`pay-${m}`} className="text-xs">
                                    {t(m === 'bkash' ? 'bKash' : m === 'nagad' ? 'Nagad' : m === 'card' ? 'Card' : 'Cash')}
                                    {m === 'cash' && ' (F9)'}
                                </Label>
                                <Input
                                    id={`pay-${m}`}
                                    ref={m === 'cash' ? cashRef : undefined}
                                    type="number"
                                    min={0}
                                    step="0.01"
                                    value={payments[m]}
                                    placeholder={m === 'cash' && received === 0 ? String(total) : ''}
                                    onChange={(e) => setPayments((p) => ({ ...p, [m]: e.target.value }))}
                                    onKeyDown={(e) => e.key === 'Enter' && pay()}
                                />
                            </div>
                        ))}
                        <div className="col-span-2 grid gap-1">
                            <Label htmlFor="pay-baki" className="text-xs">
                                {t('Baki')} {!customer && <span className="text-muted-foreground">({t('needs a customer')})</span>}
                            </Label>
                            <div className="flex gap-1">
                                <Input
                                    id="pay-baki"
                                    type="number"
                                    min={0}
                                    step="0.01"
                                    disabled={!customer}
                                    value={payments.baki}
                                    onChange={(e) => setPayments((p) => ({ ...p, baki: e.target.value }))}
                                    onKeyDown={(e) => e.key === 'Enter' && pay()}
                                />
                                <Button
                                    variant="outline"
                                    disabled={!customer || remaining <= 0}
                                    onClick={() => setPayments((p) => ({ ...p, baki: String(round2(num(p.baki) + remaining)) }))}
                                >
                                    {t('Rest as baki')}
                                </Button>
                            </div>
                        </div>
                    </div>

                    <div className="space-y-1 text-sm">
                        <Row label={t('Received')} value={money(received)} />
                        {change > 0 && <Row label={t('Change')} value={money(change)} strong />}
                        {remaining > 0 && received > 0 && <Row label={t('Still to pay')} value={money(remaining)} danger />}
                    </div>

                    {problems.length > 0 && (
                        <ul className="space-y-1 text-xs text-red-600">
                            {problems.map((p) => (
                                <li key={p}>{p}</li>
                            ))}
                        </ul>
                    )}
                    <InputError message={errors.general} />

                    <div className="mt-auto grid grid-cols-3 gap-2">
                        <Button variant="outline" onClick={hold} disabled={lines.length === 0}>
                            <Pause /> F4
                        </Button>
                        <Button variant="outline" onClick={reset}>
                            <X /> F8
                        </Button>
                        <Button onClick={pay} disabled={lines.length === 0 || processing || problems.length > 0} data-test="pay-button">
                            <Banknote /> F9
                        </Button>
                    </div>
                </aside>
            </div>

            <Dialog open={controlledPending !== null} onOpenChange={(o) => !o && setControlledPending(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('Controlled drug')}</DialogTitle>
                        <DialogDescription>
                            {t(':name is a controlled (narcotic/psychotropic) medicine. Make sure the sale follows the rules.', {
                                name: controlledPending?.brand_name ?? '',
                            })}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setControlledPending(null)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            autoFocus
                            onClick={() => {
                                if (controlledPending) {
                                    void addLine(controlledPending);
                                }

                                setControlledPending(null);
                            }}
                        >
                            {t('Add to bill')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function Row({ label, value, strong, danger }: { label: string; value: string; strong?: boolean; danger?: boolean }) {
    return (
        <div className="flex justify-between">
            <span className="text-muted-foreground">{label}</span>
            <span className={cn(strong && 'text-lg font-semibold text-emerald-700 dark:text-emerald-400', danger && 'font-semibold text-red-600')}>
                {value}
            </span>
        </div>
    );
}

function CustomerPicker({ customer, onChange }: { customer: Customer | null; onChange: (c: Customer | null) => void }) {
    const t = useT();
    const [q, setQ] = useState('');
    const [results, setResults] = useState<Customer[]>([]);
    const [adding, setAdding] = useState(false);
    const [form, setForm] = useState({ name: '', phone: '', address: '' });
    const [formError, setFormError] = useState<string | null>(null);

    useEffect(() => {
        if (q.trim().length < 2) {
            setResults([]);

            return;
        }

        const id = setTimeout(() => {
            void jsonFetch<Customer[]>(`/pos/customers?q=${encodeURIComponent(q.trim())}`).then(setResults).catch(() => setResults([]));
        }, 200);

        return () => clearTimeout(id);
    }, [q]);

    const create = async () => {
        setFormError(null);

        try {
            const c = await jsonFetch<Customer>('/pos/customers', { method: 'POST', body: form });
            onChange(c);
            setAdding(false);
            setForm({ name: '', phone: '', address: '' });
        } catch {
            setFormError(t('Check the name and phone (01XXXXXXXXX, not already used).'));
        }
    };

    if (customer) {
        return (
            <div className="flex items-center justify-between rounded-md border p-2 text-sm">
                <div>
                    <div className="font-medium">{customer.name}</div>
                    <div className="text-xs text-muted-foreground">
                        {customer.phone}
                        {num(customer.due) > 0 && <span className="text-red-600"> · {t('Baki')} {money(customer.due)}</span>}
                    </div>
                </div>
                <Button size="icon" variant="ghost" onClick={() => onChange(null)} aria-label={t('Remove')}>
                    <X />
                </Button>
            </div>
        );
    }

    return (
        <div className="relative">
            <div className="flex gap-1">
                <Input placeholder={t('Customer phone or name (optional)')} value={q} onChange={(e) => setQ(e.target.value)} />
                <Button size="icon" variant="outline" onClick={() => setAdding(true)} aria-label={t('New customer')}>
                    <UserPlus />
                </Button>
            </div>
            {results.length > 0 && (
                <div className="absolute z-20 mt-1 w-full rounded-md border bg-popover shadow">
                    {results.map((c) => (
                        <button
                            type="button"
                            key={c.id}
                            className="flex w-full justify-between px-3 py-2 text-left text-sm hover:bg-accent"
                            onClick={() => {
                                onChange(c);
                                setQ('');
                                setResults([]);
                            }}
                        >
                            <span>
                                {c.name} <span className="text-muted-foreground">{c.phone}</span>
                            </span>
                            {num(c.due) > 0 && <span className="text-xs text-red-600">{money(c.due)}</span>}
                        </button>
                    ))}
                </div>
            )}
            <Dialog open={adding} onOpenChange={setAdding}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('New customer')}</DialogTitle>
                    </DialogHeader>
                    <div className="grid gap-3">
                        <Input placeholder={t('Name')} value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} autoFocus />
                        <Input
                            placeholder="01XXXXXXXXX"
                            inputMode="numeric"
                            maxLength={11}
                            value={form.phone}
                            onChange={(e) => setForm({ ...form, phone: e.target.value.replace(/\D/g, '') })}
                        />
                        <Input placeholder={t('Address')} value={form.address} onChange={(e) => setForm({ ...form, address: e.target.value })} />
                        {formError && <p className="text-sm text-red-600">{formError}</p>}
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setAdding(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button onClick={create}>{t('Save')}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
