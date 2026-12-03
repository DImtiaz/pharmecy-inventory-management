import { Head, Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Page, PageHeader } from '@/components/page-header';
import { Card, CardContent } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDate, money } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Props = {
    return: {
        id: number;
        return_no: string;
        date: string;
        sale: { id: number; invoice_no: string | null };
        customer: { id: number; name: string } | null;
        refund_method: string;
        total: string;
        note: string | null;
        user: string | null;
        items: { id: number; medicine: string; batch_no: string; quantity: number; unit_price: string; line_total: string; damaged: boolean }[];
    };
};

export default function CustomerReturnShow({ return: r }: Props) {
    const t = useT();

    return (
        <Page>
            <Head title={r.return_no} />
            <PageHeader
                title={`${t('Customer return')} ${r.return_no}`}
                description={
                    <>
                        {formatDate(r.date)} · <Link className="underline" href={`/sales/${r.sale.id}`}>{r.sale.invoice_no}</Link>
                        {r.customer && <> · <Link className="underline" href={`/customers/${r.customer.id}`}>{r.customer.name}</Link></>} · {r.user}
                    </>
                }
            />
            <Card>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Medicine')}</TableHead>
                                <TableHead>{t('Batch')}</TableHead>
                                <TableHead className="text-right">{t('Qty')}</TableHead>
                                <TableHead className="text-right">{t('Price')}</TableHead>
                                <TableHead className="text-right">{t('Total')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {r.items.map((i) => (
                                <TableRow key={i.id}>
                                    <TableCell>{i.medicine} {i.damaged && <Badge variant="destructive">{t('Damaged')}</Badge>}</TableCell>
                                    <TableCell>{i.batch_no}</TableCell>
                                    <TableCell className="text-right">{i.quantity}</TableCell>
                                    <TableCell className="text-right">{money(i.unit_price)}</TableCell>
                                    <TableCell className="text-right">{money(i.line_total)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    <p className="mt-4 text-right text-lg font-semibold">
                        {t(r.refund_method === 'cash' ? 'Cash refund' : 'Adjusted against baki')}: {money(r.total)}
                    </p>
                    {r.note && <p className="text-sm text-muted-foreground">{r.note}</p>}
                </CardContent>
            </Card>
        </Page>
    );
}

CustomerReturnShow.layout = {
    breadcrumbs: [{ title: 'Customer returns', href: '/customer-returns' }],
};
