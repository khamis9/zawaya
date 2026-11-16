import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { EmptyValueProvider, NotSet } from '@/components/not-set';
import { cn } from '@/lib/utils';

/**
 * A titled card of label/value pairs on a detail page.
 */
export function InfoCard({
    title,
    icon: Icon,
    action,
    children,
    columns = 2,
    className,
}: {
    title: string;
    icon?: LucideIcon;
    action?: ReactNode;
    children: ReactNode;
    /** One column for narrow side cards. */
    columns?: 1 | 2;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'rounded-xl border bg-card p-5 shadow-soft sm:p-6',
                className,
            )}
        >
            <div className="mb-4 flex items-center gap-3">
                {Icon && (
                    <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-caramel-soft">
                        <Icon
                            aria-hidden="true"
                            className="size-4 text-caramel-ink"
                        />
                    </span>
                )}
                <h2 className="me-auto text-sm font-semibold text-foreground">
                    {title}
                </h2>
                {action}
            </div>
            <dl
                className={cn(
                    'grid gap-x-6 gap-y-4',
                    columns === 2 && 'sm:grid-cols-2',
                )}
            >
                {children}
            </dl>
        </section>
    );
}

/**
 * One label/value pair. Empty values show a muted "Not set"; so do
 * `<Money>` and `<DateDisplay>` placed inside.
 */
export function InfoItem({
    label,
    children,
    wide = false,
}: {
    label: string;
    children?: ReactNode;
    /** Span both columns (addresses, notes). */
    wide?: boolean;
}) {
    const isEmpty =
        children === null || children === undefined || children === '';

    return (
        <div className={cn('min-w-0 space-y-1', wide && 'sm:col-span-2')}>
            <dt className="text-xs font-medium text-muted-foreground">
                {label}
            </dt>
            <dd className="text-sm break-words whitespace-pre-line text-foreground">
                {isEmpty ? (
                    <NotSet />
                ) : (
                    <EmptyValueProvider style="not_set">
                        {children}
                    </EmptyValueProvider>
                )}
            </dd>
        </div>
    );
}
