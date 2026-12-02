import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ListPlus, Plus, Trash2 } from 'lucide-react';
import { useEffect, useId, useMemo, useState } from 'react';
import { useFieldArray, useWatch } from 'react-hook-form';
import * as z from 'zod';
import {
    MoneyField,
    SelectField,
    SwitchField,
    TextareaField,
    TextField,
} from '@/components/form/form-fields';
import { emptyImageValue, ImageField } from '@/components/images/image-field';
import type { ImageFieldValue } from '@/components/images/image-field';
import { ResourceSheet, ResourceSheetForm } from '@/components/resource-sheet';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { suggestedPiecesFor } from '@/lib/catalog';
import { centimetres, moneyString } from '@/lib/zod';
import { store, update } from '@/routes/models';
import type { FurnitureModel, ProductCategory } from '@/types';

export type ModelSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Edit this model; omit to create one. */
    model?: FurnitureModel | null;
    onSaved?: (model: FurnitureModel) => void;
};

/**
 * Create or edit a catalog model: photo, details, full-set prices and pieces.
 * Cost prices only appear for users who may see them.
 */
export function ModelSheet({ open, onOpenChange, ...props }: ModelSheetProps) {
    return (
        <ResourceSheet open={open} onOpenChange={onOpenChange} size="wide">
            <ModelForm {...props} onClose={() => onOpenChange(false)} />
        </ResourceSheet>
    );
}

/** The select's "No size" choice (chairs and the like); sent as no size. */
const NO_SIZE = 'none';

type PieceValues = {
    id: number | null;
    name: string;
    /** A size key, or NO_SIZE. */
    size_type: string;
    length_cm: string;
    depth_cm: string;
    retail_price: string;
    wholesale_price: string;
    cost_price: string;
};

function ModelForm({
    model,
    onSaved,
    onClose,
}: Omit<ModelSheetProps, 'open' | 'onOpenChange'> & { onClose: () => void }) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const { categoriesFor, sizesFor, layoutOf, activeSizes } = useCatalog();
    const canSeeCost = can('models.view_cost');
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const [progress, setProgress] = useState<number | null>(null);

    const schema = useMemo(() => {
        const money = moneyString(t('zod.money'));

        return z
            .object({
                photo: z.custom<ImageFieldValue>(),
                name: z.string().trim().min(1).max(160),
                category: z.string().min(1),
                description: z.string().trim().max(2000),
                is_active: z.boolean(),
                set_retail_price: money,
                set_wholesale_price: money,
                set_cost_price: money,
                pieces: z
                    .array(
                        z.object({
                            id: z.number().nullable(),
                            name: z.string().trim().min(1).max(120),
                            size_type: z.string(),
                            length_cm: centimetres(t('zod.centimetres')),
                            depth_cm: centimetres(t('zod.centimetres')),
                            retail_price: money,
                            wholesale_price: money,
                            cost_price: money,
                        }),
                    )
                    .max(40),
            })
            .superRefine((values, context) => {
                const hasPrice =
                    values.set_retail_price !== '' ||
                    values.pieces.some((piece) => piece.retail_price !== '');

                if (!hasPrice) {
                    context.addIssue({
                        code: 'custom',
                        path: ['set_retail_price'],
                        message: t('models.errors.price_required'),
                    });
                }
            });
    }, [t]);

    const form = useZodForm({
        schema,
        defaultValues: {
            photo: emptyImageValue,
            name: model?.name ?? '',
            category: model?.category ?? 'living_rooms',
            description: model?.description ?? '',
            is_active: model?.is_active ?? true,
            set_retail_price: model?.set_retail_price ?? '',
            set_wholesale_price: model?.set_wholesale_price ?? '',
            set_cost_price: model?.set_cost_price ?? '',
            pieces: (model?.pieces ?? []).map((piece): PieceValues => ({
                id: piece.id,
                name: piece.name,
                size_type: piece.size_type ?? NO_SIZE,
                length_cm: piece.length_cm?.toString() ?? '',
                depth_cm: piece.depth_cm?.toString() ?? '',
                retail_price: piece.retail_price ?? '',
                wholesale_price: piece.wholesale_price ?? '',
                cost_price: piece.cost_price ?? '',
            })),
        },
    });

    const pieces = useFieldArray({ control: form.control, name: 'pieces' });
    const category = useWatch({
        control: form.control,
        name: 'category',
    }) as ProductCategory;
    const name = useWatch({ control: form.control, name: 'name' });
    const isLivingRoom = layoutOf(category) === 'living_room';
    const watchedPieces = useWatch({ control: form.control, name: 'pieces' });
    // The "set or piece price" rule spans fields: once it has been flagged,
    // re-check it as piece prices change so the message clears right away.
    const piecePrices = (watchedPieces ?? [])
        .map((piece) => piece.retail_price)
        .join('|');
    const priceRuleFailed =
        form.formState.errors.set_retail_price !== undefined;

    useEffect(() => {
        if (priceRuleFailed) {
            void form.trigger('set_retail_price');
        }
    }, [form, piecePrices, priceRuleFailed]);
    const suggestions = suggestedPiecesFor({
        categoryKey: category,
        layout: layoutOf(category),
        sizes: activeSizes,
        t,
    });

    const addSuggested = (): void => {
        for (const suggestion of suggestions) {
            pieces.append({
                id: null,
                name: suggestion.name,
                size_type: suggestion.size_type ?? NO_SIZE,
                length_cm: '',
                depth_cm: '',
                retail_price: '',
                wholesale_price: '',
                cost_price: '',
            });
        }
    };

    const submit = form.handleSubmit((data) => {
        const optional = (value: string): string | null =>
            value === '' ? null : value;

        const payload = {
            ...(model ? { _method: 'put' } : {}),
            name: data.name,
            category: data.category,
            description: optional(data.description),
            is_active: data.is_active,
            set_retail_price: optional(data.set_retail_price),
            set_wholesale_price: optional(data.set_wholesale_price),
            ...(canSeeCost
                ? { set_cost_price: optional(data.set_cost_price) }
                : {}),
            pieces: data.pieces.map((piece) => ({
                id: piece.id,
                name: piece.name,
                size_type:
                    layoutOf(data.category) === 'living_room' &&
                    piece.size_type !== NO_SIZE
                        ? piece.size_type
                        : null,
                length_cm:
                    piece.length_cm === '' ? null : Number(piece.length_cm),
                depth_cm: piece.depth_cm === '' ? null : Number(piece.depth_cm),
                retail_price: optional(piece.retail_price),
                wholesale_price: optional(piece.wholesale_price),
                ...(canSeeCost
                    ? { cost_price: optional(piece.cost_price) }
                    : {}),
            })),
            photo: data.photo.file,
            remove_photo: data.photo.remove,
        };

        router.post(model ? update.url(model.id) : store.url(), payload, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSubmitting(true),
            onProgress: (event) => setProgress(event?.percentage ?? null),
            onFinish: () => {
                setSubmitting(false);
                setProgress(null);
            },
            onFlash: (flash) => {
                if (flash.saved?.model) {
                    onSaved?.(flash.saved.model);
                }
            },
            onSuccess: () => onClose(),
            onError: (errors) => form.setServerErrors(errors),
        });
    });

    const priceColumns = canSeeCost ? 'sm:grid-cols-3' : 'sm:grid-cols-2';

    return (
        <ResourceSheetForm
            title={
                model
                    ? t('common.edit_named', { name: model.name })
                    : t('models.new')
            }
            description={
                model
                    ? t('models.edit_description')
                    : t('models.create_description')
            }
            formId={formId}
            submitting={submitting}
            onCancel={onClose}
        >
            <form
                id={formId}
                onSubmit={submit}
                noValidate
                className="space-y-8"
            >
                <section className="grid gap-5 sm:grid-cols-2">
                    <ImageField
                        control={form.control}
                        name="photo"
                        label={t('fields.photo')}
                        current={model?.photo ?? null}
                        alt={name || t('fields.photo')}
                        progress={progress}
                        className="sm:col-span-2"
                    />
                    <TextField
                        control={form.control}
                        name="name"
                        label={t('fields.model_name')}
                        required
                        autoComplete="off"
                    />
                    <SelectField
                        control={form.control}
                        name="category"
                        label={t('fields.category')}
                        required
                        options={categoriesFor([model?.category]).map(
                            (entry) => ({
                                value: entry.key,
                                label: entry.name,
                            }),
                        )}
                    />
                    <TextareaField
                        control={form.control}
                        name="description"
                        label={t('fields.description')}
                        rows={3}
                        className="sm:col-span-2"
                    />
                    <SwitchField
                        control={form.control}
                        name="is_active"
                        label={t('fields.is_active')}
                        description={t('models.active_hint')}
                        className="sm:col-span-2"
                    />
                </section>

                <section className="space-y-3">
                    <div>
                        <h3 className="text-sm font-semibold text-foreground">
                            {t('models.set_price_title')}
                        </h3>
                        <p className="text-sm text-muted-foreground">
                            {t('models.set_price_hint')}
                        </p>
                    </div>
                    <div className={`grid gap-4 ${priceColumns}`}>
                        <MoneyField
                            control={form.control}
                            name="set_retail_price"
                            label={t('fields.retail_price')}
                        />
                        <MoneyField
                            control={form.control}
                            name="set_wholesale_price"
                            label={t('fields.wholesale_price')}
                        />
                        {canSeeCost && (
                            <MoneyField
                                control={form.control}
                                name="set_cost_price"
                                label={t('fields.cost_price')}
                            />
                        )}
                    </div>
                </section>

                <section className="space-y-3">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div className="min-w-0">
                            <h3 className="text-sm font-semibold text-foreground">
                                {t('models.pieces_title')}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {t('models.pieces_hint')}
                            </p>
                        </div>
                        {pieces.fields.length === 0 && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={addSuggested}
                            >
                                <ListPlus aria-hidden="true" />
                                {t('models.add_suggested')}
                            </Button>
                        )}
                    </div>

                    {pieces.fields.length > 0 && (
                        <ol className="space-y-3">
                            {pieces.fields.map((piece, index) => {
                                const pieceName =
                                    form.getValues(`pieces.${index}.name`) ||
                                    t('models.piece_number', {
                                        number: index + 1,
                                    });

                                return (
                                    <li
                                        key={piece.id}
                                        className="rounded-lg border bg-card p-3 sm:p-4"
                                    >
                                        <div className="mb-3 flex items-center gap-1">
                                            <span className="me-auto text-xs font-semibold text-muted-foreground tabular">
                                                {t('models.piece_number', {
                                                    number: index + 1,
                                                })}
                                            </span>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                disabled={index === 0}
                                                onClick={() =>
                                                    pieces.move(
                                                        index,
                                                        index - 1,
                                                    )
                                                }
                                                aria-label={`${t('common.move_up')}: ${pieceName}`}
                                            >
                                                <ArrowUp aria-hidden="true" />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                disabled={
                                                    index ===
                                                    pieces.fields.length - 1
                                                }
                                                onClick={() =>
                                                    pieces.move(
                                                        index,
                                                        index + 1,
                                                    )
                                                }
                                                aria-label={`${t('common.move_down')}: ${pieceName}`}
                                            >
                                                <ArrowDown aria-hidden="true" />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                className="text-destructive hover:text-destructive"
                                                onClick={() =>
                                                    pieces.remove(index)
                                                }
                                                aria-label={t(
                                                    'models.remove_piece',
                                                    { name: pieceName },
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
                                                className={
                                                    isLivingRoom
                                                        ? undefined
                                                        : 'sm:col-span-2'
                                                }
                                            />
                                            {isLivingRoom && (
                                                <SelectField
                                                    control={form.control}
                                                    name={`pieces.${index}.size_type`}
                                                    label={t(
                                                        'fields.size_type',
                                                    )}
                                                    options={[
                                                        {
                                                            value: NO_SIZE,
                                                            label: t(
                                                                'models.no_size',
                                                            ),
                                                        },
                                                        ...sizesFor(
                                                            model?.pieces?.map(
                                                                (existing) =>
                                                                    existing.size_type,
                                                            ),
                                                        ).map((size) => ({
                                                            value: size.key,
                                                            label: size.name,
                                                        })),
                                                    ]}
                                                />
                                            )}
                                        </div>
                                        <div className="mt-3 grid grid-cols-2 gap-3">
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
                                        <div
                                            className={`mt-3 grid grid-cols-2 gap-3 ${priceColumns}`}
                                        >
                                            <MoneyField
                                                control={form.control}
                                                name={`pieces.${index}.retail_price`}
                                                label={t('fields.retail_price')}
                                            />
                                            <MoneyField
                                                control={form.control}
                                                name={`pieces.${index}.wholesale_price`}
                                                label={t(
                                                    'fields.wholesale_price',
                                                )}
                                            />
                                            {canSeeCost && (
                                                <MoneyField
                                                    control={form.control}
                                                    name={`pieces.${index}.cost_price`}
                                                    label={t(
                                                        'fields.cost_price',
                                                    )}
                                                />
                                            )}
                                        </div>
                                    </li>
                                );
                            })}
                        </ol>
                    )}

                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            pieces.append({
                                id: null,
                                name: '',
                                size_type: NO_SIZE,
                                length_cm: '',
                                depth_cm: '',
                                retail_price: '',
                                wholesale_price: '',
                                cost_price: '',
                            })
                        }
                    >
                        <Plus aria-hidden="true" />
                        {t('models.add_piece')}
                    </Button>
                </section>
            </form>
        </ResourceSheetForm>
    );
}
