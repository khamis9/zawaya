import { router } from '@inertiajs/react';
import { useId, useMemo, useState } from 'react';
import { Controller } from 'react-hook-form';
import * as z from 'zod';
import {
    MoneyField,
    RequiredMark,
    SelectField,
    TextareaField,
    TextField,
} from '@/components/form/form-fields';
import {
    emptyMultiImageValue,
    MultiImageField,
} from '@/components/images/multi-image-field';
import type { MultiImageValue } from '@/components/images/multi-image-field';
import { ResourceSheet, ResourceSheetForm } from '@/components/resource-sheet';
import { SupplierPicker } from '@/components/suppliers/supplier-picker';
import type { SupplierOption } from '@/components/suppliers/supplier-picker';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { useAuth } from '@/hooks/use-auth';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { moneyString } from '@/lib/zod';
import { store, update } from '@/routes/supplier-items';
import type { SupplierItem } from '@/types';

/** Photos an item can hold (`SaveSupplierItemRequest::MAX_PHOTOS`). */
const MAX_PHOTOS = 8;

const NO_CATEGORY = 'none';

type SupplierItemSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    item?: SupplierItem;
    /** A new item of this supplier (from the supplier's page). */
    supplier?: SupplierOption;
};

/**
 * Add or edit an item of a supplier's catalog. Price fields the viewer may not
 * see are not shown, and the server keeps their stored values.
 */
export function SupplierItemSheet({
    open,
    onOpenChange,
    ...props
}: SupplierItemSheetProps) {
    return (
        <ResourceSheet open={open} onOpenChange={onOpenChange}>
            <ItemForm {...props} onClose={() => onOpenChange(false)} />
        </ResourceSheet>
    );
}

function ItemForm({
    item,
    supplier,
    onClose,
}: Omit<SupplierItemSheetProps, 'open' | 'onOpenChange'> & {
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { can, seesPrices } = useAuth();
    const { categoriesFor } = useCatalog();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const seesBuyPrice = can('models.view_cost') || can('supplier_orders.view');
    const seesSalePrices = seesPrices;

    const schema = useMemo(() => {
        const price = moneyString(t('zod.money'), { required: false });

        return z.object({
            supplier: z
                .custom<SupplierOption | null>()
                .refine((value) => value !== null, {
                    message: t('zod.required'),
                }),
            name: z.string().trim().min(1).max(200),
            category: z.string(),
            description: z.string().trim().max(2000),
            buy_price: price,
            wholesale_price: price,
            retail_price: price,
            images: z.custom<MultiImageValue>(),
        });
    }, [t]);

    const form = useZodForm({
        schema,
        defaultValues: {
            supplier: item?.supplier ?? supplier ?? null,
            name: item?.name ?? '',
            category: item?.category ?? NO_CATEGORY,
            description: item?.description ?? '',
            buy_price: item?.buy_price ?? '',
            wholesale_price: item?.wholesale_price ?? '',
            retail_price: item?.retail_price ?? '',
            images: emptyMultiImageValue,
        },
    });

    const submit = form.handleSubmit((data) => {
        const payload = {
            // An item never moves to another supplier.
            ...(item ? { _method: 'put' } : { supplier_id: data.supplier?.id }),
            name: data.name,
            category: data.category === NO_CATEGORY ? null : data.category,
            description: data.description || null,
            ...(seesBuyPrice ? { buy_price: data.buy_price || null } : {}),
            ...(seesSalePrices
                ? {
                      wholesale_price: data.wholesale_price || null,
                      retail_price: data.retail_price || null,
                  }
                : {}),
            images: data.images.files,
            remove_images: data.images.remove,
        };

        router.post(item ? update.url(item.id) : store.url(), payload, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onSuccess: () => onClose(),
            onError: (errors) => {
                const mapped: Record<string, string> = {};

                for (const [key, message] of Object.entries(errors)) {
                    const field = key
                        .replace(/^supplier_id$/, 'supplier')
                        .replace(/^images\..*$/, 'images');
                    mapped[field] ??= message;
                }

                form.setServerErrors(mapped);
            },
        });
    });

    return (
        <ResourceSheetForm
            title={
                item
                    ? t('common.edit_named', { name: item.name })
                    : t('supplier_items.new')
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
                {!item && !supplier && (
                    <Controller
                        control={form.control}
                        name="supplier"
                        render={({ field, fieldState }) => (
                            <Field data-invalid={fieldState.invalid}>
                                <FieldLabel htmlFor={`${formId}-supplier`}>
                                    {t('fields.supplier')}
                                    <RequiredMark />
                                </FieldLabel>
                                <SupplierPicker
                                    id={`${formId}-supplier`}
                                    value={field.value as SupplierOption | null}
                                    onChange={field.onChange}
                                    onBlur={field.onBlur}
                                    invalid={fieldState.invalid}
                                    required
                                />
                                <FieldError errors={[fieldState.error]} />
                            </Field>
                        )}
                    />
                )}
                <TextField
                    control={form.control}
                    name="name"
                    label={t('fields.item_name')}
                    dir="auto"
                    autoComplete="off"
                    required
                />
                <SelectField
                    control={form.control}
                    name="category"
                    label={t('fields.category')}
                    options={[
                        { value: NO_CATEGORY, label: t('common.not_set') },
                        ...categoriesFor(
                            item?.category ? [item.category] : [],
                        ).map((category) => ({
                            value: category.key,
                            label: category.name,
                        })),
                    ]}
                />
                <TextareaField
                    control={form.control}
                    name="description"
                    label={t('supplier_items.description')}
                    dir="auto"
                    rows={3}
                />
                {seesBuyPrice && (
                    <MoneyField
                        control={form.control}
                        name="buy_price"
                        label={t('fields.buy_price')}
                    />
                )}
                {seesSalePrices && (
                    <div className="grid gap-5 sm:grid-cols-2">
                        <MoneyField
                            control={form.control}
                            name="wholesale_price"
                            label={t('fields.wholesale_price')}
                        />
                        <MoneyField
                            control={form.control}
                            name="retail_price"
                            label={t('fields.retail_price')}
                        />
                    </div>
                )}
                <MultiImageField
                    control={form.control}
                    name="images"
                    label={t('fields.images')}
                    current={item?.images ?? []}
                    alt={item?.name ?? t('fields.images')}
                    max={MAX_PHOTOS}
                />
            </form>
        </ResourceSheetForm>
    );
}
