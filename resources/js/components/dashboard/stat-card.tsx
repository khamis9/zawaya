import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { NotSet } from '@/components/not-set';
import { cn } from '@/lib/utils';

type StatCardProps = {
    label: string;
    hint: string;
    icon: LucideIcon;
    /** The figure, already formatted; null when it isn't available. */
    value: string | number | null;
    /** Money is Latin text and keeps its direction in Arabic. */
    isMoney?: boolean;
    /** The list this figure counts, with its filter applied; the whole card opens it. */
    href?: string | null;
};

/**
 * One figure on the dashboard. In a `DashboardSection` the cards share the
 * row: each is at least as wide as its basis and grows to fill what is left.
 */
export function StatCard({
    label,
    hint,
    icon: Icon,
    value,
    isMoney = false,
    href = null,
}: StatCardProps) {
    const card = (
        <dl
            className={cn(
                '@container flex h-full flex-col gap-4 rounded-xl border bg-card p-5 shadow-soft sm:p-6',
                href &&
                    'transition-[border-color,box-shadow] duration-150 group-hover:border-caramel-ink/40 group-hover:shadow-md',
            )}
        >
            <div className="flex items-center justify-between gap-3">
                <dt className="text-sm font-medium text-muted-foreground">
                    {label}
                </dt>
                <Icon
                    aria-hidden="true"
                    className="size-[1.125rem] shrink-0 text-caramel-ink"
                    strokeWidth={1.75}
                />
            </div>
            <dd className="space-y-1">
                {/* Sized by the card's own width: a six-figure amount fits a narrow card (tablet with the sidebar open). */}
                <span className="block font-heading text-2xl leading-none font-semibold text-caramel-ink tabular @[12rem]:text-3xl @[15rem]:text-4xl">
                    {value === null ? (
                        <NotSet className="text-xl font-medium text-muted-foreground" />
                    ) : isMoney ? (
                        <bdi dir="ltr">{value}</bdi>
                    ) : (
                        value
                    )}
                </span>
                <span className="block text-xs text-muted-foreground">
                    {hint}
                </span>
            </dd>
        </dl>
    );

    return (
        <li className="min-w-0 grow basis-48">
            {href ? (
                <Link
                    href={href}
                    prefetch
                    className="group block h-full rounded-xl outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45"
                >
                    {card}
                </Link>
            ) : (
                card
            )}
        </li>
    );
}
