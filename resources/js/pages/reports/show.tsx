import { Head } from '@inertiajs/react';
import { Download, FileText } from 'lucide-react';
import { useState } from 'react';
import { Field, NativeSelect } from '@/components/field';
import { Page, PageHeader } from '@/components/page-header';
import { SalesChart } from '@/components/sales-chart';
import { applyFilters } from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDate, money } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type Column = { key: string; label: string; type: 'text' | 'money' | 'number' | 'date' };
type Cell = string | number | null;

type Props = {
    report: { key: string; title: string; dates: boolean };
    params: { from: string; to: string; group: string };
    result: {
        columns: Column[];
        rows: Record<string, Cell>[];
        totals: Record<string, Cell> | null;
        chart?: { label: string; value: number; value2?: number }[];
    };
};

function show(c: Column, v: Cell | undefined): string {
    if (v === null || v === undefined) {
        return '';
    }

    if (c.type === 'money') {
        return money(v);
    }

    if (c.type === 'date' && typeof v === 'string' && v.length === 10) {
        return formatDate(v);
    }

    return String(v);
}

export default function ReportShow({ report, params, result }: Props) {
    const t = useT();
    const [from, setFrom] = useState(params.from);
    const [to, setTo] = useState(params.to);
    const groupable = report.key === 'sales' || report.key === 'profit';
    const query = new URLSearchParams({ from: params.from, to: params.to, group: params.group }).toString();
    const right = (c: Column) => (c.type === 'money' || c.type === 'number' ? 'text-right' : undefined);

    return (
        <Page>
            <Head title={t(report.title)} />
            <PageHeader
                title={t(report.title)}
                actions={
                    <>
                        <Button variant="outline" asChild>
                            <a href={`/reports/${report.key}/csv?${query}`}><Download /> CSV</a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a href={`/reports/${report.key}/pdf?${query}`} target="_blank" rel="noreferrer"><FileText /> PDF</a>
                        </Button>
                    </>
                }
            />

            {report.dates && (
                <Card className="py-4">
                    <CardContent className="flex flex-wrap items-end gap-3 px-4">
                        <Field label={t('From')}>
                            <Input type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
                        </Field>
                        <Field label={t('To')}>
                            <Input type="date" value={to} onChange={(e) => setTo(e.target.value)} />
                        </Field>
                        {groupable && (
                            <Field label={t('Group by')}>
                                <NativeSelect value={params.group} onChange={(e) => applyFilters({ from, to, group: e.target.value })}>
                                    <option value="day">{t('Day')}</option>
                                    <option value="month">{t('Month')}</option>
                                </NativeSelect>
                            </Field>
                        )}
                        <Button onClick={() => applyFilters({ from, to, group: params.group })}>{t('Apply')}</Button>
                    </CardContent>
                </Card>
            )}

            {result.chart && result.chart.length > 0 && (
                <Card>
                    <CardContent>
                        <SalesChart data={result.chart} valueLabel={t('Sales')} value2Label={t('Profit')} />
                    </CardContent>
                </Card>
            )}

            <div className="overflow-x-auto rounded-md border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            {result.columns.map((c) => (
                                <TableHead key={c.key} className={right(c)}>{t(c.label)}</TableHead>
                            ))}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {result.rows.length === 0 && (
                            <TableRow>
                                <TableCell colSpan={result.columns.length} className="py-8 text-center text-muted-foreground">{t('No data for this period.')}</TableCell>
                            </TableRow>
                        )}
                        {result.rows.map((row, i) => (
                            <TableRow key={i}>
                                {result.columns.map((c) => (
                                    <TableCell key={c.key} className={cn(right(c), typeof row[c.key] === 'number' && (row[c.key] as number) < 0 && 'text-destructive')}>
                                        {show(c, row[c.key])}
                                    </TableCell>
                                ))}
                            </TableRow>
                        ))}
                    </TableBody>
                    {result.totals && result.rows.length > 0 && (
                        <TableFooter>
                            <TableRow>
                                {result.columns.map((c, i) => (
                                    <TableCell key={c.key} className={cn('font-semibold', right(c))}>
                                        {i === 0 ? t('Total') : show(c, result.totals?.[c.key])}
                                    </TableCell>
                                ))}
                            </TableRow>
                        </TableFooter>
                    )}
                </Table>
            </div>
        </Page>
    );
}

ReportShow.layout = { breadcrumbs: [{ title: 'Reports', href: '/reports' }] };
