import { Head } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { EmptyState } from '@/components/empty-state';
import { useTranslation } from '@/hooks/use-translation';
import type { ModuleKey } from '@/lib/navigation';
import { modules } from '@/lib/navigation';

/**
 * Stand-in page for a module that is planned but not built yet.
 */
export function ModulePlaceholder({ module }: { module: ModuleKey }) {
    const { t } = useTranslation();
    const definition = modules[module];

    return (
        <>
            <Head title={t(definition.title)} />

            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-8 px-4 py-8 sm:px-6 lg:px-10 lg:py-10">
                <PageHeader
                    title={t(definition.title)}
                    description={t(definition.description)}
                    meta={
                        definition.available ? undefined : (
                            <StatusBadge variant="neutral">
                                {t('modules.coming_soon')}
                            </StatusBadge>
                        )
                    }
                />

                <EmptyState
                    icon={definition.icon}
                    title={t('placeholder.title')}
                    description={t('placeholder.description')}
                    className="flex-1"
                />
            </div>
        </>
    );
}
