import { StatusBadge } from '@/components/status-badge';
import type { StatusVariant } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import type { MaintenanceStatus } from '@/types';

const variants: Record<MaintenanceStatus, StatusVariant> = {
    open: 'warning',
    scheduled: 'info',
    done: 'success',
    cancelled: 'neutral',
};

export function MaintenanceStatusBadge({
    status,
    archived = false,
    className,
}: {
    status: MaintenanceStatus;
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
            {t(`maintenance.statuses.${status}`)}
        </StatusBadge>
    );
}
