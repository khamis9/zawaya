import { StatusBadge } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';

export function SupplierStatusBadge({ active }: { active: boolean }) {
    const { t } = useTranslation();

    return (
        <StatusBadge variant={active ? 'success' : 'neutral'}>
            {t(active ? 'status.active' : 'status.inactive')}
        </StatusBadge>
    );
}
