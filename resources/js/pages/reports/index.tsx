import { Head, Link } from '@inertiajs/react';
import { FileBarChart } from 'lucide-react';
import { Page, PageHeader } from '@/components/page-header';
import { Card, CardContent } from '@/components/ui/card';
import { useT } from '@/lib/i18n';

export default function ReportsIndex({ reports }: { reports: { key: string; title: string }[] }) {
    const t = useT();

    return (
        <Page>
            <Head title={t('Reports')} />
            <PageHeader title={t('Reports')} />
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {reports.map((r) => (
                    <Link key={r.key} href={`/reports/${r.key}`}>
                        <Card className="py-4 transition hover:border-primary">
                            <CardContent className="flex items-center gap-3 px-4">
                                <FileBarChart className="text-muted-foreground" />
                                <span className="font-medium">{t(r.title)}</span>
                            </CardContent>
                        </Card>
                    </Link>
                ))}
            </div>
        </Page>
    );
}

ReportsIndex.layout = { breadcrumbs: [{ title: 'Reports', href: '/reports' }] };
