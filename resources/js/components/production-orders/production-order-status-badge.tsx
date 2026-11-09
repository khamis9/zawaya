import { StatusBadge } from '@/components/status-badge';
import type { StatusVariant } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import type { ProductionOrderStatus } from '@/types';

const variants: Record<ProductionOrderStatus, StatusVariant> = {
    draft: 'neutral',
    sent: 'info',
    cancelled: 'danger',
};

export function ProductionOrderStatusBadge({
    status,
}: {
    status: ProductionOrderStatus;
}) {
    const { t } = useTranslation();

    return (
        <StatusBadge variant={variants[status]}>
            {t(`production_orders.statuses.${status}`)}
        </StatusBadge>
    );
}
