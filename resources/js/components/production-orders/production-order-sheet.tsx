import { router, usePage } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import { useFieldArray, useWatch } from 'react-hook-form';
import * as z from 'zod';
import {
    ChoiceField,
    TextareaField,
    TextField,
} from '@/components/form/form-fields';
import { QuantityStepper } from '@/components/form/quantity-stepper';
import {
    emptyMultiImageValue,
    MultiImageField,
} from '@/components/images/multi-image-field';
import type { MultiImageValue } from '@/components/images/multi-image-field';
import { ResourceSheet, ResourceSheetForm } from '@/components/resource-sheet';
import { Button } from '@/components/ui/button';
import { FieldError } from '@/components/ui/field';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { suggestedPiecesFor } from '@/lib/catalog';
import { megabytes } from '@/lib/image-compress';
import { centimetres } from '@/lib/zod';
import { store, update } from '@/routes/production-orders';
import type {
    CatalogSize,
    ImageValue,
    LivingRoomSize,
    PieceSide,
    ProductionOrder,
    ProductionOrderItem,
    ProductionOrderType,
} from '@/types';

type ProductionOrderSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The preform a new order is added to. */
    preformId?: number;
    /** Edit this order. */
    order?: ProductionOrder;
};

/**
 * Add a production order by hand, or edit one. The rows follow the order's
 * type: quantities per size, a box per piece, or pieces with quantities.
 */
export function ProductionOrderSheet({
    open,
    onOpenChange,
    ...props
}: ProductionOrderSheetProps) {
    return (
        <ResourceSheet open={open} onOpenChange={onOpenChange} size="wide">
            <OrderForm {...props} onClose={() => onOpenChange(false)} />
        </ResourceSheet>
    );
}

type ItemRow = {
    id: number | null;
    name: string;
    size_type: LivingRoomSize | null;
    length_cm: string;
    depth_cm: string;
    side: PieceSide | '';
    quantity: number;
    notes: string;
    images: MultiImageValue;
};

function rowOf(
    saved: ProductionOrderItem | undefined,
    size: LivingRoomSize | null,
): ItemRow {
    return {
        id: saved?.id ?? null,
        name: saved?.name ?? '',
        size_type: size,
        length_cm: saved?.length_cm?.toString() ?? '',
        depth_cm: saved?.depth_cm?.toString() ?? '',
        side: saved?.side ?? '',
        quantity: saved?.quantity ?? (size === null ? 1 : 0),
        notes: saved?.notes ?? '',
        images: emptyMultiImageValue,
    };
}

/** A row per size on offer (and any archived size the order already has). */
function sizeRows(sizes: CatalogSize[], order?: ProductionOrder): ItemRow[] {
    return sizes.map((size) =>
        rowOf(
            order?.items?.find((item) => item.size_type === size.key),
            size.key,
        ),
    );
}

/** The named rows: every row without a size. */
function savedRows(order?: ProductionOrder): ItemRow[] {
    return (order?.items ?? [])
        .filter((item) => item.size_type === null)
        .map((item) => rowOf(item, null));
}

/** A living room: every size, then its pieces without a size. */
function livingRoomRows(
    sizes: CatalogSize[],
    order?: ProductionOrder,
): ItemRow[] {
    return [...sizeRows(sizes, order), ...savedRows(order)];
}

function OrderForm({
    preformId,
    order,
    onClose,
}: Omit<ProductionOrderSheetProps, 'open' | 'onOpenChange'> & {
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { sizesFor, sizeName, sizeHasSide } = useCatalog();
    const sizes = sizesFor(order?.items?.map((item) => item.size_type));
    const maxPostBytes = usePage().props.uploads.max_post_bytes;
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);

    const schema = useMemo(
        () =>
            z
                .object({
                    type: z.enum(['living_room', 'bedroom', 'generic']),
                    model_name: z.string().trim().min(1).max(200),
                    color: z.string().trim().max(120),
                    details: z.string().trim().max(5000),
                    remarks: z.string().trim().max(5000),
                    images: z.custom<MultiImageValue>(),
                    items: z.array(
                        z.object({
                            id: z.number().nullable(),
                            name: z.string().trim().max(120),
                            size_type: z.custom<LivingRoomSize | null>(),
                            length_cm: centimetres(t('zod.centimetres')),
                            depth_cm: centimetres(t('zod.centimetres')),
                            side: z.string(),
                            quantity: z.number().int().min(0).max(999),
                            notes: z.string().trim().max(2000),
                            images: z.custom<MultiImageValue>(),
                        }),
                    ),
                })
                // Named rows (bedroom boxes, pieces) need a name and at least
                // one; living-room size rows are fixed and may be 0.
                .superRefine((values, context) => {
                    values.items.forEach((item, position) => {
                        if (item.size_type !== null) {
                            return;
                        }

                        if (item.name === '') {
                            context.addIssue({
                                code: 'custom',
                                path: ['items', position, 'name'],
                                message: t('zod.required'),
                            });
                        }

                        if (item.quantity < 1) {
                            context.addIssue({
                                code: 'custom',
                                path: ['items', position, 'quantity'],
                                message: t('zod.number_min', { min: 1 }),
                            });
                        }
                    });
                }),
        [t],
    );

    const initialType: ProductionOrderType = order?.type ?? 'generic';

    const form = useZodForm({
        schema,
        defaultValues: {
            type: initialType,
            model_name: order?.model_name ?? '',
            color: order?.color ?? '',
            details: order?.details ?? '',
            remarks: order?.remarks ?? '',
            images: emptyMultiImageValue,
            items:
                initialType === 'living_room'
                    ? livingRoomRows(sizes, order)
                    : savedRows(order),
        },
    });

    const items = useFieldArray({ control: form.control, name: 'items' });
    const type = useWatch({
        control: form.control,
        name: 'type',
    }) as ProductionOrderType;
    const quantities = useWatch({
        control: form.control,
        name: 'items',
    }) as ItemRow[];
    const [itemsError, setItemsError] = useState<string | null>(null);

    // Each type has its own kind of row, so changing it starts the rows over.
    const previousType = useRef(type);

    useEffect(() => {
        if (previousType.current !== type) {
            previousType.current = type;
            items.replace(
                type === 'living_room'
                    ? livingRoomRows(sizes.filter((size) => !size.archived))
                    : [],
            );
        }
    }, [type, items, sizes]);

    const addRow = (name = ''): void =>
        items.append(
            { ...rowOf(undefined, null), name },
            { shouldFocus: name === '' },
        );

    const submit = form.handleSubmit((data) => {
        setItemsError(null);

        const files = [
            ...data.images.files,
            ...data.items.flatMap((item) => item.images.files),
        ];
        const totalBytes = files.reduce((sum, file) => sum + file.size, 0);

        if (maxPostBytes > 0 && totalBytes > maxPostBytes) {
            form.setError('images', {
                message: t('production_orders.errors.upload_too_large', {
                    size: megabytes(maxPostBytes),
                }),
            });

            return;
        }

        const payload = {
            ...(order ? { _method: 'put' } : { type: data.type }),
            model_name: data.model_name,
            color: data.color || null,
            details: data.details || null,
            remarks: data.remarks || null,
            images: data.images.files,
            remove_images: data.images.remove,
            items: data.items.map((item) => ({
                id: item.id,
                name: item.name || null,
                size_type: item.size_type,
                length_cm:
                    item.length_cm === '' ? null : Number(item.length_cm),
                depth_cm: item.depth_cm === '' ? null : Number(item.depth_cm),
                side: item.side || null,
                quantity: item.quantity,
                notes: item.notes || null,
                images: item.images.files,
                remove_images: item.images.remove,
            })),
        };

        router.post(
            order ? update.url(order.id) : store.url(preformId as number),
            payload,
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSubmitting(true),
                onFinish: () => setSubmitting(false),
                onSuccess: () => onClose(),
                onError: (errors) => {
                    const flat: Record<string, string> = {};

                    for (const [key, message] of Object.entries(errors)) {
                        if (
                            key.startsWith('items') ||
                            key.startsWith('images.')
                        ) {
                            setItemsError(message);
                        } else {
                            flat[key] = message;
                        }
                    }

                    form.setServerErrors(flat);
                },
            },
        );
    });

    // A living room already has a row per size (pouf and chairs included), so
    // it needs no suggestions.
    const suggestions =
        type === 'living_room'
            ? []
            : suggestedPiecesFor({
                  categoryKey: type === 'bedroom' ? 'bedrooms' : null,
                  layout: type,
                  sizes: [],
                  t,
              });
    // A row's saved id lives in the form values: `items.fields[n].id` is the
    // key react-hook-form generates for rendering, never the item's id.
    const savedItem = (id: number | null): ImageValue[] =>
        id === null
            ? []
            : (order?.items?.find((item) => item.id === id)?.images ?? []);

    return (
        <ResourceSheetForm
            title={
                order
                    ? t('common.edit_named', { name: order.model_name })
                    : t('production_orders.add')
            }
            description={
                order?.sent_at
                    ? t('production_orders.edit_sent_hint')
                    : undefined
            }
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
                {!order && (
                    <ChoiceField
                        control={form.control}
                        name="type"
                        label={t('fields.type')}
                        required
                        options={(
                            [
                                'living_room',
                                'bedroom',
                                'generic',
                            ] as ProductionOrderType[]
                        ).map((value) => ({
                            value,
                            label: t(`production_orders.types.${value}`),
                        }))}
                    />
                )}

                <TextField
                    control={form.control}
                    name="model_name"
                    label={t('fields.model_name')}
                    dir="auto"
                    autoComplete="off"
                    required
                />
                <TextField
                    control={form.control}
                    name="color"
                    label={t('fields.furniture_color')}
                    dir="auto"
                    autoComplete="off"
                />

                {type === 'living_room' && (
                    <fieldset className="grid gap-2">
                        <legend className="mb-2 text-sm font-medium">
                            {t('production_orders.quantity_per_size')}
                        </legend>
                        <ul className="divide-y rounded-lg border">
                            {items.fields.map((row, position) => {
                                if (row.size_type === null) {
                                    return null;
                                }

                                const quantity =
                                    quantities[position]?.quantity ?? 0;

                                return (
                                    <li key={row.id} className="px-3 py-2">
                                        <div className="flex items-center justify-between gap-3">
                                            <span className="text-sm font-medium">
                                                {sizeName(row.size_type)}
                                            </span>
                                            <QuantityStepper
                                                value={quantity}
                                                getValue={() =>
                                                    form.getValues(
                                                        `items.${position}.quantity`,
                                                    ) ?? 0
                                                }
                                                onChange={(next) =>
                                                    form.setValue(
                                                        `items.${position}.quantity`,
                                                        next,
                                                    )
                                                }
                                                label={sizeName(row.size_type)}
                                            />
                                        </div>
                                        {quantity > 0 && (
                                            <div className="mt-3 grid gap-3">
                                                <p className="text-xs text-muted-foreground">
                                                    {t(
                                                        'production_orders.measurements_and_sketch',
                                                    )}
                                                </p>
                                                <div className="grid grid-cols-2 gap-3">
                                                    <TextField
                                                        control={form.control}
                                                        name={`items.${position}.length_cm`}
                                                        label={t(
                                                            'fields.length_cm',
                                                        )}
                                                        inputMode="numeric"
                                                        dir="ltr"
                                                        autoComplete="off"
                                                    />
                                                    <TextField
                                                        control={form.control}
                                                        name={`items.${position}.depth_cm`}
                                                        label={t(
                                                            'fields.depth_cm',
                                                        )}
                                                        inputMode="numeric"
                                                        dir="ltr"
                                                        autoComplete="off"
                                                    />
                                                </div>
                                                {sizeHasSide(row.size_type) && (
                                                    <ChoiceField
                                                        control={form.control}
                                                        name={`items.${position}.side`}
                                                        label={t('fields.side')}
                                                        options={(
                                                            [
                                                                'left',
                                                                'right',
                                                            ] as PieceSide[]
                                                        ).map((side) => ({
                                                            value: side,
                                                            label: t(
                                                                `production_orders.sides.${side}`,
                                                            ),
                                                        }))}
                                                    />
                                                )}
                                                <MultiImageField
                                                    control={form.control}
                                                    name={`items.${position}.images`}
                                                    label={t(
                                                        'production_orders.sketch',
                                                    )}
                                                    current={savedItem(
                                                        form.getValues(
                                                            `items.${position}.id`,
                                                        ),
                                                    )}
                                                    alt={sizeName(
                                                        row.size_type,
                                                    )}
                                                    max={8}
                                                />
                                            </div>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </fieldset>
                )}

                <fieldset className="grid gap-3">
                    <legend className="mb-2 text-sm font-medium">
                        {type === 'bedroom'
                            ? t('production_orders.boxes')
                            : type === 'living_room'
                              ? t('production_orders.other_pieces')
                              : t('fields.pieces')}
                    </legend>
                    {items.fields.map((row, position) =>
                        row.size_type !== null ? null : (
                            <div
                                key={row.id}
                                className="grid gap-3 rounded-lg border p-3"
                            >
                                <div className="flex items-end gap-2">
                                    <TextField
                                        control={form.control}
                                        name={`items.${position}.name`}
                                        label={t('fields.piece_name')}
                                        dir="auto"
                                        autoComplete="off"
                                        required
                                        className="min-w-0 flex-1"
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        onClick={() => items.remove(position)}
                                        className="text-muted-foreground hover:text-destructive"
                                    >
                                        <Trash2 aria-hidden="true" />
                                        <span className="sr-only">
                                            {t('common.remove')}
                                        </span>
                                    </Button>
                                </div>
                                <div className="flex items-center justify-between gap-3">
                                    <span className="text-sm text-muted-foreground">
                                        {t('fields.quantity')}
                                    </span>
                                    <QuantityStepper
                                        value={
                                            quantities[position]?.quantity ?? 1
                                        }
                                        getValue={() =>
                                            form.getValues(
                                                `items.${position}.quantity`,
                                            ) ?? 1
                                        }
                                        onChange={(next) =>
                                            form.setValue(
                                                `items.${position}.quantity`,
                                                next,
                                            )
                                        }
                                        label={t('fields.quantity')}
                                        min={1}
                                    />
                                </div>
                                <div className="grid grid-cols-2 gap-3">
                                    <TextField
                                        control={form.control}
                                        name={`items.${position}.length_cm`}
                                        label={t('fields.length_cm')}
                                        inputMode="numeric"
                                        dir="ltr"
                                        autoComplete="off"
                                    />
                                    <TextField
                                        control={form.control}
                                        name={`items.${position}.depth_cm`}
                                        label={t('fields.depth_cm')}
                                        inputMode="numeric"
                                        dir="ltr"
                                        autoComplete="off"
                                    />
                                </div>
                                {type === 'bedroom' && (
                                    <>
                                        <TextareaField
                                            control={form.control}
                                            name={`items.${position}.notes`}
                                            label={t('fields.notes')}
                                            dir="auto"
                                            rows={2}
                                        />
                                        <MultiImageField
                                            control={form.control}
                                            name={`items.${position}.images`}
                                            label={t('fields.images')}
                                            current={savedItem(
                                                form.getValues(
                                                    `items.${position}.id`,
                                                ),
                                            )}
                                            alt={
                                                quantities[position]?.name ?? ''
                                            }
                                            max={8}
                                        />
                                    </>
                                )}
                            </div>
                        ),
                    )}
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => addRow()}
                        >
                            <Plus aria-hidden="true" />
                            {t('production_orders.add_piece')}
                        </Button>
                        {suggestions.map((suggestion) => (
                            <Button
                                key={suggestion.name}
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => addRow(suggestion.name)}
                            >
                                <Plus aria-hidden="true" />
                                {suggestion.name}
                            </Button>
                        ))}
                    </div>
                </fieldset>

                {itemsError && <FieldError>{itemsError}</FieldError>}

                <TextareaField
                    control={form.control}
                    name="details"
                    label={t('fields.details')}
                    dir="auto"
                    rows={5}
                />

                <TextareaField
                    control={form.control}
                    name="remarks"
                    label={`${t('fields.notes')} (${t('common.optional')})`}
                    dir="auto"
                    rows={3}
                />

                <MultiImageField
                    control={form.control}
                    name="images"
                    label={t('fields.images')}
                    current={order?.images ?? []}
                    alt={order?.model_name ?? t('fields.images')}
                />
            </form>
        </ResourceSheetForm>
    );
}
