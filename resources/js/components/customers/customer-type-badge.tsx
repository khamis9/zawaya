import { StatusBadge } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import type { CustomerType } from '@/types';

/** Wholesale stands out in caramel; retail stays quiet. */
export function CustomerTypeBadge({
    type,
    className,
}: {
    type: CustomerType;
    className?: string;
}) {
    const { t } = useTranslation();

    return (
        <StatusBadge
            variant={type === 'wholesale' ? 'brand' : 'neutral'}
            className={className}
        >
            {t(`customers.types.${type}`)}
        </StatusBadge>
    );
}
