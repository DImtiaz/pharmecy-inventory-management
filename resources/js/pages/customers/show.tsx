import { Head, Link, router, usePage } from '@inertiajs/react';
import { Banknote, MessageSquareText, Pencil, Printer, Trash2 } from 'lucide-react';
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
import { formatDate, formatDateTime, money, num } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { CustomerRow } from '@/types/models';

type Props = {
    customer: CustomerRow & { notes: string | null; total_bought: string };
    sales: { id: number; invoice_no: string; date: string; total: string; due_amount: string; status: string }[];
    payments: { id: number; date: string; amount: string; method: string; note: string | null; user: string | null }[];
    returns: { id: number; return_no: string; date: string; total: string; refund_method: string }[];
};

export default function CustomerShow({ customer: c, sales, payments, returns }: Props) {
    const t = useT();
    const { auth } = usePage().props;

    return (
        <Page>
            <Head title={c.name} />
            <PageHeader
                title={c.name}
                description={[c.phone, c.address].filter(Boolean).join(' · ')}
                actions={
                    <>
                        {num(c.due) > 0 && (
                            <PaymentDialog
                                url={`/customers/${c.id}/payments`}
                                title={t('Receive baki payment')}
                                due={c.due}
                                trigger={<Button><Banknote /> {t('Receive payment')}</Button>}
                            />
                        )}
                        {num(c.due) > 0 && (
                            <Button
                                variant="outline"
                                onClick={() => router.post(`/customers/${c.id}/remind`, {}, { preserveScroll: true })}
                                title={t('Logged in the SMS log; no real SMS is sent until a gateway is configured.')}
                            >
                                <MessageSquareText /> {t('Baki reminder')}
                            </Button>
                        )}
                        <Button variant="outline" asChild>
                            <Link href={`/customers/${c.id}/edit`}><Pencil /> {t('Edit')}</Link>
                        </Button>
                        {auth.isOwner && (
                            <ConfirmDialog
                                title={t('Delete this customer?')}
                                trigger={<Button variant="destructive" size="icon" aria-label={t('Delete')}><Trash2 /></Button>}
                                onConfirm={() => router.delete(`/customers/${c.id}`)}
                            />
                        )}
                    </>
                }
            />
            <div className="grid gap-4 md:grid-cols-3">
                <Card className="gap-1 py-4">
                    <CardHeader className="px-4"><CardTitle className="text-sm font-normal text-muted-foreground">{t('Current baki')}</CardTitle></CardHeader>
                    <CardContent className={`px-4 text-2xl font-semibold ${num(c.due) > 0 ? 'text-red-600' : ''}`}>{money(c.due)}</CardContent>
                </Card>
                <Card className="gap-1 py-4">
                    <CardHeader className="px-4"><CardTitle className="text-sm font-normal text-muted-foreground">{t('Total bought')}</CardTitle></CardHeader>
                    <CardContent className="px-4 text-2xl font-semibold">{money(c.total_bought)}</CardContent>
                </Card>
                <Card className="gap-1 py-4">
                    <CardHeader className="px-4"><CardTitle className="text-sm font-normal text-muted-foreground">{t('Notes')}</CardTitle></CardHeader>
                    <CardContent className="px-4 text-sm">{c.notes || '—'}</CardContent>
                </Card>
            </div>
            <Tabs defaultValue="sales">
                <TabsList>
                    <TabsTrigger value="sales">{t('Purchase history')}</TabsTrigger>
                    <TabsTrigger value="payments">{t('Payments')}</TabsTrigger>
                    <TabsTrigger value="returns">{t('Returns')}</TabsTrigger>
                </TabsList>
                <TabsContent value="sales">
                    <Table>
                        <TableHeader><TableRow>
                            <TableHead>{t('Invoice no')}</TableHead><TableHead>{t('Date')}</TableHead><TableHead>{t('Status')}</TableHead>
                            <TableHead className="text-right">{t('Total')}</TableHead><TableHead className="text-right">{t('Baki')}</TableHead>
                        </TableRow></TableHeader>
                        <TableBody>
                            {sales.map((s) => (
                                <TableRow key={s.id}>
                                    <TableCell><Link className="underline" href={`/sales/${s.id}`}>{s.invoice_no}</Link></TableCell>
                                    <TableCell>{formatDateTime(s.date)}</TableCell>
                                    <TableCell><StatusBadge status={s.status} /></TableCell>
                                    <TableCell className="text-right">{money(s.total)}</TableCell>
                                    <TableCell className="text-right">{num(s.due_amount) > 0 ? money(s.due_amount) : '—'}</TableCell>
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
                                            <a href={`/customer-payments/${p.id}/pdf`} target="_blank" rel="noreferrer"><Printer /></a>
                                        </Button>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </TabsContent>
                <TabsContent value="returns">
                    <Table>
                        <TableBody>
                            {returns.map((r) => (
                                <TableRow key={r.id}>
                                    <TableCell><Link className="underline" href={`/customer-returns/${r.id}`}>{r.return_no}</Link></TableCell>
                                    <TableCell>{formatDate(r.date)}</TableCell>
                                    <TableCell>{t(r.refund_method === 'cash' ? 'Cash refund' : 'Adjusted against baki')}</TableCell>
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

CustomerShow.layout = {
    breadcrumbs: [{ title: 'Customers', href: '/customers' }],
};
