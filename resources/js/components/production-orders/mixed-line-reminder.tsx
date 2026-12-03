import { TriangleAlert } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

/**
 * A draft order of a line that is partly bought from a supplier still holds the
 * whole line. Showroom only; it never names the supplier.
 */
export function MixedLineReminder({ className }: { className?: string }) {
    const { t } = useTranslation();

    return (
        <p
            className={cn(
                'flex items-start gap-1.5 rounded-lg bg-warning-soft p-2 text-sm text-warning',
                className,
            )}
        >
            <TriangleAlert
                aria-hidden="true"
                className="mt-0.5 size-4 shrink-0"
            />
            {t('production_orders.mixed_reminder')}
        </p>
    );
}
