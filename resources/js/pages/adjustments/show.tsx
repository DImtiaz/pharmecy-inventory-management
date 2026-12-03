import { Head } from '@inertiajs/react';
import { ExpiryBadge } from '@/components/badges';
import { Page, PageHeader } from '@/components/page-header';
import { Card, CardContent } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDateTime, money } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { adjustmentTypeLabel } from '@/pages/adjustments/index';

type Item = {
    id: number;
    medicine: string;
    batch_no: string;
    expiry_date: string;
    system_qty: number;
    counted_qty: number | null;
    quantity_change: number;
    change_text: string;
    unit_cost: string;
};

type Adjustment = {
    id: number;
    adjustment_no: string;
    date: string;
    type: string;
    reason: string;
    scope: string | null;
    user: string | null;
    cost_change: string;
    items: Item[];
};

export default function AdjustmentShow({ adjustment: a }: { adjustment: Adjustment }) {
    const t = useT();
    const isCount = a.type === 'count';

    return (
        <Page>
            <Head title={a.adjustment_no} />
            <PageHeader title={`${a.adjustment_no} — ${t(adjustmentTypeLabel[a.type] ?? a.type)}`} description={`${formatDateTime(a.date)} · ${a.user ?? ''}`} />
            <Card>
                <CardContent className="grid gap-2 text-sm sm:grid-cols-3">
                    <div><span className="text-muted-foreground">{t('Reason')}:</span> {a.reason}</div>
                    {a.scope && <div><span className="text-muted-foreground">{t('Scope')}:</span> {a.scope}</div>}
                    <div><span className="text-muted-foreground">{t('Value change (cost)')}:</span> {money(a.cost_change)}</div>
                </CardContent>
            </Card>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('Medicine')}</TableHead>
                        <TableHead>{t('Batch')}</TableHead>
                        <TableHead>{t('Expiry')}</TableHead>
                        <TableHead className="text-right">{t('System qty')}</TableHead>
                        {isCount && <TableHead className="text-right">{t('Counted')}</TableHead>}
                        <TableHead className="text-right">{t('Change')}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {a.items.map((i) => (
                        <TableRow key={i.id}>
                            <TableCell>{i.medicine}</TableCell>
                            <TableCell>{i.batch_no}</TableCell>
                            <TableCell><ExpiryBadge date={i.expiry_date} /></TableCell>
                            <TableCell className="text-right">{i.system_qty}</TableCell>
                            {isCount && <TableCell className="text-right">{i.counted_qty}</TableCell>}
                            <TableCell className={`text-right font-medium ${i.quantity_change < 0 ? 'text-destructive' : 'text-emerald-600'}`}>
                                {i.quantity_change > 0 ? '+' : '−'}{i.change_text}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </Page>
    );
}

AdjustmentShow.layout = { breadcrumbs: [{ title: 'Stock adjustments', href: '/adjustments' }] };
