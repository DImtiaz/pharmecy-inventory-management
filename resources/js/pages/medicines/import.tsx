import { Head, router, useForm } from '@inertiajs/react';
import { Download, Upload } from 'lucide-react';
import type { FormEvent } from 'react';
import { Field } from '@/components/field';
import { Page, PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useT } from '@/lib/i18n';

type Preview = {
    token: string;
    file_name: string;
    valid_count: number;
    error_count: number;
    create_count: number;
    update_count: number;
    rows: {
        row: number;
        action: string;
        brand_name: string;
        generic_name: string;
        strength: string | null;
        dosage_form: string;
        manufacturer: string | null;
        mrp: string | null;
    }[];
    errors: { row: number; messages: string[] }[];
};

export default function CatalogImport({ preview }: { preview: Preview | null }) {
    const t = useT();
    const form = useForm<{ file: File | null }>({ file: null });

    const upload = (e: FormEvent) => {
        e.preventDefault();
        form.post('/medicines/import/preview', { forceFormData: true });
    };

    return (
        <Page>
            <Head title={t('Catalog import')} />
            <PageHeader
                title={t('Catalog import')}
                description={t('Load your medicine master list once, then pick medicines instead of typing them.')}
                actions={
                    <Button variant="outline" asChild>
                        <a href="/medicines/import/template">
                            <Download /> {t('Download CSV template')}
                        </a>
                    </Button>
                }
            />

            <Card className="max-w-2xl">
                <CardContent>
                    <form onSubmit={upload} className="flex flex-wrap items-end gap-3">
                        <Field label={t('CSV or Excel file')} htmlFor="file" error={form.errors.file} className="flex-1">
                            <Input
                                id="file"
                                type="file"
                                accept=".csv,.xlsx,.txt"
                                onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                            />
                        </Field>
                        <Button type="submit" disabled={!form.data.file || form.processing}>
                            <Upload /> {t('Preview')}
                        </Button>
                    </form>
                </CardContent>
            </Card>

            {preview && (
                <>
                    <div className="flex flex-wrap items-center gap-3">
                        <Badge variant="secondary">{preview.file_name}</Badge>
                        <Badge className="bg-emerald-600">{t(':n valid', { n: preview.valid_count })}</Badge>
                        <Badge variant="outline">{t(':n new', { n: preview.create_count })}</Badge>
                        <Badge variant="outline">{t(':n update', { n: preview.update_count })}</Badge>
                        {preview.error_count > 0 && (
                            <Badge variant="destructive">{t(':n with errors (skipped)', { n: preview.error_count })}</Badge>
                        )}
                        <Button
                            className="ml-auto"
                            disabled={preview.valid_count === 0}
                            onClick={() => router.post('/medicines/import', { token: preview.token })}
                        >
                            {t('Import :n medicines', { n: preview.valid_count })}
                        </Button>
                    </div>

                    {preview.errors.length > 0 && (
                        <Alert variant="destructive">
                            <AlertTitle>{t('Rows with errors')}</AlertTitle>
                            <AlertDescription>
                                <ul className="mt-2 max-h-64 list-disc overflow-y-auto pl-5">
                                    {preview.errors.map((e) => (
                                        <li key={e.row}>
                                            {t('Row')} {e.row}: {e.messages.join(' ')}
                                        </li>
                                    ))}
                                </ul>
                            </AlertDescription>
                        </Alert>
                    )}

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Preview (first 100 valid rows)')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('Row')}</TableHead>
                                        <TableHead>{t('Action')}</TableHead>
                                        <TableHead>{t('Brand name')}</TableHead>
                                        <TableHead>{t('Generic name')}</TableHead>
                                        <TableHead>{t('Strength')}</TableHead>
                                        <TableHead>{t('Dosage form')}</TableHead>
                                        <TableHead>{t('Manufacturer')}</TableHead>
                                        <TableHead>{t('MRP')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {preview.rows.map((r) => (
                                        <TableRow key={r.row}>
                                            <TableCell>{r.row}</TableCell>
                                            <TableCell>
                                                <Badge variant={r.action === 'create' ? 'secondary' : 'outline'}>{t(r.action)}</Badge>
                                            </TableCell>
                                            <TableCell>{r.brand_name}</TableCell>
                                            <TableCell>{r.generic_name}</TableCell>
                                            <TableCell>{r.strength}</TableCell>
                                            <TableCell>{r.dosage_form}</TableCell>
                                            <TableCell>{r.manufacturer}</TableCell>
                                            <TableCell>{r.mrp}</TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                </>
            )}
        </Page>
    );
}

CatalogImport.layout = {
    breadcrumbs: [
        { title: 'Medicines', href: '/medicines' },
        { title: 'Catalog import', href: '/medicines/import' },
    ],
};
