import { router } from '@inertiajs/react';
import { useState } from 'react';
import * as z from 'zod';
import { TextField } from '@/components/form/form-fields';
import { SettingsCard } from '@/components/system-settings/settings-card';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { business } from '@/routes/admin/settings';
import type { SystemSettings } from '@/types';

const text = (max: number) => z.string().trim().max(max);

const schema = z.object({
    shop_name_ar: text(100),
    shop_name_en: text(100),
    phone_1: text(30),
    phone_2: text(30),
    phone_3: text(30),
    address_ar: text(160),
    address_en: text(160),
    footer_note: text(200),
});

const PHONE_FIELDS = ['phone_1', 'phone_2', 'phone_3'] as const;

/**
 * The shop's details as printed on preforms, receipts and statements. Every
 * field is optional.
 */
export function BusinessDetailsForm({
    settings,
}: {
    settings: SystemSettings;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema,
        defaultValues: {
            shop_name_ar: settings.shop_name_ar ?? '',
            shop_name_en: settings.shop_name_en ?? '',
            phone_1: settings.phones[0] ?? '',
            phone_2: settings.phones[1] ?? '',
            phone_3: settings.phones[2] ?? '',
            address_ar: settings.address_ar ?? '',
            address_en: settings.address_en ?? '',
            footer_note: settings.footer_note ?? '',
        },
    });

    const submit = form.handleSubmit((data) => {
        const { phone_1, phone_2, phone_3, ...details } = data;

        router.put(
            business.url(),
            {
                ...details,
                phones: [phone_1, phone_2, phone_3].map(
                    (phone) => phone || null,
                ),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSubmitting(true),
                onFinish: () => setSubmitting(false),
                onError: (errors) =>
                    form.setServerErrors(
                        Object.fromEntries(
                            Object.entries(errors).map(([key, message]) => [
                                key.replace(
                                    /^phones\.(\d)$/,
                                    (_match, index) =>
                                        PHONE_FIELDS[Number(index)],
                                ),
                                message,
                            ]),
                        ),
                    ),
            },
        );
    });

    return (
        <SettingsCard
            title={t('system_settings.business.title')}
            description={t('system_settings.business.description')}
            onSubmit={() => void submit()}
            submitting={submitting}
        >
            <div className="grid gap-5 sm:grid-cols-2">
                <TextField
                    control={form.control}
                    name="shop_name_ar"
                    label={t('fields.shop_name_ar')}
                    dir="rtl"
                    lang="ar"
                    autoComplete="off"
                />
                <TextField
                    control={form.control}
                    name="shop_name_en"
                    label={t('fields.shop_name_en')}
                    dir="ltr"
                    lang="en"
                    autoComplete="off"
                />
                <TextField
                    control={form.control}
                    name="address_ar"
                    label={t('fields.address_ar')}
                    dir="rtl"
                    lang="ar"
                    autoComplete="off"
                />
                <TextField
                    control={form.control}
                    name="address_en"
                    label={t('fields.address_en')}
                    dir="ltr"
                    lang="en"
                    autoComplete="off"
                />
            </div>
            <div className="grid gap-5 sm:grid-cols-3">
                {PHONE_FIELDS.map((name, index) => (
                    <TextField
                        key={name}
                        control={form.control}
                        name={name}
                        label={t('system_settings.business.phone', {
                            number: index + 1,
                        })}
                        type="tel"
                        dir="ltr"
                        inputMode="tel"
                        autoComplete="off"
                        placeholder={t('fields.phone_placeholder')}
                    />
                ))}
            </div>
            <TextField
                control={form.control}
                name="footer_note"
                label={t('fields.footer_note')}
                description={t('system_settings.business.footer_hint')}
                dir="auto"
                maxLength={200}
                autoComplete="off"
            />
        </SettingsCard>
    );
}
