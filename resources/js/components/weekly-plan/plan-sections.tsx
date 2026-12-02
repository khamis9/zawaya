import { Link } from '@inertiajs/react';
import { DateDisplay } from '@/components/date-display';
import { LineSummaryList } from '@/components/line-summary';
import { Money } from '@/components/money';
import { StatusBadge } from '@/components/status-badge';
import { WarehouseProgressBadge } from '@/components/warehouse/warehouse-badges';
import {
    DayHeading,
    GroupHeading,
    PlanRow,
    PlanSection,
    SectionEmpty,
} from '@/components/weekly-plan/plan-section';
import { useAuth } from '@/hooks/use-auth';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { formatMoney, formatWeekday, listSeparator } from '@/lib/format';
import type {
    PlanDelivery,
    PlanFactoryOrder,
    PlanMaintenance,
    PlanSupplierOrder,
    WeeklyPlanSections,
} from '@/lib/weekly-plan';
import { show as customerAccountShow } from '@/routes/customer-accounts';
import { index as deliveriesIndex } from '@/routes/deliveries';
import { show as maintenanceShow } from '@/routes/maintenance';
import { show as preformShow } from '@/routes/preforms';
import { show as productionOrderShow } from '@/routes/production-orders';
import { show as supplierOrderShow } from '@/routes/supplier-orders';

/** A link inside a row that has a stretched main link: it stays on top of it. */
const linkClass =
    'touch-hitbox relative z-10 font-medium text-foreground underline-offset-4 hover:text-caramel-ink hover:underline';

/**
 * A row's main link: its `after` covers the whole row (the row is `relative`),
 * so clicking anywhere on the row opens the record.
 */
const stretchedLinkClass =
    'font-medium text-foreground underline-offset-4 outline-none after:absolute after:inset-0 after:rounded-xl hover:text-caramel-ink hover:underline focus-visible:after:ring-[3px] focus-visible:after:ring-ring/45';

/**
 * "#16", linked to the preform for people who may open it. `stretch` makes it
 * the row's main link, for a row with nothing else to open.
 */
function PreformNumber({
    id,
    number,
    stretch = false,
}: {
    id?: number | null;
    number: number;
    stretch?: boolean;
}) {
    const { can } = useAuth();
    const label = (
        <span dir="ltr" className="tabular">
            #{number}
        </span>
    );

    return id && can('preforms.view') ? (
        <Link
            href={preformShow(id)}
            className={stretch ? stretchedLinkClass : linkClass}
        >
            {label}
        </Link>
    ) : (
        <span className="font-medium">{label}</span>
    );
}

/* Factory */

export function FactorySection({
    content,
    weekStart,
}: {
    content: NonNullable<WeeklyPlanSections['factory']>;
    weekStart: string;
}) {
    const { t } = useTranslation();
    const days = content.days.filter((day) => day.orders.length > 0);
    const total =
        days.reduce((sum, day) => sum + day.orders.length, 0) +
        content.overdue.length;

    return (
        <PlanSection
            section="factory"
            weekStart={weekStart}
            summary={t('weekly_plan.factory_summary', { count: total })}
        >
            {total === 0 && (
                <SectionEmpty>{t('weekly_plan.factory_empty')}</SectionEmpty>
            )}
            {content.overdue.length > 0 && (
                <>
                    <GroupHeading tone="warning" count={content.overdue.length}>
                        {t('weekly_plan.overdue')}
                    </GroupHeading>
                    <ul>
                        {content.overdue.map((order) => (
                            <FactoryOrderRow
                                key={order.id}
                                order={order}
                                withDate
                            />
                        ))}
                    </ul>
                </>
            )}
            {days.map((day) => (
                <div key={day.date}>
                    <DayHeading date={day.date} count={day.orders.length} />
                    <ul>
                        {day.orders.map((order) => (
                            <FactoryOrderRow key={order.id} order={order} />
                        ))}
                    </ul>
                </div>
            ))}
        </PlanSection>
    );
}

function FactoryOrderRow({
    order,
    withDate = false,
}: {
    order: PlanFactoryOrder;
    withDate?: boolean;
}) {
    const { t, locale } = useTranslation();
    const { sizeName } = useCatalog();
    const separator = listSeparator(locale);
    const quantities = order.items.map((item) => (
        <span key={`${item.size ?? item.name}-${item.quantity}`}>
            <span dir="ltr" className="tabular">
                {item.quantity} ×
            </span>{' '}
            <bdi>{item.size ? sizeName(item.size) : item.name}</bdi>
        </span>
    ));

    return (
        <PlanRow className="grid gap-x-4 gap-y-1 sm:grid-cols-[minmax(0,1fr)_auto]">
            <div className="min-w-0 space-y-0.5">
                <p className="flex flex-wrap items-baseline gap-x-2 text-sm">
                    <Link
                        href={productionOrderShow(order.id)}
                        className={stretchedLinkClass}
                    >
                        <bdi>{order.model_name}</bdi>
                    </Link>
                    <span className="text-muted-foreground">
                        {t(`production_orders.types.${order.type}`)}
                    </span>
                    {order.color && (
                        <span className="text-muted-foreground">
                            · <bdi>{order.color}</bdi>
                        </span>
                    )}
                </p>
                {quantities.length > 0 && (
                    <p className="text-sm">
                        {quantities.map((node, index) => (
                            <span key={index}>
                                {index > 0 && separator}
                                {node}
                            </span>
                        ))}
                    </p>
                )}
                <p className="text-sm text-muted-foreground">
                    <PreformNumber
                        id={order.preform_id}
                        number={order.preform_number}
                    />{' '}
                    · <bdi>{order.customer}</bdi>
                    {order.area && (
                        <>
                            {' '}
                            · <bdi>{order.area}</bdi>
                        </>
                    )}
                    {withDate && (
                        <>
                            {' '}
                            · <DateDisplay value={order.delivery_date} />
                        </>
                    )}
                </p>
            </div>
            <div className="flex flex-wrap items-start gap-1.5 sm:justify-end">
                {order.sent ? (
                    <StatusBadge variant="success">
                        {t('weekly_plan.state_sent')}
                    </StatusBadge>
                ) : (
                    <StatusBadge variant="neutral">
                        {t('weekly_plan.state_draft')}
                    </StatusBadge>
                )}
                {order.updated_after_sending && (
                    <StatusBadge variant="info">
                        {t('weekly_plan.state_updated')}
                    </StatusBadge>
                )}
                {order.needs_review && (
                    <StatusBadge variant="warning">
                        {t('weekly_plan.state_review')}
                    </StatusBadge>
                )}
            </div>
        </PlanRow>
    );
}

/* Deliveries */

export function DeliveriesSection({
    content,
    weekStart,
    seesAmounts,
}: {
    content: NonNullable<WeeklyPlanSections['deliveries']>;
    weekStart: string;
    seesAmounts: boolean;
}) {
    const { t } = useTranslation();
    const days = content.days.filter((day) => day.deliveries.length > 0);
    const total = days.reduce((sum, day) => sum + day.deliveries.length, 0);

    return (
        <PlanSection
            section="deliveries"
            weekStart={weekStart}
            summary={t('weekly_plan.deliveries_summary', { count: total })}
        >
            {content.overdue_count > 0 && (
                <p className="mx-2 mt-1 mb-2 rounded-lg bg-warning-soft px-3 py-2 text-sm text-warning">
                    {t('weekly_plan.deliveries_overdue', {
                        count: content.overdue_count,
                    })}
                </p>
            )}
            {total === 0 && (
                <SectionEmpty>{t('weekly_plan.deliveries_empty')}</SectionEmpty>
            )}
            {days.map((day) => (
                <div key={day.date}>
                    <DayHeading date={day.date} count={day.deliveries.length} />
                    <ol>
                        {day.deliveries.map((delivery, index) => (
                            <DeliveryRow
                                key={delivery.preform_id}
                                delivery={delivery}
                                place={index + 1}
                                date={day.date}
                                seesAmounts={seesAmounts}
                            />
                        ))}
                    </ol>
                </div>
            ))}
        </PlanSection>
    );
}

function DeliveryRow({
    delivery,
    place,
    date,
    seesAmounts,
}: {
    delivery: PlanDelivery;
    place: number;
    /** The day the delivery is on. */
    date: string;
    seesAmounts: boolean;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const where = [delivery.area, delivery.address, delivery.floor]
        .filter(Boolean)
        .join(' · ');

    return (
        <PlanRow className="grid grid-cols-[2rem_minmax(0,1fr)] gap-x-2 gap-y-1 sm:grid-cols-[2rem_minmax(0,1fr)_auto]">
            <span
                dir="ltr"
                className="flex size-7 items-center justify-center rounded-full bg-muted text-xs font-semibold text-muted-foreground tabular"
            >
                {place}
            </span>
            <div className="min-w-0 space-y-1">
                <p className="flex flex-wrap items-baseline gap-x-2 text-sm">
                    <PreformNumber
                        id={delivery.preform_id}
                        number={delivery.number}
                    />
                    {can('deliveries.view') ? (
                        // Opens the schedule on that day, with this delivery flashing.
                        <Link
                            href={deliveriesIndex({
                                query: { date, highlight: delivery.preform_id },
                            })}
                            className={stretchedLinkClass}
                        >
                            <bdi>{delivery.customer}</bdi>
                        </Link>
                    ) : (
                        <bdi className="font-medium">{delivery.customer}</bdi>
                    )}
                </p>
                {where && (
                    <p className="text-sm text-muted-foreground" dir="auto">
                        {where}
                    </p>
                )}
                <LineSummaryList lines={delivery.goods} />
            </div>
            <div className="col-start-2 flex flex-wrap items-center gap-2 sm:col-start-3 sm:flex-col sm:items-end">
                {delivery.warehouse_progress ? (
                    <WarehouseProgressBadge
                        progress={delivery.warehouse_progress}
                    />
                ) : (
                    delivery.in_warehouse && (
                        <StatusBadge variant="success">
                            {t('weekly_plan.in_warehouse')}
                        </StatusBadge>
                    )
                )}
                {seesAmounts && delivery.remaining !== undefined && (
                    <span className="text-sm">
                        <span className="text-muted-foreground">
                            {t('weekly_plan.to_collect')}{' '}
                        </span>
                        <span className="font-semibold">
                            <Money amount={delivery.remaining} />
                        </span>
                    </span>
                )}
            </div>
        </PlanRow>
    );
}

/* Suppliers */

export function SuppliersSection({
    content,
    weekStart,
}: {
    content: NonNullable<WeeklyPlanSections['suppliers']>;
    weekStart: string;
}) {
    const { t } = useTranslation();
    const total = content.expected.length + content.overdue.length;

    return (
        <PlanSection
            section="suppliers"
            weekStart={weekStart}
            summary={t('weekly_plan.suppliers_summary', { count: total })}
        >
            {total === 0 && (
                <SectionEmpty>{t('weekly_plan.suppliers_empty')}</SectionEmpty>
            )}
            {content.overdue.length > 0 && (
                <>
                    <GroupHeading tone="warning" count={content.overdue.length}>
                        {t('weekly_plan.overdue')}
                    </GroupHeading>
                    <ul>
                        {content.overdue.map((order) => (
                            <SupplierOrderRow key={order.id} order={order} />
                        ))}
                    </ul>
                </>
            )}
            {content.expected.length > 0 && (
                <>
                    <GroupHeading count={content.expected.length}>
                        {t('weekly_plan.expected_this_week')}
                    </GroupHeading>
                    <ul>
                        {content.expected.map((order) => (
                            <SupplierOrderRow key={order.id} order={order} />
                        ))}
                    </ul>
                </>
            )}
        </PlanSection>
    );
}

function SupplierOrderRow({ order }: { order: PlanSupplierOrder }) {
    const { t, locale } = useTranslation();

    return (
        <PlanRow className="grid gap-x-4 gap-y-1 sm:grid-cols-[minmax(0,1fr)_auto]">
            <div className="min-w-0 space-y-0.5">
                <p className="flex flex-wrap items-baseline gap-x-2 text-sm">
                    <Link
                        href={supplierOrderShow(order.id)}
                        className={stretchedLinkClass}
                    >
                        <bdi>{order.supplier}</bdi>
                    </Link>
                    <span dir="ltr" className="text-muted-foreground tabular">
                        #{order.id}
                    </span>
                    {order.voucher_number && (
                        <span className="text-muted-foreground">
                            · {t('weekly_plan.voucher')}{' '}
                            <span dir="ltr" className="tabular">
                                {order.voucher_number}
                            </span>
                        </span>
                    )}
                </p>
                {order.items.length > 0 && (
                    <p className="text-sm">
                        {order.items.map((item, index) => (
                            <span key={index}>
                                {index > 0 && listSeparator(locale)}
                                <bdi>{item}</bdi>
                            </span>
                        ))}
                    </p>
                )}
                {(order.customer || order.preform_number) && (
                    <p className="text-sm text-muted-foreground">
                        {order.preform_number && (
                            <>
                                <PreformNumber
                                    id={order.preform_id}
                                    number={order.preform_number}
                                />{' '}
                            </>
                        )}
                        {order.customer && <bdi>{order.customer}</bdi>}
                    </p>
                )}
            </div>
            <div className="flex items-start gap-4 text-sm sm:flex-col sm:items-end sm:gap-1">
                <span>
                    <span className="text-muted-foreground">
                        {t('weekly_plan.expected_on')}{' '}
                    </span>
                    <DateDisplay value={order.expected_on} />
                </span>
                <span className="font-semibold">
                    <Money amount={order.total} />
                </span>
            </div>
        </PlanRow>
    );
}

/* Maintenance */

export function MaintenanceSection({
    content,
    weekStart,
}: {
    content: NonNullable<WeeklyPlanSections['maintenance']>;
    weekStart: string;
}) {
    const { t } = useTranslation();
    const total = content.scheduled.length + content.unscheduled.length;

    return (
        <PlanSection
            section="maintenance"
            weekStart={weekStart}
            summary={t('weekly_plan.maintenance_summary', {
                visits: content.scheduled.length,
                open: content.unscheduled.length,
            })}
        >
            {total === 0 && (
                <SectionEmpty>
                    {t('weekly_plan.maintenance_empty')}
                </SectionEmpty>
            )}
            {content.scheduled.length > 0 && (
                <>
                    <GroupHeading count={content.scheduled.length}>
                        {t('weekly_plan.visits')}
                    </GroupHeading>
                    <ul>
                        {content.scheduled.map((request) => (
                            <MaintenanceRow
                                key={request.id}
                                request={request}
                            />
                        ))}
                    </ul>
                </>
            )}
            {content.unscheduled.length > 0 && (
                <>
                    <GroupHeading
                        tone="warning"
                        count={content.unscheduled.length}
                    >
                        {t('weekly_plan.unscheduled')}
                    </GroupHeading>
                    <ul>
                        {content.unscheduled.map((request) => (
                            <MaintenanceRow
                                key={request.id}
                                request={request}
                            />
                        ))}
                    </ul>
                </>
            )}
        </PlanSection>
    );
}

function MaintenanceRow({ request }: { request: PlanMaintenance }) {
    const { t, locale } = useTranslation();
    const { can } = useAuth();

    return (
        <PlanRow className="grid gap-x-4 gap-y-1 sm:grid-cols-[minmax(0,1fr)_auto]">
            <div className="min-w-0 space-y-0.5">
                <p className="flex flex-wrap items-baseline gap-x-2 text-sm">
                    {can('maintenance.view') ? (
                        <Link
                            href={maintenanceShow(request.id)}
                            className={stretchedLinkClass}
                        >
                            <bdi>{request.customer}</bdi>
                        </Link>
                    ) : (
                        <bdi className="font-medium">{request.customer}</bdi>
                    )}
                    {request.phone && (
                        <span
                            dir="ltr"
                            className="text-muted-foreground tabular"
                        >
                            {request.phone}
                        </span>
                    )}
                    {request.area && (
                        <span className="text-muted-foreground">
                            · <bdi>{request.area}</bdi>
                        </span>
                    )}
                </p>
                <p
                    className="line-clamp-2 text-sm whitespace-pre-line"
                    dir="auto"
                >
                    {request.details}
                </p>
                {request.handled_by && (
                    <p className="text-sm text-muted-foreground">
                        {t('weekly_plan.handled_by')}{' '}
                        <bdi>{request.handled_by}</bdi>
                    </p>
                )}
            </div>
            <div className="text-sm sm:text-end">
                {request.visit_on ? (
                    <>
                        <span className="block font-medium">
                            {formatWeekday(request.visit_on, locale)}
                        </span>
                        <DateDisplay value={request.visit_on} />
                    </>
                ) : (
                    <span className="text-muted-foreground">
                        {t('weekly_plan.requested_on')}{' '}
                        <DateDisplay value={request.requested_on} />
                    </span>
                )}
            </div>
        </PlanRow>
    );
}

/* Warehouse */

export function WarehouseSection({
    content,
    weekStart,
}: {
    content: NonNullable<WeeklyPlanSections['warehouse']>;
    weekStart: string;
}) {
    const { t } = useTranslation();

    return (
        <PlanSection
            section="warehouse"
            weekStart={weekStart}
            summary={t('weekly_plan.warehouse_summary', {
                count: content.orders.length,
            })}
        >
            {content.orders.length === 0 ? (
                <SectionEmpty>{t('weekly_plan.warehouse_empty')}</SectionEmpty>
            ) : (
                <ul>
                    {content.orders.map((order, index) => (
                        <PlanRow
                            key={`${order.number}-${order.kind ?? ''}-${index}`}
                            className="grid gap-x-4 gap-y-1 sm:grid-cols-[minmax(0,1fr)_auto]"
                        >
                            <div className="min-w-0 space-y-1">
                                <p className="flex flex-wrap items-baseline gap-x-2 text-sm">
                                    <PreformNumber
                                        id={order.preform_id}
                                        number={order.number}
                                        stretch
                                    />
                                    <bdi className="font-medium">
                                        {order.customer}
                                    </bdi>
                                    {order.area && (
                                        <span className="text-muted-foreground">
                                            · <bdi>{order.area}</bdi>
                                        </span>
                                    )}
                                </p>
                                {order.label && (
                                    <p className="flex flex-wrap items-center gap-2 text-sm">
                                        <bdi className="font-medium">
                                            {order.label}
                                        </bdi>
                                        {order.ready && (
                                            <StatusBadge variant="success">
                                                {t('warehouse.progress.ready')}
                                            </StatusBadge>
                                        )}
                                    </p>
                                )}
                                <LineSummaryList lines={order.goods} />
                            </div>
                            <dl className="grid grid-cols-[auto_auto] content-start gap-x-2 text-sm sm:justify-end">
                                <dt className="text-muted-foreground">
                                    {t('weekly_plan.received_on')}
                                </dt>
                                <dd>
                                    <DateDisplay value={order.received_on} />
                                </dd>
                                <dt className="text-muted-foreground">
                                    {t('weekly_plan.delivery_date')}
                                </dt>
                                <dd>
                                    <DateDisplay value={order.delivery_date} />
                                </dd>
                            </dl>
                        </PlanRow>
                    ))}
                </ul>
            )}
        </PlanSection>
    );
}

/* Money */

export function MoneySection({
    content,
    weekStart,
}: {
    content: NonNullable<WeeklyPlanSections['money']>;
    weekStart: string;
}) {
    const { t } = useTranslation();
    const figures = [
        { label: t('weekly_plan.to_collect_week'), amount: content.to_collect },
        ...(content.owed_to_suppliers !== undefined
            ? [
                  {
                      label: t('weekly_plan.owed_to_suppliers'),
                      amount: content.owed_to_suppliers,
                  },
              ]
            : []),
    ];

    return (
        <PlanSection
            section="money"
            weekStart={weekStart}
            summary={t('weekly_plan.money_summary', {
                amount: formatMoney(content.to_collect),
            })}
        >
            <ul className="grid gap-2 p-1 sm:grid-cols-2">
                {figures.map((figure) => (
                    <li
                        key={figure.label}
                        className="rounded-xl border border-border/70 bg-background/60 p-4"
                    >
                        <p className="text-sm text-muted-foreground">
                            {figure.label}
                        </p>
                        <p className="mt-1 font-heading text-2xl">
                            <Money amount={figure.amount} />
                        </p>
                    </li>
                ))}
            </ul>

            <GroupHeading count={content.stale_customers.length}>
                {t('weekly_plan.stale_customers')}
            </GroupHeading>
            {content.stale_customers.length === 0 ? (
                <SectionEmpty>
                    {t('weekly_plan.stale_customers_empty')}
                </SectionEmpty>
            ) : (
                <ul>
                    {content.stale_customers.map((customer) => (
                        <PlanRow
                            key={customer.id}
                            className="flex flex-wrap items-center gap-x-4 gap-y-1"
                        >
                            <div className="min-w-0 flex-1">
                                <Link
                                    href={customerAccountShow(customer.id)}
                                    className={stretchedLinkClass}
                                >
                                    <bdi>{customer.name}</bdi>
                                </Link>
                                <p className="text-sm text-muted-foreground">
                                    {customer.phone && (
                                        <span dir="ltr" className="tabular">
                                            {customer.phone}
                                        </span>
                                    )}
                                    {customer.phone && ' · '}
                                    {customer.last_payment_on ? (
                                        <>
                                            {t('weekly_plan.last_payment')}{' '}
                                            <DateDisplay
                                                value={customer.last_payment_on}
                                            />
                                        </>
                                    ) : (
                                        t('weekly_plan.never_paid')
                                    )}
                                </p>
                            </div>
                            <span className="text-sm font-semibold">
                                <Money amount={customer.balance} />
                            </span>
                        </PlanRow>
                    ))}
                </ul>
            )}
        </PlanSection>
    );
}
