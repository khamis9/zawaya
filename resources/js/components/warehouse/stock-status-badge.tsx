import { StatusBadge } from '@/components/status-badge';
import type { StatusVariant } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import type { StockStatus } from '@/types';

const variants: Record<StockStatus, StatusVariant> = {
    in_stock: 'success',
    sold: 'brand',
    removed: 'neutral',
};

export function StockStatusBadge({
    status,
    archived = false,
    className,
}: {
    status: StockStatus;
    archived?: boolean;
    className?: string;
}) {
    const { t } = useTranslation();

    if (archived) {
        return (
            <StatusBadge variant="neutral" className={className}>
                {t('status.archived')}
            </StatusBadge>
        );
    }

    return (
        <StatusBadge variant={variants[status]} className={className}>
            {t(`warehouse.stock.statuses.${status}`)}
        </StatusBadge>
    );
}
