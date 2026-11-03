import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { BrandLogo } from '@/components/brand-logo';
import { cn } from '@/lib/utils';

type EmptyStateProps = {
    title: string;
    description?: ReactNode;
    /** An icon for the situation; the brand mark is used when omitted. */
    icon?: LucideIcon;
    /** Primary next step(s), e.g. a "New preform" button. */
    action?: ReactNode;
    /** `framed` adds the corner-mark card used for full-page empty states. */
    variant?: 'framed' | 'plain';
    className?: string;
    children?: ReactNode;
};

/**
 * Tells people why a space is empty and what they can do next.
 */
export function EmptyState({
    title,
    description,
    icon: Icon,
    action,
    variant = 'framed',
    className,
    children,
}: EmptyStateProps) {
    return (
        <div
            className={cn(
                'flex flex-col items-center justify-center px-6 py-14 text-center',
                variant === 'framed' &&
                    'corner-frame rounded-2xl border border-dashed border-border bg-card/60',
                className,
            )}
        >
            <div className="mb-5 flex size-16 items-center justify-center rounded-full bg-caramel-soft">
                {Icon ? (
                    <Icon
                        aria-hidden="true"
                        className="size-7 text-caramel-ink"
                        strokeWidth={1.5}
                    />
                ) : (
                    <BrandLogo variant="mark" decorative className="h-8" />
                )}
            </div>
            <h2 className="font-heading text-xl font-semibold text-foreground">
                {title}
            </h2>
            {description && (
                <p className="mt-2 max-w-md text-sm text-muted-foreground">
                    {description}
                </p>
            )}
            {children}
            {action && (
                <div className="mt-6 flex flex-wrap items-center justify-center gap-2">
                    {action}
                </div>
            )}
        </div>
    );
}
