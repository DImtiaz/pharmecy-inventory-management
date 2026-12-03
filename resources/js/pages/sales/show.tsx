import { Head, Link, router, usePage } from '@inertiajs/react';
import { FileDown, Printer, Undo2, XCircle } from 'lucide-react';
import { StatusBadge } from '@/components/badges';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Page, PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDate, formatDateTime, formatExpiry, money, num } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Sale = {
    id: number;
    invoice_no: string;
    sold_at: string;
    customer: { id: number; name: string; phone: string } | null;
    user: string | null;
    subtotal: string;
    discount_total: string;
    total: string;
    paid_amount: string;
    change_amount: string;
    due_amount: string;
    status: string;
    voided_at: string | null;
    voided_by: string | null;
    void_reason: string | null;
    profit: string | null;
    items: {
        id: number;
        medicine_id: number;
        medicine: string;
        unit: string;
        unit_qty: number;
        quantity: number;
        quantity_text: string;
        returned_qty: number;
        mrp: string;
        gross: string;
        discount_amount: string;
        line_total: string;
        batches: { batch_no: string; expiry_date: string; quantity: number }[];
    }[];
    payments: { method: string; amount: string; reference: string | null }[];
    returns: { id: number; return_no: string; date: string; total: string; refund_method: string; user: string | null }[];
};

export default function SaleShow({ sale: s }: { sale: Sale }) {
    const t = useT();
    const { auth } = usePage().props;
    const voided = s.status === 'voided';
    const returnable = !voided && s.items.some((i) => i.quantity > i.returned_qty);

    return (
        <Page>
            <Head title={s.invoice_no} />
            <PageHeader
                title={`${t('Invoice')} ${s.invoice_no}`}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        {formatDateTime(s.sold_at)} · {t('Salesman')}: {s.user}
                        {s.customer && (
                            <>
                                {' '}· <Link className="underline" href={`/customers/${s.customer.id}`}>{s.customer.name} ({s.customer.phone})</Link>
                            </>
                        )}
                        <StatusBadge status={s.status} />
                    </span>
                }
                actions={
                    <>
                        <Button variant="outline" onClick={() => window.open(`/sales/${s.id}/receipt`, '_blank')}>
                            <Printer /> {t('Receipt')}
                        </Button>
                        <Button variant="outline" asChild>
                            <a href={`/sales/${s.id}/pdf`} target="_blank" rel="noreferrer"><FileDown /> A5 PDF</a>
                        </Button>
                        {returnable && (
                            <Button variant="outline" asChild>
                                <Link href={`/sales/${s.id}/return`}><Undo2 /> {t('Return')}</Link>
                            </Button>
                        )}
                        {auth.isOwner && !voided && s.returns.length === 0 && (
                            <ConfirmDialog
                                title={t('Void this sale?')}
                                description={t('All items go back to stock in the same batches.')}
                                reasonLabel={t('Reason')}
                                confirmLabel={t('Void')}
                                trigger={<Button variant="destructive"><XCircle /> {t('Void')}</Button>}
                                onConfirm={(reason) => router.post(`/sales/${s.id}/void`, { reason })}
                            />
                        )}
                    </>
                }
            />
            {voided && (
                <Alert variant="destructive">
                    <AlertTitle>{t('Voided')} {formatDateTime(s.voided_at)} · {s.voided_by}</AlertTitle>
                    <AlertDescription>{s.void_reason}</AlertDescription>
                </Alert>
            )}
            <Card>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Medicine')}</TableHead>
                                <TableHead>{t('Qty')}</TableHead>
                                <TableHead>{t('Batch')}</TableHead>
                                <TableHead className="text-right">{t('MRP')}</TableHead>
                                <TableHead className="text-right">{t('Discount')}</TableHead>
                                <TableHead className="text-right">{t('Total')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {s.items.map((i) => (
                                <TableRow key={i.id}>
                                    <TableCell><Link className="underline" href={`/medicines/${i.medicine_id}`}>{i.medicine}</Link></TableCell>
                                    <TableCell>
                                        {i.unit_qty} {t(i.unit)}
                                        <div className="text-xs text-muted-foreground">{i.quantity_text}</div>
                                        {i.returned_qty > 0 && <div className="text-xs text-amber-600">{t('Returned')}: {i.returned_qty}</div>}
                                    </TableCell>
                                    <TableCell className="text-xs">
                                        {i.batches.map((b) => (
                                            <div key={b.batch_no}>{b.batch_no} · {formatExpiry(b.expiry_date)} · {b.quantity}</div>
                                        ))}
                                    </TableCell>
                                    <TableCell className="text-right">{money(i.mrp)}</TableCell>
                                    <TableCell className="text-right">{num(i.discount_amount) > 0 ? money(i.discount_amount) : '—'}</TableCell>
                                    <TableCell className="text-right">{money(i.line_total)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                        <TableFooter>
                            <TableRow><TableCell colSpan={5} className="text-right">{t('Discount')}</TableCell><TableCell className="text-right">{money(s.discount_total)}</TableCell></TableRow>
                            <TableRow><TableCell colSpan={5} className="text-right font-semibold">{t('Total')}</TableCell><TableCell className="text-right font-semibold">{money(s.total)}</TableCell></TableRow>
                            {s.payments.map((p) => (
                                <TableRow key={p.method}><TableCell colSpan={5} className="text-right">{t(p.method)}</TableCell><TableCell className="text-right">{money(p.amount)}</TableCell></TableRow>
                            ))}
                            {num(s.change_amount) > 0 && (
                                <TableRow><TableCell colSpan={5} className="text-right">{t('Change')}</TableCell><TableCell className="text-right">{money(s.change_amount)}</TableCell></TableRow>
                            )}
                            {s.profit !== null && (
                                <TableRow><TableCell colSpan={5} className="text-right text-emerald-700">{t('Profit')}</TableCell><TableCell className="text-right text-emerald-700">{money(s.profit)}</TableCell></TableRow>
                            )}
                        </TableFooter>
                    </Table>
                </CardContent>
            </Card>
            {s.returns.length > 0 && (
                <Card>
                    <CardHeader><CardTitle>{t('Returns')}</CardTitle></CardHeader>
                    <CardContent>
                        <Table>
                            <TableBody>
                                {s.returns.map((r) => (
                                    <TableRow key={r.id}>
                                        <TableCell><Link className="underline" href={`/customer-returns/${r.id}`}>{r.return_no}</Link></TableCell>
                                        <TableCell>{formatDate(r.date)}</TableCell>
                                        <TableCell>{t(r.refund_method === 'cash' ? 'Cash refund' : 'Adjusted against baki')}</TableCell>
                                        <TableCell>{r.user}</TableCell>
                                        <TableCell className="text-right">{money(r.total)}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            )}
        </Page>
    );
}

SaleShow.layout = {
    breadcrumbs: [{ title: 'Sales', href: '/sales' }],
};
