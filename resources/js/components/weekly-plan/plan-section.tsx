import type { ReactNode } from 'react';
import { useTranslation } from '@/hooks/use-translation';
import { formatDate, formatWeekday } from '@/lib/format';
import type { WeeklyPlanSection } from '@/lib/weekly-plan';
import { sectionIcons, sectionTitle } from '@/lib/weekly-plan';
import { cn } from '@/lib/utils';

/**
 * One section of the weekly plan: a card with its icon, title and a short
 * summary, anchored so the section chips can jump to it.
 */
export function PlanSection({
    section,
    summary,
    actions,
    children,
}: {
    section: WeeklyPlanSection;
    summary?: ReactNode;
    actions?: ReactNode;
    children: ReactNode;
}) {
    const { t } = useTranslation();
    const Icon = sectionIcons[section];

    return (
        <section
            id={`plan-${section}`}
            aria-labelledby={`plan-${section}-title`}
            className="scroll-mt-24 rounded-2xl border border-border bg-card shadow-xs"
        >
            <header className="flex flex-wrap items-center gap-3 border-b border-border/70 px-4 py-3.5 sm:px-5">
                <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-caramel-soft text-caramel-ink">
                    <Icon aria-hidden="true" className="size-4.5" />
                </span>
                <div className="min-w-0 flex-1">
                    <h2
                        id={`plan-${section}-title`}
                        className="font-heading text-lg leading-tight"
                    >
                        {t(sectionTitle(section))}
                    </h2>
                    {summary && (
                        <p className="text-sm text-muted-foreground tabular">
                            {summary}
                        </p>
                    )}
                </div>
                {actions}
            </header>
            <div className="p-2 sm:p-3">{children}</div>
        </section>
    );
}

/** A day's heading inside a section ("Monday 30/11/2026 · 3"). */
export function DayHeading({ date, count }: { date: string; count?: number }) {
    const { locale } = useTranslation();

    return (
        <h3 className="flex items-baseline gap-2 px-2 pt-3 pb-1.5 text-sm font-semibold">
            <span>{formatWeekday(date, locale)}</span>
            <span
                dir="ltr"
                className="font-normal text-muted-foreground tabular"
            >
                {formatDate(date)}
            </span>
            {count !== undefined && (
                <span className="ms-auto rounded-full bg-muted px-2 text-xs font-medium text-muted-foreground tabular">
                    {count}
                </span>
            )}
        </h3>
    );
}

/** A group heading inside a section ("Overdue", "Not scheduled yet"). */
export function GroupHeading({
    children,
    tone = 'default',
    count,
}: {
    children: ReactNode;
    tone?: 'default' | 'warning';
    count?: number;
}) {
    return (
        <h3
            className={cn(
                'flex items-center gap-2 px-2 pt-3 pb-1.5 text-sm font-semibold',
                tone === 'warning' && 'text-warning',
            )}
        >
            <span>{children}</span>
            {count !== undefined && (
                <span
                    className={cn(
                        'ms-auto rounded-full px-2 text-xs font-medium tabular',
                        tone === 'warning'
                            ? 'bg-warning-soft text-warning'
                            : 'bg-muted text-muted-foreground',
                    )}
                >
                    {count}
                </span>
            )}
        </h3>
    );
}

/** A row in a section's list: rounded, with a quiet hover. */
export function PlanRow({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <li
            className={cn(
                'rounded-xl px-2 py-2.5 transition-colors duration-150 hover:bg-muted/60 sm:px-3',
                className,
            )}
        >
            {children}
        </li>
    );
}

export function SectionEmpty({ children }: { children: ReactNode }) {
    return (
        <p className="px-3 py-6 text-center text-sm text-muted-foreground">
            {children}
        </p>
    );
}
