import { Link, router, usePage } from '@inertiajs/react';
import { Bell, Languages } from 'lucide-react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useT } from '@/lib/i18n';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { locale, alertCount } = usePage().props;
    const t = useT();

    const toggleLocale = () => {
        router.patch(
            '/locale',
            { locale: locale === 'en' ? 'bn' : 'en' },
            { preserveScroll: true },
        );
    };

    return (
        <header className="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-6 transition-[width,height] ease-linear print:hidden group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="ml-auto flex items-center gap-1">
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={toggleLocale}
                    data-test="locale-toggle"
                    title={t('Language')}
                >
                    <Languages className="size-4" />
                    {locale === 'en' ? 'বাংলা' : 'English'}
                </Button>
                <Button variant="ghost" size="icon" asChild>
                    <Link
                        href="/dashboard#alerts"
                        className="relative"
                        aria-label={t('Alerts')}
                    >
                        <Bell className="size-4" />
                        {alertCount > 0 && (
                            <span className="absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-semibold text-white">
                                {alertCount > 99 ? '99+' : alertCount}
                            </span>
                        )}
                    </Link>
                </Button>
            </div>
        </header>
    );
}
