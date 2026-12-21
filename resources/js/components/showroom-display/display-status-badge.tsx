import { StatusBadge } from '@/components/status-badge';
import type { StatusVariant } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import type { TranslationKey } from '@/lib/i18n';
import type { DisplayStatus, SaleChannel } from '@/types';

const variants: Record<DisplayStatus, StatusVariant> = {
    on_display: 'success',
    sold: 'brand',
    removed: 'neutral',
};

export function DisplayStatusBadge({
    status,
    saleChannel,
    archived = false,
    className,
}: {
    status: DisplayStatus;
    /** A sold item says whether it sold retail or wholesale. */
    saleChannel?: SaleChannel | null;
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

    const key =
        status === 'sold' && saleChannel
            ? `showroom_display.statuses.sold_${saleChannel}`
            : `showroom_display.statuses.${status}`;

    return (
        <StatusBadge variant={variants[status]} className={className}>
            {t(key as TranslationKey)}
        </StatusBadge>
    );
}
