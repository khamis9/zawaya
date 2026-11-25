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
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { LIVING_ROOM_SIZES, suggestedPiecesFor } from '@/lib/catalog';
import { megabytes } from '@/lib/image-compress';
import { store, update } from '@/routes/production-orders';
import type {
    ImageValue,
    LivingRoomSize,
    ProductionOrder,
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
    quantity: number;
    notes: string;
    images: MultiImageValue;
};

function sizeRows(order?: ProductionOrder): ItemRow[] {
    return LIVING_ROOM_SIZES.map((size) => {
        const saved = order?.items?.find((item) => item.size_type === size);

        return {
            id: saved?.id ?? null,
            name: '',
            size_type: size,
            quantity: saved?.quantity ?? 0,
            notes: '',
            images: emptyMultiImageValue,
        };
    });
}

/** The named rows: every row without a size. */
function savedRows(order?: ProductionOrder): ItemRow[] {
    return (order?.items ?? [])
        .filter((item) => item.size_type === null)
        .map((item) => ({
            id: item.id,
            name: item.name ?? '',
            size_type: null,
            quantity: item.quantity,
            notes: item.notes ?? '',
            images: emptyMultiImageValue,
        }));
}

/** A living room: every size, then its pieces without a size. */
function livingRoomRows(order?: ProductionOrder): ItemRow[] {
    return [...sizeRows(order), ...savedRows(order)];
}

function OrderForm({
    preformId,
    order,
    onClose,
}: Omit<ProductionOrderSheetProps, 'open' | 'onOpenChange'> & {
    onClose: () => void;
}) {
    const { t } = useTranslation();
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
                    images: z.custom<MultiImageValue>(),
                    items: z.array(
                        z.object({
                            id: z.number().nullable(),
                            name: z.string().trim().max(120),
                            size_type: z.custom<LivingRoomSize | null>(),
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
            images: emptyMultiImageValue,
            items:
                initialType === 'living_room'
                    ? livingRoomRows(order)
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
            items.replace(type === 'living_room' ? livingRoomRows() : []);
        }
    }, [type, items]);

    const addRow = (name = ''): void =>
        items.append(
            {
                id: null,
                name,
                size_type: null,
                quantity: 1,
                notes: '',
                images: emptyMultiImageValue,
            },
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
            images: data.images.files,
            remove_images: data.images.remove,
            items: data.items.map((item) => ({
                id: item.id,
                name: item.name || null,
                size_type: item.size_type,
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

    // Living rooms already have a row per size, pouf included.
    const suggestions = suggestedPiecesFor(
        type === 'bedroom' ? 'bedrooms' : null,
    ).filter(
        (piece) =>
            type !== 'living_room' || piece.name !== 'models.suggested.pouf',
    );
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
                            {items.fields.map((row, position) =>
                                row.size_type === null ? null : (
                                    <li
                                        key={row.id}
                                        className="flex items-center justify-between gap-3 px-3 py-2"
                                    >
                                        <span className="text-sm font-medium">
                                            {t(
                                                `sizes.${row.size_type as LivingRoomSize}`,
                                            )}
                                        </span>
                                        <QuantityStepper
                                            value={
                                                quantities[position]
                                                    ?.quantity ?? 0
                                            }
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
                                            label={t(
                                                `sizes.${row.size_type as LivingRoomSize}`,
                                            )}
                                        />
                                    </li>
                                ),
                            )}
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
                                onClick={() => addRow(t(suggestion.name))}
                            >
                                <Plus aria-hidden="true" />
                                {t(suggestion.name)}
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
