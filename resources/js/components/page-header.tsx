import type { ReactNode } from 'react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type PageHeaderProps = {
    title: string;
    description?: ReactNode;
    /** Buttons or other controls, aligned to the end and wrapping on small screens. */
    actions?: ReactNode;
    /** Small content beside the title, such as a status badge. */
    meta?: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
    className?: string;
};

export function PageHeader({
    title,
    description,
    actions,
    meta,
    breadcrumbs,
    className,
}: PageHeaderProps) {
    return (
        <header className={cn('flex flex-col gap-4', className)}>
            {breadcrumbs && breadcrumbs.length > 0 && (
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            )}
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div className="min-w-0 flex-1 basis-72 space-y-1.5">
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="font-heading text-[1.75rem] leading-tight font-semibold text-foreground sm:text-[2rem]">
                            {title}
                        </h1>
                        {meta}
                    </div>
                    {description && (
                        <p className="max-w-2xl text-[0.9375rem] text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {/* max-w-full: wider than the row (a phone, or the preform's three actions on a tablet), the buttons wrap instead of running off the clipped edge. */}
                {actions && (
                    <div className="flex max-w-full shrink-0 flex-wrap items-center gap-2 sm:ms-auto">
                        {actions}
                    </div>
                )}
            </div>
        </header>
    );
}
