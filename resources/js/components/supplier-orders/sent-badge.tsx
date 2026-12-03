import { StatusBadge } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import { formatDate } from '@/lib/format';

/** Whether the order was sent to the supplier, and when. */
export function SentBadge({ sentOn }: { sentOn: string | null }) {
    const { t } = useTranslation();

    return sentOn ? (
        <StatusBadge variant="info">
            {t('destinations.sent_on', { date: formatDate(sentOn) })}
        </StatusBadge>
    ) : (
        <StatusBadge variant="warning">
            {t('supplier_orders.not_sent_yet')}
        </StatusBadge>
    );
}
