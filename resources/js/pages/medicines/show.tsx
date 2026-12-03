import { Head, Link, router, usePage } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import {
    ControlledBadge,
    ExpiryBadge,
    RxBadge,
} from '@/components/badges';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { MovementsTable } from '@/components/movements-table';
import { Page, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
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
import { formatDate, formatExpiry, money } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type {
    BatchRow,
    MedicineRow,
    MovementRow,
    Paginated,
} from '@/types/models';

type SaleHistory = {
    id: number;
    sale_id: number;
    invoice_no: string;
    date: string;
    quantity: number;
    line_total: string;
};

type PurchaseHistory = {
    id: number;
    purchase_id: number;
    purchase_no: string;
    date: string;
    supplier: string | null;
    batch_no: string;
    quantity: number;
    unit_cost: string;
    mrp: string;
};

type Props = {
    medicine: MedicineRow & {
        barcodes: string[];
        units_per_strip: number | null;
        strips_per_box: number | null;
        piece_label: string;
    };
    batches: BatchRow[];
    movements: Paginated<MovementRow>;
    sales: SaleHistory[];
    purchases: PurchaseHistory[];
};

export default function MedicineShow({
    medicine: m,
    batches,
    movements,
    sales,
    purchases,
}: Props) {
    const t = useT();
    const { auth } = usePage().props;

    const pack = [
        m.strips_per_box
            ? `1 box = ${m.strips_per_box} ${m.units_per_strip ? 'strip' : m.piece_label}`
            : null,
        m.units_per_strip ? `1 strip = ${m.units_per_strip} ${m.piece_label}` : null,
    ]
        .filter(Boolean)
        .join(' · ');

    return (
        <Page>
            <Head title={m.brand_name} />
            <PageHeader
                title={`${m.brand_name} ${m.strength ?? ''}`}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        {m.generic_name} · {m.dosage_form}
                        {m.manufacturer && ` · ${m.manufacturer}`}
                        {m.prescription_required && <RxBadge />}
                        {m.controlled && <ControlledBadge />}
                        {!m.is_active && <Badge variant="outline">{t('Inactive')}</Badge>}
                    </span>
                }
                actions={
                    auth.isOwner && (
                        <>
                            <Button variant="outline" asChild>
                                <Link href={`/medicines/${m.id}/edit`}>
                                    <Pencil /> {t('Edit')}
                                </Link>
                            </Button>
                            <ConfirmDialog
                                title={t('Delete this medicine?')}
                                description={t('It will be hidden from lists. History is kept.')}
                                trigger={
                                    <Button variant="destructive">
                                        <Trash2 /> {t('Delete')}
                                    </Button>
                                }
                                onConfirm={() => router.delete(`/medicines/${m.id}`)}
                            />
                        </>
                    )
                }
            />

            <div className="grid gap-4 md:grid-cols-4">
                {[
                    [t('Stock in hand'), m.stock_text, m.is_low ? 'text-red-600' : ''],
                    [t('MRP per piece'), money(m.latest_mrp), ''],
                    [t('Reorder level'), String(m.reorder_level), ''],
                    [t('Rack'), m.rack_location ?? '—', ''],
                ].map(([label, value, cls]) => (
                    <Card key={label} className="gap-1 py-4">
                        <CardHeader className="px-4">
                            <CardTitle className="text-sm font-normal text-muted-foreground">
                                {label}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className={`px-4 text-lg font-semibold ${cls}`}>
                            {value}
                        </CardContent>
                    </Card>
                ))}
            </div>
            <p className="text-sm text-muted-foreground">
                {pack || t('Sold as single units')}
                {m.barcodes.length > 0 && ` · ${t('Barcode')}: ${m.barcodes.join(', ')}`}
            </p>

            <Card>
                <CardHeader>
                    <CardTitle>{t('Batches')}</CardTitle>
                </CardHeader>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Batch no')}</TableHead>
                                <TableHead>{t('Expiry')}</TableHead>
                                <TableHead>{t('MRP')}</TableHead>
                                {auth.isOwner && <TableHead>{t('Purchase price')}</TableHead>}
                                {auth.isOwner && <TableHead>{t('Supplier')}</TableHead>}
                                <TableHead className="text-right">{t('Qty')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {batches.length === 0 && (
                                <TableRow>
                                    <TableCell colSpan={6} className="text-center text-muted-foreground">
                                        {t('No stock yet.')}
                                    </TableCell>
                                </TableRow>
                            )}
                            {batches.map((b) => (
                                <TableRow key={b.id} className={b.is_expired ? 'bg-red-50 dark:bg-red-950/30' : ''}>
                                    <TableCell className="font-medium">{b.batch_no}</TableCell>
                                    <TableCell>
                                        <span className="mr-2">{formatExpiry(b.expiry_date)}</span>
                                        <ExpiryBadge date={b.expiry_date} />
                                    </TableCell>
                                    <TableCell>{money(b.mrp)}</TableCell>
                                    {auth.isOwner && <TableCell>{money(b.purchase_price)}</TableCell>}
                                    {auth.isOwner && <TableCell>{b.supplier ?? '—'}</TableCell>}
                                    <TableCell className="text-right">{b.stock_text}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <Tabs defaultValue="movements">
                <TabsList>
                    <TabsTrigger value="movements">{t('Stock movements')}</TabsTrigger>
                    <TabsTrigger value="sales">{t('Sales')}</TabsTrigger>
                    {auth.isOwner && <TabsTrigger value="purchases">{t('Purchases')}</TabsTrigger>}
                </TabsList>
                <TabsContent value="movements">
                    <MovementsTable movements={movements} />
                </TabsContent>
                <TabsContent value="sales">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('Invoice no')}</TableHead>
                                <TableHead>{t('Date')}</TableHead>
                                <TableHead className="text-right">{t('Qty')}</TableHead>
                                <TableHead className="text-right">{t('Total')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {sales.map((s) => (
                                <TableRow key={s.id}>
                                    <TableCell>
                                        <Link className="underline" href={`/sales/${s.sale_id}`}>{s.invoice_no}</Link>
                                    </TableCell>
                                    <TableCell>{formatDate(s.date)}</TableCell>
                                    <TableCell className="text-right">{s.quantity}</TableCell>
                                    <TableCell className="text-right">{money(s.line_total)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </TabsContent>
                {auth.isOwner && (
                    <TabsContent value="purchases">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Purchase')}</TableHead>
                                    <TableHead>{t('Date')}</TableHead>
                                    <TableHead>{t('Supplier')}</TableHead>
                                    <TableHead>{t('Batch')}</TableHead>
                                    <TableHead className="text-right">{t('Qty')}</TableHead>
                                    <TableHead className="text-right">{t('Purchase price')}</TableHead>
                                    <TableHead className="text-right">{t('MRP')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {purchases.map((p) => (
                                    <TableRow key={p.id}>
                                        <TableCell>
                                            <Link className="underline" href={`/purchases/${p.purchase_id}`}>{p.purchase_no}</Link>
                                        </TableCell>
                                        <TableCell>{formatDate(p.date)}</TableCell>
                                        <TableCell>{p.supplier}</TableCell>
                                        <TableCell>{p.batch_no}</TableCell>
                                        <TableCell className="text-right">{p.quantity}</TableCell>
                                        <TableCell className="text-right">{money(p.unit_cost)}</TableCell>
                                        <TableCell className="text-right">{money(p.mrp)}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </TabsContent>
                )}
            </Tabs>
        </Page>
    );
}

MedicineShow.layout = {
    breadcrumbs: [{ title: 'Medicines', href: '/medicines' }],
};
