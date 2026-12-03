import { Head, Link } from '@inertiajs/react';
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
import { formatDate, formatExpiry, money } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Props = {
    return: {
        id: number;
        return_no: string;
        date: string;
        supplier: { id: number; name: string | null };
        total: string;
        note: string | null;
        user: string | null;
        items: { id: number; medicine: string; batch_no: string; expiry_date: string; quantity: number; unit_cost: string; line_total: string; reason: string }[];
    };
};

export default function SupplierReturnShow({ return: r }: Props) {
    const t = useT();

    return (
        <Page>
            <Head title={r.return_no} />
            <PageHeader
                title={`${t('Supplier return')} ${r.return_no}`}
                description={<>{formatDate(r.date)} · <Link className="underline" href={`/suppliers/${r.supplier.id}`}>{r.supplier.name}</Link> · {r.user}</>}
            />
            <Card>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Medicine')}</TableHead>
                                <TableHead>{t('Batch')}</TableHead>
                                <TableHead>{t('Expiry')}</TableHead>
                                <TableHead>{t('Reason')}</TableHead>
                                <TableHead className="text-right">{t('Qty')}</TableHead>
                                <TableHead className="text-right">{t('Cost / piece')}</TableHead>
                                <TableHead className="text-right">{t('Total')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {r.items.map((i) => (
                                <TableRow key={i.id}>
                                    <TableCell>{i.medicine}</TableCell>
                                    <TableCell>{i.batch_no}</TableCell>
                                    <TableCell>{formatExpiry(i.expiry_date)}</TableCell>
                                    <TableCell>{t(i.reason.replace('_', ' '))}</TableCell>
                                    <TableCell className="text-right">{i.quantity}</TableCell>
                                    <TableCell className="text-right">{money(i.unit_cost)}</TableCell>
                                    <TableCell className="text-right">{money(i.line_total)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    <p className="mt-4 text-right text-lg font-semibold">{t('Total')}: {money(r.total)}</p>
                    {r.note && <p className="text-sm text-muted-foreground">{r.note}</p>}
                </CardContent>
            </Card>
        </Page>
    );
}

SupplierReturnShow.layout = {
    breadcrumbs: [{ title: 'Supplier returns', href: '/supplier-returns' }],
};
