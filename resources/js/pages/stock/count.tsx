import { Head, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { ExpiryBadge } from '@/components/badges';
import { Field, NativeSelect } from '@/components/field';
import InputError from '@/components/input-error';
import { Page, PageHeader } from '@/components/page-header';
import { applyFilters } from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useT } from '@/lib/i18n';
import type { IdName } from '@/types/models';

type CountBatch = {
    id: number;
    medicine: string;
    rack_location: string | null;
    batch_no: string;
    expiry_date: string;
    is_expired: boolean;
    system_qty: number;
    stock_text: string;
    piece_label: string;
};

type Props = {
    racks: string[];
    categories: IdName[];
    filters: { rack: string; category_id: string };
    batches: CountBatch[];
};

export default function StockCount({ racks, categories, filters, batches }: Props) {
    const t = useT();
    const [counts, setCounts] = useState<Record<number, string>>({});
    const [review, setReview] = useState(false);
    const scope = filters.rack ? `${t('Rack')} ${filters.rack}` : (categories.find((c) => String(c.id) === filters.category_id)?.name ?? '');
    const form = useForm({ scope, reason: '', items: [] as { batch_id: number; counted_qty: number }[] });

    const diffs = useMemo(
        () =>
            batches
                .filter((b) => counts[b.id] !== undefined && counts[b.id] !== '')
                .map((b) => ({ ...b, counted: Number(counts[b.id]), diff: Number(counts[b.id]) - b.system_qty }))
                .filter((b) => b.diff !== 0),
        [batches, counts],
    );

    const post = () => {
        form.transform((d) => ({ ...d, scope, items: diffs.map((b) => ({ batch_id: b.id, counted_qty: b.counted })) }));
        form.post('/stock-counts');
    };

    return (
        <Page>
            <Head title={t('Stock count')} />
            <PageHeader title={t('Stock count')} description={t('Pick a rack or category, type what is physically on the shelf, then post the differences.')} />
            <Card>
                <CardContent className="grid gap-4 sm:grid-cols-3">
                    <Field label={t('Rack')}>
                        <NativeSelect value={filters.rack} onChange={(e) => applyFilters({ rack: e.target.value })}>
                            <option value="">—</option>
                            {racks.map((r) => (
                                <option key={r} value={r}>{r}</option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('Category')}>
                        <NativeSelect value={filters.category_id} onChange={(e) => applyFilters({ category_id: e.target.value })}>
                            <option value="">—</option>
                            {categories.map((c) => (
                                <option key={c.id} value={c.id}>{c.name}</option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('Note')}>
                        <Input value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder={t('Stock count')} />
                    </Field>
                </CardContent>
            </Card>

            {batches.length === 0 ? (
                <p className="text-sm text-muted-foreground">{filters.rack || filters.category_id ? t('No batches here.') : t('Choose a rack or category to start counting.')}</p>
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Medicine')}</TableHead>
                            <TableHead>{t('Batch')}</TableHead>
                            <TableHead>{t('Expiry')}</TableHead>
                            <TableHead className="text-right">{t('System qty')}</TableHead>
                            <TableHead className="w-36">{t('Counted (pieces)')}</TableHead>
                            <TableHead className="text-right">{t('Difference')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {batches.map((b) => {
                            const value = counts[b.id] ?? '';
                            const diff = value === '' ? null : Number(value) - b.system_qty;

                            return (
                                <TableRow key={b.id} className={review && (diff === null || diff === 0) ? 'opacity-40' : undefined}>
                                    <TableCell>{b.medicine}</TableCell>
                                    <TableCell>{b.batch_no}</TableCell>
                                    <TableCell><ExpiryBadge date={b.expiry_date} /></TableCell>
                                    <TableCell className="text-right">
                                        {b.system_qty} <span className="text-xs text-muted-foreground">{b.piece_label}</span>
                                    </TableCell>
                                    <TableCell>
                                        <Input
                                            type="number"
                                            min={0}
                                            value={value}
                                            disabled={review}
                                            onChange={(e) => setCounts((c) => ({ ...c, [b.id]: e.target.value }))}
                                        />
                                    </TableCell>
                                    <TableCell className={`text-right font-medium ${diff && diff < 0 ? 'text-destructive' : diff ? 'text-emerald-600' : ''}`}>
                                        {diff === null ? '' : diff > 0 ? `+${diff}` : diff}
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            )}

            <InputError message={(form.errors as Record<string, string | undefined>).general ?? form.errors.items ?? form.errors.scope} />
            {batches.length > 0 && (
                <div className="flex items-center gap-2">
                    {review ? (
                        <>
                            <Button onClick={post} disabled={form.processing || diffs.length === 0}>
                                {t('Post :n corrections', { n: diffs.length })}
                            </Button>
                            <Button variant="outline" onClick={() => setReview(false)}>{t('Back')}</Button>
                        </>
                    ) : (
                        <Button onClick={() => setReview(true)} disabled={diffs.length === 0}>
                            {t('Review differences')} ({diffs.length})
                        </Button>
                    )}
                </div>
            )}
        </Page>
    );
}

StockCount.layout = { breadcrumbs: [{ title: 'Stock', href: '/stock' }, { title: 'Stock count', href: '/stock-counts' }] };
