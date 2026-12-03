import { router, usePage } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useEffect, useId, useMemo, useState } from 'react';
import { Controller, useFieldArray, useWatch } from 'react-hook-form';
import * as z from 'zod';
import { CustomerPicker } from '@/components/customers/customer-picker';
import { DateField } from '@/components/form/date-field';
import {
    MoneyField,
    SelectField,
    TextareaField,
    TextField,
} from '@/components/form/form-fields';
import { QuantityStepper } from '@/components/form/quantity-stepper';
import {
    emptyMultiImageValue,
    MultiImageField,
} from '@/components/images/multi-image-field';
import type { MultiImageValue } from '@/components/images/multi-image-field';
import { Money } from '@/components/money';
import { PreformPicker } from '@/components/preforms/preform-picker';
import { ResourceSheet, ResourceSheetForm } from '@/components/resource-sheet';
import { SupplierItemPicker } from '@/components/supplier-items/supplier-item-picker';
import { SupplierPicker } from '@/components/suppliers/supplier-picker';
import type { SupplierOption } from '@/components/suppliers/supplier-picker';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { formatDate, todayIsoDate } from '@/lib/format';
import { getJson } from '@/lib/http';
import { megabytes } from '@/lib/image-compress';
import { fromCents, toCents } from '@/lib/preforms';
import { isoDate, moneyString, optionalIsoDate } from '@/lib/zod';
import { preformLines, store, update } from '@/routes/supplier-orders';
import type {
    Customer,
    PreformOption,
    SupplierItem,
    SupplierOrder,
    SupplierPrefillLine,
} from '@/types';

/** Photos a line can hold (`SaveSupplierOrderRequest::MAX_LINE_PHOTOS`). */
const MAX_LINE_PHOTOS = 8;

/** The "no preform line" choice (a select can't hold an empty value). */
const NO_LINE = 'none';

type SupplierOrderSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Edit this order. */
    order?: SupplierOrder;
    /** Start a new order for this supplier (from the supplier's page). */
    supplier?: SupplierOption;
    /** Start a new order for this preform. */
    preform?: PreformOption;
    /** Start with these preform lines on it. */
    prefillLines?: SupplierPrefillLine[];
};

/**
 * Place an order with an outside supplier, or edit one still waiting for its
 * goods: supplier, an optional customer or preform, dates, the voucher number
 * and the lines. The total shown is a preview; the server works it out.
 */
export function SupplierOrderSheet({
    open,
    onOpenChange,
    ...props
}: SupplierOrderSheetProps) {
    return (
        <ResourceSheet open={open} onOpenChange={onOpenChange} size="wide">
            <OrderForm {...props} onClose={() => onOpenChange(false)} />
        </ResourceSheet>
    );
}

type LineRow = {
    id: number | null;
    preform_line_id: string;
    item: SupplierItem | null;
    supplier_item_id: number | null;
    description: string;
    details: string;
    quantity: number;
    unit_price: string;
    images: MultiImageValue;
};

const emptyLine = (): LineRow => ({
    id: null,
    preform_line_id: NO_LINE,
    item: null,
    supplier_item_id: null,
    description: '',
    details: '',
    quantity: 1,
    unit_price: '',
    images: emptyMultiImageValue,
});

const fromPrefill = (line: SupplierPrefillLine): LineRow => ({
    ...emptyLine(),
    preform_line_id: String(line.preform_line_id),
    description: line.name,
    details: line.details,
    quantity: line.quantity,
});

function OrderForm({
    order,
    supplier,
    preform,
    prefillLines,
    onClose,
}: Omit<SupplierOrderSheetProps, 'open' | 'onOpenChange'> & {
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const uploads = usePage().props.uploads;
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const [linesError, setLinesError] = useState<string | null>(null);
    const [preformChoices, setPreformChoices] = useState<SupplierPrefillLine[]>(
        [],
    );

    const schema = useMemo(
        () =>
            z
                .object({
                    supplier: z
                        .custom<SupplierOption | null>()
                        .refine((value) => value !== null, {
                            message: t('zod.required'),
                        }),
                    customer: z.custom<Customer | null>(),
                    preform: z.custom<PreformOption | null>(),
                    ordered_on: isoDate(),
                    expected_on: optionalIsoDate(),
                    voucher_number: z.string().trim().max(60),
                    notes: z.string().trim().max(5000),
                    lines: z
                        .array(
                            z.object({
                                id: z.number().nullable(),
                                preform_line_id: z.string(),
                                item: z.custom<SupplierItem | null>(),
                                supplier_item_id: z.number().nullable(),
                                description: z.string().trim().min(1).max(300),
                                details: z.string().trim().max(2000),
                                quantity: z.number().int().min(1).max(99999),
                                unit_price: moneyString(t('zod.money'), {
                                    required: false,
                                }),
                                images: z.custom<MultiImageValue>(),
                            }),
                        )
                        .min(1),
                })
                .superRefine((values, context) => {
                    if (
                        values.expected_on &&
                        values.expected_on < values.ordered_on
                    ) {
                        context.addIssue({
                            code: 'custom',
                            path: ['expected_on'],
                            message: t('zod.date_before', {
                                date: formatDate(values.ordered_on),
                            }),
                        });
                    }
                }),
        [t],
    );

    const form = useZodForm({
        schema,
        defaultValues: {
            supplier:
                (order?.supplier as SupplierOption | undefined) ??
                supplier ??
                null,
            customer: order?.customer ?? null,
            preform: order?.preform
                ? {
                      id: order.preform.id,
                      number: order.preform.number,
                      customer_id: order.preform.customer_id,
                      customer_name: order.customer?.name ?? '',
                  }
                : (preform ?? null),
            ordered_on: order?.ordered_on ?? todayIsoDate(),
            expected_on: order?.expected_on ?? '',
            voucher_number: order?.voucher_number ?? '',
            notes: order?.notes ?? '',
            lines:
                order?.lines?.map((line) => ({
                    id: line.id,
                    preform_line_id: line.preform_line_id
                        ? String(line.preform_line_id)
                        : NO_LINE,
                    item: line.supplier_item as SupplierItem | null,
                    supplier_item_id: line.supplier_item_id,
                    description: line.description,
                    details: line.details ?? '',
                    quantity: line.quantity,
                    unit_price: line.unit_price ?? '',
                    images: emptyMultiImageValue,
                })) ??
                (prefillLines && prefillLines.length > 0
                    ? prefillLines.map(fromPrefill)
                    : [emptyLine()]),
        },
    });

    const lines = useFieldArray({ control: form.control, name: 'lines' });
    const watched = useWatch({ control: form.control, name: 'lines' });
    const chosenPreform = useWatch({
        control: form.control,
        name: 'preform',
    }) as PreformOption | null;
    const orderedOn = useWatch({ control: form.control, name: 'ordered_on' });
    const chosenSupplier = useWatch({
        control: form.control,
        name: 'supplier',
    }) as SupplierOption | null;

    // The chosen preform's lines, to link order lines to.
    const preformId = chosenPreform?.id ?? null;
    useEffect(() => {
        setPreformChoices([]);

        if (preformId === null) {
            return;
        }

        const controller = new AbortController();
        getJson<SupplierPrefillLine[]>(
            preformLines.url(preformId),
            controller.signal,
        )
            .then(setPreformChoices)
            .catch(() => {});

        return () => controller.abort();
    }, [preformId]);

    const choosePreformLine = (position: number, value: string): void => {
        const line = preformChoices.find(
            (choice) => String(choice.preform_line_id) === value,
        );

        if (!line) {
            return;
        }

        const current = form.getValues(`lines.${position}`);

        if (!current.description) {
            form.setValue(`lines.${position}.description`, line.name);
            form.setValue(`lines.${position}.quantity`, line.quantity);
        }

        if (!current.details) {
            form.setValue(`lines.${position}.details`, line.details);
        }
    };

    const chooseItem = (position: number, item: SupplierItem | null): void => {
        form.setValue(`lines.${position}.item`, item);
        form.setValue(`lines.${position}.supplier_item_id`, item?.id ?? null);

        if (!item) {
            return;
        }

        form.setValue(`lines.${position}.description`, item.name, {
            shouldValidate: form.formState.isSubmitted,
        });

        if (item.description && !form.getValues(`lines.${position}.details`)) {
            form.setValue(`lines.${position}.details`, item.description);
        }

        if (item.buy_price) {
            form.setValue(`lines.${position}.unit_price`, item.buy_price);
        }
    };

    const totalCents = watched.reduce(
        (sum, line) => sum + toCents(line.unit_price) * (line.quantity || 0),
        0,
    );

    const submit = form.handleSubmit((data) => {
        setLinesError(null);

        const files = data.lines.flatMap((line) => line.images.files);
        const bytes = files.reduce((sum, file) => sum + file.size, 0);

        // PHP drops files past max_file_uploads and refuses oversized bodies.
        if (
            (uploads.max_file_uploads > 0 &&
                files.length > uploads.max_file_uploads) ||
            (uploads.max_post_bytes > 0 && bytes > uploads.max_post_bytes)
        ) {
            setLinesError(
                t('preforms.errors.upload_too_large', {
                    count: files.length,
                    size: megabytes(bytes),
                    max: uploads.max_file_uploads,
                    limit: megabytes(uploads.max_post_bytes),
                }),
            );

            return;
        }

        const payload = {
            ...(order ? { _method: 'put' } : {}),
            supplier_id: data.supplier?.id,
            // A preform brings its own customer.
            customer_id: data.preform ? null : (data.customer?.id ?? null),
            preform_id: data.preform?.id ?? null,
            ordered_on: data.ordered_on,
            expected_on: data.expected_on || null,
            voucher_number: data.voucher_number || null,
            notes: data.notes || null,
            lines: data.lines.map((line) => ({
                id: line.id,
                preform_line_id:
                    data.preform && line.preform_line_id !== NO_LINE
                        ? Number(line.preform_line_id)
                        : null,
                supplier_item_id: line.supplier_item_id,
                description: line.description,
                details: line.details || null,
                quantity: line.quantity,
                unit_price: line.unit_price || null,
                images: line.images.files,
                remove_images: line.images.remove,
            })),
            photo_count: files.length,
        };

        const options = {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onSuccess: () => onClose(),
            onError: (errors: Record<string, string>) => {
                const mapped: Record<string, string> = {};

                for (const [key, message] of Object.entries(errors)) {
                    if (key === 'lines') {
                        setLinesError(message);
                    } else if (key === 'supplier_id') {
                        mapped.supplier = message;
                    } else if (key === 'customer_id') {
                        mapped.customer = message;
                    } else if (key === 'preform_id') {
                        mapped.preform = message;
                    } else {
                        mapped[key] = message;
                    }
                }

                form.setServerErrors(mapped);
            },
        };

        // Files need multipart, which PHP only parses on POST (`_method`).
        router.post(
            order ? update.url(order.id) : store.url(),
            payload,
            options,
        );
    });

    return (
        <ResourceSheetForm
            title={
                order
                    ? t('common.edit_named', { name: order.number })
                    : t('supplier_orders.new')
            }
            description={t('supplier_orders.form_hint')}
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
                    name="supplier"
                    render={({ field, fieldState }) => (
                        <Field data-invalid={fieldState.invalid}>
                            <FieldLabel htmlFor={`${formId}-supplier`}>
                                {t('fields.supplier')}
                                <span
                                    aria-hidden="true"
                                    className="text-caramel-ink"
                                >
                                    *
                                </span>
                            </FieldLabel>
                            <SupplierPicker
                                id={`${formId}-supplier`}
                                value={field.value as SupplierOption | null}
                                onChange={(next) => {
                                    // Catalog items belong to one supplier.
                                    const previous =
                                        field.value as SupplierOption | null;

                                    if (next?.id !== previous?.id) {
                                        form.getValues('lines').forEach(
                                            (line, position) => {
                                                if (line.supplier_item_id) {
                                                    chooseItem(position, null);
                                                }
                                            },
                                        );
                                    }

                                    field.onChange(next);
                                }}
                                onBlur={field.onBlur}
                                invalid={fieldState.invalid}
                                required
                            />
                            <FieldError errors={[fieldState.error]} />
                        </Field>
                    )}
                />

                <div className="grid gap-5 sm:grid-cols-2">
                    <Controller
                        control={form.control}
                        name="preform"
                        render={({ field, fieldState }) => (
                            <Field data-invalid={fieldState.invalid}>
                                <FieldLabel htmlFor={`${formId}-preform`}>
                                    {`${t('fields.preform')} (${t('common.optional')})`}
                                </FieldLabel>
                                <PreformPicker
                                    id={`${formId}-preform`}
                                    value={field.value as PreformOption | null}
                                    onChange={field.onChange}
                                    onBlur={field.onBlur}
                                    invalid={fieldState.invalid}
                                />
                                <FieldError errors={[fieldState.error]} />
                            </Field>
                        )}
                    />

                    {chosenPreform ? (
                        <div className="flex flex-col gap-1.5 text-sm">
                            <span className="font-medium">
                                {t('fields.customer')}
                            </span>
                            <p className="flex min-h-9 items-center rounded-lg bg-muted px-3 py-2 pointer-coarse:min-h-11">
                                <bdi>{chosenPreform.customer_name}</bdi>
                            </p>
                            <span className="text-xs text-muted-foreground">
                                {t('supplier_orders.customer_from_preform')}
                            </span>
                        </div>
                    ) : (
                        <Controller
                            control={form.control}
                            name="customer"
                            render={({ field, fieldState }) => (
                                <Field data-invalid={fieldState.invalid}>
                                    <FieldLabel htmlFor={`${formId}-customer`}>
                                        {`${t('fields.customer')} (${t('common.optional')})`}
                                    </FieldLabel>
                                    <CustomerPicker
                                        id={`${formId}-customer`}
                                        value={field.value as Customer | null}
                                        onChange={field.onChange}
                                        onBlur={field.onBlur}
                                        invalid={fieldState.invalid}
                                    />
                                    <FieldError errors={[fieldState.error]} />
                                </Field>
                            )}
                        />
                    )}
                </div>

                <div className="grid gap-5 sm:grid-cols-3">
                    <DateField
                        control={form.control}
                        name="ordered_on"
                        label={t('fields.order_date')}
                        required
                    />
                    <DateField
                        control={form.control}
                        name="expected_on"
                        label={t('fields.expected_receipt_date')}
                        min={orderedOn || undefined}
                    />
                    <TextField
                        control={form.control}
                        name="voucher_number"
                        label={t('fields.voucher_number')}
                        dir="ltr"
                        autoComplete="off"
                    />
                </div>

                <fieldset className="grid gap-3">
                    <legend className="mb-2 text-sm font-medium">
                        {t('fields.items')}
                    </legend>
                    {lines.fields.map((row, position) => {
                        const line = watched[position];
                        const lineTotal =
                            toCents(line?.unit_price) * (line?.quantity ?? 0);

                        return (
                            <div
                                key={row.id}
                                className="grid gap-3 rounded-lg border p-3"
                            >
                                {preformId !== null &&
                                    preformChoices.length > 0 && (
                                        <SelectField
                                            control={form.control}
                                            name={`lines.${position}.preform_line_id`}
                                            label={t(
                                                'supplier_orders.from_preform_line',
                                            )}
                                            options={[
                                                {
                                                    value: NO_LINE,
                                                    label: t(
                                                        'supplier_orders.no_preform_line',
                                                    ),
                                                },
                                                ...preformChoices.map(
                                                    (choice) => ({
                                                        value: String(
                                                            choice.preform_line_id,
                                                        ),
                                                        label: `${choice.name} × ${choice.quantity}`,
                                                    }),
                                                ),
                                            ]}
                                            onValueChange={(value) =>
                                                choosePreformLine(
                                                    position,
                                                    value,
                                                )
                                            }
                                        />
                                    )}
                                {(can('supplier_items.view') ||
                                    can('supplier_orders.create')) && (
                                    <Field>
                                        <FieldLabel
                                            htmlFor={`${formId}-item-${position}`}
                                        >
                                            {`${t('fields.supplier_item')} (${t('common.optional')})`}
                                        </FieldLabel>
                                        <SupplierItemPicker
                                            id={`${formId}-item-${position}`}
                                            value={line?.item ?? null}
                                            supplierId={
                                                chosenSupplier?.id ?? null
                                            }
                                            onChange={(item) =>
                                                chooseItem(position, item)
                                            }
                                        />
                                    </Field>
                                )}
                                <div className="flex items-end gap-2">
                                    <TextField
                                        control={form.control}
                                        name={`lines.${position}.description`}
                                        label={t(
                                            'supplier_orders.line_description',
                                        )}
                                        dir="auto"
                                        autoComplete="off"
                                        required
                                        className="min-w-0 flex-1"
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        disabled={lines.fields.length === 1}
                                        onClick={() => lines.remove(position)}
                                        className="text-muted-foreground hover:text-destructive"
                                    >
                                        <Trash2 aria-hidden="true" />
                                        <span className="sr-only">
                                            {t('common.remove')}
                                        </span>
                                    </Button>
                                </div>
                                <TextareaField
                                    control={form.control}
                                    name={`lines.${position}.details`}
                                    label={t('fields.details')}
                                    dir="auto"
                                    rows={2}
                                />
                                <div className="grid items-end gap-3 sm:grid-cols-[auto_minmax(0,1fr)_auto]">
                                    <div className="flex items-center justify-between gap-3 sm:flex-col sm:items-start sm:justify-end">
                                        <span className="text-sm text-muted-foreground">
                                            {t('fields.quantity')}
                                        </span>
                                        <QuantityStepper
                                            value={line?.quantity ?? 1}
                                            getValue={() =>
                                                form.getValues(
                                                    `lines.${position}.quantity`,
                                                ) ?? 1
                                            }
                                            onChange={(next) =>
                                                form.setValue(
                                                    `lines.${position}.quantity`,
                                                    next,
                                                )
                                            }
                                            label={t('fields.quantity')}
                                            min={1}
                                            max={99999}
                                        />
                                    </div>
                                    <MoneyField
                                        control={form.control}
                                        name={`lines.${position}.unit_price`}
                                        label={t('fields.buy_price')}
                                    />
                                    <p className="flex items-baseline justify-between gap-3 text-sm sm:flex-col sm:items-end sm:justify-end sm:pb-2">
                                        <span className="text-muted-foreground">
                                            {t('fields.line_total')}
                                        </span>
                                        <Money
                                            amount={fromCents(lineTotal)}
                                            className="font-semibold"
                                        />
                                    </p>
                                </div>
                                <MultiImageField
                                    control={form.control}
                                    name={`lines.${position}.images`}
                                    label={t('fields.images')}
                                    description={t(
                                        'supplier_orders.line_photos_hint',
                                    )}
                                    current={
                                        order?.lines?.find(
                                            (saved) => saved.id === line?.id,
                                        )?.images ?? []
                                    }
                                    alt={
                                        line?.description || t('fields.images')
                                    }
                                    max={MAX_LINE_PHOTOS}
                                />
                            </div>
                        );
                    })}
                    <div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => lines.append(emptyLine())}
                        >
                            <Plus aria-hidden="true" />
                            {t('supplier_orders.add_line')}
                        </Button>
                    </div>
                    {linesError && <FieldError>{linesError}</FieldError>}
                    <p className="flex items-baseline justify-between gap-3 rounded-lg bg-muted px-3 py-2.5 text-sm">
                        <span className="font-medium">{t('fields.total')}</span>
                        <Money
                            amount={fromCents(totalCents)}
                            className="text-base font-semibold"
                        />
                    </p>
                </fieldset>

                <TextareaField
                    control={form.control}
                    name="notes"
                    label={t('fields.details')}
                    description={t('supplier_orders.notes_hint')}
                    dir="auto"
                    rows={3}
                />
            </form>
        </ResourceSheetForm>
    );
}
