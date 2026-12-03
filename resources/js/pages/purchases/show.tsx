import { Head, Link, router } from '@inertiajs/react';
import { FileDown, ImageIcon, Pencil, Undo2 } from 'lucide-react';
import { StatusBadge } from '@/components/badges';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Page, PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDate, formatDateTime, formatExpiry, money } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Purchase = {
    id: number;
    purchase_no: string;
    supplier: { id: number; name: string; phone: string | null } | null;
    supplier_invoice_no: string | null;
    date: string;
    subtotal: string;
    discount: string;
    total: string;
    paid_amount: string;
    note: string | null;
    status: string;
    user: string | null;
    created_at: string;
    voided_at: string | null;
    voided_by: string | null;
    void_reason: string | null;
    has_photo: boolean;
    replaces: { id: number; purchase_no: string } | null;
    replaced_by: { id: number; purchase_no: string } | null;
    items: {
        id: number;
        medicine_id: number;
        medicine: string;
        batch_no: string;
        expiry_date: string;
        pack_unit: string;
        pack_qty: number;
        bonus_qty: number;
        quantity_text: string;
        pack_price: string;
        unit_cost: string;
        mrp: string;
        line_total: string;
    }[];
    payments: { id: number; amount: string; method: string; date: string }[];
};

export default function PurchaseShow({ purchase: p }: { purchase: Purchase }) {
    const t = useT();
    const voided = p.status === 'voided';

    return (
        <Page>
            <Head title={p.purchase_no} />
            <PageHeader
                title={`${t('Purchase')} ${p.purchase_no}`}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        {formatDate(p.date)} ·{' '}
                        {p.supplier && (
                            <Link className="underline" href={`/suppliers/${p.supplier.id}`}>{p.supplier.name}</Link>
                        )}
                        {p.supplier_invoice_no && ` · ${t('Invoice')} ${p.supplier_invoice_no}`} · {t('Entered by')} {p.user}
                        <StatusBadge status={p.status} />
                    </span>
                }
                actions={
                    <>
                        <Button variant="outline" asChild>
                            <a href={`/purchases/${p.id}/pdf`} target="_blank" rel="noreferrer"><FileDown /> PDF</a>
                        </Button>
                        {p.has_photo && (
                            <Button variant="outline" asChild>
                                <a href={`/purchases/${p.id}/photo`} target="_blank" rel="noreferrer"><ImageIcon /> {t('Invoice photo')}</a>
                            </Button>
                        )}
                        {!voided && (
                            <>
                                <Button variant="outline" asChild>
                                    <Link href={`/purchases/${p.id}/edit`}><Pencil /> {t('Edit')}</Link>
                                </Button>
                                <ConfirmDialog
                                    title={t('Void this purchase?')}
                                    description={t('All stock from this purchase will be reversed. Not possible if some of it was already sold.')}
                                    reasonLabel={t('Reason')}
                                    confirmLabel={t('Void')}
                                    trigger={<Button variant="destructive"><Undo2 /> {t('Void')}</Button>}
                                    onConfirm={(reason) => router.post(`/purchases/${p.id}/void`, { reason })}
                                />
                            </>
                        )}
                    </>
                }
            />
            {voided && (
                <Alert variant="destructive">
                    <AlertTitle>{t('Voided')} {formatDateTime(p.voided_at)} · {p.voided_by}</AlertTitle>
                    <AlertDescription>
                        {p.void_reason}
                        {p.replaced_by && (
                            <> · {t('Corrected entry')}: <Link className="underline" href={`/purchases/${p.replaced_by.id}`}>{p.replaced_by.purchase_no}</Link></>
                        )}
                    </AlertDescription>
                </Alert>
            )}
            {p.replaces && (
                <p className="text-sm text-muted-foreground">
                    {t('Corrects')} <Link className="underline" href={`/purchases/${p.replaces.id}`}>{p.replaces.purchase_no}</Link>
                </p>
            )}
            <Card>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Medicine')}</TableHead>
                                <TableHead>{t('Batch no')}</TableHead>
                                <TableHead>{t('Expiry')}</TableHead>
                                <TableHead>{t('Quantity')}</TableHead>
                                <TableHead className="text-right">{t('Price / unit')}</TableHead>
                                <TableHead className="text-right">{t('Cost / piece')}</TableHead>
                                <TableHead className="text-right">{t('MRP / piece')}</TableHead>
                                <TableHead className="text-right">{t('Total')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {p.items.map((i) => (
                                <TableRow key={i.id}>
                                    <TableCell><Link className="underline" href={`/medicines/${i.medicine_id}`}>{i.medicine}</Link></TableCell>
                                    <TableCell>{i.batch_no}</TableCell>
                                    <TableCell>{formatExpiry(i.expiry_date)}</TableCell>
                                    <TableCell>
                                        {i.pack_qty} {t(i.pack_unit)}
                                        {i.bonus_qty > 0 && ` + ${i.bonus_qty} ${t('bonus')}`}
                                        <div className="text-xs text-muted-foreground">{i.quantity_text}</div>
                                    </TableCell>
                                    <TableCell className="text-right">{money(i.pack_price)}</TableCell>
                                    <TableCell className="text-right">{money(i.unit_cost)}</TableCell>
                                    <TableCell className="text-right">{money(i.mrp)}</TableCell>
                                    <TableCell className="text-right">{money(i.line_total)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                        <TableFooter>
                            <TableRow><TableCell colSpan={7} className="text-right">{t('Subtotal')}</TableCell><TableCell className="text-right">{money(p.subtotal)}</TableCell></TableRow>
                            <TableRow><TableCell colSpan={7} className="text-right">{t('Discount')}</TableCell><TableCell className="text-right">− {money(p.discount)}</TableCell></TableRow>
                            <TableRow><TableCell colSpan={7} className="text-right font-semibold">{t('Total')}</TableCell><TableCell className="text-right font-semibold">{money(p.total)}</TableCell></TableRow>
                            <TableRow><TableCell colSpan={7} className="text-right">{t('Paid with purchase')}</TableCell><TableCell className="text-right">{money(p.paid_amount)}</TableCell></TableRow>
                        </TableFooter>
                    </Table>
                    {p.note && <p className="mt-4 text-sm text-muted-foreground">{t('Note')}: {p.note}</p>}
                </CardContent>
            </Card>
        </Page>
    );
}

PurchaseShow.layout = {
    breadcrumbs: [{ title: 'Purchases', href: '/purchases' }],
};
