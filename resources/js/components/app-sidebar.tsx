import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import { BrandLogo } from '@/components/brand-logo';
import { NavSection } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
    SidebarRail,
    SidebarSeparator,
    useSidebar,
} from '@/components/ui/sidebar';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import {
    dashboardNavItem,
    isPreformArchive,
    modules,
    navGroups,
    preformArchiveNavItem,
    weeklyPlanNavItem,
} from '@/lib/navigation';
import { canSeeWeeklyPlan } from '@/lib/weekly-plan';
import { dashboard } from '@/routes';

/**
 * The nav list scrolls without a scrollbar. A soft fade at the top or bottom
 * edge appears only while there is more to scroll in that direction.
 */
function ScrollingNav({ children }: { children: ReactNode }) {
    const scroller = useRef<HTMLDivElement>(null);
    const [more, setMore] = useState({ above: false, below: false });

    useEffect(() => {
        const element = scroller.current;

        if (!element) {
            return;
        }

        const measure = (): void =>
            setMore({
                above: element.scrollTop > 1,
                below:
                    element.scrollTop + element.clientHeight <
                    element.scrollHeight - 1,
            });

        measure();
        element.addEventListener('scroll', measure, { passive: true });

        const observer = new ResizeObserver(measure);
        observer.observe(element);

        if (element.firstElementChild) {
            observer.observe(element.firstElementChild);
        }

        return () => {
            element.removeEventListener('scroll', measure);
            observer.disconnect();
        };
    }, []);

    const fade =
        'pointer-events-none absolute inset-x-0 z-10 h-8 transition-opacity duration-150 motion-reduce:transition-none';

    return (
        <div className="relative flex min-h-0 flex-1 flex-col">
            <SidebarContent
                ref={scroller}
                className="scrollbar-hidden pt-2 pb-10"
            >
                {children}
            </SidebarContent>
            <div
                aria-hidden="true"
                className={`${fade} top-0 bg-gradient-to-b from-sidebar to-transparent ${more.above ? 'opacity-100' : 'opacity-0'}`}
            />
            <div
                aria-hidden="true"
                className={`${fade} bottom-0 bg-gradient-to-t from-sidebar to-transparent ${more.below ? 'opacity-100' : 'opacity-0'}`}
            />
        </div>
    );
}

export function AppSidebar() {
    const { t } = useTranslation();
    const { can } = useAuth();
    const { state, isMobile, setOpen } = useSidebar();

    const visibleGroups = navGroups
        .map((group) => ({
            ...group,
            items: [
                // The archive is its own item, so Preforms steps aside there.
                ...group.items.map((item) =>
                    item === modules.preforms
                        ? { ...item, isInactiveOn: isPreformArchive }
                        : item,
                ),
                ...(group.key === 'sales' ? [preformArchiveNavItem] : []),
            ].filter((item) => can(item.permission)),
        }))
        .filter((group) => group.items.length > 0);

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader className="items-center px-3 pt-6 pb-4 group-data-[collapsible=icon]:px-1 group-data-[collapsible=icon]:pt-4">
                <Link
                    href={dashboard()}
                    prefetch
                    aria-label={t('nav.home')}
                    // In the collapsed rail a click on the mark expands the
                    // sidebar; the keyboard (detail 0) still goes home.
                    onClick={(event) => {
                        if (
                            state === 'collapsed' &&
                            !isMobile &&
                            event.detail > 0
                        ) {
                            event.preventDefault();
                            setOpen(true);
                        }
                    }}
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

            <ScrollingNav>
                <NavSection
                    items={
                        canSeeWeeklyPlan(can)
                            ? [dashboardNavItem, weeklyPlanNavItem]
                            : [dashboardNavItem]
                    }
                    matchChildren={false}
                />

                {visibleGroups.map((group) => (
                    <NavSection
                        key={group.key}
                        label={group.title}
                        items={group.items}
                    />
                ))}
            </ScrollingNav>

            <SidebarRail />
        </Sidebar>
    );
}
