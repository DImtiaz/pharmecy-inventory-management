import { Link } from '@inertiajs/react';
import { Pagination } from '@/components/pagination';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { MovementRow, Paginated } from '@/types/models';

export function MovementsTable({
    movements,
}: {
    movements: Paginated<MovementRow>;
}) {
    const t = useT();

    return (
        <div className="flex flex-col gap-3">
            <div className="rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Date')}</TableHead>
                            <TableHead>{t('Type')}</TableHead>
                            <TableHead>{t('Batch')}</TableHead>
                            <TableHead className="text-right">{t('Qty')}</TableHead>
                            <TableHead className="text-right">{t('Balance')}</TableHead>
                            <TableHead>{t('Reference')}</TableHead>
                            <TableHead>{t('User')}</TableHead>
                            <TableHead>{t('Note')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {movements.data.length === 0 && (
                            <TableRow>
                                <TableCell colSpan={8} className="h-16 text-center text-muted-foreground">
                                    {t('No records found.')}
                                </TableCell>
                            </TableRow>
                        )}
                        {movements.data.map((m) => (
                            <TableRow key={m.id}>
                                <TableCell>{formatDateTime(m.created_at)}</TableCell>
                                <TableCell>{t(m.type_label)}</TableCell>
                                <TableCell>{m.batch_no}</TableCell>
                                <TableCell className={`text-right font-medium ${m.quantity < 0 ? 'text-red-600' : 'text-emerald-600'}`}>
                                    {m.quantity > 0 ? `+${m.quantity}` : m.quantity}
                                </TableCell>
                                <TableCell className="text-right">{m.balance_after}</TableCell>
                                <TableCell>
                                    {m.reference_url ? (
                                        <Link href={m.reference_url} className="underline">
                                            {m.reference}
                                        </Link>
                                    ) : (
                                        m.reference ?? '—'
                                    )}
                                </TableCell>
                                <TableCell>{m.user ?? '—'}</TableCell>
                                <TableCell className="max-w-48 truncate">{m.note}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            <Pagination page={movements} />
        </div>
    );
}
