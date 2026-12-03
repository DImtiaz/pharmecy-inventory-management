import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';

/**
 * Debounced search box that reloads the current page with `?q=`.
 */
export function SearchInput({
    value,
    placeholder,
    param = 'q',
    extra = {},
    autoFocus,
}: {
    value: string;
    placeholder?: string;
    param?: string;
    extra?: Record<string, string | number | boolean | null | undefined>;
    autoFocus?: boolean;
}) {
    const [text, setText] = useState(value);
    const first = useRef(true);

    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }

        const id = setTimeout(() => {
            router.get(
                window.location.pathname,
                { ...extra, [param]: text || undefined },
                { preserveState: true, preserveScroll: true, replace: true },
            );
        }, 300);

        return () => clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [text]);

    return (
        <div className="relative w-full max-w-sm">
            <Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
            <Input
                value={text}
                onChange={(e) => setText(e.target.value)}
                placeholder={placeholder}
                className="pl-8"
                autoFocus={autoFocus}
            />
        </div>
    );
}

/** Reload the current page with merged query params. */
export function applyFilters(
    filters: Record<string, string | number | boolean | null | undefined>,
): void {
    const clean: Record<string, string | number | boolean> = {};

    for (const [k, v] of Object.entries(filters)) {
        if (v !== null && v !== undefined && v !== '' && v !== false) {
            clean[k] = v;
        }
    }

    router.get(window.location.pathname, clean, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}
