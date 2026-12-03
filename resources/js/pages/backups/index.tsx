import { Head, router } from '@inertiajs/react';
import { DatabaseBackup, Download } from 'lucide-react';
import { useState } from 'react';
import { Page, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Backup = { name: string; size: number; date: string };

export default function Backups({ backups }: { backups: Backup[] }) {
    const t = useT();
    const [busy, setBusy] = useState(false);

    return (
        <Page>
            <Head title={t('Backups')} />
            <PageHeader
                title={t('Backups')}
                description={t('The database is backed up automatically every night. Download a copy and keep it somewhere safe (pen drive, Google Drive).')}
                actions={
                    <Button disabled={busy} onClick={() => router.post('/backups', {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>
                        <DatabaseBackup /> {busy ? t('Backing up…') : t('Back up now')}
                    </Button>
                }
            />
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('File')}</TableHead>
                        <TableHead>{t('Created')}</TableHead>
                        <TableHead className="text-right">{t('Size')}</TableHead>
                        <TableHead />
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {backups.length === 0 && (
                        <TableRow>
                            <TableCell colSpan={4} className="py-8 text-center text-muted-foreground">{t('No backups yet.')}</TableCell>
                        </TableRow>
                    )}
                    {backups.map((b) => (
                        <TableRow key={b.name}>
                            <TableCell className="font-mono text-xs">{b.name}</TableCell>
                            <TableCell>{formatDateTime(b.date)}</TableCell>
                            <TableCell className="text-right">{(b.size / 1024 / 1024).toFixed(2)} MB</TableCell>
                            <TableCell className="text-right">
                                <Button variant="outline" size="sm" asChild>
                                    <a href={`/backups/${encodeURIComponent(b.name)}`}><Download /> {t('Download')}</a>
                                </Button>
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </Page>
    );
}

Backups.layout = { breadcrumbs: [{ title: 'Backups', href: '/backups' }] };
