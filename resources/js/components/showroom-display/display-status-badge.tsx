import { StatusBadge } from '@/components/status-badge';
import type { StatusVariant } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import type { DisplayStatus } from '@/types';

const variants: Record<DisplayStatus, StatusVariant> = {
    on_display: 'success',
    sold: 'brand',
    removed: 'neutral',
};

export function DisplayStatusBadge({
    status,
    archived = false,
    className,
}: {
    status: DisplayStatus;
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
            {t(`showroom_display.statuses.${status}`)}
        </StatusBadge>
    );
}
