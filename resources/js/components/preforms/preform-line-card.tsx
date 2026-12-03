import { Factory, Trash2 } from 'lucide-react';
import { Controller, useWatch } from 'react-hook-form';
import type { UseFormReturn } from 'react-hook-form';
import { QuantityStepper } from '@/components/form/quantity-stepper';
import {
    ChoiceField,
    MoneyField,
    SelectField,
    TextareaField,
    TextField,
} from '@/components/form/form-fields';
import { MultiImageField } from '@/components/images/multi-image-field';
import type { MultiImageValue } from '@/components/images/multi-image-field';
import { ModelPicker } from '@/components/models/model-picker';
import { Money } from '@/components/money';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { fromCents, piecePrefill, setPrefill, toCents } from '@/lib/preforms';
import type {
    CustomerType,
    FurnitureModel,
    ImageValue,
    LineSource,
    LivingRoomSize,
    SaleUnit,
} from '@/types';

const LINE_SOURCES = ['factory', 'supplier', 'mixed'] as const;

/** Photos a line can hold (`SavePreformRequest::MAX_LINE_PHOTOS`). */
export const MAX_LINE_PHOTOS = 8;

export type PieceRow = {
    line_piece_id: number | null;
    piece_id: number | null;
    name: string;
    size_type: LivingRoomSize | null;
    quantity: number;
    unit_price: string;
};

export type LineRow = {
    id: number | null;
    type: 'catalog' | 'custom';
    model: FurnitureModel | null;
    sale_unit: SaleUnit;
    /** Who makes it: the factory, a supplier, or both. */
    source: LineSource;
    item_name: string;
    /** "Other" items only: decides the production order type. */
    category: string;
    color: string;
    notes: string;
    remarks: string;
    quantity: number;
    unit_price: string;
    pieces: PieceRow[];
    images: MultiImageValue;
    has_production_order: boolean;
};

export type PreformFormValues = {
    lines: LineRow[];
    [key: string]: unknown;
};

/** The value of one line in cents, for the live totals. */
export function lineCents(line: LineRow): number {
    if (line.type === 'catalog' && line.sale_unit === 'pieces') {
        return line.pieces.reduce(
            (sum, piece) => sum + toCents(piece.unit_price) * piece.quantity,
            0,
        );
    }

    return toCents(line.unit_price) * line.quantity;
}

/** A row per catalog piece, at quantity 0, priced for the customer. */
export function pieceRowsFor(
    model: FurnitureModel,
    type: CustomerType,
): PieceRow[] {
    return (model.pieces ?? []).map((piece) => ({
        line_piece_id: null,
        piece_id: piece.id,
        name: piece.name,
        size_type: piece.size_type,
        quantity: 0,
        unit_price: piecePrefill(piece, type) ?? '',
    }));
}

type PreformLineCardProps = {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    form: UseFormReturn<any, any, any>;
    index: number;
    customerType: CustomerType;
    /** Open the model list straight away (the line was just added). */
    autoOpen: boolean;
    canRemove: boolean;
    onRemove: () => void;
    /** The photos already saved on the line with this id. */
    savedImages: (lineId: number | null) => ImageValue[];
};

/**
 * One preform line: a catalog model (full set or pieces) or a custom item.
 */
export function PreformLineCard({
    form,
    index,
    customerType,
    autoOpen,
    canRemove,
    onRemove,
    savedImages,
}: PreformLineCardProps) {
    const { t } = useTranslation();
    const { categoriesFor, sizeName } = useCatalog();
    const name = `lines.${index}` as const;
    const line = useWatch({ control: form.control, name }) as LineRow;
    const lineErrors = form.formState.errors.lines as
        | Record<number, Record<string, { message?: string }>>
        | undefined;
    const errors = lineErrors?.[index];

    if (!line) {
        return null;
    }

    const isCustom = line.type === 'custom';
    const model = line.model;
    const sellsSet = model !== null && model.sells_set;
    const sellsPieces = model !== null && (model.pieces ?? []).length > 0;
    const byPieces = !isCustom && line.sale_unit === 'pieces';

    const chooseModel = (next: FurnitureModel | null): void => {
        const set = next ? setPrefill(next, customerType) : null;

        form.setValue(`${name}.model`, next, { shouldValidate: true });
        form.setValue(
            `${name}.pieces`,
            next ? pieceRowsFor(next, customerType) : [],
        );
        form.setValue(
            `${name}.sale_unit`,
            next && !next.sells_set && (next.pieces ?? []).length > 0
                ? 'pieces'
                : 'set',
        );
        form.setValue(`${name}.unit_price`, set ?? '');
    };

    const stepPiece = (position: number, quantity: number): void =>
        form.setValue(`${name}.pieces.${position}.quantity`, quantity, {
            shouldValidate: form.formState.isSubmitted,
        });

    return (
        <li className="rounded-xl border bg-card p-4 shadow-soft sm:p-5">
            <div className="mb-3 flex items-center gap-2">
                <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-caramel-soft text-xs font-semibold text-caramel-ink tabular">
                    {index + 1}
                </span>
                <h3 className="me-auto text-sm font-semibold">
                    {isCustom
                        ? t('preforms.custom_line')
                        : t('preforms.catalog_line')}
                </h3>
                {line.has_production_order && (
                    <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                        <Factory aria-hidden="true" className="size-3.5" />
                        {t('preforms.line_has_production_order')}
                    </span>
                )}
                {canRemove && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        onClick={onRemove}
                        className="text-muted-foreground hover:text-destructive"
                    >
                        <Trash2 aria-hidden="true" />
                        <span className="sr-only">
                            {t('preforms.remove_line', { number: index + 1 })}
                        </span>
                    </Button>
                )}
            </div>

            <div className="grid gap-4">
                <ChoiceField
                    control={form.control}
                    name={`${name}.source`}
                    label={t('fields.made_by')}
                    options={LINE_SOURCES.map((source) => ({
                        value: source,
                        label: t(`preforms.sources.${source}`),
                    }))}
                />

                {isCustom ? (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField
                            control={form.control}
                            name={`${name}.item_name`}
                            label={t('fields.item_name')}
                            dir="auto"
                            autoComplete="off"
                            required
                        />
                        <SelectField
                            control={form.control}
                            name={`${name}.category`}
                            label={t('fields.category')}
                            placeholder={t('preforms.category_placeholder')}
                            options={categoriesFor([line.category]).map(
                                (category) => ({
                                    value: category.key,
                                    label: category.name,
                                }),
                            )}
                        />
                    </div>
                ) : (
                    <Controller
                        control={form.control}
                        name={`${name}.model`}
                        render={({ field, fieldState }) => (
                            <Field data-invalid={fieldState.invalid}>
                                <FieldLabel htmlFor={`${name}-model`}>
                                    {t('fields.model')}
                                    <span
                                        aria-hidden="true"
                                        className="text-caramel-ink"
                                    >
                                        *
                                    </span>
                                </FieldLabel>
                                <ModelPicker
                                    id={`${name}-model`}
                                    value={field.value}
                                    onChange={chooseModel}
                                    onBlur={field.onBlur}
                                    invalid={fieldState.invalid}
                                    required
                                    defaultOpen={autoOpen}
                                />
                                <FieldError errors={[fieldState.error]} />
                            </Field>
                        )}
                    />
                )}

                {sellsSet && sellsPieces && (
                    <div
                        role="radiogroup"
                        aria-label={t('preforms.sold_as')}
                        className="grid grid-cols-2 gap-2 sm:flex"
                    >
                        {(['set', 'pieces'] as const).map((unit) => (
                            <button
                                key={unit}
                                type="button"
                                role="radio"
                                aria-checked={line.sale_unit === unit}
                                onClick={() =>
                                    form.setValue(`${name}.sale_unit`, unit)
                                }
                                className={cn(
                                    'h-10 min-w-28 rounded-lg border px-4 text-sm font-medium transition-colors duration-150 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45 pointer-coarse:h-11',
                                    line.sale_unit === unit
                                        ? 'border-primary bg-caramel-soft text-foreground'
                                        : 'border-input bg-card text-muted-foreground hover:bg-accent',
                                )}
                            >
                                {unit === 'set'
                                    ? t('showroom_display.full_set')
                                    : t('showroom_display.pieces')}
                            </button>
                        ))}
                    </div>
                )}

                {byPieces && (
                    <Field data-invalid={Boolean(errors?.pieces)}>
                        <FieldLabel>{t('fields.pieces')}</FieldLabel>
                        <ul className="divide-y rounded-lg border">
                            {line.pieces.map((piece, position) => (
                                <li
                                    key={
                                        piece.piece_id ??
                                        `s${piece.line_piece_id}`
                                    }
                                    className={cn(
                                        'flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-2',
                                        piece.quantity > 0 &&
                                            'bg-caramel-soft/35',
                                    )}
                                >
                                    <div className="min-w-32 flex-1">
                                        <p className="truncate text-sm font-medium">
                                            <bdi>{piece.name}</bdi>
                                        </p>
                                        {piece.size_type && (
                                            <p className="text-xs text-muted-foreground">
                                                {sizeName(piece.size_type)}
                                            </p>
                                        )}
                                    </div>
                                    <QuantityStepper
                                        value={piece.quantity}
                                        getValue={() =>
                                            form.getValues(
                                                `${name}.pieces.${position}.quantity`,
                                            ) ?? 0
                                        }
                                        onChange={(next) =>
                                            stepPiece(position, next)
                                        }
                                        label={piece.name}
                                    />
                                    <div dir="ltr" className="relative w-28">
                                        <span
                                            aria-hidden="true"
                                            className="pointer-events-none absolute inset-y-0 start-0 flex w-7 items-center justify-center text-sm text-muted-foreground"
                                        >
                                            $
                                        </span>
                                        <Input
                                            {...form.register(
                                                `${name}.pieces.${position}.unit_price`,
                                            )}
                                            inputMode="decimal"
                                            autoComplete="off"
                                            aria-label={`${t('fields.price')}: ${piece.name}`}
                                            className="ps-7 text-end tabular"
                                        />
                                    </div>
                                </li>
                            ))}
                        </ul>
                        {errors?.pieces?.message && (
                            <FieldError>{errors.pieces.message}</FieldError>
                        )}
                    </Field>
                )}

                {!byPieces && (model !== null || isCustom) && (
                    <div className="flex flex-wrap items-start gap-4">
                        <Field className="w-auto">
                            <FieldLabel>{t('fields.quantity')}</FieldLabel>
                            <QuantityStepper
                                value={line.quantity}
                                getValue={() =>
                                    form.getValues(`${name}.quantity`) ?? 1
                                }
                                onChange={(next) =>
                                    form.setValue(`${name}.quantity`, next)
                                }
                                label={t('fields.quantity')}
                                min={1}
                            />
                        </Field>
                        <MoneyField
                            control={form.control}
                            name={`${name}.unit_price`}
                            label={t('fields.unit_price')}
                            required
                            className="min-w-36 flex-1"
                        />
                    </div>
                )}

                {(model !== null || isCustom) && (
                    <>
                        <TextField
                            control={form.control}
                            name={`${name}.color`}
                            label={t('fields.furniture_color')}
                            dir="auto"
                            autoComplete="off"
                        />
                        <TextareaField
                            control={form.control}
                            name={`${name}.notes`}
                            label={t('fields.details')}
                            dir="auto"
                            rows={2}
                        />
                        <TextareaField
                            control={form.control}
                            name={`${name}.remarks`}
                            label={`${t('fields.notes')} (${t('common.optional')})`}
                            dir="auto"
                            rows={2}
                        />
                        <MultiImageField
                            control={form.control}
                            name={`${name}.images`}
                            label={t('fields.images')}
                            description={t('preforms.line_photos_hint')}
                            current={savedImages(line.id)}
                            alt={
                                line.item_name ||
                                model?.name ||
                                t('fields.images')
                            }
                            max={MAX_LINE_PHOTOS}
                        />
                        <p className="flex items-baseline justify-between border-t pt-3 text-sm">
                            <span className="text-muted-foreground">
                                {t('fields.line_total')}
                            </span>
                            <Money
                                amount={fromCents(lineCents(line))}
                                className="font-semibold"
                            />
                        </p>
                    </>
                )}
            </div>
        </li>
    );
}
