import { Head } from '@inertiajs/react';
import { DirectionProvider } from '@radix-ui/react-direction';
import { Inbox, Phone, Plus, Sofa, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMemo, useState } from 'react';
import { useWatch } from 'react-hook-form';
import { toast } from 'sonner';
import * as z from 'zod';
import { AreaCombobox } from '@/components/area-combobox';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CustomerPicker } from '@/components/customers/customer-picker';
import { CustomerTypeBadge } from '@/components/customers/customer-type-badge';
import { DateField } from '@/components/form/date-field';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { DateDisplay } from '@/components/date-display';
import { EmptyState } from '@/components/empty-state';
import { emptyImageValue, ImageField } from '@/components/images/image-field';
import type { ImageFieldValue } from '@/components/images/image-field';
import { InfoCard, InfoItem } from '@/components/info-card';
import { ModelCard } from '@/components/models/model-card';
import {
    CheckboxField,
    MoneyField,
    SelectField,
    TextareaField,
    TextField,
} from '@/components/form/form-fields';
import { Money } from '@/components/money';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import type { DocumentStatus } from '@/components/status-badge';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { useTranslation } from '@/hooks/use-translation';
import type { Direction } from '@/lib/i18n';
import { useZodForm } from '@/hooks/use-zod-form';
import { todayIsoDate } from '@/lib/format';
import { isoDate } from '@/lib/zod';
import { cn } from '@/lib/utils';
import type { Customer, FurnitureModel, PhoneValue, Reference } from '@/types';

type SamplePreform = {
    number: number;
    customer: string;
    status: DocumentStatus;
    orderDate: string;
    total: string;
    remaining: string;
};

/** Synthetic rows for previewing the table; not real customers. */
const samplePreforms: SamplePreform[] = [
    {
        number: 1,
        customer: 'Rami Haddad',
        status: 'active',
        orderDate: '2026-10-04',
        total: '4850.00',
        remaining: '2850.00',
    },
    {
        number: 2,
        customer: 'نور خليل',
        status: 'pending',
        orderDate: '2026-10-09',
        total: '12400.00',
        remaining: '9400.00',
    },
    {
        number: 3,
        customer: 'Maya Saade',
        status: 'archived',
        orderDate: '2026-09-21',
        total: '2150.00',
        remaining: '0.00',
    },
    {
        number: 4,
        customer: 'سامي عون',
        status: 'active',
        orderDate: '2026-10-17',
        total: '7300.50',
        remaining: '3300.50',
    },
    {
        number: 5,
        customer: 'Lara Mansour',
        status: 'active',
        orderDate: '2026-10-22',
        total: '980.00',
        remaining: '480.00',
    },
    {
        number: 6,
        customer: 'جاد فرح',
        status: 'pending',
        orderDate: '2026-10-25',
        total: '15600.00',
        remaining: '15600.00',
    },
    {
        number: 7,
        customer: 'Karim Nassar',
        status: 'archived',
        orderDate: '2026-08-30',
        total: '3420.00',
        remaining: '0.00',
    },
    {
        number: 8,
        customer: 'ريم حداد',
        status: 'active',
        orderDate: '2026-10-28',
        total: '6100.00',
        remaining: '1100.00',
    },
    {
        number: 9,
        customer: 'Tarek Abboud',
        status: 'active',
        orderDate: '2026-10-30',
        total: '2275.00',
        remaining: '1275.00',
    },
    {
        number: 10,
        customer: 'هالة صعب',
        status: 'active',
        orderDate: '2026-11-01',
        total: '8900.00',
        remaining: '4900.00',
    },
    {
        number: 11,
        customer: 'Omar Fakhoury',
        status: 'pending',
        orderDate: '2026-11-02',
        total: '1450.00',
        remaining: '1450.00',
    },
    {
        number: 12,
        customer: 'ليا عيسى',
        status: 'active',
        orderDate: '2026-11-03',
        total: '5600.00',
        remaining: '2600.00',
    },
];

const swatches: { token: string; className: string }[] = [
    { token: '--background', className: 'bg-background' },
    { token: '--card', className: 'bg-card' },
    { token: '--sidebar', className: 'bg-sidebar' },
    { token: '--muted', className: 'bg-muted' },
    { token: '--foreground', className: 'bg-foreground' },
    { token: '--muted-foreground', className: 'bg-muted-foreground' },
    { token: '--caramel', className: 'bg-caramel' },
    { token: '--caramel-ink', className: 'bg-caramel-ink' },
    { token: '--caramel-soft', className: 'bg-caramel-soft' },
    { token: '--border', className: 'bg-border' },
    { token: '--success', className: 'bg-success' },
    { token: '--warning', className: 'bg-warning' },
    { token: '--danger', className: 'bg-danger' },
    { token: '--info', className: 'bg-info' },
];

function Section({
    title,
    description,
    children,
}: {
    title: string;
    description?: string;
    children: ReactNode;
}) {
    return (
        <section className="space-y-5 border-t pt-10 first:border-t-0 first:pt-0">
            <div className="space-y-1">
                <h2 className="font-heading text-2xl font-semibold">{title}</h2>
                {description && (
                    <p className="text-sm text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {children}
        </section>
    );
}

/** Synthetic number for the phone examples. */
const samplePhone: PhoneValue = {
    value: '03123456',
    display: '03 123 456',
    tel: 'tel:+9613123456',
    whatsapp: 'https://wa.me/9613123456',
};

/** Synthetic catalog model for the card example (no photo: shows the placeholder). */
const sampleModel: FurnitureModel = {
    id: 0,
    name: 'Milano',
    category: 'living_rooms',
    description: null,
    sells_set: false,
    set_retail_price: null,
    set_wholesale_price: null,
    price: '650.00',
    is_active: true,
    photo: null,
    created_at: '2026-11-07T09:00:00+00:00',
    updated_at: '2026-11-07T09:00:00+00:00',
    deleted_at: null,
};

const mediaSchema = z.object({
    date: isoDate(),
    photo: z.custom<ImageFieldValue>(),
});

function MediaExamples() {
    const { t } = useTranslation();
    const form = useZodForm({
        schema: mediaSchema,
        defaultValues: { date: todayIsoDate(), photo: emptyImageValue },
    });
    const date = useWatch({ control: form.control, name: 'date' });

    return (
        <div className="grid gap-8 lg:grid-cols-2">
            <div className="grid max-w-sm gap-6">
                <DateField
                    control={form.control}
                    name="date"
                    label={t('fields.date')}
                    required
                    description={
                        <span dir="ltr" className="tabular">
                            {String(date ?? '')}
                        </span>
                    }
                />
                <ImageField
                    control={form.control}
                    name="photo"
                    label={t('fields.photo')}
                    current={null}
                    alt={t('fields.photo')}
                />
            </div>
            <ul className="grid max-w-md grid-cols-2 gap-3">
                <li>
                    <ModelCard model={sampleModel} />
                </li>
                <li>
                    <ModelCard
                        model={{
                            ...sampleModel,
                            id: -1,
                            name: 'Cedar Royal',
                            category: 'bedrooms',
                            sells_set: true,
                            set_retail_price: '5400.00',
                            is_active: false,
                        }}
                    />
                </li>
            </ul>
        </div>
    );
}

function PickerExamples() {
    const { t } = useTranslation();
    const [customer, setCustomer] = useState<Customer | null>(null);
    const [area, setArea] = useState<Reference | null>(null);

    return (
        <div className="grid max-w-2xl gap-5 sm:grid-cols-2">
            <div className="space-y-2">
                <p className="text-sm font-medium">
                    {t('styleguide.table.customer')}
                </p>
                <CustomerPicker value={customer} onChange={setCustomer} />
            </div>
            <div className="space-y-2">
                <p className="text-sm font-medium">{t('fields.area')}</p>
                <AreaCombobox value={area} onChange={setArea} clearable />
            </div>
        </div>
    );
}

export default function Styleguide() {
    const { t, direction } = useTranslation();
    const { appearance, updateAppearance } = useAppearance();
    const [previewDirection, setPreviewDirection] =
        useState<Direction>(direction);

    const helper = useMemo(
        () => createDataTableColumnHelper<SamplePreform>(),
        [],
    );
    const columns = useMemo(
        () =>
            helper.columns([
                helper.accessor('number', {
                    header: () => t('styleguide.table.number'),
                    cell: (info) => (
                        <span className="font-medium">#{info.getValue()}</span>
                    ),
                }),
                helper.accessor('customer', {
                    header: () => t('styleguide.table.customer'),
                }),
                helper.accessor('status', {
                    header: () => t('styleguide.table.status'),
                    cell: (info) => <StatusBadge status={info.getValue()} />,
                    enableGlobalFilter: false,
                }),
                helper.accessor('orderDate', {
                    header: () => t('styleguide.table.order_date'),
                    cell: (info) => <DateDisplay value={info.getValue()} />,
                    meta: { hideBelow: 'md' },
                    enableGlobalFilter: false,
                }),
                helper.accessor((row) => Number(row.total), {
                    id: 'total',
                    header: () => t('styleguide.table.total'),
                    cell: (info) => <Money amount={info.row.original.total} />,
                    meta: { align: 'end' },
                    enableGlobalFilter: false,
                }),
                helper.accessor((row) => Number(row.remaining), {
                    id: 'remaining',
                    header: () => t('styleguide.table.remaining'),
                    cell: (info) => (
                        <Money
                            amount={info.row.original.remaining}
                            className="text-caramel-ink"
                        />
                    ),
                    meta: { align: 'end', hideBelow: 'sm' },
                    enableGlobalFilter: false,
                }),
            ]),
        [helper, t],
    );

    const schema = useMemo(
        () =>
            z.object({
                customer: z.string().trim().min(1),
                phone: z.string().trim().min(6),
                category: z.string().min(1),
                price: z
                    .string()
                    .trim()
                    .min(1)
                    .regex(/^\d+(\.\d{1,2})?$/, {
                        error: t('styleguide.form.price_format'),
                    }),
                notes: z.string().max(200).optional(),
                wholesale: z.boolean(),
            }),
        [t],
    );

    const form = useZodForm({
        schema,
        defaultValues: {
            customer: '',
            phone: '',
            category: '',
            price: '',
            notes: '',
            wholesale: false,
        },
    });

    const submitDemo = form.handleSubmit(() => {
        toast.success(t('styleguide.form.submitted'));
    });

    const categoryOptions = [
        { value: 'living_rooms', label: t('categories.living_rooms') },
        { value: 'bedrooms', label: t('categories.bedrooms') },
        { value: 'dining_rooms', label: t('categories.dining_rooms') },
        { value: 'kitchens', label: t('categories.kitchens') },
        { value: 'tables', label: t('categories.tables') },
        { value: 'curtains', label: t('categories.curtains') },
    ];

    return (
        <>
            <Head title={t('styleguide.title')} />

            <div className="mx-auto flex w-full max-w-6xl flex-col gap-8 px-4 py-8 sm:px-6 lg:px-10 lg:py-10">
                <PageHeader
                    title={t('styleguide.title')}
                    description={t('styleguide.description')}
                    meta={
                        <Badge variant="warning">
                            {t('styleguide.local_only')}
                        </Badge>
                    }
                    actions={
                        <>
                            <Tabs
                                value={appearance}
                                onValueChange={(value) =>
                                    updateAppearance(value as Appearance)
                                }
                            >
                                <TabsList aria-label={t('styleguide.theme')}>
                                    <TabsTrigger value="light">
                                        {t('appearance.light')}
                                    </TabsTrigger>
                                    <TabsTrigger value="dark">
                                        {t('appearance.dark')}
                                    </TabsTrigger>
                                    <TabsTrigger value="system">
                                        {t('appearance.system')}
                                    </TabsTrigger>
                                </TabsList>
                            </Tabs>
                            <Tabs
                                value={previewDirection}
                                onValueChange={(value) =>
                                    setPreviewDirection(value as Direction)
                                }
                            >
                                <TabsList
                                    aria-label={t('styleguide.direction')}
                                >
                                    <TabsTrigger value="ltr">
                                        {t('styleguide.ltr')}
                                    </TabsTrigger>
                                    <TabsTrigger value="rtl">
                                        {t('styleguide.rtl')}
                                    </TabsTrigger>
                                </TabsList>
                            </Tabs>
                        </>
                    }
                />

                <DirectionProvider dir={previewDirection}>
                    <div
                        dir={previewDirection}
                        className="flex flex-col gap-10"
                    >
                        <Section
                            title={t('styleguide.sections.colors')}
                            description={t(
                                'styleguide.sections.colors_description',
                            )}
                        >
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-7">
                                {swatches.map((swatch) => (
                                    <div
                                        key={swatch.token}
                                        className="space-y-2"
                                    >
                                        <div
                                            className={cn(
                                                'h-16 rounded-xl border shadow-soft',
                                                swatch.className,
                                            )}
                                        />
                                        <code
                                            dir="ltr"
                                            className="block text-xs text-muted-foreground"
                                        >
                                            {swatch.token}
                                        </code>
                                    </div>
                                ))}
                            </div>
                        </Section>

                        <Section
                            title={t('styleguide.sections.typography')}
                            description={t(
                                'styleguide.sections.typography_description',
                            )}
                        >
                            <div className="grid gap-6 lg:grid-cols-2">
                                <div
                                    className="space-y-3 rounded-2xl border bg-card p-6 shadow-soft"
                                    dir="ltr"
                                    lang="en"
                                >
                                    <p className="font-heading text-4xl font-semibold">
                                        {t('styleguide.sample_latin_heading')}
                                    </p>
                                    <p className="font-heading text-xl">
                                        {t(
                                            'styleguide.sample_latin_subheading',
                                        )}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {t('styleguide.sample_latin_body')}
                                    </p>
                                </div>
                                <div
                                    className="space-y-3 rounded-2xl border bg-card p-6 shadow-soft"
                                    dir="rtl"
                                    lang="ar"
                                >
                                    <p className="font-heading text-4xl font-semibold">
                                        {t('styleguide.sample_arabic_heading')}
                                    </p>
                                    <p className="font-heading text-xl">
                                        {t(
                                            'styleguide.sample_arabic_subheading',
                                        )}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {t('styleguide.sample_arabic_body')}
                                    </p>
                                </div>
                            </div>
                            <div className="flex flex-wrap items-baseline gap-x-8 gap-y-2 rounded-2xl border bg-card p-6 shadow-soft">
                                <Money
                                    amount="1250"
                                    className="font-heading text-3xl font-semibold text-caramel-ink"
                                />
                                <Money amount={-480.5} className="text-lg" />
                                <DateDisplay
                                    value="2026-11-03"
                                    className="text-lg"
                                />
                                <DateDisplay
                                    value="2026-11-03T14:30:00"
                                    withTime
                                    className="text-lg"
                                />
                            </div>
                        </Section>

                        <Section title={t('styleguide.sections.buttons')}>
                            <div className="flex flex-wrap items-center gap-3">
                                <Button>
                                    {t('styleguide.buttons.primary')}
                                </Button>
                                <Button variant="outline">
                                    {t('styleguide.buttons.outline')}
                                </Button>
                                <Button variant="secondary">
                                    {t('styleguide.buttons.secondary')}
                                </Button>
                                <Button variant="ghost">
                                    {t('styleguide.buttons.ghost')}
                                </Button>
                                <Button variant="link">
                                    {t('styleguide.buttons.link')}
                                </Button>
                                <Button variant="destructive">
                                    {t('styleguide.buttons.destructive')}
                                </Button>
                            </div>
                            <div className="flex flex-wrap items-center gap-3">
                                <Button size="sm">
                                    <Plus aria-hidden="true" />
                                    {t('styleguide.buttons.small')}
                                </Button>
                                <Button size="lg">
                                    {t('styleguide.buttons.large')}
                                </Button>
                                <Button disabled>
                                    {t('styleguide.buttons.disabled')}
                                </Button>
                                <Button disabled>
                                    <Spinner />
                                    {t('styleguide.buttons.loading')}
                                </Button>
                                <Button variant="outline" size="icon">
                                    <Sofa aria-hidden="true" />
                                    <span className="sr-only">
                                        {t('styleguide.buttons.icon')}
                                    </span>
                                </Button>
                            </div>
                        </Section>

                        <Section title={t('styleguide.sections.badges')}>
                            <div className="flex flex-wrap items-center gap-2">
                                <StatusBadge status="active" />
                                <StatusBadge status="pending" />
                                <StatusBadge status="archived" />
                                <StatusBadge variant="brand">
                                    {t('styleguide.badges.brand')}
                                </StatusBadge>
                                <StatusBadge variant="info">
                                    {t('styleguide.badges.info')}
                                </StatusBadge>
                                <StatusBadge variant="danger">
                                    {t('styleguide.badges.danger')}
                                </StatusBadge>
                                <Badge variant="outline">
                                    {t('styleguide.badges.outline')}
                                </Badge>
                            </div>
                        </Section>

                        <Section
                            title={t('styleguide.sections.forms')}
                            description={t(
                                'styleguide.sections.forms_description',
                            )}
                        >
                            <form
                                onSubmit={(event) => void submitDemo(event)}
                                noValidate
                                className="grid gap-6 rounded-2xl border bg-card p-6 shadow-soft sm:grid-cols-2"
                            >
                                <TextField
                                    control={form.control}
                                    name="customer"
                                    label={t('styleguide.form.customer')}
                                    required
                                    autoComplete="off"
                                />
                                <TextField
                                    control={form.control}
                                    name="phone"
                                    label={t('styleguide.form.phone')}
                                    required
                                    dir="ltr"
                                    inputMode="tel"
                                    description={t(
                                        'styleguide.form.phone_hint',
                                    )}
                                />
                                <SelectField
                                    control={form.control}
                                    name="category"
                                    label={t('styleguide.form.category')}
                                    placeholder={t(
                                        'styleguide.form.category_placeholder',
                                    )}
                                    options={categoryOptions}
                                    required
                                />
                                <MoneyField
                                    control={form.control}
                                    name="price"
                                    label={t('styleguide.form.price')}
                                    required
                                />
                                <TextareaField
                                    control={form.control}
                                    name="notes"
                                    label={t('styleguide.form.notes')}
                                    className="sm:col-span-2"
                                />
                                <CheckboxField
                                    control={form.control}
                                    name="wholesale"
                                    label={t('styleguide.form.wholesale')}
                                    description={t(
                                        'styleguide.form.wholesale_hint',
                                    )}
                                    className="sm:col-span-2"
                                />
                                <div className="flex flex-wrap gap-3 sm:col-span-2">
                                    <Button type="submit">
                                        {t('common.save')}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => form.reset()}
                                    >
                                        {t('common.reset')}
                                    </Button>
                                </div>
                            </form>
                        </Section>

                        <Section
                            title={t('styleguide.sections.table')}
                            description={t(
                                'styleguide.sections.table_description',
                            )}
                        >
                            <DataTable
                                label={t('styleguide.sections.table')}
                                columns={columns}
                                data={samplePreforms}
                                pageSize={5}
                                getRowId={(row) => String(row.number)}
                                toolbar={
                                    <Button size="sm">
                                        <Plus aria-hidden="true" />
                                        {t('styleguide.table.new')}
                                    </Button>
                                }
                            />
                            <DataTable
                                label={t('styleguide.table.empty_example')}
                                columns={columns}
                                data={[]}
                                searchable={false}
                                emptyIcon={Inbox}
                            />
                        </Section>

                        <Section
                            title={t('styleguide.sections.pickers')}
                            description={t(
                                'styleguide.sections.pickers_description',
                            )}
                        >
                            <PickerExamples />
                        </Section>

                        <Section
                            title={t('styleguide.sections.media')}
                            description={t(
                                'styleguide.sections.media_description',
                            )}
                        >
                            <MediaExamples />
                        </Section>

                        <Section
                            title={t('styleguide.sections.records')}
                            description={t(
                                'styleguide.sections.records_description',
                            )}
                        >
                            <InfoCard
                                title={t('customers.contact_title')}
                                icon={Phone}
                                action={<CustomerTypeBadge type="wholesale" />}
                            >
                                <InfoItem label={t('fields.phone')}>
                                    <PhoneLink phone={samplePhone} actions />
                                </InfoItem>
                                <InfoItem label={t('fields.phone_secondary')} />
                                <InfoItem label={t('fields.notes')} wide>
                                    {t('styleguide.alert.description')}
                                </InfoItem>
                            </InfoCard>
                        </Section>

                        <Section title={t('styleguide.sections.feedback')}>
                            <div className="flex flex-wrap gap-3">
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        toast.success(
                                            t('styleguide.toasts.success'),
                                        )
                                    }
                                >
                                    {t('styleguide.toasts.show_success')}
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        toast.info(t('styleguide.toasts.info'))
                                    }
                                >
                                    {t('styleguide.toasts.show_info')}
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        toast.warning(
                                            t('styleguide.toasts.warning'),
                                        )
                                    }
                                >
                                    {t('styleguide.toasts.show_warning')}
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        toast.error(
                                            t('styleguide.toasts.error'),
                                        )
                                    }
                                >
                                    {t('styleguide.toasts.show_error')}
                                </Button>
                                <ConfirmDialog
                                    trigger={
                                        <Button variant="destructive">
                                            <Trash2 aria-hidden="true" />
                                            {t('styleguide.confirm.trigger')}
                                        </Button>
                                    }
                                    variant="destructive"
                                    title={t('styleguide.confirm.title')}
                                    description={t(
                                        'styleguide.confirm.description',
                                    )}
                                    confirmLabel={t('common.delete')}
                                    onConfirm={() =>
                                        new Promise<void>((resolve) => {
                                            window.setTimeout(() => {
                                                toast.success(
                                                    t(
                                                        'styleguide.confirm.done',
                                                    ),
                                                );
                                                resolve();
                                            }, 700);
                                        })
                                    }
                                />
                            </div>
                            <Alert variant="destructive">
                                <AlertTitle>
                                    {t('styleguide.alert.title')}
                                </AlertTitle>
                                <AlertDescription>
                                    {t('styleguide.alert.description')}
                                </AlertDescription>
                            </Alert>
                            <EmptyState
                                title={t('placeholder.title')}
                                description={t('placeholder.description')}
                                action={
                                    <Button>
                                        {t('styleguide.buttons.primary')}
                                    </Button>
                                }
                            />
                        </Section>
                    </div>
                </DirectionProvider>
            </div>
        </>
    );
}
