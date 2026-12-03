import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { NativeSelect } from '@/components/field';
import InputError from '@/components/input-error';
import { Page, PageHeader } from '@/components/page-header';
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
import { formatDateTime, money, num, round2 } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Item = {
    id: number;
    medicine: string;
    piece_label: string;
    sold_text: string;
    quantity: number;
    returnable: number;
    unit_price: string;
};

type Props = {
    sale: {
        id: number;
        invoice_no: string;
        sold_at: string;
        customer: { id: number; name: string; due: string } | null;
        items: Item[];
    };
};

export default function CustomerReturnCreate({ sale }: Props) {
    const t = useT();
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [qty, setQty] = useState<Record<number, string>>({});
    const [damaged, setDamaged] = useState<Record<number, boolean>>({});
    const [refund, setRefund] = useState<'cash' | 'baki_adjust'>('cash');
    const [note, setNote] = useState('');
    const [processing, setProcessing] = useState(false);

    const total = round2(sale.items.reduce((s, i) => s + Math.min(num(qty[i.id]), i.returnable) * num(i.unit_price), 0));
    const anyOver = sale.items.some((i) => num(qty[i.id]) > i.returnable);

    const submit = () => {
        setProcessing(true);
        router.post(
            `/sales/${sale.id}/return`,
            {
                refund_method: refund,
                note,
                items: sale.items.map((i) => ({ sale_item_id: i.id, quantity: Math.floor(num(qty[i.id])), damaged: !!damaged[i.id] })),
            },
            { onFinish: () => setProcessing(false) },
        );
    };

    return (
        <Page>
            <Head title={t('Customer return')} />
            <PageHeader
                title={`${t('Return items from')} ${sale.invoice_no}`}
                description={`${formatDateTime(sale.sold_at)}${sale.customer ? ` · ${sale.customer.name}` : ''}`}
            />
            <Card>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Medicine')}</TableHead>
                                <TableHead>{t('Sold')}</TableHead>
                                <TableHead>{t('Can return')}</TableHead>
                                <TableHead>{t('Return qty (pieces)')}</TableHead>
                                <TableHead>{t('Damaged')}</TableHead>
                                <TableHead className="text-right">{t('Refund')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {sale.items.map((i) => (
                                <TableRow key={i.id}>
                                    <TableCell>{i.medicine}</TableCell>
                                    <TableCell>{i.sold_text}</TableCell>
                                    <TableCell>{i.returnable} {i.piece_label}</TableCell>
                                    <TableCell>
                                        <Input
                                            className="w-24"
                                            type="number"
                                            min={0}
                                            max={i.returnable}
                                            disabled={i.returnable === 0}
                                            value={qty[i.id] ?? ''}
                                            onChange={(e) => setQty({ ...qty, [i.id]: e.target.value })}
                                        />
                                        {num(qty[i.id]) > i.returnable && <p className="text-xs text-red-600">{t('Too many')}</p>}
                                    </TableCell>
                                    <TableCell>
                                        <Checkbox checked={!!damaged[i.id]} onCheckedChange={(c) => setDamaged({ ...damaged, [i.id]: c === true })} aria-label={t('Damaged')} />
                                    </TableCell>
                                    <TableCell className="text-right">{money(Math.min(num(qty[i.id]), i.returnable) * num(i.unit_price))}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    <p className="mt-2 text-xs text-muted-foreground">
                        {t('Stock goes back to the same batch. Items marked damaged are written off instead.')}
                    </p>
                </CardContent>
            </Card>
            <Card className="max-w-xl">
                <CardContent className="grid gap-4">
                    <div className="grid gap-1.5">
                        <Label htmlFor="refund">{t('Refund method')}</Label>
                        <NativeSelect id="refund" value={refund} onChange={(e) => setRefund(e.target.value as 'cash' | 'baki_adjust')}>
                            <option value="cash">{t('Cash refund')}</option>
                            {sale.customer && num(sale.customer.due) > 0 && (
                                <option value="baki_adjust">
                                    {t('Adjust against baki')} ({money(sale.customer.due)})
                                </option>
                            )}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="note">{t('Note')}</Label>
                        <Input id="note" value={note} onChange={(e) => setNote(e.target.value)} />
                    </div>
                    <div className="flex items-center justify-between">
                        <span className="text-lg font-semibold">{t('Refund')}: {money(total)}</span>
                        <div className="flex gap-2">
                            <Button variant="outline" asChild>
                                <Link href={`/sales/${sale.id}`}>{t('Cancel')}</Link>
                            </Button>
                            <Button disabled={total <= 0 || anyOver || processing} onClick={submit}>
                                {t('Save return')}
                            </Button>
                        </div>
                    </div>
                    <InputError message={errors.general} />
                </CardContent>
            </Card>
        </Page>
    );
}

CustomerReturnCreate.layout = {
    breadcrumbs: [{ title: 'Customer returns', href: '/customer-returns' }],
};
