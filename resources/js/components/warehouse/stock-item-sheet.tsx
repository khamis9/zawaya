import { router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useId, useMemo, useState } from 'react';
import { Controller, useFieldArray, useWatch } from 'react-hook-form';
import * as z from 'zod';
import { CustomerPicker } from '@/components/customers/customer-picker';
import { DateField } from '@/components/form/date-field';
import {
    ChoiceField,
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
import { ModelPicker } from '@/components/models/model-picker';
import { PreformPicker } from '@/components/preforms/preform-picker';
import { ResourceSheet, ResourceSheetForm } from '@/components/resource-sheet';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { useAuth } from '@/hooks/use-auth';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { todayIsoDate } from '@/lib/format';
import { centimetres, moneyString, pastIsoDate } from '@/lib/zod';
import { store, update } from '@/routes/warehouse/stock';
import type {
    Customer,
    FurnitureModel,
    PreformOption,
    StockItem,
    StockKind,
} from '@/types';

const NONE = 'none';

type StockItemSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Edit this item. */
    item?: StockItem | null;
};

/**
 * Add goods to the warehouse, or edit them. Like a production order: a
 * catalogue model or a name, its category, pieces with a size, a quantity and
 * measurements, colour and photos. Showroom stock or customer goods (a customer
 * is needed, the preform is optional, and a reason). The sale price shows with
 * `models.view`, the cost price only with `models.view_cost`.
 */
export function StockItemSheet({
    open,
    onOpenChange,
    ...props
}: StockItemSheetProps) {
    return (
        <ResourceSheet open={open} onOpenChange={onOpenChange}>
            <StockItemForm {...props} onClose={() => onOpenChange(false)} />
        </ResourceSheet>
    );
}

function StockItemForm({
    item,
    onClose,
}: Omit<StockItemSheetProps, 'open' | 'onOpenChange'> & {
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const { categoriesFor, sizesFor, sizeHasSide } = useCatalog();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const [progress, setProgress] = useState<number | null>(null);
    const seesPrices = can('models.view');
    const seesCost = can('models.view_cost');

    const schema = useMemo(() => {
        const money = moneyString(t('zod.money'));

        return z
            .object({
                kind: z.enum(['showroom_stock', 'customer_goods']),
                customer: z.custom<Customer | null>(),
                preform: z.custom<PreformOption | null>(),
                reason: z.string().trim().max(2000),
                model: z.custom<FurnitureModel | null>(),
                name: z.string().trim().max(200),
                category: z.string(),
                quantity: z.number().int().min(1).max(9999),
                pieces: z
                    .array(
                        z.object({
                            furniture_model_piece_id: z.number().nullable(),
                            name: z.string().trim().min(1).max(200),
                            size_type: z.string(),
                            side: z.string(),
                            quantity: z.number().int().min(1).max(999),
                            length_cm: centimetres(t('zod.centimetres')),
                            depth_cm: centimetres(t('zod.centimetres')),
                        }),
                    )
                    .max(40),
                color: z.string().trim().max(120),
                sale_price: money,
                cost_price: money,
                stocked_on: pastIsoDate(t('zod.date_future')),
                location: z.string().trim().max(200),
                notes: z.string().trim().max(2000),
                images: z.custom<MultiImageValue>(),
            })
            .superRefine((values, context) => {
                if (!values.model && values.name === '') {
                    context.addIssue({
                        code: 'custom',
                        path: ['name'],
                        message: t('zod.required'),
                    });
                }

                if (values.kind === 'customer_goods' && !values.customer) {
                    context.addIssue({
                        code: 'custom',
                        path: ['customer'],
                        message: t('zod.required'),
                    });
                }
            });
    }, [t]);

    const form = useZodForm({
        schema,
        defaultValues: {
            kind: (item?.kind ?? 'showroom_stock') as StockKind,
            // A saved item only knows its customer by name; the picker holds
            // the full record, so rebuild what the form needs.
            customer: (item?.customer
                ? { id: item.customer.id, name: item.customer.name }
                : null) as Customer | null,
            preform: item?.preform
                ? {
                      id: item.preform.id,
                      number: item.preform.number,
                      customer_id: item.customer_id ?? 0,
                      customer_name: item.customer?.name ?? '',
                  }
                : (null as PreformOption | null),
            reason: item?.reason ?? '',
            // The picker lists active models, so an existing link is kept by the server.
            model: null as FurnitureModel | null,
            name: item?.name ?? '',
            category: item?.category ?? NONE,
            quantity: item?.quantity ?? 1,
            pieces: (item?.pieces ?? []).map((piece) => ({
                furniture_model_piece_id: piece.furniture_model_piece_id,
                name: piece.name,
                size_type: piece.size_type ?? NONE,
                side: piece.side ?? NONE,
                quantity: piece.quantity,
                length_cm: piece.length_cm?.toString() ?? '',
                depth_cm: piece.depth_cm?.toString() ?? '',
            })),
            color: item?.color ?? '',
            sale_price: item?.sale_price ?? '',
            cost_price: item?.cost_price ?? '',
            stocked_on: item?.stocked_on ?? todayIsoDate(),
            location: item?.location ?? '',
            notes: item?.notes ?? '',
            images: emptyMultiImageValue,
        },
    });

    const pieces = useFieldArray({ control: form.control, name: 'pieces' });
    const kind = useWatch({ control: form.control, name: 'kind' });
    const customer = useWatch({
        control: form.control,
        name: 'customer',
    }) as Customer | null;
    const quantity = useWatch({ control: form.control, name: 'quantity' });
    const model = useWatch({
        control: form.control,
        name: 'model',
    }) as FurnitureModel | null;
    const watchedPieces = useWatch({ control: form.control, name: 'pieces' });
    const isCustomerGoods = kind === 'customer_goods';

    const applyModel = (next: FurnitureModel | null) => {
        if (next === null) {
            return;
        }

        // Offer the model's name, category and pieces until something is typed.
        if (form.getValues('name') === '') {
            form.setValue('name', next.name);
        }

        if (form.getValues('category') === NONE) {
            form.setValue('category', next.category);
        }

        if (form.getValues('pieces').length === 0) {
            pieces.replace(
                (next.pieces ?? []).map((piece) => ({
                    furniture_model_piece_id: piece.id,
                    name: piece.name,
                    size_type: piece.size_type ?? NONE,
                    side: NONE,
                    quantity: 1,
                    length_cm: piece.length_cm?.toString() ?? '',
                    depth_cm: piece.depth_cm?.toString() ?? '',
                })),
            );
        }
    };

    const submit = form.handleSubmit((data) => {
        const customerGoods = data.kind === 'customer_goods';
        const payload = {
            ...(item ? { _method: 'put' } : {}),
            kind: data.kind,
            customer_id: customerGoods ? (data.customer?.id ?? null) : null,
            preform_id: customerGoods ? (data.preform?.id ?? null) : null,
            reason: customerGoods ? data.reason || null : null,
            // Editing keeps the existing model link unless another is picked.
            furniture_model_id:
                data.model?.id ?? (item ? item.furniture_model_id : null),
            name: data.name || null,
            category: data.category === NONE ? null : data.category,
            quantity: data.quantity,
            pieces: data.pieces.map((piece) => ({
                furniture_model_piece_id: piece.furniture_model_piece_id,
                name: piece.name,
                size_type: piece.size_type === NONE ? null : piece.size_type,
                side: piece.side === NONE ? null : piece.side,
                quantity: piece.quantity,
                length_cm: piece.length_cm || null,
                depth_cm: piece.depth_cm || null,
            })),
            color: data.color || null,
            ...(seesPrices ? { sale_price: data.sale_price || null } : {}),
            ...(seesCost ? { cost_price: data.cost_price || null } : {}),
            stocked_on: data.stocked_on,
            location: data.location || null,
            notes: data.notes || null,
            images: data.images.files,
            remove_images: data.images.remove,
        };

        router.post(item ? update.url(item.id) : store.url(), payload, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSubmitting(true),
            onProgress: (event) => setProgress(event?.percentage ?? null),
            onFinish: () => {
                setSubmitting(false);
                setProgress(null);
            },
            onSuccess: () => onClose(),
            onError: (errors) =>
                form.setServerErrors(
                    Object.fromEntries(
                        Object.entries(errors).map(([key, message]) => [
                            key === 'furniture_model_id'
                                ? 'model'
                                : key === 'customer_id'
                                  ? 'customer'
                                  : key === 'preform_id'
                                    ? 'preform'
                                    : key,
                            message,
                        ]),
                    ),
                ),
        });
    });

    const categoryOptions = [
        { value: NONE, label: t('warehouse.stock.no_category') },
        ...categoriesFor(item?.category ? [item.category] : []).map(
            (category) => ({ value: category.key, label: category.name }),
        ),
    ];
    const sizeOptions = [
        { value: NONE, label: t('models.no_size') },
        ...sizesFor((item?.pieces ?? []).map((piece) => piece.size_type)).map(
            (size) => ({ value: size.key, label: size.name }),
        ),
    ];

    return (
        <ResourceSheetForm
            title={
                item
                    ? t('common.edit_named', { name: item.name })
                    : t('warehouse.stock.new')
            }
            description={t('warehouse.stock.form_hint')}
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
                <ChoiceField
                    control={form.control}
                    name="kind"
                    label={t('warehouse.stock.kind')}
                    options={[
                        {
                            value: 'showroom_stock',
                            label: t('warehouse.stock.kinds.showroom_stock'),
                        },
                        {
                            value: 'customer_goods',
                            label: t('warehouse.stock.kinds.customer_goods'),
                        },
                    ]}
                />

                {isCustomerGoods && (
                    <>
                        <Controller
                            control={form.control}
                            name="customer"
                            render={({ field, fieldState }) => (
                                <Field data-invalid={fieldState.invalid}>
                                    <FieldLabel htmlFor={`${formId}-customer`}>
                                        {t('fields.customer')}
                                        <span
                                            aria-hidden="true"
                                            className="text-danger"
                                        >
                                            {' *'}
                                        </span>
                                    </FieldLabel>
                                    <CustomerPicker
                                        id={`${formId}-customer`}
                                        value={field.value}
                                        required
                                        onChange={(next) => {
                                            field.onChange(next);

                                            // A preform of another customer no longer fits.
                                            if (
                                                form.getValues('preform')
                                                    ?.customer_id !== next?.id
                                            ) {
                                                form.setValue('preform', null);
                                            }
                                        }}
                                        onBlur={field.onBlur}
                                        invalid={fieldState.invalid}
                                    />
                                    <FieldError errors={[fieldState.error]} />
                                </Field>
                            )}
                        />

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
                                        value={field.value}
                                        customerId={customer?.id}
                                        disabled={!customer}
                                        onChange={field.onChange}
                                        onBlur={field.onBlur}
                                        invalid={fieldState.invalid}
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        {t('warehouse.stock.preform_hint')}
                                    </p>
                                    <FieldError errors={[fieldState.error]} />
                                </Field>
                            )}
                        />

                        <TextareaField
                            control={form.control}
                            name="reason"
                            label={t('warehouse.stock.reason')}
                            description={t('warehouse.stock.reason_hint')}
                            dir="auto"
                            rows={2}
                        />
                    </>
                )}

                <Controller
                    control={form.control}
                    name="model"
                    render={({ field, fieldState }) => (
                        <Field data-invalid={fieldState.invalid}>
                            <FieldLabel htmlFor={`${formId}-model`}>
                                {`${t('fields.model')} (${t('common.optional')})`}
                            </FieldLabel>
                            <ModelPicker
                                id={`${formId}-model`}
                                value={field.value}
                                clearable
                                onChange={(next) => {
                                    field.onChange(next);
                                    applyModel(next);
                                }}
                                onBlur={field.onBlur}
                                invalid={fieldState.invalid}
                            />
                            <FieldError errors={[fieldState.error]} />
                            {!model && item?.model && (
                                <p className="text-xs text-muted-foreground">
                                    {t('warehouse.stock.linked_model', {
                                        name: item.model.name,
                                    })}
                                </p>
                            )}
                        </Field>
                    )}
                />

                <div className="grid gap-5 sm:grid-cols-2">
                    <TextField
                        control={form.control}
                        name="name"
                        label={t('fields.item_name')}
                        description={t('warehouse.stock.name_hint')}
                        dir="auto"
                        autoComplete="off"
                        required={!model}
                    />
                    <SelectField
                        control={form.control}
                        name="category"
                        label={t('fields.category')}
                        options={categoryOptions}
                    />
                </div>

                <div className="grid items-end gap-5 sm:grid-cols-2">
                    <div className="flex flex-col gap-1.5">
                        <span className="text-sm font-medium">
                            {t('fields.quantity')}
                        </span>
                        <QuantityStepper
                            value={quantity ?? 1}
                            getValue={() => form.getValues('quantity') ?? 1}
                            onChange={(next) => form.setValue('quantity', next)}
                            label={t('fields.quantity')}
                            min={1}
                            max={9999}
                        />
                    </div>
                    <TextField
                        control={form.control}
                        name="color"
                        label={t('fields.color')}
                        autoComplete="off"
                    />
                </div>

                <section className="grid gap-3">
                    <div className="flex items-center justify-between gap-2">
                        <h3 className="text-sm font-semibold">
                            {t('warehouse.stock.pieces')}
                        </h3>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                pieces.append({
                                    furniture_model_piece_id: null,
                                    name: '',
                                    size_type: NONE,
                                    side: NONE,
                                    quantity: 1,
                                    length_cm: '',
                                    depth_cm: '',
                                })
                            }
                        >
                            <Plus aria-hidden="true" />
                            {t('warehouse.stock.add_piece')}
                        </Button>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {t('warehouse.stock.pieces_hint')}
                    </p>
                    {pieces.fields.length > 0 && (
                        <ol className="grid gap-3">
                            {pieces.fields.map((piece, index) => (
                                <li
                                    key={piece.id}
                                    className="rounded-lg border bg-card p-3 sm:p-4"
                                >
                                    <div className="mb-3 flex items-center">
                                        <span className="me-auto text-xs font-semibold text-muted-foreground tabular">
                                            {t('models.piece_number', {
                                                number: index + 1,
                                            })}
                                        </span>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon-sm"
                                            className="text-destructive hover:text-destructive"
                                            onClick={() => pieces.remove(index)}
                                            aria-label={t(
                                                'models.remove_piece',
                                                {
                                                    name:
                                                        watchedPieces?.[index]
                                                            ?.name ||
                                                        String(index + 1),
                                                },
                                            )}
                                        >
                                            <Trash2 aria-hidden="true" />
                                        </Button>
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <TextField
                                            control={form.control}
                                            name={`pieces.${index}.name`}
                                            label={t('fields.piece_name')}
                                            required
                                            dir="auto"
                                            autoComplete="off"
                                        />
                                        <SelectField
                                            control={form.control}
                                            name={`pieces.${index}.size_type`}
                                            label={t('fields.size_type')}
                                            options={sizeOptions}
                                        />
                                        {sizeHasSide(
                                            watchedPieces?.[index]?.size_type ??
                                                NONE,
                                        ) && (
                                            <SelectField
                                                control={form.control}
                                                name={`pieces.${index}.side`}
                                                label={t('fields.side')}
                                                options={[
                                                    {
                                                        value: NONE,
                                                        label: t(
                                                            'warehouse.stock.any_side',
                                                        ),
                                                    },
                                                    {
                                                        value: 'left',
                                                        label: t(
                                                            'production_orders.sides.left',
                                                        ),
                                                    },
                                                    {
                                                        value: 'right',
                                                        label: t(
                                                            'production_orders.sides.right',
                                                        ),
                                                    },
                                                ]}
                                            />
                                        )}
                                    </div>
                                    <div className="mt-3 grid grid-cols-3 gap-3">
                                        <div className="flex flex-col gap-1.5">
                                            <span className="text-sm font-medium">
                                                {t('fields.quantity')}
                                            </span>
                                            <QuantityStepper
                                                value={
                                                    watchedPieces?.[index]
                                                        ?.quantity ?? 1
                                                }
                                                getValue={() =>
                                                    form.getValues(
                                                        `pieces.${index}.quantity`,
                                                    ) ?? 1
                                                }
                                                onChange={(next) =>
                                                    form.setValue(
                                                        `pieces.${index}.quantity`,
                                                        next,
                                                    )
                                                }
                                                label={t('fields.quantity')}
                                                min={1}
                                                max={999}
                                            />
                                        </div>
                                        <TextField
                                            control={form.control}
                                            name={`pieces.${index}.length_cm`}
                                            label={t('fields.length_cm')}
                                            inputMode="numeric"
                                            dir="ltr"
                                            autoComplete="off"
                                        />
                                        <TextField
                                            control={form.control}
                                            name={`pieces.${index}.depth_cm`}
                                            label={t('fields.depth_cm')}
                                            inputMode="numeric"
                                            dir="ltr"
                                            autoComplete="off"
                                        />
                                    </div>
                                </li>
                            ))}
                        </ol>
                    )}
                </section>

                {(seesPrices || seesCost) && (
                    <div className="grid gap-5 sm:grid-cols-2">
                        {seesPrices && (
                            <MoneyField
                                control={form.control}
                                name="sale_price"
                                label={t('warehouse.stock.sale_price')}
                                description={t('warehouse.stock.price_hint')}
                            />
                        )}
                        {seesCost && (
                            <MoneyField
                                control={form.control}
                                name="cost_price"
                                label={t('warehouse.stock.cost_price')}
                                description={t('warehouse.stock.price_hint')}
                            />
                        )}
                    </div>
                )}

                <div className="grid gap-5 sm:grid-cols-2">
                    <DateField
                        control={form.control}
                        name="stocked_on"
                        label={t('fields.date_in')}
                        max={todayIsoDate()}
                        required
                    />
                    <TextField
                        control={form.control}
                        name="location"
                        label={t('fields.location')}
                        description={t('warehouse.stock.location_hint')}
                        dir="auto"
                        autoComplete="off"
                    />
                </div>

                <MultiImageField
                    control={form.control}
                    name="images"
                    label={t('fields.images')}
                    description={t('warehouse.stock.photo_hint')}
                    current={item?.images ?? []}
                    alt={item?.name ?? t('fields.photo')}
                />
                {progress !== null && (
                    <p className="text-xs text-muted-foreground tabular">
                        {Math.round(progress)}%
                    </p>
                )}

                <TextareaField
                    control={form.control}
                    name="notes"
                    label={t('fields.notes')}
                    dir="auto"
                    rows={3}
                />
            </form>
        </ResourceSheetForm>
    );
}
