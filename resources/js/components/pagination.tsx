import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types/models';

export function Pagination<T>({ page }: { page: Paginated<T> }) {
    if (page.last_page <= 1) {
        return (
            <p className="text-sm text-muted-foreground">
                {page.total} record(s)
            </p>
        );
    }

    return (
        <div className="flex flex-wrap items-center justify-between gap-2 print:hidden">
            <p className="text-sm text-muted-foreground">
                {page.from}–{page.to} of {page.total}
            </p>
            <nav className="flex flex-wrap gap-1">
                {page.links.map((link, i) => {
                    const label = link.label
                        .replace('&laquo;', '«')
                        .replace('&raquo;', '»');

                    return link.url ? (
                        <Link
                            key={i}
                            href={link.url}
                            preserveScroll
                            preserveState
                            className={cn(
                                'rounded-md border px-2.5 py-1 text-sm',
                                link.active
                                    ? 'bg-primary text-primary-foreground'
                                    : 'hover:bg-muted',
                            )}
                        >
                            {label}
                        </Link>
                    ) : (
                        <span
                            key={i}
                            className="rounded-md border px-2.5 py-1 text-sm text-muted-foreground opacity-50"
                        >
                            {label}
                        </span>
                    );
                })}
            </nav>
        </div>
    );
}
