import { Head, Link, router, usePage } from '@inertiajs/react';
import { Boxes, PenLine } from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import { Controller, useFieldArray, useWatch } from 'react-hook-form';
import * as z from 'zod';
import { CustomerPicker } from '@/components/customers/customer-picker';
import { CustomerTypeBadge } from '@/components/customers/customer-type-badge';
import { EmptyState } from '@/components/empty-state';
import { DateField } from '@/components/form/date-field';
import {
    ChoiceField,
    MoneyField,
    SelectField,
    TextareaField,
    TextField,
} from '@/components/form/form-fields';
import { emptyMultiImageValue } from '@/components/images/multi-image-field';
import type { MultiImageValue } from '@/components/images/multi-image-field';
import { Money } from '@/components/money';
import { NotSet } from '@/components/not-set';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import {
    lineCents,
    PreformLineCard,
} from '@/components/preforms/preform-line-card';
import type {
    LineRow,
    PieceRow,
} from '@/components/preforms/preform-line-card';
import { pieceRowsFor } from '@/components/preforms/preform-line-card';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { useAuthenticatedUser } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { addDays, formatDate, todayIsoDate } from '@/lib/format';
import { megabytes } from '@/lib/image-compress';
import {
    discountCents,
    fromCents,
    piecePrefill,
    setPrefill,
    toCents,
} from '@/lib/preforms';
import { isoDate, moneyString } from '@/lib/zod';
import { index, show, store, update } from '@/routes/preforms';
import type {
    Customer,
    CustomerType,
    DiscountType,
    FurnitureModel,
    ImageValue,
    Payment,
    PaymentMethod,
    Preform,
    PreformLine,
    Reference,
} from '@/types';

type PreformFormProps = {
    preform: Preform | null;
    first_payment: Payment | null;
    line_models: Record<number, FurnitureModel>;
    sellers: Reference[];
    customer: Customer | null;
    /** New preforms only: days after the order date to prefill delivery with. */
    delivery_lead_days?: number;
};

/** A complete yyyy-MM-dd date, as `DateField` hands one over. */
const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;

/** Room left in a request for the form's other fields. */
const FIELDS_MARGIN_BYTES = 1024 * 1024;

const emptyLine = (type: LineRow['type']): LineRow => ({
    id: null,
    type,
    model: null,
    sale_unit: 'set',
    source: 'factory',
    item_name: '',
    category: '',
    color: '',
    notes: '',
    remarks: '',
    quantity: 1,
    unit_price: '',
    pieces: [],
    images: emptyMultiImageValue,
    has_production_order: false,
});

/**
 * An existing line as form values: the catalog's current pieces at their
 * saved quantities and prices, plus saved pieces the catalog no longer has.
 */
function rowFromLine(
    line: PreformLine,
    model: FurnitureModel | null,
    type: CustomerType,
): LineRow {
    const saved = line.pieces ?? [];
    const catalogRows: PieceRow[] = model
        ? pieceRowsFor(model, type).map((row) => {
              const match = saved.find(
                  (piece) => piece.piece_id === row.piece_id,
              );

              return match
                  ? {
                        ...row,
                        line_piece_id: match.id,
                        name: match.name,
                        size_type: match.size_type,
                        quantity: match.quantity,
                        unit_price: match.unit_price,
                    }
                  : row;
          })
        : [];
    const orphans: PieceRow[] = saved
        .filter(
            (piece) =>
                !catalogRows.some((row) => row.line_piece_id === piece.id),
        )
        .map((piece) => ({
            line_piece_id: piece.id,
            piece_id: piece.piece_id,
            name: piece.name,
            size_type: piece.size_type,
            quantity: piece.quantity,
            unit_price: piece.unit_price,
        }));

    return {
        id: line.id,
        type: line.type,
        model,
        sale_unit: line.sale_unit ?? 'set',
        source: line.source,
        item_name: line.item_name,
        category: line.type === 'custom' ? (line.category ?? '') : '',
        color: line.color ?? '',
        notes: line.notes ?? '',
        remarks: line.remarks ?? '',
        quantity: line.quantity,
        unit_price: line.unit_price ?? '',
        pieces: [...catalogRows, ...orphans],
        images: emptyMultiImageValue,
        has_production_order: line.has_production_order ?? false,
    };
}

function scrollToFirstError(): void {
    window.setTimeout(() => {
        document
            .querySelector('[aria-invalid="true"], [data-invalid="true"]')
            ?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }, 50);
}

export default function PreformForm({
    preform,
    first_payment: firstPayment,
    line_models: lineModels,
    sellers,
    customer: initialCustomer,
    delivery_lead_days: leadDays = 0,
}: PreformFormProps) {
    const { t } = useTranslation();
    const user = useAuthenticatedUser();
    const uploads = usePage().props.uploads;
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const [justAdded, setJustAdded] = useState<number | null>(null);
    const title = preform
        ? t('preforms.edit_title', { number: preform.number })
        : t('preforms.new');

    const schema = useMemo(() => {
        const moneyMessage = t('zod.money');

        return z
            .object({
                customer: z
                    .custom<Customer | null>()
                    .refine((value) => value !== null, {
                        message: t('zod.required'),
                    }),
                seller_id: z.string().min(1),
                order_date: isoDate(),
                delivery_date: isoDate(),
                notes: z.string().trim().max(2000),
                lines: z
                    .array(
                        z.object({
                            id: z.number().nullable(),
                            type: z.enum(['catalog', 'custom']),
                            model: z.custom<FurnitureModel | null>(),
                            sale_unit: z.enum(['set', 'pieces']),
                            source: z.enum(['factory', 'supplier', 'mixed']),
                            item_name: z.string().trim().max(200),
                            category: z.custom<LineRow['category']>(),
                            color: z.string().trim().max(120),
                            notes: z.string().trim().max(2000),
                            remarks: z.string().trim().max(2000),
                            quantity: z.number().int().min(1).max(999),
                            unit_price: moneyString(moneyMessage),
                            pieces: z.array(
                                z.object({
                                    line_piece_id: z.number().nullable(),
                                    piece_id: z.number().nullable(),
                                    name: z.string(),
                                    size_type:
                                        z.custom<PieceRow['size_type']>(),
                                    quantity: z.number().int().min(0).max(999),
                                    unit_price: moneyString(moneyMessage),
                                }),
                            ),
                            images: z.custom<MultiImageValue>(),
                            has_production_order: z.boolean(),
                        }),
                    )
                    .min(1, t('preforms.errors.no_lines')),
                discount_type: z.enum(['amount', 'percent']),
                discount_value: moneyString(moneyMessage),
                first_payment: moneyString(moneyMessage),
                payment_method: z.enum(['cash', 'whish']),
            })
            .superRefine((values, context) => {
                if (
                    values.delivery_date &&
                    values.delivery_date < values.order_date
                ) {
                    context.addIssue({
                        code: 'custom',
                        path: ['delivery_date'],
                        message: t('zod.date_before', {
                            date: formatDate(values.order_date),
                        }),
                    });
                }

                values.lines.forEach((line, position) => {
                    const path = (field: string) => ['lines', position, field];

                    if (line.type === 'custom') {
                        if (line.item_name === '') {
                            context.addIssue({
                                code: 'custom',
                                path: path('item_name'),
                                message: t('zod.required'),
                            });
                        }
                    } else if (line.model === null) {
                        context.addIssue({
                            code: 'custom',
                            path: path('model'),
                            message: t('zod.required'),
                        });

                        return;
                    }

                    if (
                        line.type === 'catalog' &&
                        line.sale_unit === 'pieces'
                    ) {
                        const chosen = line.pieces.filter(
                            (piece) => piece.quantity > 0,
                        );

                        if (
                            chosen.length === 0 ||
                            chosen.some((piece) => piece.unit_price === '')
                        ) {
                            context.addIssue({
                                code: 'custom',
                                path: path('pieces'),
                                message:
                                    chosen.length === 0
                                        ? t('preforms.errors.no_pieces')
                                        : t('preforms.errors.price_required'),
                            });
                        }
                    } else if (line.unit_price === '') {
                        context.addIssue({
                            code: 'custom',
                            path: path('unit_price'),
                            message: t('zod.required'),
                        });
                    }
                });

                const subtotal = values.lines.reduce(
                    (sum, line) => sum + lineCents(line as LineRow),
                    0,
                );
                const tooMuchDiscount =
                    values.discount_type === 'percent'
                        ? toCents(values.discount_value) > 10000
                        : toCents(values.discount_value) > subtotal;

                if (tooMuchDiscount) {
                    context.addIssue({
                        code: 'custom',
                        path: ['discount_value'],
                        message: t('preforms.errors.discount_too_large'),
                    });
                }

                const total =
                    subtotal -
                    discountCents(
                        subtotal,
                        values.discount_type,
                        values.discount_value,
                    );

                if (toCents(values.first_payment) > total) {
                    context.addIssue({
                        code: 'custom',
                        path: ['first_payment'],
                        message: t('preforms.errors.payment_too_large'),
                    });
                }
            });
    }, [t]);

    const initialType = initialCustomer?.type ?? 'retail';
    // A new preform's suggested delivery date ('' without a lead time).
    const suggestedDelivery = (orderedOn: string): string =>
        preform === null && leadDays > 0 && ISO_DATE.test(orderedOn)
            ? addDays(orderedOn, leadDays)
            : '';

    const form = useZodForm({
        schema,
        defaultValues: {
            customer: initialCustomer,
            seller_id: String(preform?.seller_id ?? user.id),
            order_date: preform?.order_date ?? todayIsoDate(),
            delivery_date:
                preform?.delivery_date ?? suggestedDelivery(todayIsoDate()),
            notes: preform?.notes ?? '',
            lines:
                preform?.lines?.map((line) =>
                    rowFromLine(
                        line,
                        line.furniture_model_id !== null
                            ? (lineModels[line.furniture_model_id] ?? null)
                            : null,
                        initialType,
                    ),
                ) ?? [],
            discount_type: preform?.discount_type ?? 'amount',
            discount_value: preform?.discount_value ?? '',
            first_payment:
                firstPayment && toCents(firstPayment.amount) > 0
                    ? firstPayment.amount
                    : '',
            payment_method: firstPayment?.method ?? 'cash',
        },
    });

    const lines = useFieldArray({ control: form.control, name: 'lines' });
    const customer = useWatch({
        control: form.control,
        name: 'customer',
    }) as Customer | null;
    const customerType: CustomerType = customer?.type ?? 'retail';
    // Saving another customer moves the preform's records to them.
    const movesRecords =
        preform !== null &&
        customer !== null &&
        customer.id !== preform.customer_id;
    const orderDate = useWatch({ control: form.control, name: 'order_date' });
    const discountType = useWatch({
        control: form.control,
        name: 'discount_type',
    }) as DiscountType;
    const firstAmount = useWatch({
        control: form.control,
        name: 'first_payment',
    }) as string;

    // New lines' prices follow the customer type until someone types their
    // own: a price that still equals the old catalog price gets the new one.
    const previousType = useRef(customerType);

    useEffect(() => {
        const from = previousType.current;

        if (from === customerType) {
            return;
        }

        previousType.current = customerType;

        (form.getValues('lines') as LineRow[]).forEach((line, position) => {
            if (line.id !== null || line.model === null) {
                return;
            }

            if (line.unit_price === (setPrefill(line.model, from) ?? '')) {
                form.setValue(
                    `lines.${position}.unit_price`,
                    setPrefill(line.model, customerType) ?? '',
                );
            }

            line.pieces.forEach((row, piecePosition) => {
                const piece = line.model?.pieces?.find(
                    (candidate) => candidate.id === row.piece_id,
                );

                if (
                    piece &&
                    row.unit_price === (piecePrefill(piece, from) ?? '')
                ) {
                    form.setValue(
                        `lines.${position}.pieces.${piecePosition}.unit_price`,
                        piecePrefill(piece, customerType) ?? '',
                    );
                }
            });
        });
    }, [customerType, form]);

    // The suggested delivery date follows the order date until someone chooses
    // another: while the field still holds the last suggestion, it moves along.
    const lastSuggestion = useRef(suggestedDelivery(todayIsoDate()));

    useEffect(() => {
        const next =
            preform === null && leadDays > 0 && ISO_DATE.test(orderDate ?? '')
                ? addDays(orderDate, leadDays)
                : null;

        if (next === null) {
            return;
        }

        if (
            (form.getValues('delivery_date') ?? '') === lastSuggestion.current
        ) {
            form.setValue('delivery_date', next, {
                shouldValidate: form.formState.isSubmitted,
            });
        }

        lastSuggestion.current = next;
    }, [form, preform, leadDays, orderDate]);

    const addLine = (type: LineRow['type']): void => {
        const row = emptyLine(type);
        lines.append(row, { shouldFocus: false });

        setJustAdded(lines.fields.length);
    };

    // A row's saved id lives in the form values (`lines.N.id`), never in
    // `lines.fields[N].id`, the key react-hook-form generates for rendering.
    const savedImages = (lineId: number | null): ImageValue[] =>
        lineId === null
            ? []
            : (preform?.lines?.find((line) => line.id === lineId)?.images ??
              []);

    /**
     * New photos must fit in one request: PHP drops files past
     * max_file_uploads without a word and refuses bodies over post_max_size.
     */
    const uploadFits = (files: File[]): boolean => {
        const bytes = files.reduce((sum, file) => sum + file.size, 0);
        const maxFiles = uploads.max_file_uploads;
        const maxBytes =
            uploads.max_post_bytes > 0
                ? uploads.max_post_bytes - FIELDS_MARGIN_BYTES
                : 0;

        if (
            (maxFiles > 0 && files.length > maxFiles) ||
            (maxBytes > 0 && bytes > maxBytes)
        ) {
            form.setError('lines', {
                message: t('preforms.errors.upload_too_large', {
                    count: files.length,
                    size: megabytes(bytes),
                    max: maxFiles,
                    limit: megabytes(uploads.max_post_bytes),
                }),
            });
            scrollToFirstError();

            return false;
        }

        return true;
    };

    const submit = form.handleSubmit(
        (data) => {
            const files = data.lines.flatMap((line) => line.images.files);

            if (!uploadFits(files)) {
                return;
            }

            const payload = {
                ...(preform ? { _method: 'put' } : {}),
                customer_id: data.customer?.id,
                seller_id: Number(data.seller_id),
                order_date: data.order_date,
                delivery_date: data.delivery_date,
                notes: data.notes || null,
                lines: data.lines.map((line) => {
                    const catalog = line.type === 'catalog';
                    const byPieces = catalog && line.sale_unit === 'pieces';

                    return {
                        id: line.id,
                        type: line.type,
                        furniture_model_id: catalog ? line.model?.id : null,
                        sale_unit: catalog ? line.sale_unit : null,
                        source: line.source,
                        item_name: catalog ? null : line.item_name,
                        category: catalog ? null : line.category || null,
                        color: line.color || null,
                        notes: line.notes || null,
                        remarks: line.remarks || null,
                        quantity: byPieces ? 1 : line.quantity,
                        unit_price: byPieces ? null : line.unit_price,
                        pieces: byPieces
                            ? line.pieces
                                  .filter((piece) => piece.quantity > 0)
                                  .map((piece) => ({
                                      line_piece_id: piece.line_piece_id,
                                      piece_id: piece.piece_id,
                                      quantity: piece.quantity,
                                      unit_price: piece.unit_price,
                                  }))
                            : [],
                        images: line.images.files,
                        remove_images: line.images.remove,
                    };
                }),
                photo_count: files.length,
                discount_type: data.discount_value ? data.discount_type : null,
                discount_value: data.discount_value || null,
                first_payment: data.first_payment || null,
                payment_method: data.first_payment ? data.payment_method : null,
            };

            const options = {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setSubmitting(true),
                onFinish: () => setSubmitting(false),
                onError: (errors: Record<string, string>) => {
                    const mapped: Record<string, string> = {};

                    for (const [key, message] of Object.entries(errors)) {
                        const field = key
                            .replace(/^customer_id$/, 'customer')
                            .replace(
                                /^(lines\.\d+)\.furniture_model_id$/,
                                '$1.model',
                            )
                            .replace(/^(lines\.\d+\.pieces)\..*$/, '$1')
                            .replace(/^(lines\.\d+\.images)\..*$/, '$1')
                            .replace(/^photo_count$/, 'lines');
                        mapped[field] ??= message;
                    }

                    form.setServerErrors(mapped);
                    scrollToFirstError();
                },
            };

            // Files need multipart, which PHP only parses on POST (`_method`).
            router.post(
                preform ? update.url(preform.id) : store.url(),
                payload,
                options,
            );
        },
        () => scrollToFirstError(),
    );

    const linesError =
        form.formState.errors.lines?.root?.message ??
        form.formState.errors.lines?.message;

    return (
        <>
            <Head title={title} />

            <PageContainer className="max-w-7xl pb-0">
                <PageHeader
                    breadcrumbs={[
                        { title: t('modules.preforms.title'), href: index() },
                        ...(preform
                            ? [
                                  {
                                      title: `#${preform.number}`,
                                      href: show(preform.id),
                                  },
                              ]
                            : []),
                        { title, href: '' },
                    ]}
                    title={title}
                    meta={
                        customer ? (
                            <CustomerTypeBadge type={customer.type} />
                        ) : undefined
                    }
                />

                <form id={formId} onSubmit={submit} noValidate>
                    <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
                        <div className="grid gap-6">
                            <section className="rounded-xl border bg-card p-4 shadow-soft sm:p-5">
                                <Controller
                                    control={form.control}
                                    name="customer"
                                    render={({ field, fieldState }) => (
                                        <Field
                                            data-invalid={fieldState.invalid}
                                        >
                                            <FieldLabel
                                                htmlFor={`${formId}-customer`}
                                            >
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
                                                value={
                                                    field.value as Customer | null
                                                }
                                                onChange={field.onChange}
                                                onBlur={field.onBlur}
                                                invalid={fieldState.invalid}
                                                required
                                            />
                                            {movesRecords && (
                                                <FieldDescription>
                                                    {t(
                                                        'preforms.customer_change_hint',
                                                    )}
                                                </FieldDescription>
                                            )}
                                            <FieldError
                                                errors={[fieldState.error]}
                                            />
                                        </Field>
                                    )}
                                />
                                {customer && (
                                    <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                {t('fields.phone')}
                                            </dt>
                                            <dd>
                                                <PhoneLink
                                                    phone={customer.phone}
                                                />
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                {t('fields.area')}
                                            </dt>
                                            <dd>
                                                {customer.area?.name ?? (
                                                    <NotSet />
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                {t('fields.address')}
                                            </dt>
                                            <dd>
                                                <bdi>
                                                    {customer.address ?? (
                                                        <NotSet />
                                                    )}
                                                </bdi>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                {t('fields.floor')}
                                            </dt>
                                            <dd>
                                                {customer.floor ?? <NotSet />}
                                            </dd>
                                        </div>
                                    </dl>
                                )}
                            </section>

                            <section
                                aria-labelledby={`${formId}-lines`}
                                data-invalid={linesError ? true : undefined}
                                className="grid gap-3"
                            >
                                <h2
                                    id={`${formId}-lines`}
                                    className="text-base font-semibold"
                                >
                                    {t('preforms.lines')}
                                </h2>
                                {lines.fields.length === 0 ? (
                                    <EmptyState
                                        icon={Boxes}
                                        title={t('preforms.lines_empty_title')}
                                        description={t(
                                            'preforms.lines_empty_hint',
                                        )}
                                        className="py-10"
                                        action={
                                            <AddLineButtons
                                                onAdd={addLine}
                                                prominent
                                            />
                                        }
                                    />
                                ) : (
                                    <ul className="grid gap-3">
                                        {lines.fields.map((row, position) => (
                                            <PreformLineCard
                                                key={row.id}
                                                form={form}
                                                index={position}
                                                customerType={customerType}
                                                autoOpen={
                                                    justAdded === position
                                                }
                                                canRemove
                                                onRemove={() =>
                                                    lines.remove(position)
                                                }
                                                savedImages={savedImages}
                                            />
                                        ))}
                                    </ul>
                                )}
                                {linesError && (
                                    <FieldError>{linesError}</FieldError>
                                )}
                                {lines.fields.length > 0 && (
                                    <AddLineButtons onAdd={addLine} />
                                )}
                            </section>
                        </div>

                        <div className="grid gap-6">
                            <section className="grid gap-4 rounded-xl border bg-card p-4 shadow-soft sm:p-5">
                                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                                    <DateField
                                        control={form.control}
                                        name="order_date"
                                        label={t('fields.order_date')}
                                        required
                                    />
                                    <DateField
                                        control={form.control}
                                        name="delivery_date"
                                        label={t('fields.delivery_date')}
                                        min={orderDate || undefined}
                                        required
                                    />
                                </div>
                                <SelectField
                                    control={form.control}
                                    name="seller_id"
                                    label={t('fields.seller')}
                                    required
                                    options={sellers.map((seller) => ({
                                        value: String(seller.id),
                                        label: seller.name,
                                    }))}
                                />
                                <TextareaField
                                    control={form.control}
                                    name="notes"
                                    label={t('fields.notes')}
                                    dir="auto"
                                    rows={3}
                                />
                            </section>

                            <section className="grid gap-4 rounded-xl border bg-card p-4 shadow-soft sm:p-5">
                                <ChoiceField
                                    control={form.control}
                                    name="discount_type"
                                    label={t('fields.discount')}
                                    options={[
                                        {
                                            value: 'amount',
                                            label: t(
                                                'preforms.discount_amount',
                                            ),
                                        },
                                        {
                                            value: 'percent',
                                            label: t(
                                                'preforms.discount_percent',
                                            ),
                                        },
                                    ]}
                                />
                                {discountType === 'amount' ? (
                                    <MoneyField
                                        key="amount"
                                        control={form.control}
                                        name="discount_value"
                                        label={t(
                                            'preforms.discount_value_amount',
                                        )}
                                    />
                                ) : (
                                    <TextField
                                        key="percent"
                                        control={form.control}
                                        name="discount_value"
                                        label={t(
                                            'preforms.discount_value_percent',
                                        )}
                                        inputMode="decimal"
                                        dir="ltr"
                                        autoComplete="off"
                                        className="tabular"
                                    />
                                )}
                                <MoneyField
                                    control={form.control}
                                    name="first_payment"
                                    label={t('fields.first_payment')}
                                />
                                {toCents(firstAmount) > 0 && (
                                    <ChoiceField
                                        control={form.control}
                                        name="payment_method"
                                        label={t('fields.payment_method')}
                                        required
                                        options={(
                                            ['cash', 'whish'] as PaymentMethod[]
                                        ).map((method) => ({
                                            value: method,
                                            label: t(
                                                `preforms.methods.${method}`,
                                            ),
                                        }))}
                                    />
                                )}
                            </section>
                        </div>
                    </div>

                    <TotalsFooter
                        form={form}
                        paidElsewhere={
                            preform
                                ? toCents(preform.paid) -
                                  toCents(firstPayment?.amount ?? '0')
                                : 0
                        }
                        formId={formId}
                        submitting={submitting}
                        cancelHref={
                            preform ? show.url(preform.id) : index.url()
                        }
                    />
                </form>
            </PageContainer>
        </>
    );
}

/**
 * "Add model" and "Other item". In the empty state they are the page's main
 * call to action; under a list of lines they step back.
 */
function AddLineButtons({
    onAdd,
    prominent = false,
}: {
    onAdd: (type: LineRow['type']) => void;
    prominent?: boolean;
}) {
    const { t } = useTranslation();

    return (
        <div
            className={
                prominent
                    ? 'grid w-full max-w-md gap-2 sm:grid-cols-2'
                    : 'grid grid-cols-2 gap-2'
            }
        >
            <Button
                type="button"
                variant={prominent ? 'default' : 'outline'}
                size="lg"
                onClick={() => onAdd('catalog')}
            >
                <Boxes aria-hidden="true" />
                {t('preforms.add_model')}
            </Button>
            <Button
                type="button"
                variant="outline"
                size="lg"
                onClick={() => onAdd('custom')}
            >
                <PenLine aria-hidden="true" />
                {t('preforms.add_custom')}
            </Button>
        </div>
    );
}

/**
 * The live figures and Save button, kept in view at the bottom of the screen.
 * These figures are a preview; the server recalculates everything on save.
 */
function TotalsFooter({
    form,
    paidElsewhere,
    formId,
    submitting,
    cancelHref,
}: {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    form: any;
    paidElsewhere: number;
    formId: string;
    submitting: boolean;
    cancelHref: string;
}) {
    const { t } = useTranslation();
    const [watchedLines, type, value, first] = useWatch({
        control: form.control,
        name: ['lines', 'discount_type', 'discount_value', 'first_payment'],
    }) as [LineRow[], DiscountType, string, string];

    const subtotal = (watchedLines ?? []).reduce(
        (sum, line) => sum + lineCents(line),
        0,
    );
    const discount = discountCents(subtotal, type, value ?? '');
    const total = subtotal - discount;
    const paid = toCents(first) + paidElsewhere;
    const remaining = total - paid;

    const figures = [
        { key: 'subtotal', label: t('fields.subtotal'), cents: subtotal },
        { key: 'discount', label: t('fields.discount'), cents: discount },
        { key: 'total', label: t('fields.total'), cents: total, strong: true },
        // With other payments on record the figure is everything paid.
        {
            key: 'first',
            label: t(
                paidElsewhere === 0 ? 'fields.first_payment' : 'fields.paid',
            ),
            cents: paid,
        },
        {
            key: 'remaining',
            label: t('fields.remaining'),
            cents: remaining,
            strong: true,
        },
    ];

    return (
        <div className="sticky bottom-0 z-20 -mx-4 mt-6 border-t bg-background/95 px-4 py-3 backdrop-blur-sm sm:-mx-6 sm:px-6 lg:-mx-10 lg:px-10">
            <div className="flex items-center gap-4">
                <dl className="grid min-w-0 flex-1 grid-cols-3 gap-x-3 gap-y-1 xl:grid-cols-5">
                    {figures.map((figure) => (
                        <div key={figure.key} className="min-w-0">
                            <dt className="truncate text-xs text-muted-foreground">
                                {figure.label}
                            </dt>
                            <dd>
                                <Money
                                    amount={fromCents(figure.cents)}
                                    className={
                                        figure.strong
                                            ? 'text-sm font-semibold text-caramel-ink sm:text-base'
                                            : 'text-sm'
                                    }
                                />
                            </dd>
                        </div>
                    ))}
                    <div className="flex items-end justify-end sm:hidden">
                        <Button
                            type="submit"
                            form={formId}
                            disabled={submitting}
                        >
                            {submitting && <Spinner />}
                            {t('common.save')}
                        </Button>
                    </div>
                </dl>
                <div className="hidden shrink-0 gap-2 sm:flex">
                    <Button asChild variant="outline">
                        <Link href={cancelHref}>{t('common.cancel')}</Link>
                    </Button>
                    <Button type="submit" form={formId} disabled={submitting}>
                        {submitting && <Spinner />}
                        {t('common.save')}
                    </Button>
                </div>
            </div>
        </div>
    );
}
