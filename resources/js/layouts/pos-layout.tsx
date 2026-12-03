import { Link, usePage } from '@inertiajs/react';
import { LayoutGrid, Pill } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { useT } from '@/lib/i18n';

/** Full-screen layout for the POS (no sidebar; fits 1366×768). */
export default function PosLayout({ children }: { children: ReactNode }) {
    const { auth, shop } = usePage().props;
    const t = useT();

    return (
        <div className="flex h-screen flex-col overflow-hidden bg-muted/30">
            <header className="flex h-11 shrink-0 items-center gap-3 border-b bg-background px-3">
                <div className="flex size-7 items-center justify-center rounded bg-emerald-600 text-white">
                    <Pill className="size-4" />
                </div>
                <span className="truncate font-semibold">{shop?.name}</span>
                <span className="hidden text-sm text-muted-foreground sm:inline">· {t('POS')}</span>
                <span className="ml-auto hidden text-xs text-muted-foreground md:block">
                    F2 {t('search')} · +/− {t('qty')} · Del {t('remove')} · F4 {t('hold')} · F8 {t('new')} · F9 {t('pay')}
                </span>
                <span className="ml-auto hidden text-sm sm:inline md:ml-0">{auth.user.name}</span>
                <Button variant="ghost" size="sm" className="ml-auto sm:ml-0" asChild>
                    <Link href="/dashboard">
                        <LayoutGrid /> {t('Dashboard')}
                    </Link>
                </Button>
            </header>
            <main className="min-h-0 flex-1">{children}</main>
        </div>
    );
}
