import { Archive } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';

/**
 * Shown at the top of an archived record's page.
 */
export function ArchivedNotice() {
    const { t } = useTranslation();

    return (
        <div
            role="status"
            className="flex items-start gap-3 rounded-xl border border-warning/25 bg-warning-soft px-4 py-3 text-sm text-warning"
        >
            <Archive aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
            <div className="space-y-0.5">
                <p className="font-semibold">
                    {t('common.archived_notice_title')}
                </p>
                <p>{t('common.archived_notice')}</p>
            </div>
        </div>
    );
}
