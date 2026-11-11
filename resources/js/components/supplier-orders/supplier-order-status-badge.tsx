import { StatusBadge } from '@/components/status-badge';
import type { StatusVariant } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import type { SupplierOrderStatus } from '@/types';

const variants: Record<SupplierOrderStatus, StatusVariant> = {
    ordered: 'info',
    received: 'success',
    cancelled: 'danger',
};

export function SupplierOrderStatusBadge({
    status,
}: {
    status: SupplierOrderStatus;
}) {
    const { t } = useTranslation();

    return (
        <StatusBadge variant={variants[status]}>
            {t(`supplier_orders.statuses.${status}`)}
        </StatusBadge>
    );
}
