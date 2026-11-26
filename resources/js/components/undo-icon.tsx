import { Undo2 } from 'lucide-react';
import type { LucideIcon, LucideProps } from 'lucide-react';
import { forwardRef } from 'react';
import { cn } from '@/lib/utils';

/**
 * The undo arrow, mirrored in Arabic so it points back the way the text reads.
 * Use this everywhere instead of lucide's `Undo2` (a test enforces it).
 */
export const UndoIcon: LucideIcon = forwardRef<SVGSVGElement, LucideProps>(
    function UndoIcon({ className, ...props }, ref) {
        return (
            <Undo2
                ref={ref}
                className={cn('rtl:-scale-x-100', className)}
                {...props}
            />
        );
    },
);
