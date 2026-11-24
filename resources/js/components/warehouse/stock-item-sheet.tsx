import { router } from '@inertiajs/react';
import { useId, useMemo, useState } from 'react';
import { Controller, useWatch } from 'react-hook-form';
import * as z from 'zod';
import { DateField } from '@/components/form/date-field';
import { TextareaField, TextField } from '@/components/form/form-fields';
import { QuantityStepper } from '@/components/form/quantity-stepper';
import { emptyImageValue, ImageField } from '@/components/images/image-field';
import type { ImageFieldValue } from '@/components/images/image-field';
import { ModelPicker } from '@/components/models/model-picker';
import { ResourceSheet, ResourceSheetForm } from '@/components/resource-sheet';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { todayIsoDate } from '@/lib/format';
import { pastIsoDate } from '@/lib/zod';
import { store, update } from '@/routes/warehouse/stock';
import type { FurnitureModel, StockItem } from '@/types';

type StockItemSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Edit this item. */
    item?: StockItem | null;
};

/**
 * Add finished goods to the ready stock, or edit them: a catalogue model or
 * just a name, how many, what they are made of, colour, the date they came in,
 * where they are kept, and a photo.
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
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const [progress, setProgress] = useState<number | null>(null);

    const schema = useMemo(
        () =>
            z
                .object({
                    model: z.custom<FurnitureModel | null>(),
                    name: z.string().trim().max(200),
                    quantity: z.number().int().min(1).max(9999),
                    contents: z.string().trim().max(500),
                    color: z.string().trim().max(120),
                    stocked_on: pastIsoDate(t('zod.date_future')),
                    location: z.string().trim().max(200),
                    notes: z.string().trim().max(2000),
                    photo: z.custom<ImageFieldValue>(),
                })
                .superRefine((values, context) => {
                    if (!values.model && values.name === '') {
                        context.addIssue({
                            code: 'custom',
                            path: ['name'],
                            message: t('zod.required'),
                        });
                    }
                }),
        [t],
    );

    const form = useZodForm({
        schema,
        defaultValues: {
            // The saved item only knows its model by name; the picker lists
            // active models, so an existing link is kept by the server.
            model: null as FurnitureModel | null,
            name: item?.name ?? '',
            quantity: item?.quantity ?? 1,
            contents: item?.contents ?? '',
            color: item?.color ?? '',
            stocked_on: item?.stocked_on ?? todayIsoDate(),
            location: item?.location ?? '',
            notes: item?.notes ?? '',
            photo: emptyImageValue,
        },
    });

    const quantity = useWatch({ control: form.control, name: 'quantity' });
    const model = useWatch({
        control: form.control,
        name: 'model',
    }) as FurnitureModel | null;

    const submit = form.handleSubmit((data) => {
        const payload = {
            ...(item ? { _method: 'put' } : {}),
            // Editing keeps the existing model link unless another is picked.
            furniture_model_id:
                data.model?.id ?? (item ? item.furniture_model_id : null),
            name: data.name || null,
            quantity: data.quantity,
            contents: data.contents || null,
            color: data.color || null,
            stocked_on: data.stocked_on,
            location: data.location || null,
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
            onError: (errors) =>
                form.setServerErrors(
                    Object.fromEntries(
                        Object.entries(errors).map(([key, message]) => [
                            key === 'furniture_model_id' ? 'model' : key,
                            message,
                        ]),
                    ),
                ),
        });
    });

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

                                    // Offer the model's name until one is typed.
                                    if (next && form.getValues('name') === '') {
                                        form.setValue('name', next.name);
                                    }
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

                <TextField
                    control={form.control}
                    name="name"
                    label={t('fields.item_name')}
                    description={t('warehouse.stock.name_hint')}
                    dir="auto"
                    autoComplete="off"
                    required={!model}
                />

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

                <TextField
                    control={form.control}
                    name="contents"
                    label={t('fields.pieces')}
                    description={t('warehouse.stock.pieces_hint')}
                    dir="auto"
                    autoComplete="off"
                />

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

                <ImageField
                    control={form.control}
                    name="photo"
                    label={t('fields.photo')}
                    description={t('warehouse.stock.photo_hint')}
                    current={item?.photo ?? null}
                    alt={item?.name ?? t('fields.photo')}
                    progress={progress}
                />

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
