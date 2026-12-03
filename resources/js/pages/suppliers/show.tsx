import { Head, Link, router } from '@inertiajs/react';
import { Banknote, Pencil, Printer, Trash2 } from 'lucide-react';
import { StatusBadge } from '@/components/badges';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Page, PageHeader } from '@/components/page-header';
import { PaymentDialog } from '@/components/payment-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDate, money, num } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { SupplierRow } from '@/types/models';

type Props = {
    supplier: SupplierRow & { notes: string | null; opening_due: string };
    purchases: { id: number; purchase_no: string; supplier_invoice_no: string | null; date: string; total: string; status: string }[];
    payments: { id: number; date: string; amount: string; method: string; note: string | null; user: string | null }[];
    returns: { id: number; return_no: string; date: string; total: string; note: string | null }[];
};

export default function SupplierShow({ supplier: s, purchases, payments, returns }: Props) {
    const t = useT();

    return (
        <Page>
            <Head title={s.name} />
            <PageHeader
                title={s.name}
                description={[s.company, s.phone, s.address].filter(Boolean).join(' · ')}
                actions={
                    <>
                        <PaymentDialog
                            url={`/suppliers/${s.id}/payments`}
                            title={t('Pay supplier')}
                            due={s.due}
                            trigger={<Button><Banknote /> {t('Pay supplier')}</Button>}
                        />
                        <Button variant="outline" asChild>
                            <Link href={`/suppliers/${s.id}/edit`}><Pencil /> {t('Edit')}</Link>
                        </Button>
                        <ConfirmDialog
                            title={t('Delete this supplier?')}
                            trigger={<Button variant="destructive" size="icon" aria-label={t('Delete')}><Trash2 /></Button>}
                            onConfirm={() => router.delete(`/suppliers/${s.id}`)}
                        />
                    </>
                }
            />
            <div className="grid gap-4 md:grid-cols-3">
                <Card className="gap-1 py-4">
                    <CardHeader className="px-4"><CardTitle className="text-sm font-normal text-muted-foreground">{t('Current due')}</CardTitle></CardHeader>
                    <CardContent className={`px-4 text-2xl font-semibold ${num(s.due) > 0 ? 'text-red-600' : ''}`}>{money(s.due)}</CardContent>
                </Card>
                <Card className="gap-1 py-4">
                    <CardHeader className="px-4"><CardTitle className="text-sm font-normal text-muted-foreground">{t('Opening due')}</CardTitle></CardHeader>
                    <CardContent className="px-4 text-2xl font-semibold">{money(s.opening_due)}</CardContent>
                </Card>
                <Card className="gap-1 py-4">
                    <CardHeader className="px-4"><CardTitle className="text-sm font-normal text-muted-foreground">{t('Notes')}</CardTitle></CardHeader>
                    <CardContent className="px-4 text-sm">{s.notes || '—'}</CardContent>
                </Card>
            </div>
            <Tabs defaultValue="purchases">
                <TabsList>
                    <TabsTrigger value="purchases">{t('Purchases')}</TabsTrigger>
                    <TabsTrigger value="payments">{t('Payments')}</TabsTrigger>
                    <TabsTrigger value="returns">{t('Returns')}</TabsTrigger>
                </TabsList>
                <TabsContent value="purchases">
                    <Table>
                        <TableHeader><TableRow>
                            <TableHead>{t('Purchase')}</TableHead><TableHead>{t('Supplier invoice')}</TableHead>
                            <TableHead>{t('Date')}</TableHead><TableHead>{t('Status')}</TableHead><TableHead className="text-right">{t('Total')}</TableHead>
                        </TableRow></TableHeader>
                        <TableBody>
                            {purchases.map((p) => (
                                <TableRow key={p.id}>
                                    <TableCell><Link className="underline" href={`/purchases/${p.id}`}>{p.purchase_no}</Link></TableCell>
                                    <TableCell>{p.supplier_invoice_no ?? '—'}</TableCell>
                                    <TableCell>{formatDate(p.date)}</TableCell>
                                    <TableCell><StatusBadge status={p.status} /></TableCell>
                                    <TableCell className="text-right">{money(p.total)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </TabsContent>
                <TabsContent value="payments">
                    <Table>
                        <TableHeader><TableRow>
                            <TableHead>{t('Date')}</TableHead><TableHead>{t('Payment method')}</TableHead><TableHead>{t('Note')}</TableHead>
                            <TableHead>{t('User')}</TableHead><TableHead className="text-right">{t('Amount')}</TableHead><TableHead />
                        </TableRow></TableHeader>
                        <TableBody>
                            {payments.map((p) => (
                                <TableRow key={p.id}>
                                    <TableCell>{formatDate(p.date)}</TableCell>
                                    <TableCell>{t(p.method)}</TableCell>
                                    <TableCell>{p.note}</TableCell>
                                    <TableCell>{p.user}</TableCell>
                                    <TableCell className="text-right">{money(p.amount)}</TableCell>
                                    <TableCell className="text-right">
                                        <Button variant="ghost" size="icon" asChild aria-label={t('Print')}>
                                            <a href={`/supplier-payments/${p.id}/pdf`} target="_blank" rel="noreferrer"><Printer /></a>
                                        </Button>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </TabsContent>
                <TabsContent value="returns">
                    <Table>
                        <TableHeader><TableRow>
                            <TableHead>{t('Return')}</TableHead><TableHead>{t('Date')}</TableHead><TableHead>{t('Note')}</TableHead><TableHead className="text-right">{t('Total')}</TableHead>
                        </TableRow></TableHeader>
                        <TableBody>
                            {returns.map((r) => (
                                <TableRow key={r.id}>
                                    <TableCell><Link className="underline" href={`/supplier-returns/${r.id}`}>{r.return_no}</Link></TableCell>
                                    <TableCell>{formatDate(r.date)}</TableCell>
                                    <TableCell>{r.note}</TableCell>
                                    <TableCell className="text-right">{money(r.total)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </TabsContent>
            </Tabs>
        </Page>
    );
}

SupplierShow.layout = {
    breadcrumbs: [{ title: 'Suppliers', href: '/suppliers' }],
};
