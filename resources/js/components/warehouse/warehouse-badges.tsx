import { StatusBadge } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import type { WarehouseProgress, WarehouseState } from '@/types';

const stateVariants = {
    waiting: 'neutral',
    arrived: 'info',
    delivered: 'success',
    delivered_directly: 'success',
} as const;

/** Where one order's goods are. */
export function WarehouseStateBadge({ state }: { state: WarehouseState }) {
    const { t } = useTranslation();

    return (
        <StatusBadge variant={stateVariants[state]}>
            {t(`warehouse.state.${state}`)}
        </StatusBadge>
    );
}

/**
 * A preform's progress: ready for delivery, partly arrived (n of m) or
 * waiting. Nothing for a preform with no order, or one that is no longer
 * waiting for its delivery.
 */
export function WarehouseProgressBadge({
    progress,
}: {
    progress: WarehouseProgress;
}) {
    const { t } = useTranslation();

    if (progress.state === null) {
        return null;
    }

    return (
        <StatusBadge
            variant={
                progress.state === 'ready'
                    ? 'success'
                    : progress.state === 'partly'
                      ? 'warning'
                      : 'neutral'
            }
        >
            {t(`warehouse.progress.${progress.state}`, {
                complete: progress.complete,
                total: progress.total,
            })}
        </StatusBadge>
    );
}
