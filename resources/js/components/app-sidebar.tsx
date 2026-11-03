import { Link } from '@inertiajs/react';
import { BrandLogo } from '@/components/brand-logo';
import { NavSection } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
    SidebarRail,
    SidebarSeparator,
} from '@/components/ui/sidebar';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { dashboardNavItem, navGroups } from '@/lib/navigation';
import { dashboard } from '@/routes';

export function AppSidebar() {
    const { t } = useTranslation();
    const { can } = useAuth();

    const visibleGroups = navGroups
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => can(item.permission)),
        }))
        .filter((group) => group.items.length > 0);

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader className="items-center px-3 pt-6 pb-4 group-data-[collapsible=icon]:px-1 group-data-[collapsible=icon]:pt-4">
                <Link
                    href={dashboard()}
                    prefetch
                    aria-label={t('nav.home')}
                    className="flex items-center justify-center rounded-lg outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45"
                >
                    <BrandLogo
                        variant="logo"
                        decorative
                        className="h-[4.75rem] group-data-[collapsible=icon]:hidden"
                    />
                    <BrandLogo
                        variant="mark"
                        decorative
                        className="hidden h-8 group-data-[collapsible=icon]:inline-flex"
                    />
                </Link>
            </SidebarHeader>

            <SidebarSeparator className="mx-4 group-data-[collapsible=icon]:mx-2" />

            <SidebarContent className="pt-2 pb-4">
                <NavSection items={[dashboardNavItem]} matchChildren={false} />

                {visibleGroups.map((group) => (
                    <NavSection
                        key={group.key}
                        label={group.title}
                        items={group.items}
                    />
                ))}
            </SidebarContent>

            <SidebarRail />
        </Sidebar>
    );
}
