import type { LucideIcon } from 'lucide-react';
import { NotSet } from '@/components/not-set';

type StatCardProps = {
    label: string;
    hint: string;
    icon: LucideIcon;
    /** The figure, already formatted; null when it isn't available. */
    value: string | number | null;
    /** Money is Latin text and keeps its direction in Arabic. */
    isMoney?: boolean;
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
}: StatCardProps) {
    return (
        <li className="min-w-0 grow basis-48">
            <dl className="@container flex h-full flex-col gap-4 rounded-xl border bg-card p-5 shadow-soft sm:p-6">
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
        </li>
    );
}
