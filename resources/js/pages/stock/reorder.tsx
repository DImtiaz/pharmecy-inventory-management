import { Head, Link } from '@inertiajs/react';
import { Download, FileText, Printer } from 'lucide-react';
import { Page, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useT } from '@/lib/i18n';

type Item = {
    medicine_id: number;
    medicine: string;
    generic_name: string;
    stock_qty: number;
    stock_text: string;
    reorder_level: number;
    sold_30_days: number;
    suggested_text: string;
};

type Group = { supplier_id: number | null; supplier: string; items: Item[] };

export default function Reorder({ groups }: { groups: Group[] }) {
    const t = useT();

    return (
        <Page>
            <Head title={t('Reorder list')} />
            <PageHeader
                title={t('Reorder list')}
                description={t('Items at or below their reorder level, grouped by the supplier you last bought from.')}
                actions={
                    <>
                        <Button variant="outline" onClick={() => window.print()}><Printer /> {t('Print')}</Button>
                        <Button variant="outline" asChild>
                            <a href="/reorder/csv"><Download /> CSV</a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a href="/reorder/pdf" target="_blank" rel="noreferrer"><FileText /> PDF</a>
                        </Button>
                    </>
                }
            />
            {groups.length === 0 && <p className="text-sm text-muted-foreground">{t('Nothing to reorder.')}</p>}
            {groups.map((g) => (
                <Card key={g.supplier_id ?? 0} className="break-inside-avoid">
                    <CardHeader>
                        <CardTitle className="text-base">
                            {g.supplier} <span className="text-sm font-normal text-muted-foreground">({g.items.length})</span>
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Medicine')}</TableHead>
                                    <TableHead>{t('In stock')}</TableHead>
                                    <TableHead className="text-right">{t('Reorder level')}</TableHead>
                                    <TableHead className="text-right">{t('Sold (30 days)')}</TableHead>
                                    <TableHead className="text-right">{t('Suggested order')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {g.items.map((i) => (
                                    <TableRow key={i.medicine_id}>
                                        <TableCell>
                                            <Link href={`/medicines/${i.medicine_id}`} className="font-medium hover:underline">{i.medicine}</Link>
                                            <div className="text-xs text-muted-foreground">{i.generic_name}</div>
                                        </TableCell>
                                        <TableCell className={i.stock_qty === 0 ? 'text-destructive' : undefined}>{i.stock_text}</TableCell>
                                        <TableCell className="text-right">{i.reorder_level}</TableCell>
                                        <TableCell className="text-right">{i.sold_30_days}</TableCell>
                                        <TableCell className="text-right font-semibold">{i.suggested_text}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            ))}
        </Page>
    );
}

Reorder.layout = { breadcrumbs: [{ title: 'Reorder list', href: '/reorder' }] };
