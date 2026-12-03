import { Head, router, useForm } from '@inertiajs/react';
import { Download, Upload } from 'lucide-react';
import type { FormEvent } from 'react';
import { Field } from '@/components/field';
import { Page, PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatExpiry, money } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Preview = {
    token: string;
    file_name: string;
    valid_count: number;
    error_count: number;
    total_pieces: number;
    total_cost: string;
    rows: {
        row: number;
        medicine: string;
        batch_no: string;
        expiry_date: string;
        expired: boolean;
        quantity: number;
        purchase_price: number;
        mrp: number;
    }[];
    errors: { row: number; messages: string[] }[];
};

export default function OpeningStock({ preview }: { preview: Preview | null }) {
    const t = useT();
    const form = useForm<{ file: File | null }>({ file: null });

    const upload = (e: FormEvent) => {
        e.preventDefault();
        form.post('/stock/opening/preview', { forceFormData: true });
    };

    return (
        <Page>
            <Head title={t('Opening stock')} />
            <PageHeader
                title={t('Opening stock import')}
                description={t('One-time load of the stock already on your shelves. Medicines must exist in the catalog first.')}
                actions={
                    <Button variant="outline" asChild>
                        <a href="/stock/opening/template"><Download /> {t('Download CSV template')}</a>
                    </Button>
                }
            />
            <Card className="max-w-2xl">
                <CardContent>
                    <form onSubmit={upload} className="flex flex-wrap items-end gap-3">
                        <Field label={t('CSV or Excel file')} htmlFor="file" error={form.errors.file} className="flex-1">
                            <Input id="file" type="file" accept=".csv,.xlsx,.txt" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
                        </Field>
                        <Button type="submit" disabled={!form.data.file || form.processing}><Upload /> {t('Preview')}</Button>
                    </form>
                </CardContent>
            </Card>
            {preview && (
                <>
                    <div className="flex flex-wrap items-center gap-3">
                        <Badge variant="secondary">{preview.file_name}</Badge>
                        <Badge className="bg-emerald-600">{t(':n valid', { n: preview.valid_count })}</Badge>
                        {preview.error_count > 0 && <Badge variant="destructive">{t(':n with errors (skipped)', { n: preview.error_count })}</Badge>}
                        <span className="text-sm text-muted-foreground">
                            {preview.total_pieces} {t('pieces')} · {t('Value at cost')} {money(preview.total_cost)}
                        </span>
                        <Button className="ml-auto" disabled={preview.valid_count === 0} onClick={() => router.post('/stock/opening', { token: preview.token })}>
                            {t('Import :n rows', { n: preview.valid_count })}
                        </Button>
                    </div>
                    {preview.errors.length > 0 && (
                        <Alert variant="destructive">
                            <AlertTitle>{t('Rows with errors')}</AlertTitle>
                            <AlertDescription>
                                <ul className="mt-2 max-h-64 list-disc overflow-y-auto pl-5">
                                    {preview.errors.map((e) => (
                                        <li key={e.row}>{t('Row')} {e.row}: {e.messages.join(' ')}</li>
                                    ))}
                                </ul>
                            </AlertDescription>
                        </Alert>
                    )}
                    <div className="rounded-lg border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Row')}</TableHead>
                                    <TableHead>{t('Medicine')}</TableHead>
                                    <TableHead>{t('Batch no')}</TableHead>
                                    <TableHead>{t('Expiry')}</TableHead>
                                    <TableHead className="text-right">{t('Qty')}</TableHead>
                                    <TableHead className="text-right">{t('Purchase price')}</TableHead>
                                    <TableHead className="text-right">{t('MRP')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {preview.rows.map((r) => (
                                    <TableRow key={r.row} className={r.expired ? 'bg-red-50 dark:bg-red-950/30' : ''}>
                                        <TableCell>{r.row}</TableCell>
                                        <TableCell>{r.medicine}</TableCell>
                                        <TableCell>{r.batch_no}</TableCell>
                                        <TableCell>
                                            {formatExpiry(r.expiry_date)} {r.expired && <Badge variant="destructive">{t('Expired')}</Badge>}
                                        </TableCell>
                                        <TableCell className="text-right">{r.quantity}</TableCell>
                                        <TableCell className="text-right">{money(r.purchase_price)}</TableCell>
                                        <TableCell className="text-right">{money(r.mrp)}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </>
            )}
        </Page>
    );
}

OpeningStock.layout = {
    breadcrumbs: [{ title: 'Opening stock', href: '/stock/opening' }],
};
