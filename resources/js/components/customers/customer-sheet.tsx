import { router } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useId, useMemo, useState } from 'react';
import { useWatch } from 'react-hook-form';
import * as z from 'zod';
import {
    AreaField,
    ChoiceField,
    TextareaField,
    TextField,
} from '@/components/form/form-fields';
import { ResourceSheet, ResourceSheetForm } from '@/components/resource-sheet';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { getJson } from '@/lib/http';
import { phoneCheck, show, store, update } from '@/routes/customers';
import type { Customer } from '@/types';

type DuplicateMatch = { id: number; name: string; url: string };

export type CustomerSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Edit this customer; omit to create one. */
    customer?: Customer | null;
    /** Prefill a new customer (e.g. from what was typed in a picker). */
    initialValues?: { name?: string; phone?: string };
    /** Called with the saved customer (from the server's `saved` flash). */
    onSaved?: (customer: Customer) => void;
};

/**
 * Create or edit a customer in a side sheet. Used on the customers pages and,
 * through CustomerPicker, wherever a customer is chosen (preforms…).
 */
export function CustomerSheet({
    open,
    onOpenChange,
    ...props
}: CustomerSheetProps) {
    return (
        <ResourceSheet open={open} onOpenChange={onOpenChange}>
            <CustomerForm {...props} onClose={() => onOpenChange(false)} />
        </ResourceSheet>
    );
}

function CustomerForm({
    customer,
    initialValues,
    onSaved,
    onClose,
}: Omit<CustomerSheetProps, 'open' | 'onOpenChange'> & {
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const [duplicates, setDuplicates] = useState<DuplicateMatch[]>([]);
    /** The phones the duplicate warning was computed for. */
    const [checkedPhones, setCheckedPhones] = useState('');

    const schema = useMemo(
        () =>
            z.object({
                name: z.string().trim().min(1).max(160),
                phone: z.string().trim().min(1).max(30),
                phone_secondary: z.string().trim().max(30),
                area: z
                    .object({ id: z.number(), name: z.string() })
                    .nullable()
                    .refine((area) => area !== null, {
                        message: t('zod.required'),
                    }),
                floor: z.string().trim().max(40),
                address: z.string().trim().max(500),
                type: z.enum(['retail', 'wholesale']),
                company_name: z.string().trim().max(160),
                notes: z.string().trim().max(2000),
            }),
        [t],
    );

    const form = useZodForm({
        schema,
        defaultValues: {
            name: customer?.name ?? initialValues?.name ?? '',
            phone: customer?.phone.display ?? initialValues?.phone ?? '',
            phone_secondary: customer?.phone_secondary?.display ?? '',
            area: customer?.area ?? null,
            floor: customer?.floor ?? '',
            address: customer?.address ?? '',
            type: customer?.type ?? 'retail',
            company_name: customer?.company_name ?? '',
            notes: customer?.notes ?? '',
        },
    });

    const type = useWatch({ control: form.control, name: 'type' });
    const companyName = useWatch({
        control: form.control,
        name: 'company_name',
    });

    const currentPhones = (): string[] =>
        [form.getValues('phone'), form.getValues('phone_secondary')]
            .map((phone) => phone.trim())
            .filter((phone) => phone.replace(/\D/g, '').length >= 6);

    const checkDuplicates = async (): Promise<DuplicateMatch[]> => {
        const phones = currentPhones();

        const responses = await Promise.all(
            phones.map((phone) =>
                getJson<{ matches: DuplicateMatch[] }>(
                    phoneCheck.url({
                        query: customer
                            ? { phone, ignore: customer.id }
                            : { phone },
                    }),
                ).catch(() => ({ matches: [] })),
            ),
        );

        const matches = [
            ...new Map(
                responses
                    .flatMap((response) => response.matches)
                    .map((match) => [match.id, match]),
            ).values(),
        ];

        setDuplicates(matches);
        setCheckedPhones(phones.join('|'));

        return matches;
    };

    const submit = form.handleSubmit((data) => {
        const payload = {
            name: data.name,
            phone: data.phone,
            phone_secondary: data.phone_secondary || null,
            area_id: data.area?.id,
            floor: data.floor || null,
            address: data.address || null,
            type: data.type,
            company_name: data.company_name || null,
            notes: data.notes || null,
            // The warning in the footer was shown for these numbers: saving confirms it.
            allow_duplicate_phone:
                duplicates.length > 0 &&
                checkedPhones === currentPhones().join('|'),
        };

        const options = {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onFlash: (flash: { saved?: { customer?: Customer } }) => {
                if (flash.saved?.customer) {
                    onSaved?.(flash.saved.customer);
                }
            },
            onSuccess: () => onClose(),
            onError: (errors: Record<string, string>) => {
                const { area_id: areaError, ...rest } = errors;
                form.setServerErrors(
                    areaError ? { ...rest, area: areaError } : rest,
                );

                if (errors.phone || errors.phone_secondary) {
                    void checkDuplicates();
                }
            },
        };

        if (customer) {
            router.put(update.url(customer.id), payload, options);
        } else {
            router.post(store.url(), payload, options);
        }
    });

    const duplicateNotice = duplicates.length > 0 && (
        <div
            role="status"
            className="flex gap-3 rounded-lg border border-warning/25 bg-warning-soft px-3.5 py-3 text-sm text-warning"
        >
            <TriangleAlert
                aria-hidden="true"
                className="mt-0.5 size-4 shrink-0"
            />
            <div className="space-y-1">
                <p className="font-semibold">
                    {t('customers.duplicate_title')}
                </p>
                <p>{t('customers.duplicate_description')}</p>
                <ul className="flex flex-wrap gap-x-4 gap-y-1 pt-0.5">
                    {duplicates.map((match) => (
                        <li key={match.id}>
                            <a
                                href={show.url(match.id)}
                                target="_blank"
                                rel="noopener"
                                className="touch-hitbox font-medium underline underline-offset-4"
                            >
                                {t('customers.duplicate_open', {
                                    name: match.name,
                                })}
                            </a>
                        </li>
                    ))}
                </ul>
            </div>
        </div>
    );

    return (
        <ResourceSheetForm
            title={
                customer
                    ? t('common.edit_named', { name: customer.name })
                    : t('customers.new')
            }
            description={
                customer
                    ? t('customers.edit_description')
                    : t('customers.create_description')
            }
            formId={formId}
            submitting={submitting}
            submitLabel={
                duplicates.length > 0 ? t('customers.save_anyway') : undefined
            }
            footerNotice={duplicateNotice}
            onCancel={onClose}
        >
            <form
                id={formId}
                onSubmit={submit}
                noValidate
                className="grid gap-5 sm:grid-cols-2"
            >
                <TextField
                    control={form.control}
                    name="name"
                    label={t('fields.name')}
                    required
                    autoComplete="off"
                    className="sm:col-span-2"
                />
                <TextField
                    control={form.control}
                    name="phone"
                    label={t('fields.phone')}
                    required
                    type="tel"
                    dir="ltr"
                    inputMode="tel"
                    autoComplete="off"
                    placeholder={t('fields.phone_placeholder')}
                    onBlurCapture={() => void checkDuplicates()}
                />
                <TextField
                    control={form.control}
                    name="phone_secondary"
                    label={t('fields.phone_secondary')}
                    type="tel"
                    dir="ltr"
                    inputMode="tel"
                    autoComplete="off"
                    onBlurCapture={() => void checkDuplicates()}
                />
                <p className="-mt-3 text-xs text-muted-foreground sm:col-span-2">
                    {t('phone.hint')}
                </p>
                <AreaField
                    control={form.control}
                    name="area"
                    label={t('fields.area')}
                    required
                />
                <TextField
                    control={form.control}
                    name="floor"
                    label={t('fields.floor')}
                    placeholder={t('customers.floor_placeholder')}
                />
                <TextareaField
                    control={form.control}
                    name="address"
                    label={t('fields.address')}
                    placeholder={t('customers.address_placeholder')}
                    rows={2}
                    className="sm:col-span-2"
                />
                <ChoiceField
                    control={form.control}
                    name="type"
                    label={t('fields.customer_type')}
                    description={t('customers.type_hint')}
                    required
                    options={[
                        { value: 'retail', label: t('customers.types.retail') },
                        {
                            value: 'wholesale',
                            label: t('customers.types.wholesale'),
                        },
                    ]}
                    className="sm:col-span-2"
                />
                {(type === 'wholesale' || companyName !== '') && (
                    <TextField
                        control={form.control}
                        name="company_name"
                        label={t('fields.company_name')}
                        description={t('customers.company_hint')}
                        className="sm:col-span-2"
                    />
                )}
                <TextareaField
                    control={form.control}
                    name="notes"
                    label={t('fields.notes')}
                    rows={3}
                    className="sm:col-span-2"
                />
            </form>
        </ResourceSheetForm>
    );
}
