import { Link } from '@inertiajs/react';
import { BrandLogo } from '@/components/brand-logo';
import { GlobalSearch } from '@/components/global-search';
import { LanguageToggle } from '@/components/language-toggle';
import { NotificationBell } from '@/components/notifications/notification-bell';
import { ThemeToggle } from '@/components/theme-toggle';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { UserMenu } from '@/components/user-menu';
import { useTranslation } from '@/hooks/use-translation';
import { dashboard } from '@/routes';

/**
 * The bar is a size container (`topbar`): the search field and the language
 * name answer to the bar's own width, so a tablet with the sidebar open gets
 * the compact controls and the account menu always stays on screen.
 */
export function AppTopbar() {
    const { t } = useTranslation();

    return (
        <header className="@container/topbar sticky top-(--impersonation-h) z-20 flex h-16 shrink-0 items-center gap-2 border-b border-border/70 bg-background/80 px-3 backdrop-blur-md sm:px-4 md:rounded-t-2xl md:px-5">
            <SidebarTrigger className="-ms-1" />

            <Link
                href={dashboard()}
                aria-label={t('nav.home')}
                className="flex size-11 items-center justify-center rounded-md focus-visible:ring-[3px] focus-visible:ring-ring/45 focus-visible:outline-none md:hidden"
            >
                <BrandLogo variant="mark" decorative className="h-7" />
            </Link>

            <div className="flex min-w-0 flex-1 items-center md:max-w-md md:ps-1">
                <GlobalSearch />
            </div>

            <div className="ms-auto flex shrink-0 items-center gap-0.5 sm:gap-1">
                <LanguageToggle inTopbar />
                <ThemeToggle />
                <NotificationBell />
                <div className="ms-1 sm:ms-2">
                    <UserMenu />
                </div>
            </div>
        </header>
    );
}
