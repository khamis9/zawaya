import { Deferred, Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    Archive,
    ArchiveRestore,
    ArrowRight,
    History,
    KeyRound,
    Merge,
    Pencil,
    Plus,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { DateDisplay } from '@/components/date-display';
import { EmptyState } from '@/components/empty-state';
import { nativeLanguageNames } from '@/components/language-toggle';
import { Trans } from '@/components/trans';
import { Skeleton } from '@/components/ui/skeleton';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import type { TranslateFn } from '@/hooks/use-translation';
import { formatDate, formatMoney } from '@/lib/format';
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
import { show as displayShow } from '@/routes/showroom-display';
import { show as supplierShow } from '@/routes/suppliers';
import type {
    ActivityChange,
    ActivityEntry,
    ActivitySubjectType,
    CustomerType,
    DisplayStatus,
    LivingRoomSize,
    ProductCategory,
} from '@/types';

const eventKeys: Record<string, TranslationKey> = {
    created: 'activity.events.created',
    updated: 'activity.events.updated',
    deleted: 'activity.events.deleted',
    restored: 'activity.events.restored',
    password_reset: 'activity.events.password_reset',
    merged: 'activity.events.merged',
};

const eventIcons: Record<string, LucideIcon> = {
    created: Plus,
    updated: Pencil,
    deleted: Archive,
    restored: ArchiveRestore,
    password_reset: KeyRound,
    merged: Merge,
};

const subjectKeys: Record<ActivitySubjectType, TranslationKey> = {
    customer: 'activity.subjects.customer',
    supplier: 'activity.subjects.supplier',
    user: 'activity.subjects.user',
    role: 'activity.subjects.role',
    area: 'activity.subjects.area',
    model: 'activity.subjects.model',
    display_item: 'activity.subjects.display_item',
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
    sale_unit: 'fields.sale_unit',
    displayed_pieces: 'fields.displayed',
    color: 'fields.color',
    price: 'fields.display_price',
    displayed_on: 'fields.displayed_on',
    status: 'fields.status',
    status_changed_on: 'fields.status_changed_on',
    piece_name: 'fields.piece_name',
    piece_size_type: 'fields.size_type',
    piece_retail_price: 'fields.retail_price',
    piece_wholesale_price: 'fields.wholesale_price',
    piece_cost_price: 'fields.cost_price',
};

/** Full-set prices of a catalog model ("Full set · Retail price"). */
const setPriceLabels: Record<string, TranslationKey> = {
    set_retail_price: 'fields.retail_price',
    set_wholesale_price: 'fields.wholesale_price',
    set_cost_price: 'fields.cost_price',
};

const dateFields = new Set(['displayed_on', 'status_changed_on']);

function isMoneyField(field: string): boolean {
    return field === 'price' || field.endsWith('_price');
}

/** Fields whose values read left to right whatever the language. */
function isLatinField(field: string): boolean {
    return (
        ['email', 'phone', 'phone_secondary'].includes(field) ||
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
            return t(`categories.${value as ProductCategory}`);
        case 'size_type':
        case 'piece_size_type':
            return t(`sizes.${value as LivingRoomSize}`);
        case 'sale_unit':
            return t(
                value === 'set'
                    ? 'showroom_display.full_set'
                    : 'showroom_display.pieces',
            );
        case 'status':
            return t(`showroom_display.statuses.${value as DisplayStatus}`);
        case 'type':
            return t(`customers.types.${value as CustomerType}`);
        case 'is_active':
            return t(value ? 'status.active' : 'status.inactive');
        case 'locale':
            return nativeLanguageNames[value as Locale] ?? plainText(value);
        case 'role':
            return t(`roles.${value as RoleName}`);
        case 'categories':
            return Array.isArray(value) && value.length > 0
                ? value
                      .map((category) =>
                          t(`categories.${category as ProductCategory}`),
                      )
                      .join(separator)
                : null;
        default:
            return plainText(value);
    }
}

function plainText(value: unknown): string {
    return typeof value === 'string' ||
        typeof value === 'number' ||
        typeof value === 'boolean'
        ? String(value)
        : JSON.stringify(value);
}

function listSeparator(locale: Locale): string {
    return locale === 'ar' ? '، ' : ', ';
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

function Change({ change }: { change: ActivityChange }) {
    const { t, locale } = useTranslation();
    const separator = listSeparator(locale);

    if (change.field === 'permissions') {
        return <PermissionChanges change={change} />;
    }

    if (change.field === 'piece_added' || change.field === 'piece_removed') {
        const added = change.field === 'piece_added';
        const price = presentValue(t, 'retail_price', change.new, separator);

        return (
            <li>
                <span
                    className={cn(
                        'font-medium',
                        added ? 'text-success' : 'text-danger',
                    )}
                >
                    {t(
                        added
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
    const before = presentValue(t, change.field, change.old, separator);
    const after = presentValue(t, change.field, change.new, separator);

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
    const { can } = useAuth();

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
            case 'user':
                return can('users.view')
                    ? userShow.url(Number(subject.id))
                    : null;
            case 'role':
                return can('users.view') ? rolesIndex.url() : null;
            case 'area':
                return can('settings.manage') ? settingsIndex.url() : null;
            case 'model':
                return can('models.view')
                    ? modelShow.url(Number(subject.id))
                    : null;
            case 'display_item':
                return can('showroom_display.view')
                    ? displayShow.url(Number(subject.id))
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

    if (entry.subject && !isCurrentRecord(entry)) {
        const label =
            entry.subject.type === 'role'
                ? t(`roles.${entry.subject.label as RoleName}`)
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
                                from: entry.properties.from ?? '',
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
                    {t('activity.by', {
                        causer: entry.causer?.name ?? t('activity.system'),
                    })}
                </p>
                {event === 'merged' && (
                    <p className="text-xs text-muted-foreground">
                        {t('activity.merged_counts', {
                            customers: entry.properties.customers ?? 0,
                            suppliers: entry.properties.suppliers ?? 0,
                        })}
                    </p>
                )}
                {entry.changes.length > 0 && (
                    <ul className="mt-2 space-y-1 rounded-lg bg-muted/60 px-3 py-2 text-[0.8125rem]">
                        {entry.changes.map((change, position) => (
                            <Change
                                key={`${change.piece ?? ''}:${change.field}:${position}`}
                                change={change}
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
