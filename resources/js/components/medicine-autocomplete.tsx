import { Loader2, Search } from 'lucide-react';
import { forwardRef, useEffect, useImperativeHandle, useRef, useState } from 'react';
import { ControlledBadge, RxBadge } from '@/components/badges';
import { Input } from '@/components/ui/input';
import { money } from '@/lib/format';
import { jsonFetch } from '@/lib/http';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { MedicineSearchResult } from '@/types/models';

export type MedicineAutocompleteHandle = {
    focus: () => void;
    setQuery: (q: string) => void;
    isEmpty: () => boolean;
};

type Props = {
    onSelect: (medicine: MedicineSearchResult) => void;
    placeholder?: string;
    autoFocus?: boolean;
    showStock?: boolean;
    className?: string;
};

/**
 * Pick-don't-type medicine search: brand, generic or barcode. A scanner types the
 * barcode and presses Enter; an exact barcode match is selected immediately.
 */
export const MedicineAutocomplete = forwardRef<MedicineAutocompleteHandle, Props>(
    function MedicineAutocomplete({ onSelect, placeholder, autoFocus, showStock = true, className }, ref) {
        const t = useT();
        const inputRef = useRef<HTMLInputElement>(null);
        const [q, setQ] = useState('');
        const [results, setResults] = useState<MedicineSearchResult[]>([]);
        const [active, setActive] = useState(0);
        const [open, setOpen] = useState(false);
        const [loading, setLoading] = useState(false);
        const pendingEnter = useRef(false);
        const abortRef = useRef<AbortController | null>(null);

        useImperativeHandle(ref, () => ({
            focus: () => inputRef.current?.focus(),
            setQuery: (text: string) => {
                setQ(text);
                inputRef.current?.focus();
            },
            isEmpty: () => q.trim() === '',
        }));

        const choose = (m: MedicineSearchResult) => {
            onSelect(m);
            setQ('');
            setResults([]);
            setOpen(false);
            pendingEnter.current = false;
        };

        const search = async (term: string) => {
            abortRef.current?.abort();
            const controller = new AbortController();
            abortRef.current = controller;
            setLoading(true);

            try {
                const data = await jsonFetch<MedicineSearchResult[]>(
                    `/medicines-search?q=${encodeURIComponent(term)}`,
                    { signal: controller.signal },
                );
                setResults(data);
                setActive(0);
                setOpen(true);

                if (pendingEnter.current && data.length > 0 && (data[0].barcode_match || data.length === 1)) {
                    choose(data[0]);
                }
            } catch {
                // aborted or failed: keep previous results
            } finally {
                setLoading(false);
                pendingEnter.current = false;
            }
        };

        useEffect(() => {
            const term = q.trim();

            if (term.length < 2) {
                setResults([]);
                setOpen(false);

                return;
            }

            const id = setTimeout(() => void search(term), 150);

            return () => clearTimeout(id);
            // eslint-disable-next-line react-hooks/exhaustive-deps
        }, [q]);

        const onKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                setActive((a) => Math.min(a + 1, results.length - 1));
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                setActive((a) => Math.max(a - 1, 0));
            } else if (e.key === 'Enter') {
                e.preventDefault();

                if (results[active] && !loading) {
                    choose(results[active]);
                } else if (q.trim().length > 0) {
                    // Scanner: Enter arrives before the debounce fired.
                    pendingEnter.current = true;
                    void search(q.trim());
                }
            } else if (e.key === 'Escape') {
                setOpen(false);
            }
        };

        return (
            <div className={cn('relative w-full', className)}>
                <Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                <Input
                    ref={inputRef}
                    value={q}
                    autoFocus={autoFocus}
                    onChange={(e) => setQ(e.target.value)}
                    onKeyDown={onKeyDown}
                    onFocus={() => results.length > 0 && setOpen(true)}
                    onBlur={() => setTimeout(() => setOpen(false), 150)}
                    placeholder={placeholder ?? t('Search medicine (name, generic, barcode)')}
                    className="pl-8"
                    autoComplete="off"
                    data-test="medicine-search"
                />
                {loading && <Loader2 className="absolute top-2.5 right-2.5 size-4 animate-spin text-muted-foreground" />}
                {open && (
                    <div className="absolute z-50 mt-1 max-h-80 w-full overflow-y-auto rounded-md border bg-popover shadow-lg">
                        {results.length === 0 && !loading && (
                            <div className="p-3 text-sm text-muted-foreground">{t('No records found.')}</div>
                        )}
                        {results.map((m, i) => (
                            <button
                                type="button"
                                key={m.id}
                                onMouseDown={(e) => {
                                    e.preventDefault();
                                    choose(m);
                                }}
                                onMouseEnter={() => setActive(i)}
                                className={cn(
                                    'flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm',
                                    i === active && 'bg-accent',
                                )}
                            >
                                <span>
                                    <span className="flex items-center gap-1.5 font-medium">
                                        {m.brand_name} <span className="text-muted-foreground">{m.strength}</span>
                                        {m.prescription_required && <RxBadge />}
                                        {m.controlled && <ControlledBadge />}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {m.generic_name} · {m.dosage_form}
                                        {m.manufacturer && ` · ${m.manufacturer}`}
                                        {m.rack_location && ` · ${t('Rack')} ${m.rack_location}`}
                                    </span>
                                </span>
                                {showStock && (
                                    <span className="text-right text-xs">
                                        <span className="block font-medium">{money(m.latest_mrp)}</span>
                                        <span className={m.stock_qty <= 0 ? 'text-red-600' : 'text-muted-foreground'}>
                                            {m.stock_qty <= 0 ? t('Out of stock') : m.stock_text}
                                        </span>
                                    </span>
                                )}
                            </button>
                        ))}
                    </div>
                )}
            </div>
        );
    },
);
