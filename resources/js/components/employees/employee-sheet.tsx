import { router } from '@inertiajs/react';
import { useId, useMemo, useState } from 'react';
import * as z from 'zod';
import {
    MoneyField,
    SelectField,
    SwitchField,
    TextareaField,
    TextField,
} from '@/components/form/form-fields';
import {
    emptyMultiImageValue,
    MultiImageField,
} from '@/components/images/multi-image-field';
import type { MultiImageValue } from '@/components/images/multi-image-field';
import { ResourceSheet, ResourceSheetForm } from '@/components/resource-sheet';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { moneyString } from '@/lib/zod';
import { store, update } from '@/routes/employees';
import type { Employee, MaritalStatus } from '@/types';

export const MARITAL_STATUSES: MaritalStatus[] = [
    'single',
    'married',
    'divorced',
    'widowed',
];

const MAX_PHOTOS = 2;
const NOT_SET = 'none';

export type EmployeeSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Edit this employee; omit to create one. */
    employee?: Employee | null;
};

/**
 * Create or edit an employee in a side sheet.
 */
export function EmployeeSheet({
    open,
    onOpenChange,
    ...props
}: EmployeeSheetProps) {
    return (
        <ResourceSheet open={open} onOpenChange={onOpenChange}>
            <EmployeeForm {...props} onClose={() => onOpenChange(false)} />
        </ResourceSheet>
    );
}

function EmployeeForm({
    employee,
    onClose,
}: Omit<EmployeeSheetProps, 'open' | 'onOpenChange'> & {
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);

    const schema = useMemo(
        () =>
            z.object({
                full_name: z.string().trim().min(1).max(160),
                father_name: z.string().trim().max(160),
                mother_name: z.string().trim().max(160),
                phone: z.string().trim().min(1).max(30),
                phone_secondary: z.string().trim().max(30),
                address: z.string().trim().max(500),
                marital_status: z.string(),
                salary: moneyString(t('zod.money'), { required: false }),
                previous_workplace: z.string().trim().max(255),
                notes: z.string().trim().max(2000),
                is_active: z.boolean(),
                images: z.custom<MultiImageValue>(),
            }),
        [t],
    );

    const form = useZodForm({
        schema,
        defaultValues: {
            full_name: employee?.full_name ?? '',
            father_name: employee?.father_name ?? '',
            mother_name: employee?.mother_name ?? '',
            phone: employee?.phone.display ?? '',
            phone_secondary: employee?.phone_secondary?.display ?? '',
            address: employee?.address ?? '',
            marital_status: employee?.marital_status ?? NOT_SET,
            salary: employee?.salary ?? '',
            previous_workplace: employee?.previous_workplace ?? '',
            notes: employee?.notes ?? '',
            is_active: employee?.is_active ?? true,
            images: emptyMultiImageValue,
        },
    });

    const submit = form.handleSubmit((data) => {
        const payload = {
            ...(employee ? { _method: 'put' } : {}),
            full_name: data.full_name,
            father_name: data.father_name || null,
            mother_name: data.mother_name || null,
            phone: data.phone,
            phone_secondary: data.phone_secondary || null,
            address: data.address || null,
            marital_status:
                data.marital_status === NOT_SET ? null : data.marital_status,
            salary: data.salary || null,
            previous_workplace: data.previous_workplace || null,
            notes: data.notes || null,
            is_active: data.is_active,
            images: data.images.files,
            remove_images: data.images.remove,
        };

        router.post(employee ? update.url(employee.id) : store.url(), payload, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onSuccess: () => onClose(),
            onError: (errors) => {
                const mapped: Record<string, string> = {};

                for (const [key, message] of Object.entries(errors)) {
                    mapped[key.replace(/^images\..*$/, 'images')] ??= message;
                }

                form.setServerErrors(mapped);
            },
        });
    });

    return (
        <ResourceSheetForm
            title={
                employee
                    ? t('common.edit_named', { name: employee.full_name })
                    : t('employees.new')
            }
            description={
                employee
                    ? t('employees.edit_description')
                    : t('employees.create_description')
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
                    name="full_name"
                    label={t('fields.full_name')}
                    required
                    autoComplete="off"
                    dir="auto"
                    className="sm:col-span-2"
                />
                <TextField
                    control={form.control}
                    name="father_name"
                    label={t('fields.father_name')}
                    autoComplete="off"
                    dir="auto"
                />
                <TextField
                    control={form.control}
                    name="mother_name"
                    label={t('fields.mother_name')}
                    autoComplete="off"
                    dir="auto"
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
                <TextField
                    control={form.control}
                    name="address"
                    label={t('fields.address')}
                    autoComplete="off"
                    dir="auto"
                    className="sm:col-span-2"
                />
                <SelectField
                    control={form.control}
                    name="marital_status"
                    label={t('fields.marital_status')}
                    options={[
                        { value: NOT_SET, label: t('common.not_set') },
                        ...MARITAL_STATUSES.map((status) => ({
                            value: status,
                            label: t(`employees.marital.${status}`),
                        })),
                    ]}
                />
                <MoneyField
                    control={form.control}
                    name="salary"
                    label={t('fields.salary')}
                />
                <TextField
                    control={form.control}
                    name="previous_workplace"
                    label={t('fields.previous_workplace')}
                    autoComplete="off"
                    dir="auto"
                    className="sm:col-span-2"
                />
                <div className="sm:col-span-2">
                    <MultiImageField
                        control={form.control}
                        name="images"
                        label={t('fields.id_photo')}
                        description={t('employees.id_photo_hint', {
                            max: MAX_PHOTOS,
                        })}
                        current={employee?.images ?? []}
                        alt={employee?.full_name ?? t('fields.id_photo')}
                        max={MAX_PHOTOS}
                    />
                </div>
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
                    className="sm:col-span-2"
                />
            </form>
        </ResourceSheetForm>
    );
}
