import { router } from '@inertiajs/react';
import { useId, useMemo, useState } from 'react';
import { useWatch } from 'react-hook-form';
import * as z from 'zod';
import {
    AreaField,
    MultiChoiceField,
    SwitchField,
    TextareaField,
    TextField,
} from '@/components/form/form-fields';
import { ResourceSheet, ResourceSheetForm } from '@/components/resource-sheet';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { store, update } from '@/routes/suppliers';
import type { ProductCategory, Supplier } from '@/types';

export const PRODUCT_CATEGORIES: ProductCategory[] = [
    'living_rooms',
    'bedrooms',
    'dining_rooms',
    'kitchens',
    'tables',
    'curtains',
    'other',
];

export type SupplierSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Edit this supplier; omit to create one. */
    supplier?: Supplier | null;
    onSaved?: (supplier: Supplier) => void;
};

/**
 * Create or edit a supplier in a side sheet.
 */
export function SupplierSheet({
    open,
    onOpenChange,
    ...props
}: SupplierSheetProps) {
    return (
        <ResourceSheet open={open} onOpenChange={onOpenChange}>
            <SupplierForm {...props} onClose={() => onOpenChange(false)} />
        </ResourceSheet>
    );
}

function SupplierForm({
    supplier,
    onSaved,
    onClose,
}: Omit<SupplierSheetProps, 'open' | 'onOpenChange'> & {
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);

    const schema = useMemo(
        () =>
            z.object({
                name: z.string().trim().min(1).max(160),
                contact_person: z.string().trim().max(160),
                phone: z.string().trim().min(1).max(30),
                phone_secondary: z.string().trim().max(30),
                area: z.object({ id: z.number(), name: z.string() }).nullable(),
                address: z.string().trim().max(500),
                categories: z.array(z.enum(PRODUCT_CATEGORIES)),
                categories_note: z.string().trim().max(255),
                notes: z.string().trim().max(2000),
                is_active: z.boolean(),
            }),
        [],
    );

    const form = useZodForm({
        schema,
        defaultValues: {
            name: supplier?.name ?? '',
            contact_person: supplier?.contact_person ?? '',
            phone: supplier?.phone.display ?? '',
            phone_secondary: supplier?.phone_secondary?.display ?? '',
            area: supplier?.area ?? null,
            address: supplier?.address ?? '',
            categories: supplier?.categories ?? [],
            categories_note: supplier?.categories_note ?? '',
            notes: supplier?.notes ?? '',
            is_active: supplier?.is_active ?? true,
        },
    });

    const categories = useWatch({ control: form.control, name: 'categories' });

    const submit = form.handleSubmit((data) => {
        const payload = {
            name: data.name,
            contact_person: data.contact_person || null,
            phone: data.phone,
            phone_secondary: data.phone_secondary || null,
            area_id: data.area?.id ?? null,
            address: data.address || null,
            categories: data.categories,
            categories_note: data.categories.includes('other')
                ? data.categories_note || null
                : null,
            notes: data.notes || null,
            is_active: data.is_active,
        };

        const options = {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onFlash: (flash: { saved?: { supplier?: Supplier } }) => {
                if (flash.saved?.supplier) {
                    onSaved?.(flash.saved.supplier);
                }
            },
            onSuccess: () => onClose(),
            onError: (errors: Record<string, string>) => {
                const { area_id: areaError, ...rest } = errors;
                form.setServerErrors(
                    areaError ? { ...rest, area: areaError } : rest,
                );
            },
        };

        if (supplier) {
            router.put(update.url(supplier.id), payload, options);
        } else {
            router.post(store.url(), payload, options);
        }
    });

    return (
        <ResourceSheetForm
            title={
                supplier
                    ? t('common.edit_named', { name: supplier.name })
                    : t('suppliers.new')
            }
            description={
                supplier
                    ? t('suppliers.edit_description')
                    : t('suppliers.create_description')
            }
            formId={formId}
            submitting={submitting}
            onCancel={onClose}
        >
            <form
                id={formId}
                onSubmit={submit}
                noValidate
                className="grid gap-5 sm:grid-cols-2"
            >
                <TextField
                    control={form.control}
                    name="name"
                    label={t('fields.supplier_name')}
                    required
                    autoComplete="off"
                />
                <TextField
                    control={form.control}
                    name="contact_person"
                    label={t('fields.contact_person')}
                    autoComplete="off"
                />
                <TextField
                    control={form.control}
                    name="phone"
                    label={t('fields.phone')}
                    required
                    type="tel"
                    dir="ltr"
                    inputMode="tel"
                    autoComplete="off"
                    placeholder={t('fields.phone_placeholder')}
                />
                <TextField
                    control={form.control}
                    name="phone_secondary"
                    label={t('fields.phone_secondary')}
                    type="tel"
                    dir="ltr"
                    inputMode="tel"
                    autoComplete="off"
                />
                <p className="-mt-3 text-xs text-muted-foreground sm:col-span-2">
                    {t('phone.hint')}
                </p>
                <AreaField
                    control={form.control}
                    name="area"
                    label={t('fields.area')}
                    clearable
                />
                <TextField
                    control={form.control}
                    name="address"
                    label={t('fields.address')}
                    autoComplete="off"
                />
                <MultiChoiceField
                    control={form.control}
                    name="categories"
                    label={t('fields.categories')}
                    description={t('suppliers.categories_hint')}
                    options={PRODUCT_CATEGORIES.map((category) => ({
                        value: category,
                        label: t(`categories.${category}`),
                    }))}
                    className="sm:col-span-2"
                />
                {categories.includes('other') && (
                    <TextField
                        control={form.control}
                        name="categories_note"
                        label={t('fields.categories_note')}
                        description={t('suppliers.categories_note_hint')}
                        className="sm:col-span-2"
                    />
                )}
                <TextareaField
                    control={form.control}
                    name="notes"
                    label={t('fields.notes')}
                    rows={3}
                    className="sm:col-span-2"
                />
                <SwitchField
                    control={form.control}
                    name="is_active"
                    label={t('fields.is_active')}
                    description={t('suppliers.active_hint')}
                    className="sm:col-span-2"
                />
            </form>
        </ResourceSheetForm>
    );
}
