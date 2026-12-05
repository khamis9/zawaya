import { Link, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarSeparator,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTranslation } from '@/hooks/use-translation';
import type { TranslationKey } from '@/lib/i18n';
import type { RouteDefinition } from '@/wayfinder';

export type NavLinkItem = {
    title: TranslationKey;
    href: () => RouteDefinition<'get'>;
    icon: LucideIcon;
    /** Other pages where this item counts as active. */
    alsoActiveOn?: ReadonlyArray<() => RouteDefinition<'get'>>;
    /**
     * For items that differ by the query string: whether the page (path and
     * query) is this one. Replaces the path match.
     */
    isActiveOn?: (url: string) => boolean;
    /** Not active where this holds (a narrower item claims the page). */
    isInactiveOn?: (url: string) => boolean;
};

type NavSectionProps = {
    label?: TranslationKey;
    items: readonly NavLinkItem[];
    /** Match nested URLs too (e.g. /preforms/12 keeps "Preforms" active). */
    matchChildren?: boolean;
};

export function NavSection({
    label,
    items,
    matchChildren = true,
}: NavSectionProps) {
    const { t } = useTranslation();
    const { url } = usePage();
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <SidebarGroup className="py-1.5 group-data-[collapsible=icon]:py-1">
            {label && (
                <>
                    <SidebarGroupLabel>{t(label)}</SidebarGroupLabel>
                    {/* In icon mode the heading is replaced by a thin divider. */}
                    <SidebarSeparator className="mx-auto mb-1 hidden group-data-[collapsible=icon]:block data-[orientation=horizontal]:w-6" />
                </>
            )}
            <SidebarGroupContent>
                <SidebarMenu>
                    {items.map((item) => {
                        const href = item.href();
                        const matchesPath = [
                            href,
                            ...(item.alsoActiveOn ?? []).map((route) =>
                                route(),
                            ),
                        ].some((candidate) =>
                            matchChildren
                                ? isCurrentOrParentUrl(candidate)
                                : isCurrentUrl(candidate),
                        );
                        const isActive = item.isActiveOn
                            ? item.isActiveOn(url)
                            : matchesPath && !item.isInactiveOn?.(url);

                        return (
                            <SidebarMenuItem key={item.title}>
                                <SidebarMenuButton
                                    asChild
                                    isActive={isActive}
                                    tooltip={t(item.title)}
                                >
                                    <Link href={href} prefetch>
                                        <item.icon aria-hidden="true" />
                                        <span>{t(item.title)}</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        );
                    })}
                </SidebarMenu>
            </SidebarGroupContent>
        </SidebarGroup>
    );
}
