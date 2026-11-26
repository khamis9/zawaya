import { Head } from '@inertiajs/react';
import { Building2, Hash, MapPin, SlidersHorizontal } from 'lucide-react';
import { AreasTab } from '@/components/areas/areas-tab';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { RecordTabs } from '@/components/record-tabs';
import type { RecordTab } from '@/components/record-tabs';
import { BusinessDetailsForm } from '@/components/system-settings/business-details-form';
import { DefaultsForm } from '@/components/system-settings/defaults-form';
import { NumberingForm } from '@/components/system-settings/numbering-form';
import { useTranslation } from '@/hooks/use-translation';
import type { Area, SystemSettings } from '@/types';

type SettingsIndexProps = {
    areas: Area[];
    /** Null for someone who isn't an administrator: they get the areas only. */
    settings: SystemSettings | null;
    /** The number the next document of each series gets. */
    numbering: { preforms: number; receipts: number } | null;
};

export default function SettingsIndex({
    areas,
    settings,
    numbering,
}: SettingsIndexProps) {
    const { t } = useTranslation();

    const tabs: RecordTab[] = [
        {
            value: 'areas',
            label: t('modules.areas.title'),
            icon: MapPin,
            content: <AreasTab areas={areas} />,
        },
        ...(settings && numbering
            ? [
                  {
                      value: 'business',
                      label: t('system_settings.tabs.business'),
                      icon: Building2,
                      content: (
                          // Remounted after a save, to show the saved form of
                          // each value (phone numbers are tidied up).
                          <BusinessDetailsForm
                              key={JSON.stringify(settings)}
                              settings={settings}
                          />
                      ),
                  },
                  {
                      value: 'numbering',
                      label: t('system_settings.tabs.numbering'),
                      icon: Hash,
                      content: (
                          <div className="space-y-6">
                              <NumberingForm
                                  series="preforms"
                                  next={numbering.preforms}
                              />
                              <NumberingForm
                                  series="receipts"
                                  next={numbering.receipts}
                              />
                          </div>
                      ),
                  },
                  {
                      value: 'defaults',
                      label: t('system_settings.tabs.defaults'),
                      icon: SlidersHorizontal,
                      content: <DefaultsForm settings={settings} />,
                  },
              ]
            : []),
    ];

    return (
        <>
            <Head title={t('modules.settings.title')} />

            <PageContainer>
                <PageHeader
                    title={t('modules.settings.title')}
                    description={
                        settings ? t('modules.settings.description') : undefined
                    }
                />

                <RecordTabs label={t('modules.settings.title')} tabs={tabs} />
            </PageContainer>
        </>
    );
}
