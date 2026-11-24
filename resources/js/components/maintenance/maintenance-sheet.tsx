import { router } from '@inertiajs/react';
import { Phone } from 'lucide-react';
import { useId, useMemo, useState } from 'react';
import { Controller, useWatch } from 'react-hook-form';
import * as z from 'zod';
import { CustomerPicker } from '@/components/customers/customer-picker';
import { DateField } from '@/components/form/date-field';
import { TextareaField, TextField } from '@/components/form/form-fields';
import {
    emptyMultiImageValue,
    MultiImageField,
} from '@/components/images/multi-image-field';
import type { MultiImageValue } from '@/components/images/multi-image-field';
import { PhoneLink } from '@/components/phone-link';
import { PreformPicker } from '@/components/preforms/preform-picker';
import { ResourceSheet, ResourceSheetForm } from '@/components/resource-sheet';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { formatDate, todayIsoDate } from '@/lib/format';
import { isoDate, optionalIsoDate } from '@/lib/zod';
import { store, update } from '@/routes/maintenance';
import type { Customer, MaintenanceRequest, PreformOption } from '@/types';

type MaintenanceSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Edit this request. */
    request?: MaintenanceRequest | null;
    /** Start a new request for this customer (from the customer's page). */
    customer?: Customer | null;
    /** Start a new request for this preform (from the preform's page). */
    preform?: PreformOption | null;
};

/**
 * Take an after-sales request, or edit one still to be handled: the customer
 * (their phone and area are shown), optionally their original preform, the
 * request and visit dates, what is wrong, who handles it, and photos. There is
 * no cost: repairs are on the business.
 */
export function MaintenanceSheet({
    open,
    onOpenChange,
    ...props
}: MaintenanceSheetProps) {
    return (
        <ResourceSheet open={open} onOpenChange={onOpenChange}>
            <MaintenanceForm {...props} onClose={() => onOpenChange(false)} />
        </ResourceSheet>
    );
}

function MaintenanceForm({
    request,
    customer: initialCustomer,
    preform: initialPreform,
    onClose,
}: Omit<MaintenanceSheetProps, 'open' | 'onOpenChange'> & {
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);

    const schema = useMemo(
        () =>
            z
                .object({
                    customer: z
                        .custom<Customer | null>()
                        .refine((value) => value !== null, {
                            message: t('zod.required'),
                        }),
                    preform: z.custom<PreformOption | null>(),
                    requested_on: isoDate(),
                    visit_on: optionalIsoDate(),
                    details: z
                        .string()
                        .trim()
                        .min(1, t('zod.required'))
                        .max(5000),
                    handled_by: z.string().trim().max(120),
                    images: z.custom<MultiImageValue>(),
                })
                .superRefine((values, context) => {
                    if (
                        values.visit_on &&
                        values.visit_on < values.requested_on
                    ) {
                        context.addIssue({
                            code: 'custom',
                            path: ['visit_on'],
                            message: t('zod.date_before', {
                                date: formatDate(values.requested_on),
                            }),
                        });
                    }
                }),
        [t],
    );

    const form = useZodForm({
        schema,
        defaultValues: {
            // A saved request only knows its customer by name and phone; the
            // picker holds the full record, so rebuild what the form needs.
            customer: (request?.customer
                ? {
                      id: request.customer.id,
                      name: request.customer.name,
                      phone: request.customer.phone,
                      area: request.customer.area
                          ? { id: 0, name: request.customer.area }
                          : null,
                  }
                : (initialCustomer ?? null)) as Customer | null,
            preform: request?.preform
                ? {
                      id: request.preform.id,
                      number: request.preform.number,
                      customer_id: request.preform.customer_id,
                      customer_name: request.customer?.name ?? '',
                  }
                : (initialPreform ?? null),
            requested_on: request?.requested_on ?? todayIsoDate(),
            visit_on: request?.visit_on ?? '',
            details: request?.details ?? '',
            handled_by: request?.handled_by ?? '',
            images: emptyMultiImageValue,
        },
    });

    const customer = useWatch({
        control: form.control,
        name: 'customer',
    }) as Customer | null;
    const requestedOn = useWatch({
        control: form.control,
        name: 'requested_on',
    });

    const submit = form.handleSubmit((data) => {
        const payload = {
            ...(request ? { _method: 'put' } : {}),
            customer_id: data.customer?.id,
            preform_id: data.preform?.id ?? null,
            requested_on: data.requested_on,
            visit_on: data.visit_on || null,
            details: data.details,
            handled_by: data.handled_by || null,
            images: data.images.files,
            remove_images: data.images.remove,
        };

        router.post(request ? update.url(request.id) : store.url(), payload, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onSuccess: () => onClose(),
            onError: (errors) => {
                const mapped: Record<string, string> = {};

                for (const [key, message] of Object.entries(errors)) {
                    const field =
                        key === 'customer_id'
                            ? 'customer'
                            : key === 'preform_id'
                              ? 'preform'
                              : key.startsWith('images')
                                ? 'images'
                                : key;
                    mapped[field] ??= message;
                }

                form.setServerErrors(mapped);
            },
        });
    });

    return (
        <ResourceSheetForm
            title={
                request
                    ? t('common.edit_named', {
                          name: request.customer?.name ?? '',
                      })
                    : t('maintenance.new')
            }
            description={t('maintenance.form_hint')}
            formId={formId}
            submitting={submitting}
            onCancel={onClose}
        >
            <form
                id={formId}
                onSubmit={submit}
                noValidate
                className="grid gap-5"
            >
                <Controller
                    control={form.control}
                    name="customer"
                    render={({ field, fieldState }) => (
                        <Field data-invalid={fieldState.invalid}>
                            <FieldLabel htmlFor={`${formId}-customer`}>
                                {t('fields.customer')}
                                <span
                                    aria-hidden="true"
                                    className="text-caramel-ink"
                                >
                                    *
                                </span>
                            </FieldLabel>
                            <CustomerPicker
                                id={`${formId}-customer`}
                                value={field.value as Customer | null}
                                onChange={(next) => {
                                    field.onChange(next);

                                    // The original sale is always the customer's own.
                                    if (
                                        next?.id !==
                                        form.getValues('preform')?.customer_id
                                    ) {
                                        form.setValue('preform', null);
                                    }
                                }}
                                onBlur={field.onBlur}
                                invalid={fieldState.invalid}
                                required
                            />
                            <FieldError errors={[fieldState.error]} />
                        </Field>
                    )}
                />

                {customer && (
                    <p className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg bg-muted px-3 py-2 text-sm">
                        {customer.phone && (
                            <span className="inline-flex items-center gap-1.5">
                                <Phone
                                    aria-hidden="true"
                                    className="size-3.5 text-muted-foreground"
                                />
                                <PhoneLink phone={customer.phone} />
                            </span>
                        )}
                        {customer.area?.name && (
                            <span>
                                <span className="text-muted-foreground">
                                    {t('fields.area')}:{' '}
                                </span>
                                <bdi>{customer.area.name}</bdi>
                            </span>
                        )}
                    </p>
                )}

                {customer && (
                    <Controller
                        control={form.control}
                        name="preform"
                        render={({ field, fieldState }) => (
                            <Field data-invalid={fieldState.invalid}>
                                <FieldLabel htmlFor={`${formId}-preform`}>
                                    {`${t('maintenance.original_preform')} (${t('common.optional')})`}
                                </FieldLabel>
                                <PreformPicker
                                    id={`${formId}-preform`}
                                    customerId={customer.id}
                                    value={field.value as PreformOption | null}
                                    onChange={field.onChange}
                                    onBlur={field.onBlur}
                                    invalid={fieldState.invalid}
                                />
                                <FieldError errors={[fieldState.error]} />
                            </Field>
                        )}
                    />
                )}

                <div className="grid gap-5 sm:grid-cols-2">
                    <DateField
                        control={form.control}
                        name="requested_on"
                        label={t('fields.request_date')}
                        required
                    />
                    <DateField
                        control={form.control}
                        name="visit_on"
                        label={t('fields.visit_date')}
                        description={t('maintenance.visit_hint')}
                        min={requestedOn || undefined}
                    />
                </div>

                <TextareaField
                    control={form.control}
                    name="details"
                    label={t('fields.details')}
                    description={t('maintenance.details_hint')}
                    dir="auto"
                    rows={4}
                    required
                />

                <TextField
                    control={form.control}
                    name="handled_by"
                    label={t('fields.handled_by')}
                    description={t('maintenance.handled_by_hint')}
                    dir="auto"
                    autoComplete="off"
                />

                <MultiImageField
                    control={form.control}
                    name="images"
                    label={t('fields.images')}
                    current={request?.images ?? []}
                    alt={request?.customer?.name ?? t('fields.images')}
                />
            </form>
        </ResourceSheetForm>
    );
}
