import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import * as z from 'zod';
import { ChoiceField, TextField } from '@/components/form/form-fields';
import { nativeLanguageNames } from '@/components/language-toggle';
import { SettingsCard } from '@/components/system-settings/settings-card';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { defaults } from '@/routes/admin/settings';
import type { SystemSettings } from '@/types';

const MAX_LEAD_DAYS = 365;

/** The print language and the delivery lead time everything starts with. */
export function DefaultsForm({ settings }: { settings: SystemSettings }) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);

    const schema = useMemo(
        () =>
            z.object({
                default_print_language: z.enum(['ar', 'en']),
                default_delivery_lead_days: z
                    .string()
                    .trim()
                    .min(1)
                    .refine(
                        (value) =>
                            /^\d+$/.test(value) &&
                            Number(value) <= MAX_LEAD_DAYS,
                        {
                            error: t('system_settings.errors.lead_days', {
                                max: MAX_LEAD_DAYS,
                            }),
                        },
                    ),
            }),
        [t],
    );
    const form = useZodForm({
        schema,
        defaultValues: {
            default_print_language: settings.default_print_language,
            default_delivery_lead_days: String(
                settings.default_delivery_lead_days,
            ),
        },
    });

    const submit = form.handleSubmit((data) =>
        router.put(
            defaults.url(),
            {
                default_print_language: data.default_print_language,
                default_delivery_lead_days: Number(
                    data.default_delivery_lead_days,
                ),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSubmitting(true),
                onFinish: () => setSubmitting(false),
                onError: (errors) => form.setServerErrors(errors),
            },
        ),
    );

    return (
        <SettingsCard
            title={t('system_settings.defaults.title')}
            description={t('system_settings.defaults.description')}
            onSubmit={() => void submit()}
            submitting={submitting}
        >
            <ChoiceField
                control={form.control}
                name="default_print_language"
                label={t('fields.default_print_language')}
                description={t('system_settings.defaults.print_language_hint')}
                required
                options={(['ar', 'en'] as const).map((language) => ({
                    value: language,
                    label: nativeLanguageNames[language],
                }))}
            />
            <TextField
                control={form.control}
                name="default_delivery_lead_days"
                label={t('fields.default_delivery_lead_days')}
                description={t('system_settings.defaults.lead_days_hint')}
                required
                dir="ltr"
                inputMode="numeric"
                autoComplete="off"
                className="tabular sm:max-w-80"
            />
        </SettingsCard>
    );
}
