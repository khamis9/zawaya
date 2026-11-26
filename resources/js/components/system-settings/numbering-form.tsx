import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import * as z from 'zod';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { TextField } from '@/components/form/form-fields';
import { SettingsCard } from '@/components/system-settings/settings-card';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { numbering } from '@/routes/admin/settings';

export type DocumentSeries = 'preforms' | 'receipts';

const MAX_NUMBER = 999_999_999;

/**
 * One document series: the number the next one gets, and raising it. Raising
 * can't be undone, so it is confirmed first.
 */
export function NumberingForm({
    series,
    next,
}: {
    series: DocumentSeries;
    next: number;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const [confirming, setConfirming] = useState<number | null>(null);

    const schema = useMemo(
        () =>
            z.object({
                next: z
                    .string()
                    .trim()
                    .min(1)
                    .refine(
                        (value) =>
                            /^\d+$/.test(value) &&
                            Number(value) > next &&
                            Number(value) <= MAX_NUMBER,
                        {
                            error: t(
                                'system_settings.errors.number_not_higher',
                                { number: next },
                            ),
                        },
                    ),
            }),
        [next, t],
    );
    const form = useZodForm({ schema, defaultValues: { next: '' } });

    const submit = form.handleSubmit((data) =>
        setConfirming(Number(data.next)),
    );

    const raise = (value: number): Promise<void> =>
        new Promise((resolve) =>
            router.put(
                numbering.url(series),
                { next: value },
                {
                    preserveScroll: true,
                    preserveState: true,
                    onStart: () => setSubmitting(true),
                    onSuccess: () => form.reset({ next: '' }),
                    onError: (errors) => form.setServerErrors(errors),
                    onFinish: () => {
                        setSubmitting(false);
                        resolve();
                    },
                },
            ),
        );

    return (
        <>
            <SettingsCard
                title={t(`system_settings.numbering.${series}.title`)}
                description={t(
                    `system_settings.numbering.${series}.description`,
                )}
                onSubmit={() => void submit()}
                submitting={submitting}
                submitLabel={t('system_settings.numbering.raise')}
            >
                <div className="grid items-start gap-5 sm:grid-cols-2">
                    <dl className="space-y-1">
                        <dt className="text-sm font-medium">
                            {t('fields.next_number')}
                        </dt>
                        <dd
                            className="text-2xl font-semibold text-caramel-ink tabular"
                            data-test={`next-number-${series}`}
                        >
                            {next}
                        </dd>
                    </dl>
                    <TextField
                        control={form.control}
                        name="next"
                        label={t('system_settings.numbering.raise_to')}
                        description={t('system_settings.numbering.hint')}
                        dir="ltr"
                        inputMode="numeric"
                        autoComplete="off"
                        className="tabular"
                    />
                </div>
            </SettingsCard>
            <ConfirmDialog
                open={confirming !== null}
                onOpenChange={(open) => !open && setConfirming(null)}
                title={t('system_settings.numbering.confirm_title', {
                    number: confirming ?? next,
                })}
                description={t(
                    'system_settings.numbering.confirm_description',
                    {
                        number: confirming ?? next,
                    },
                )}
                confirmLabel={t('system_settings.numbering.raise')}
                onConfirm={() =>
                    confirming === null ? undefined : raise(confirming)
                }
            />
        </>
    );
}
