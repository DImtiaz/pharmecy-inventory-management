import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, CalendarClock, CalendarX, HandCoins, PackageMinus, Receipt, ShoppingCart, Truck } from 'lucide-react';
import type { ReactNode } from 'react';
import { Page, PageHeader } from '@/components/page-header';
import { SalesChart } from '@/components/sales-chart';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDateTime, money, num } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type Alerts = { low_stock: number; near_expiry: number; expired: number; supplier_due: number | null; baki_overdue: number };

type RecentSale = { id: number; invoice_no: string; sold_at: string; customer: string | null; user: string | null; total: string; due_amount: string };

type OwnerStats = {
    today_total: number;
    today_profit: number;
    month_total: number;
    month_profit: number;
    chart: { date: string; sales: number; profit: number }[];
};

type Props = {
    today: { bills: number; my_bills: number };
    alerts: Alerts;
    recentSales: RecentSale[];
    owner: OwnerStats | null;
};

function Stat({ label, value, icon }: { label: string; value: ReactNode; icon: ReactNode }) {
    return (
        <Card className="py-4">
            <CardContent className="flex items-center justify-between px-4">
                <div>
                    <div className="text-xs text-muted-foreground">{label}</div>
                    <div className="text-xl font-semibold">{value}</div>
                </div>
                <div className="text-muted-foreground">{icon}</div>
            </CardContent>
        </Card>
    );
}

function AlertCard({ label, count, href, icon, tone }: { label: string; count: number; href: string; icon: ReactNode; tone: 'red' | 'amber' | 'blue' }) {
    const tones = {
        red: 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200',
        amber: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200',
        blue: 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200',
    };

    return (
        <Link href={href} className={cn('flex items-center gap-3 rounded-lg border p-3 transition hover:shadow-sm', count > 0 ? tones[tone] : 'text-muted-foreground')}>
            {icon}
            <div className="flex-1 text-sm">{label}</div>
            <div className="text-xl font-semibold">{count}</div>
        </Link>
    );
}

export default function Dashboard({ today, alerts, recentSales, owner }: Props) {
    const t = useT();

    return (
        <Page>
            <Head title={t('Dashboard')} />
            <PageHeader
                title={t('Dashboard')}
                actions={
                    <Button asChild>
                        <Link href="/pos"><ShoppingCart /> {t('New sale')}</Link>
                    </Button>
                }
            />

            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Stat label={t("Today's bills")} value={today.bills} icon={<Receipt />} />
                <Stat label={t('My bills today')} value={today.my_bills} icon={<Receipt />} />
                {owner && (
                    <>
                        <Stat label={t("Today's sales")} value={money(owner.today_total)} icon={<HandCoins />} />
                        <Stat label={t("Today's profit")} value={money(owner.today_profit)} icon={<HandCoins />} />
                        <Stat label={t("This month's sales")} value={money(owner.month_total)} icon={<HandCoins />} />
                        <Stat label={t("This month's profit")} value={money(owner.month_profit)} icon={<HandCoins />} />
                    </>
                )}
            </div>

            <section id="alerts" className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <AlertCard label={t('Low stock')} count={alerts.low_stock} href="/stock?status=low" icon={<PackageMinus />} tone="amber" />
                <AlertCard label={t('Near expiry')} count={alerts.near_expiry} href="/expiry" icon={<CalendarClock />} tone="amber" />
                <AlertCard label={t('Expired in stock')} count={alerts.expired} href="/expiry?window=expired" icon={<CalendarX />} tone="red" />
                <AlertCard label={t('Baki overdue')} count={alerts.baki_overdue} href="/customers?baki=1" icon={<AlertTriangle />} tone="blue" />
                {alerts.supplier_due !== null && (
                    <AlertCard label={t('Suppliers with due')} count={alerts.supplier_due} href="/suppliers" icon={<Truck />} tone="blue" />
                )}
            </section>

            <div className={cn('grid gap-4', owner && 'lg:grid-cols-5')}>
                {owner && (
                    <Card className="lg:col-span-3">
                        <CardHeader>
                            <CardTitle className="text-base">{t('Last 30 days')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <SalesChart
                                data={owner.chart.map((d) => ({ label: d.date, value: num(d.sales), value2: num(d.profit) }))}
                                valueLabel={t('Sales')}
                                value2Label={t('Profit')}
                            />
                        </CardContent>
                    </Card>
                )}
                <Card className={owner ? 'lg:col-span-2' : undefined}>
                    <CardHeader>
                        <CardTitle className="text-base">{t('Recent sales')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {recentSales.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{t('No sales yet.')}</p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('Invoice')}</TableHead>
                                        <TableHead>{t('Customer')}</TableHead>
                                        <TableHead className="text-right">{t('Total')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {recentSales.map((s) => (
                                        <TableRow key={s.id} className="cursor-pointer" onClick={() => router.visit(`/sales/${s.id}`)}>
                                            <TableCell>
                                                <div className="font-medium">{s.invoice_no}</div>
                                                <div className="text-xs text-muted-foreground">{formatDateTime(s.sold_at)} · {s.user}</div>
                                            </TableCell>
                                            <TableCell>{s.customer ?? t('Walk-in')}</TableCell>
                                            <TableCell className="text-right">
                                                {money(s.total)}
                                                {num(s.due_amount) > 0 && <div className="text-xs text-amber-600">{t('Baki')} {money(s.due_amount)}</div>}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>
            </div>
        </Page>
    );
}

Dashboard.layout = { breadcrumbs: [{ title: 'Dashboard', href: '/dashboard' }] };
