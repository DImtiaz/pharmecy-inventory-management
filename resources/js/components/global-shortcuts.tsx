import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useT } from '@/lib/i18n';
import type { Auth } from '@/types';

type Shortcut = { keys: string; label: string; href?: string; ownerOnly?: boolean };

const SHORTCUTS: Shortcut[] = [
    { keys: 'Alt+1', label: 'Dashboard', href: '/dashboard' },
    { keys: 'Alt+2', label: 'POS', href: '/pos' },
    { keys: 'Alt+3', label: 'Sales', href: '/sales' },
    { keys: 'Alt+4', label: 'Medicines', href: '/medicines' },
    { keys: 'Alt+5', label: 'Stock', href: '/stock' },
    { keys: 'Alt+6', label: 'Customers', href: '/customers' },
    { keys: 'Alt+7', label: 'New purchase', href: '/purchases/create', ownerOnly: true },
    { keys: 'Alt+8', label: 'Reports', href: '/reports', ownerOnly: true },
    { keys: '/', label: 'Focus the search box' },
    { keys: '?', label: 'Show this help' },
];

function isTyping(target: EventTarget | null): boolean {
    const el = target as HTMLElement | null;

    return !!el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName));
}

/** App-wide keyboard shortcuts (the POS screen has its own set). */
export function GlobalShortcuts() {
    const t = useT();
    const { auth } = usePage<{ auth: Auth }>().props;
    const [open, setOpen] = useState(false);
    const list = SHORTCUTS.filter((s) => !s.ownerOnly || auth.isOwner);

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if (e.altKey && !e.ctrlKey && !e.metaKey && /^Digit[1-8]$/.test(e.code)) {
                const s = list.find((x) => x.keys === `Alt+${e.code.slice(5)}`);

                if (s?.href) {
                    e.preventDefault();
                    router.visit(s.href);
                }

                return;
            }

            if (isTyping(e.target) || e.ctrlKey || e.metaKey || e.altKey) {
                return;
            }

            if (e.key === '/') {
                const search = document.querySelector<HTMLInputElement>('main input[type="search"], main input:not([type]), main input[type="text"]');

                if (search) {
                    e.preventDefault();
                    search.focus();
                }
            } else if (e.key === '?') {
                e.preventDefault();
                setOpen(true);
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [list]);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogContent className="max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('Keyboard shortcuts')}</DialogTitle>
                </DialogHeader>
                <ul className="grid gap-1.5 text-sm">
                    {list.map((s) => (
                        <li key={s.keys} className="flex items-center justify-between">
                            <span>{t(s.label)}</span>
                            <kbd className="rounded border bg-muted px-1.5 py-0.5 font-mono text-xs">{s.keys}</kbd>
                        </li>
                    ))}
                </ul>
                <p className="text-xs text-muted-foreground">
                    {t('POS: F2 search, + / − quantity, Del remove line, F4 hold, F7 reprint, F8 new bill, F9 pay.')}
                </p>
            </DialogContent>
        </Dialog>
    );
}
