import { router } from '@inertiajs/react';
import { Minus, Plus, Trash2 } from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import { Controller, useFieldArray, useWatch } from 'react-hook-form';
import * as z from 'zod';
import { DateField } from '@/components/form/date-field';
import {
    ChoiceField,
    MoneyField,
    TextareaField,
    TextField,
} from '@/components/form/form-fields';
import { emptyImageValue, ImageField } from '@/components/images/image-field';
import type { ImageFieldValue } from '@/components/images/image-field';
import { ModelPicker } from '@/components/models/model-picker';
import { Money } from '@/components/money';
import { ResourceSheet, ResourceSheetForm } from '@/components/resource-sheet';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { useAuth } from '@/hooks/use-auth';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { displayItemName, piecesRetailTotal } from '@/lib/catalog';
import { todayIsoDate } from '@/lib/format';
import { isoDate, moneyString } from '@/lib/zod';
import { cn } from '@/lib/utils';
import { store, update } from '@/routes/showroom-display';
import type {
    FurnitureModel,
    FurnitureModelPiece,
    SaleUnit,
    ShowroomDisplayItem,
} from '@/types';

export type DisplayItemSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Edit this item (pass its model with pieces as `model`). */
    item?: ShowroomDisplayItem | null;
    /** Preselected model (with its pieces). */
    model?: FurnitureModel | null;
};

/**
 * Put a model on the showroom floor, or edit what is displayed.
 */
export function DisplayItemSheet({
    open,
    onOpenChange,
    ...props
}: DisplayItemSheetProps) {
    return (
        <ResourceSheet open={open} onOpenChange={onOpenChange}>
            <DisplayItemForm {...props} onClose={() => onOpenChange(false)} />
        </ResourceSheet>
    );
}

/** One displayed piece; `model_id` is the model the piece belongs to. */
type PieceRow = {
    piece_id: number;
    quantity: number;
    model_id: number;
    model_name: string;
    piece: FurnitureModelPiece;
};

/**
 * The rows for a model's pieces, then the pieces the item displays from other
 * models (edit only). Quantities come from the item.
 */
function rowsFor(
    model: FurnitureModel | null,
    item?: ShowroomDisplayItem | null,
): PieceRow[] {
    const quantityOf = (pieceId: number): number =>
        item?.pieces?.find((displayed) => displayed.piece_id === pieceId)
            ?.quantity ?? 0;

    const rows: PieceRow[] = (model?.pieces ?? []).map((piece) => ({
        piece_id: piece.id,
        quantity: quantityOf(piece.id),
        model_id: model?.id ?? 0,
        model_name: model?.name ?? '',
        piece,
    }));

    for (const displayed of item?.pieces ?? []) {
        if (
            displayed.piece_id === null ||
            rows.some((row) => row.piece_id === displayed.piece_id)
        ) {
            continue;
        }

        rows.push({
            piece_id: displayed.piece_id,
            quantity: displayed.quantity,
            model_id: displayed.model_id ?? item?.furniture_model_id ?? 0,
            model_name: displayed.model_name ?? '',
            // Only the name is known here: its prices are not sent for editing.
            piece: {
                id: displayed.piece_id,
                name: displayed.name,
                size_type: null,
                sort_order: 0,
            },
        });
    }

    return rows;
}

/** The price to suggest for what is selected (retail), across every model. */
function suggestedPrice(
    model: FurnitureModel | null,
    unit: SaleUnit,
    rows: PieceRow[],
): string | null {
    if (!model) {
        return null;
    }

    if (unit === 'set') {
        const pieces = model.pieces ?? [];

        return (
            model.set_retail_price ??
            piecesRetailTotal(
                pieces,
                Object.fromEntries(pieces.map((piece) => [piece.id, 1])),
            )
        );
    }

    return piecesRetailTotal(
        rows.map((row) => row.piece),
        Object.fromEntries(rows.map((row) => [row.piece_id, row.quantity])),
    );
}

function DisplayItemForm({
    item,
    model: initialModel,
    onClose,
}: Omit<DisplayItemSheetProps, 'open' | 'onOpenChange'> & {
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { sizeName } = useCatalog();
    const { seesPrices } = useAuth();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const [progress, setProgress] = useState<number | null>(null);

    // Stock with no model put in the showroom: it is edited by its own name,
    // and keeps its pieces unless a model is chosen.
    const freeNamed =
        !!item && item.furniture_model_id === null && item.item_name != null;

    const schema = useMemo(
        () =>
            z
                .object({
                    model: z
                        .custom<FurnitureModel | null>()
                        .refine((value) => freeNamed || value !== null, {
                            message: t('zod.required'),
                        }),
                    item_name: z.string().trim().max(160),
                    quantity: z
                        .string()
                        .trim()
                        .refine((value) => /^([1-9]\d{0,2})?$/.test(value), {
                            message: t('zod.number_min', { min: 1 }),
                        }),
                    sale_unit: z.enum(['set', 'pieces']),
                    pieces: z.array(
                        z.object({
                            piece_id: z.number(),
                            quantity: z.number().int().min(0).max(99),
                            model_id: z.number(),
                            model_name: z.string(),
                            piece: z.custom<FurnitureModelPiece>(),
                        }),
                    ),
                    color: z.string().trim().max(120),
                    price: moneyString(t('zod.money'), { required: true }),
                    displayed_on: isoDate(),
                    notes: z.string().trim().max(2000),
                    photo: z.custom<ImageFieldValue>(),
                })
                .superRefine((values, context) => {
                    if (freeNamed && !values.model && values.item_name === '') {
                        context.addIssue({
                            code: 'custom',
                            path: ['item_name'],
                            message: t('zod.required'),
                        });
                    }

                    if (
                        !(freeNamed && !values.model) &&
                        values.sale_unit === 'pieces' &&
                        !values.pieces.some((row) => row.quantity > 0)
                    ) {
                        context.addIssue({
                            code: 'custom',
                            path: ['pieces'],
                            message: t('showroom_display.errors.no_pieces'),
                        });
                    }
                }),
        [freeNamed, t],
    );

    const form = useZodForm({
        schema,
        defaultValues: {
            model: initialModel ?? null,
            item_name: item?.item_name ?? '',
            quantity: item && item.quantity > 1 ? String(item.quantity) : '',
            sale_unit: item?.sale_unit ?? 'set',
            pieces: rowsFor(initialModel ?? null, item),
            color: item?.color ?? '',
            price:
                item?.price ??
                suggestedPrice(initialModel ?? null, 'set', []) ??
                '',
            displayed_on: item?.displayed_on ?? todayIsoDate(),
            notes: item?.notes ?? '',
            photo: emptyImageValue,
        },
    });

    const rows = useFieldArray({ control: form.control, name: 'pieces' });
    const model = useWatch({
        control: form.control,
        name: 'model',
    }) as FurnitureModel | null;
    const unit = useWatch({
        control: form.control,
        name: 'sale_unit',
    }) as SaleUnit;
    const quantities = useWatch({
        control: form.control,
        name: 'pieces',
    }) as PieceRow[];
    const modelPieces: FurnitureModelPiece[] = model?.pieces ?? [];

    // The rows, grouped by the model each piece belongs to (in the order added).
    const pieceGroups: {
        model_id: number;
        model_name: string;
        entries: { row: PieceRow; index: number }[];
    }[] = [];

    rows.fields.forEach((row, index) => {
        let group = pieceGroups.find(
            (candidate) => candidate.model_id === row.model_id,
        );

        if (!group) {
            group = {
                model_id: row.model_id,
                model_name: row.model_name,
                entries: [],
            };
            pieceGroups.push(group);
        }

        group.entries.push({ row, index });
    });

    // Adds a model's pieces at quantity 0; pieces already listed keep their quantity.
    const addModelPieces = (next: FurnitureModel | null): void => {
        if (!next) {
            return;
        }

        const listed = new Set(
            form.getValues('pieces').map((row) => row.piece_id),
        );

        rows.append(
            (next.pieces ?? [])
                .filter((piece) => !listed.has(piece.id))
                .map((piece) => ({
                    piece_id: piece.id,
                    quantity: 0,
                    model_id: next.id,
                    model_name: next.name,
                    piece,
                })),
        );
    };

    // react-hook-form updates the pieces array in place, so the effect below
    // depends on this summary of the quantities rather than on the array.
    const selection = quantities
        .map((row) => `${row.piece_id}:${row.quantity}`)
        .join(',');

    // Keep the price in step with the choice until the user types their own:
    // while the field still holds the last suggested price, it follows along.
    const suggested = useRef(form.getValues('price'));

    useEffect(() => {
        if (item || form.getValues('price') !== suggested.current) {
            return;
        }

        const next =
            suggestedPrice(model, unit, form.getValues('pieces')) ?? '';
        suggested.current = next;
        form.setValue('price', next, {
            shouldValidate: form.formState.isSubmitted,
        });
    }, [form, item, model, unit, selection]);

    const submit = form.handleSubmit((data) => {
        const payload = {
            ...(item ? { _method: 'put' } : {}),
            furniture_model_id: data.model?.id,
            ...(freeNamed && !data.model ? { item_name: data.item_name } : {}),
            quantity: data.quantity === '' ? null : Number(data.quantity),
            sale_unit: data.sale_unit,
            pieces:
                data.sale_unit === 'pieces'
                    ? data.pieces
                          .filter((row) => row.quantity > 0)
                          .map((row) => ({
                              piece_id: row.piece_id,
                              quantity: row.quantity,
                          }))
                    : [],
            color: data.color || null,
            price: data.price,
            displayed_on: data.displayed_on,
            notes: data.notes || null,
            photo: data.photo.file,
            remove_photo: data.photo.remove,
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
            onError: (errors) => {
                const mapped: Record<string, string> = {};

                for (const [key, message] of Object.entries(errors)) {
                    const field =
                        key === 'furniture_model_id'
                            ? 'model'
                            : key.startsWith('pieces')
                              ? 'pieces'
                              : key;
                    mapped[field] ??= message;
                }

                form.setServerErrors(mapped);
            },
        });
    });

    const name = model?.name ?? '';

    return (
        <ResourceSheetForm
            title={
                item
                    ? t('common.edit_named', { name: displayItemName(item) })
                    : t('showroom_display.new')
            }
            description={
                item
                    ? t('showroom_display.edit_description')
                    : t('showroom_display.create_description')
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
                {freeNamed && (
                    <TextField
                        control={form.control}
                        name="item_name"
                        label={t('fields.item_name')}
                        dir="auto"
                        autoComplete="off"
                        required={!model}
                    />
                )}

                <Controller
                    control={form.control}
                    name="model"
                    render={({ field, fieldState }) => (
                        <Field data-invalid={fieldState.invalid}>
                            <FieldLabel htmlFor={`${formId}-model`}>
                                {t('fields.model')}
                                <span
                                    aria-hidden="true"
                                    className="text-caramel-ink"
                                >
                                    *
                                </span>
                            </FieldLabel>
                            <ModelPicker
                                id={`${formId}-model`}
                                value={field.value}
                                onChange={(next) => {
                                    field.onChange(next);
                                    rows.replace(rowsFor(next));

                                    if (!(next?.pieces ?? []).length) {
                                        form.setValue('sale_unit', 'set');
                                    }
                                }}
                                onBlur={field.onBlur}
                                invalid={fieldState.invalid}
                                required={!freeNamed}
                            />
                            <FieldError errors={[fieldState.error]} />
                        </Field>
                    )}
                />

                {model && (
                    <>
                        {modelPieces.length > 0 ? (
                            <ChoiceField
                                control={form.control}
                                name="sale_unit"
                                label={t('fields.sale_unit')}
                                required
                                options={[
                                    {
                                        value: 'set',
                                        label: t('showroom_display.full_set'),
                                    },
                                    {
                                        value: 'pieces',
                                        label: t('showroom_display.pieces'),
                                    },
                                ]}
                            />
                        ) : (
                            <p className="rounded-lg bg-muted px-4 py-3 text-sm text-muted-foreground">
                                {t('showroom_display.no_pieces')}
                            </p>
                        )}

                        {unit === 'pieces' && (
                            <Controller
                                control={form.control}
                                name="pieces"
                                render={({ fieldState }) => (
                                    <Field data-invalid={fieldState.invalid}>
                                        <FieldLabel>
                                            {t(
                                                'showroom_display.choose_pieces',
                                            )}
                                        </FieldLabel>
                                        <div className="grid gap-4">
                                            {pieceGroups.map((group) => (
                                                <section
                                                    key={group.model_id}
                                                    className="grid gap-2"
                                                >
                                                    {pieceGroups.length > 1 && (
                                                        <h3 className="text-sm font-semibold text-foreground">
                                                            <bdi>
                                                                {
                                                                    group.model_name
                                                                }
                                                            </bdi>
                                                        </h3>
                                                    )}
                                                    <ul className="divide-y rounded-lg border bg-card">
                                                        {group.entries.map(
                                                            ({
                                                                row,
                                                                index,
                                                            }) => {
                                                                const piece =
                                                                    row.piece;
                                                                const quantity =
                                                                    quantities[
                                                                        index
                                                                    ]
                                                                        ?.quantity ??
                                                                    0;

                                                                // Read the live value so quick double taps both count.
                                                                const step = (
                                                                    delta: number,
                                                                ): void =>
                                                                    form.setValue(
                                                                        `pieces.${index}.quantity`,
                                                                        Math.max(
                                                                            0,
                                                                            Math.min(
                                                                                99,
                                                                                (form.getValues(
                                                                                    `pieces.${index}.quantity`,
                                                                                ) ??
                                                                                    0) +
                                                                                    delta,
                                                                            ),
                                                                        ),
                                                                        {
                                                                            shouldValidate:
                                                                                form
                                                                                    .formState
                                                                                    .isSubmitted,
                                                                        },
                                                                    );

                                                                return (
                                                                    <li
                                                                        key={
                                                                            row.piece_id
                                                                        }
                                                                        className={cn(
                                                                            'flex items-center gap-3 px-3 py-2',
                                                                            quantity >
                                                                                0 &&
                                                                                'bg-caramel-soft/35',
                                                                        )}
                                                                    >
                                                                        <div className="min-w-0 flex-1">
                                                                            <p className="truncate text-sm font-medium text-foreground">
                                                                                <bdi>
                                                                                    {
                                                                                        piece.name
                                                                                    }
                                                                                </bdi>
                                                                            </p>
                                                                            <p className="text-xs text-muted-foreground">
                                                                                {piece.size_type &&
                                                                                    sizeName(
                                                                                        piece.size_type,
                                                                                    )}
                                                                                {seesPrices && (
                                                                                    <>
                                                                                        {piece.size_type &&
                                                                                            ' · '}
                                                                                        <Money
                                                                                            amount={
                                                                                                piece.retail_price
                                                                                            }
                                                                                        />
                                                                                    </>
                                                                                )}
                                                                            </p>
                                                                        </div>
                                                                        <div
                                                                            className="flex items-center gap-1"
                                                                            role="group"
                                                                            aria-label={
                                                                                piece.name
                                                                            }
                                                                        >
                                                                            <Button
                                                                                type="button"
                                                                                variant="outline"
                                                                                size="icon-sm"
                                                                                disabled={
                                                                                    quantity ===
                                                                                    0
                                                                                }
                                                                                onClick={() =>
                                                                                    step(
                                                                                        -1,
                                                                                    )
                                                                                }
                                                                                aria-label={`${t('common.decrease')}: ${piece.name}`}
                                                                            >
                                                                                <Minus aria-hidden="true" />
                                                                            </Button>
                                                                            <output
                                                                                aria-live="polite"
                                                                                className="w-8 text-center text-sm font-semibold tabular"
                                                                            >
                                                                                {
                                                                                    quantity
                                                                                }
                                                                            </output>
                                                                            <Button
                                                                                type="button"
                                                                                variant="outline"
                                                                                size="icon-sm"
                                                                                disabled={
                                                                                    quantity >=
                                                                                    99
                                                                                }
                                                                                onClick={() =>
                                                                                    step(
                                                                                        1,
                                                                                    )
                                                                                }
                                                                                aria-label={`${t('common.increase')}: ${piece.name}`}
                                                                            >
                                                                                <Plus aria-hidden="true" />
                                                                            </Button>
                                                                        </div>
                                                                        <Button
                                                                            type="button"
                                                                            variant="ghost"
                                                                            size="icon-sm"
                                                                            onClick={() =>
                                                                                rows.remove(
                                                                                    index,
                                                                                )
                                                                            }
                                                                            aria-label={t(
                                                                                'showroom_display.remove_piece',
                                                                                {
                                                                                    name: piece.name,
                                                                                },
                                                                            )}
                                                                        >
                                                                            <Trash2 aria-hidden="true" />
                                                                        </Button>
                                                                    </li>
                                                                );
                                                            },
                                                        )}
                                                    </ul>
                                                </section>
                                            ))}
                                        </div>
                                        <FieldError
                                            errors={[fieldState.error]}
                                        />
                                    </Field>
                                )}
                            />
                        )}

                        {unit === 'pieces' && (
                            <Field>
                                <FieldLabel htmlFor={`${formId}-other-model`}>
                                    {t('showroom_display.add_other_model')}
                                </FieldLabel>
                                <ModelPicker
                                    id={`${formId}-other-model`}
                                    value={null}
                                    onChange={addModelPieces}
                                />
                            </Field>
                        )}
                    </>
                )}

                <div className="grid gap-5 sm:grid-cols-2">
                    <TextField
                        control={form.control}
                        name="color"
                        label={t('fields.color')}
                        autoComplete="off"
                    />
                    <TextField
                        control={form.control}
                        name="quantity"
                        label={t('fields.quantity')}
                        description={t('showroom_display.quantity_hint')}
                        inputMode="numeric"
                        dir="ltr"
                        autoComplete="off"
                    />
                    <MoneyField
                        control={form.control}
                        name="price"
                        label={t('fields.display_price')}
                        // The hint is about the suggested catalog price.
                        description={
                            seesPrices
                                ? t('showroom_display.price_hint')
                                : undefined
                        }
                        required
                    />
                    <DateField
                        control={form.control}
                        name="displayed_on"
                        label={t('fields.displayed_on')}
                        required
                    />
                </div>

                <ImageField
                    control={form.control}
                    name="photo"
                    label={t('fields.photo')}
                    description={t('showroom_display.photo_hint')}
                    current={item?.photo ?? null}
                    alt={name || t('fields.photo')}
                    progress={progress}
                />

                <TextareaField
                    control={form.control}
                    name="notes"
                    label={t('fields.notes')}
                    rows={3}
                />
            </form>
        </ResourceSheetForm>
    );
}
