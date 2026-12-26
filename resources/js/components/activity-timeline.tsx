import { Deferred, Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    Archive,
    ArchiveRestore,
    ArrowRight,
    ArrowRightLeft,
    CalendarRange,
    Ban,
    ClipboardCheck,
    History,
    KeyRound,
    LogIn,
    LogOut,
    Merge,
    PackageCheck,
    Pencil,
    Plus,
    Send,
    Trash2,
    Warehouse,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { DateDisplay } from '@/components/date-display';
import { EmptyState } from '@/components/empty-state';
import { nativeLanguageNames } from '@/components/language-toggle';
import { Trans } from '@/components/trans';
import { Skeleton } from '@/components/ui/skeleton';
import { UndoIcon } from '@/components/undo-icon';
import { useAuth } from '@/hooks/use-auth';
import { useCatalog } from '@/hooks/use-catalog';
import type { UseCatalogReturn } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import type { TranslateFn } from '@/hooks/use-translation';
import { formatDate, formatMoney, listSeparator } from '@/lib/format';
import type { Locale, TranslationKey } from '@/lib/i18n';
import {
    actionLabelKey,
    moduleTitleKey,
    permissionModule,
} from '@/lib/permission-labels';
import type { Permission, RoleName } from '@/lib/permissions';
import { cn } from '@/lib/utils';
import { index as rolesIndex } from '@/routes/admin/roles';
import { index as settingsIndex } from '@/routes/admin/settings';
import { show as userShow } from '@/routes/admin/users';
import { show as customerShow } from '@/routes/customers';
import { show as modelShow } from '@/routes/models';
import { show as preformShow } from '@/routes/preforms';
import { show as orderShow } from '@/routes/production-orders';
import { show as displayShow } from '@/routes/showroom-display';
import { show as employeeShow } from '@/routes/employees';
import { show as supplierShow } from '@/routes/suppliers';
import { show as maintenanceShow } from '@/routes/maintenance';
import { show as supplierOrderShow } from '@/routes/supplier-orders';
import { show as stockShow } from '@/routes/warehouse/stock';
import type {
    ActivityChange,
    ActivityEntry,
    ActivitySubjectType,
    CustomerType,
    DisplayStatus,
    LineSource,
    PaymentMethod,
    PreformStatus,
} from '@/types';

const eventKeys: Record<string, TranslationKey> = {
    created: 'activity.events.created',
    updated: 'activity.events.updated',
    deleted: 'activity.events.deleted',
    restored: 'activity.events.restored',
    password_reset: 'activity.events.password_reset',
    merged: 'activity.events.merged',
    status_changed: 'activity.events.status_changed',
    cancelled: 'activity.events.cancelled',
    reinstated: 'activity.events.reinstated',
    removed: 'activity.events.removed',
    sent: 'activity.events.sent',
    flagged_for_review: 'activity.events.flagged_for_review',
    received: 'activity.events.received',
    receipt_undone: 'activity.events.receipt_undone',
    voided: 'activity.events.voided',
    warehouse_received: 'activity.events.warehouse_received',
    warehouse_receipt_updated: 'activity.events.warehouse_receipt_updated',
    warehouse_receipt_undone: 'activity.events.warehouse_receipt_undone',
    warehouse_arrived: 'activity.events.warehouse_arrived',
    warehouse_delivered: 'activity.events.warehouse_delivered',
    delivered_directly: 'activity.events.delivered_directly',
    warehouse_arrival_undone: 'activity.events.warehouse_arrival_undone',
    warehouse_delivery_undone: 'activity.events.warehouse_delivery_undone',
    delivered_directly_undone: 'activity.events.delivered_directly_undone',
    moved_to_warehouse: 'activity.events.moved_to_warehouse',
    moved_from_showroom: 'activity.events.moved_from_showroom',
    returned_to_showroom: 'activity.events.returned_to_showroom',
    split_off: 'activity.events.split_off',
    split_from: 'activity.events.split_from',
    put_in_showroom: 'activity.events.put_in_showroom',
    moved_from_stock: 'activity.events.moved_from_stock',
    sent_to_supplier: 'activity.events.sent_to_supplier',
    sending_undone: 'activity.events.sending_undone',
    generated: 'activity.events.generated',
    regenerated: 'activity.events.regenerated',
    impersonation_started: 'activity.events.impersonation_started',
    impersonation_stopped: 'activity.events.impersonation_stopped',
    customer_changed: 'activity.events.customer_changed',
    preform_moved_in: 'activity.events.preform_moved_in',
    preform_moved_out: 'activity.events.preform_moved_out',
    line_cost_updated: 'activity.events.line_cost_updated',
};

const eventIcons: Record<string, LucideIcon> = {
    created: Plus,
    updated: Pencil,
    deleted: Archive,
    restored: ArchiveRestore,
    password_reset: KeyRound,
    merged: Merge,
    status_changed: ArrowRightLeft,
    cancelled: Ban,
    reinstated: UndoIcon,
    removed: Trash2,
    sent: Send,
    flagged_for_review: ClipboardCheck,
    received: PackageCheck,
    receipt_undone: UndoIcon,
    voided: Ban,
    warehouse_received: Warehouse,
    warehouse_receipt_updated: Pencil,
    warehouse_receipt_undone: UndoIcon,
    warehouse_arrived: Warehouse,
    warehouse_delivered: PackageCheck,
    delivered_directly: PackageCheck,
    warehouse_arrival_undone: UndoIcon,
    warehouse_delivery_undone: UndoIcon,
    delivered_directly_undone: UndoIcon,
    moved_to_warehouse: Warehouse,
    moved_from_showroom: Warehouse,
    returned_to_showroom: UndoIcon,
    split_off: Pencil,
    split_from: Pencil,
    put_in_showroom: Warehouse,
    moved_from_stock: Warehouse,
    sent_to_supplier: Send,
    sending_undone: UndoIcon,
    generated: CalendarRange,
    regenerated: CalendarRange,
    impersonation_started: LogIn,
    impersonation_stopped: LogOut,
    customer_changed: ArrowRightLeft,
    preform_moved_in: ArrowRightLeft,
    preform_moved_out: ArrowRightLeft,
    line_cost_updated: Pencil,
};

const subjectKeys: Record<ActivitySubjectType, TranslationKey> = {
    customer: 'activity.subjects.customer',
    supplier: 'activity.subjects.supplier',
    employee: 'activity.subjects.employee',
    supplier_item: 'activity.subjects.supplier_item',
    user: 'activity.subjects.user',
    role: 'activity.subjects.role',
    area: 'activity.subjects.area',
    model: 'activity.subjects.model',
    display_item: 'activity.subjects.display_item',
    preform: 'activity.subjects.preform',
    production_order: 'activity.subjects.production_order',
    payment: 'activity.subjects.payment',
    supplier_order: 'activity.subjects.supplier_order',
    supplier_payment: 'activity.subjects.supplier_payment',
    stock_item: 'activity.subjects.stock_item',
    maintenance: 'activity.subjects.maintenance',
    weekly_plan: 'activity.subjects.weekly_plan',
    settings: 'activity.subjects.settings',
    record: 'activity.subjects.record',
};

const fieldLabels: Record<string, TranslationKey> = {
    name: 'fields.name',
    email: 'fields.email',
    phone: 'fields.phone',
    phone_secondary: 'fields.phone_secondary',
    area_id: 'fields.area',
    address: 'fields.address',
    floor: 'fields.floor',
    type: 'fields.customer_type',
    company_name: 'fields.company_name',
    notes: 'fields.notes',
    contact_person: 'fields.contact_person',
    categories: 'fields.categories',
    categories_note: 'fields.categories_note',
    is_active: 'fields.status',
    locale: 'fields.locale',
    role: 'fields.role',
    permissions: 'fields.permissions',
    category: 'fields.category',
    description: 'fields.description',
    photo: 'fields.photo',
    furniture_model_id: 'fields.model',
    supplier_item_id: 'fields.supplier_item',
    sale_unit: 'fields.sale_unit',
    item_name: 'fields.item_name',
    displayed_pieces: 'fields.displayed',
    color: 'fields.color',
    price: 'fields.display_price',
    displayed_on: 'fields.displayed_on',
    status: 'fields.status',
    status_changed_on: 'fields.status_changed_on',
    piece_name: 'fields.piece_name',
    piece_size_type: 'fields.size_type',
    piece_length_cm: 'fields.length_cm',
    piece_depth_cm: 'fields.depth_cm',
    length_cm: 'fields.length_cm',
    depth_cm: 'fields.depth_cm',
    piece_retail_price: 'fields.retail_price',
    piece_wholesale_price: 'fields.wholesale_price',
    piece_cost_price: 'fields.cost_price',
    buy_price: 'fields.buy_price',
    wholesale_price: 'fields.wholesale_price',
    retail_price: 'fields.retail_price',
    customer_id: 'fields.customer',
    seller_id: 'fields.seller',
    order_date: 'fields.order_date',
    delivery_date: 'fields.delivery_date',
    delivery_note: 'fields.delivery_note',
    next_payment_on: 'fields.next_payment_date',
    delivery_position: 'fields.delivery_position',
    subtotal: 'fields.subtotal',
    discount_type: 'fields.discount',
    discount_value: 'fields.discount',
    discount_amount: 'fields.discount',
    total: 'fields.total',
    preform_status: 'fields.status',
    amount: 'fields.amount',
    method: 'fields.payment_method',
    paid_on: 'fields.date',
    note: 'fields.notes',
    model_name: 'fields.model_name',
    order_type: 'fields.type',
    details: 'fields.details',
    remarks: 'fields.notes',
    items: 'fields.pieces',
    images: 'fields.images',
    line_name: 'fields.item_name',
    line_category: 'fields.category',
    line_sale_unit: 'preforms.sold_as',
    line_pieces: 'fields.pieces',
    line_quantity: 'fields.quantity',
    line_unit_price: 'fields.unit_price',
    line_color: 'fields.color',
    line_notes: 'fields.details',
    line_remarks: 'fields.notes',
    line_line_total: 'fields.line_total',
    line_images: 'fields.images',
    line_source: 'fields.made_by',
    line_details: 'fields.details',
    line_cost: 'fields.line_cost',
    supplier_id: 'fields.supplier',
    full_name: 'fields.full_name',
    father_name: 'fields.father_name',
    mother_name: 'fields.mother_name',
    marital_status: 'fields.marital_status',
    salary: 'fields.salary',
    previous_workplace: 'fields.previous_workplace',
    preform_id: 'fields.preform',
    ordered_on: 'fields.order_date',
    expected_on: 'fields.expected_receipt_date',
    received_on: 'fields.received_on',
    voucher_number: 'fields.voucher_number',
    method_note: 'fields.method_note',
    is_advance: 'fields.advance_payment',
    warehouse_received_on: 'fields.received_on',
    quantity: 'fields.quantity',
    pieces: 'fields.pieces',
    kind: 'warehouse.stock.kind',
    reason: 'warehouse.stock.reason',
    sale_price: 'warehouse.stock.sale_price',
    cost_price: 'warehouse.stock.cost_price',
    warehouse_state: 'warehouse.columns.in_warehouse',
    warehouse_arrived_on: 'warehouse.columns.arrived',
    warehouse_delivered_on: 'warehouse.actions.deliver',
    location: 'fields.location',
    stocked_on: 'fields.date_in',
    requested_on: 'fields.request_date',
    visit_on: 'fields.visit_date',
    completed_on: 'fields.completed_on',
    handled_by: 'fields.handled_by',
    sold_customer_id: 'showroom_display.sold_to',
    sold_preform_id: 'fields.preform',
    stock_item_id: 'showroom_display.stock_item',
    showroom_display_item_id: 'warehouse.stock.display_item',
    shop_name_ar: 'fields.shop_name_ar',
    shop_name_en: 'fields.shop_name_en',
    phones: 'fields.phone',
    address_ar: 'fields.address_ar',
    address_en: 'fields.address_en',
    footer_note: 'fields.footer_note',
    default_print_language: 'fields.default_print_language',
    default_delivery_lead_days: 'fields.default_delivery_lead_days',
    next_preform_number: 'fields.next_preform_number',
    next_receipt_number: 'fields.next_receipt_number',
};

/** Full-set prices of a catalog model ("Full set · Retail price"). */
const setPriceLabels: Record<string, TranslationKey> = {
    set_retail_price: 'fields.retail_price',
    set_wholesale_price: 'fields.wholesale_price',
    set_cost_price: 'fields.cost_price',
};

const dateFields = new Set([
    'displayed_on',
    'status_changed_on',
    'order_date',
    'delivery_date',
    'next_payment_on',
    'paid_on',
    'ordered_on',
    'expected_on',
    'received_on',
    'warehouse_received_on',
    'warehouse_arrived_on',
    'warehouse_delivered_on',
    'stocked_on',
    'requested_on',
    'visit_on',
    'completed_on',
]);

const moneyFields = new Set([
    'price',
    'subtotal',
    'total',
    'discount_amount',
    'amount',
    'line_line_total',
    'line_cost',
    'salary',
]);

function isMoneyField(field: string): boolean {
    return moneyFields.has(field) || field.endsWith('_price');
}

/** Fields whose values read left to right whatever the language. */
function isLatinField(field: string): boolean {
    return (
        ['email', 'phone', 'phone_secondary', 'phones'].includes(field) ||
        isMoneyField(field) ||
        dateFields.has(field)
    );
}

function fieldLabel(t: TranslateFn, field: string): string {
    if (setPriceLabels[field]) {
        return `${t('models.set_price_title')} · ${t(setPriceLabels[field])}`;
    }

    return fieldLabels[field] ? t(fieldLabels[field]) : field;
}

function presentValue(
    t: TranslateFn,
    field: string,
    value: unknown,
    separator: string,
    catalog: Pick<UseCatalogReturn, 'categoryName' | 'sizeName'>,
    subjectType?: ActivitySubjectType,
): string | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    if (isMoneyField(field)) {
        return formatMoney(plainText(value));
    }

    if (dateFields.has(field)) {
        return formatDate(plainText(value));
    }

    switch (field) {
        case 'category':
        case 'line_category':
            return catalog.categoryName(plainText(value));
        case 'size_type':
        case 'piece_size_type':
            return catalog.sizeName(plainText(value));
        case 'sale_unit':
            return t(
                value === 'set'
                    ? 'showroom_display.full_set'
                    : 'showroom_display.pieces',
            );
        case 'status':
            return statusLabel(t, plainText(value), subjectType);
        case 'warehouse_state':
            return t(`warehouse.state.${value as 'waiting'}`);
        case 'kind':
            return t(`warehouse.stock.kinds.${value as 'showroom_stock'}`);
        case 'preform_status':
            return t(`status.${value as PreformStatus}`);
        case 'method':
            return value === 'other'
                ? t('supplier_orders.methods.other')
                : t(`preforms.methods.${value as PaymentMethod}`);
        case 'marital_status':
            return t(`employees.marital.${value as 'single'}`);
        case 'is_advance':
            return t(value ? 'common.yes' : 'common.no');
        case 'discount_type':
            return t(
                value === 'percent'
                    ? 'preforms.discount_percent'
                    : 'preforms.discount_amount',
            );
        case 'line_source':
            return t(`preforms.sources.${value as LineSource}`);
        case 'line_sale_unit':
            return t(
                value === 'set'
                    ? 'showroom_display.full_set'
                    : 'showroom_display.pieces',
            );
        case 'type':
            return t(`customers.types.${value as CustomerType}`);
        case 'order_type':
            return t(`production_orders.types.${value as 'generic'}`);
        case 'is_active':
            return t(value ? 'status.active' : 'status.inactive');
        case 'locale':
        case 'default_print_language':
            return nativeLanguageNames[value as Locale] ?? plainText(value);
        case 'role':
            return t(`roles.${value as RoleName}`);
        case 'categories':
            return Array.isArray(value) && value.length > 0
                ? value
                      .map((category) =>
                          catalog.categoryName(plainText(category)),
                      )
                      .join(separator)
                : null;
        default:
            return plainText(value);
    }
}

/** A status from any module: supplier orders, maintenance, stock or the showroom display. */
function statusLabel(
    t: TranslateFn,
    status: string,
    subjectType?: ActivitySubjectType,
): string {
    // Stock that is "removed" was taken out of stock; a display item that is
    // "removed" moved to the warehouse.
    if (subjectType === 'stock_item' && ['sold', 'removed'].includes(status)) {
        return t(`warehouse.stock.statuses.${status as 'sold' | 'removed'}`);
    }

    switch (status) {
        case 'ordered':
        case 'received':
            return t(`supplier_orders.statuses.${status}`);
        case 'open':
        case 'scheduled':
        case 'done':
            return t(`maintenance.statuses.${status}`);
        case 'cancelled':
            return t('supplier_orders.statuses.cancelled');
        case 'in_stock':
            return t('warehouse.stock.statuses.in_stock');
        default:
            return t(`showroom_display.statuses.${status as DisplayStatus}`);
    }
}

function plainText(value: unknown): string {
    return typeof value === 'string' ||
        typeof value === 'number' ||
        typeof value === 'boolean'
        ? String(value)
        : JSON.stringify(value);
}

function permissionLabel(t: TranslateFn, permission: Permission): string {
    return `${t(moduleTitleKey(permissionModule(permission)))} · ${t(actionLabelKey(permission))}`;
}

function PermissionChanges({ change }: { change: ActivityChange }) {
    const { t, locale } = useTranslation();
    const separator = listSeparator(locale);
    const before = (change.old as Permission[] | null) ?? [];
    const after = (change.new as Permission[] | null) ?? [];
    const added = after.filter((permission) => !before.includes(permission));
    const removed = before.filter((permission) => !after.includes(permission));

    return (
        <>
            {added.length > 0 && (
                <li>
                    <span className="font-medium text-success">
                        {t('activity.added')}:{' '}
                    </span>
                    {added
                        .map((permission) => permissionLabel(t, permission))
                        .join(separator)}
                </li>
            )}
            {removed.length > 0 && (
                <li>
                    <span className="font-medium text-danger">
                        {t('activity.removed')}:{' '}
                    </span>
                    {removed
                        .map((permission) => permissionLabel(t, permission))
                        .join(separator)}
                </li>
            )}
        </>
    );
}

function ChangeValue({
    field,
    value,
}: {
    field: string;
    value: string | null;
}) {
    const { t } = useTranslation();

    if (value === null) {
        return (
            <em className="text-muted-foreground">
                {t('activity.empty_value')}
            </em>
        );
    }

    return (
        <span
            dir={isLatinField(field) ? 'ltr' : undefined}
            className="line-clamp-3 break-words text-foreground"
        >
            {value}
        </span>
    );
}

function Change({
    change,
    subjectType,
}: {
    change: ActivityChange;
    subjectType?: ActivitySubjectType;
}) {
    const { t, locale } = useTranslation();
    const catalog = useCatalog();
    const separator = listSeparator(locale);

    if (change.field === 'permissions') {
        return <PermissionChanges change={change} />;
    }

    if (
        ['piece_added', 'piece_removed', 'line_added', 'line_removed'].includes(
            change.field,
        )
    ) {
        const added = change.field.endsWith('_added');
        const isLine = change.field.startsWith('line_');
        const price = presentValue(
            t,
            'retail_price',
            change.new,
            separator,
            catalog,
        );

        return (
            <li>
                <span
                    className={cn(
                        'font-medium',
                        added ? 'text-success' : 'text-danger',
                    )}
                >
                    {t(
                        isLine
                            ? added
                                ? 'activity.line_added'
                                : 'activity.line_removed'
                            : added
                              ? 'activity.piece_added'
                              : 'activity.piece_removed',
                    )}
                    :{' '}
                </span>
                <bdi>{change.piece}</bdi>
                {added && price && (
                    <span
                        dir="ltr"
                        className="ms-1.5 text-muted-foreground tabular"
                    >
                        {price}
                    </span>
                )}
            </li>
        );
    }

    const label = change.piece
        ? `${change.piece} · ${fieldLabel(t, change.field)}`
        : fieldLabel(t, change.field);
    const before = presentValue(
        t,
        change.field,
        change.old,
        separator,
        catalog,
        subjectType,
    );
    const after = presentValue(
        t,
        change.field,
        change.new,
        separator,
        catalog,
        subjectType,
    );

    return (
        <li>
            <span className="sr-only">
                {t('activity.change_sr', {
                    field: label,
                    old: before ?? t('activity.empty_value'),
                    new: after ?? t('activity.empty_value'),
                })}
            </span>
            <span
                aria-hidden="true"
                className="flex flex-wrap items-baseline gap-x-1.5"
            >
                <span className="text-muted-foreground">
                    {change.piece && (
                        <>
                            <bdi className="text-foreground">
                                {change.piece}
                            </bdi>
                            {' · '}
                        </>
                    )}
                    {fieldLabel(t, change.field)}:
                </span>
                <ChangeValue field={change.field} value={before} />
                <ArrowRight className="size-3 shrink-0 self-center text-muted-foreground rtl:-scale-x-100" />
                <ChangeValue field={change.field} value={after} />
            </span>
        </li>
    );
}

function useSubjectHref(): (
    subject: NonNullable<ActivityEntry['subject']>,
) => string | null {
    const { can, seesPrices } = useAuth();

    return (subject) => {
        if (subject.id === null) {
            return null;
        }

        switch (subject.type) {
            case 'customer':
                return can('customers.view')
                    ? customerShow.url(Number(subject.id))
                    : null;
            case 'supplier':
                return can('suppliers.view')
                    ? supplierShow.url(Number(subject.id))
                    : null;
            case 'employee':
                return can('employees.view')
                    ? employeeShow.url(Number(subject.id))
                    : null;
            case 'user':
                return can('users.view')
                    ? userShow.url(Number(subject.id))
                    : null;
            case 'role':
                return can('users.view') ? rolesIndex.url() : null;
            case 'area':
            case 'settings':
                return can('settings.manage') ? settingsIndex.url() : null;
            case 'model':
                return seesPrices ? modelShow.url(Number(subject.id)) : null;
            case 'display_item':
                return can('showroom_display.view')
                    ? displayShow.url(Number(subject.id))
                    : null;
            case 'preform':
                return can('preforms.view')
                    ? preformShow.url(Number(subject.id))
                    : null;
            case 'production_order':
                return can('production_orders.view')
                    ? orderShow.url(Number(subject.id))
                    : null;
            case 'supplier_order':
                return can('supplier_orders.view')
                    ? supplierOrderShow.url(Number(subject.id))
                    : null;
            case 'stock_item':
                return can('warehouse.view')
                    ? stockShow.url(Number(subject.id))
                    : null;
            case 'maintenance':
                return can('maintenance.view')
                    ? maintenanceShow.url(Number(subject.id))
                    : null;
            default:
                return null;
        }
    };
}

function Entry({
    entry,
    isCurrentRecord,
}: {
    entry: ActivityEntry;
    isCurrentRecord: (entry: ActivityEntry) => boolean;
}) {
    const { t } = useTranslation();
    const subjectHref = useSubjectHref();
    const event = entry.event ?? 'other';
    const Icon = eventIcons[event] ?? History;

    let subject: ReactNode = t('activity.this_record');
    const causer = entry.causer?.name ?? t('activity.system');
    // "Sara (by Rami)": an administrator did it while logged in as Sara.
    const who = entry.impersonated_by
        ? t('activity.causer_impersonated', {
              causer,
              admin: entry.impersonated_by.name,
          })
        : causer;

    if (entry.subject && !isCurrentRecord(entry)) {
        // Payments are labelled by their amount, shown like every amount.
        const label =
            entry.subject.type === 'role'
                ? t(`roles.${entry.subject.label as RoleName}`)
                : entry.subject.type === 'payment' ||
                    entry.subject.type === 'supplier_payment'
                  ? formatMoney(entry.subject.label)
                  : entry.subject.label;
        const text = t(subjectKeys[entry.subject.type], { name: label });
        const href = subjectHref(entry.subject);

        subject = href ? (
            <Link
                href={href}
                className="touch-hitbox font-medium text-caramel-ink underline-offset-4 hover:underline"
            >
                {text}
            </Link>
        ) : (
            <span className="font-medium">{text}</span>
        );
    }

    return (
        <li className="group/entry relative flex gap-3 pb-6 last:pb-0">
            <span
                aria-hidden="true"
                className="absolute start-4 top-9 bottom-1 w-px bg-border group-last/entry:hidden"
            />
            <span className="relative flex size-8 shrink-0 items-center justify-center rounded-full border bg-card">
                <Icon
                    aria-hidden="true"
                    className="size-3.5 text-caramel-ink"
                />
            </span>
            <div className="min-w-0 flex-1 space-y-1.5 pt-1">
                <div className="flex flex-col gap-0.5 sm:flex-row sm:items-baseline sm:justify-between sm:gap-4">
                    <p className="text-sm text-foreground">
                        <Trans
                            k={eventKeys[event] ?? 'activity.events.other'}
                            values={{
                                subject,
                                from: <bdi>{entry.properties.from}</bdi>,
                                to: <bdi>{entry.properties.to}</bdi>,
                                preform: (
                                    <bdi dir="ltr">
                                        {entry.properties.preform}
                                    </bdi>
                                ),
                            }}
                        />
                    </p>
                    <DateDisplay
                        value={entry.at}
                        withTime
                        className="shrink-0 text-xs text-muted-foreground"
                    />
                </div>
                <p className="text-xs text-muted-foreground">
                    {t('activity.by', { causer: who })}
                </p>
                {event === 'merged' && (
                    <p className="text-xs text-muted-foreground">
                        {t('activity.merged_counts', {
                            customers: entry.properties.customers ?? 0,
                            suppliers: entry.properties.suppliers ?? 0,
                        })}
                    </p>
                )}
                {entry.properties.note && (
                    <p className="text-sm whitespace-pre-line text-foreground">
                        <bdi>{entry.properties.note}</bdi>
                    </p>
                )}
                {entry.changes.length > 0 && (
                    <ul className="mt-2 space-y-1 rounded-lg bg-muted/60 px-3 py-2 text-[0.8125rem]">
                        {entry.changes.map((change, position) => (
                            <Change
                                key={`${change.piece ?? ''}:${change.field}:${position}`}
                                change={change}
                                subjectType={entry.subject?.type}
                            />
                        ))}
                    </ul>
                )}
            </div>
        </li>
    );
}

function TimelineSkeleton() {
    return (
        <div className="space-y-6" aria-hidden="true">
            {Array.from({ length: 3 }, (_, index) => (
                <div key={index} className="flex gap-3">
                    <Skeleton className="size-8 shrink-0 rounded-full" />
                    <div className="flex-1 space-y-2 pt-1">
                        <Skeleton className="h-4 w-2/3 max-w-72" />
                        <Skeleton className="h-3 w-1/3 max-w-40" />
                    </div>
                </div>
            ))}
        </div>
    );
}

type ActivityTimelineProps = {
    /** The deferred prop holding the entries. */
    entries: ActivityEntry[] | undefined;
    /** Name of the deferred prop (default `activity`). */
    prop?: string;
    description?: string;
    /** The record whose page this is, so its own entries say "this record". */
    record?: { type: ActivitySubjectType; id: number };
    className?: string;
};

/**
 * Who changed what and when, newest first (spatie/laravel-activitylog).
 * Loaded as a deferred prop, with a skeleton until it arrives.
 */
export function ActivityTimeline({
    entries,
    prop = 'activity',
    description,
    record,
    className,
}: ActivityTimelineProps) {
    const { t } = useTranslation();

    const isCurrentRecord = (entry: ActivityEntry): boolean =>
        record !== undefined &&
        entry.subject?.type === record.type &&
        Number(entry.subject.id) === record.id;

    return (
        <section
            className={cn(
                'rounded-xl border bg-card p-5 shadow-soft sm:p-6',
                className,
            )}
        >
            <div className="mb-5 space-y-1">
                <h2 className="text-sm font-semibold text-foreground">
                    {t('activity.title')}
                </h2>
                {description && (
                    <p className="text-sm text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            <Deferred data={prop} fallback={<TimelineSkeleton />}>
                {entries && entries.length > 0 ? (
                    <ol>
                        {entries.map((entry) => (
                            <Entry
                                key={entry.id}
                                entry={entry}
                                isCurrentRecord={isCurrentRecord}
                            />
                        ))}
                    </ol>
                ) : (
                    <EmptyState
                        variant="plain"
                        icon={History}
                        title={t('activity.empty')}
                        className="py-8"
                    />
                )}
            </Deferred>
        </section>
    );
}
