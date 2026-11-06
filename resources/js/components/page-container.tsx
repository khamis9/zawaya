import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * The standard width and padding of a module page.
 */
export function PageContainer({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'mx-auto flex w-full max-w-6xl flex-1 flex-col gap-8 px-4 py-8 sm:px-6 lg:px-10 lg:py-10',
                className,
            )}
        >
            {children}
        </div>
    );
}
