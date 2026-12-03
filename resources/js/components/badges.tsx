import { Badge } from '@/components/ui/badge';
import { daysUntil } from '@/lib/format';
import { useT } from '@/lib/i18n';

export function RxBadge() {
    return (
        <Badge
            variant="outline"
            className="border-blue-500 px-1 text-[10px] text-blue-700 dark:text-blue-300"
            title="Prescription required"
        >
            Rx
        </Badge>
    );
}

export function ControlledBadge() {
    const t = useT();

    return (
        <Badge
            variant="outline"
            className="border-purple-500 px-1 text-[10px] text-purple-700 dark:text-purple-300"
            title={t('Controlled drug')}
        >
            CD
        </Badge>
    );
}

/** Colour-coded expiry badge (red = expired, orange ≤ 30d, amber ≤ 90d). */
export function ExpiryBadge({ date }: { date: string }) {
    const t = useT();
    const days = daysUntil(date);

    if (days < 0) {
        return <Badge variant="destructive">{t('Expired')}</Badge>;
    }

    if (days <= 30) {
        return (
            <Badge className="bg-orange-500 text-white hover:bg-orange-500">
                {days}d
            </Badge>
        );
    }

    if (days <= 90) {
        return (
            <Badge className="bg-amber-400 text-black hover:bg-amber-400">
                {days}d
            </Badge>
        );
    }

    return null;
}

export function StatusBadge({ status }: { status: string }) {
    const t = useT();

    return status === 'voided' ? (
        <Badge variant="destructive">{t('Voided')}</Badge>
    ) : (
        <Badge variant="secondary">{t(status)}</Badge>
    );
}
