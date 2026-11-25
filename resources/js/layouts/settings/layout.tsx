import { Link, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Bell, Palette, ShieldCheck, UserRound } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import { PageHeader } from '@/components/page-header';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTranslation } from '@/hooks/use-translation';
import type { TranslationKey } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editNotifications } from '@/routes/notification-settings';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { RouteDefinition } from '@/wayfinder';

const settingsNavItems: {
    title: TranslationKey;
    href: () => RouteDefinition<'get'>;
    icon: LucideIcon;
}[] = [
    { title: 'settings.nav.profile', href: editProfile, icon: UserRound },
    { title: 'settings.nav.security', href: editSecurity, icon: ShieldCheck },
    { title: 'settings.nav.appearance', href: editAppearance, icon: Palette },
    {
        title: 'settings.nav.notifications',
        href: editNotifications,
        icon: Bell,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { t } = useTranslation();
    const { isCurrentOrParentUrl } = useCurrentUrl();
    // The password and two-factor settings are the employee's own.
    const impersonating = Boolean(usePage().props.impersonation);
    const items = settingsNavItems.filter(
        (item) => !impersonating || item.href !== editSecurity,
    );

    return (
        <div className="mx-auto flex w-full max-w-6xl flex-col gap-8 px-4 py-8 sm:px-6 lg:px-10 lg:py-10">
            <PageHeader
                title={t('settings.title')}
                description={t('settings.description')}
            />

            <div className="flex flex-col gap-8 lg:flex-row lg:gap-12">
                <aside className="w-full lg:w-52 lg:shrink-0">
                    <nav
                        className="-mx-1 flex gap-1 overflow-x-auto px-1 pb-1 lg:mx-0 lg:flex-col lg:overflow-visible lg:px-0"
                        aria-label={t('settings.title')}
                    >
                        {items.map((item) => {
                            const href = item.href();
                            const isActive = isCurrentOrParentUrl(href);

                            return (
                                <Link
                                    key={item.title}
                                    href={href}
                                    prefetch
                                    aria-current={isActive ? 'page' : undefined}
                                    className={cn(
                                        'flex h-10 shrink-0 items-center gap-2.5 rounded-lg px-3 text-sm whitespace-nowrap text-muted-foreground transition-colors duration-150 hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/45 focus-visible:outline-none pointer-coarse:h-11',
                                        isActive &&
                                            'bg-caramel-soft font-medium text-foreground hover:bg-caramel-soft [&>svg]:text-caramel-ink',
                                    )}
                                >
                                    <item.icon
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    {t(item.title)}
                                </Link>
                            );
                        })}
                    </nav>
                </aside>

                <div className="min-w-0 flex-1 lg:max-w-2xl">
                    <section className="space-y-12">{children}</section>
                </div>
            </div>
        </div>
    );
}
