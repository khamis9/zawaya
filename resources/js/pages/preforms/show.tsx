import { Deferred, Head, Link, router } from '@inertiajs/react';
import {
    ArrowRightLeft,
    Ban,
    CalendarDays,
    CircleDollarSign,
    Factory,
    History,
    Hourglass,
    MapPin,
    PackageCheck,
    PackageSearch,
    Pencil,
    Plus,
    RotateCcw,
    Send,
    Sparkles,
    Wallet,
    TriangleAlert,
    Wrench,
    TrendingUp,
} from 'lucide-react';
import { useState } from 'react';
import { ActivityTimeline } from '@/components/activity-timeline';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    RecordPaymentDialog,
    RefundDialog,
    TransferDialog,
} from '@/components/customer-accounts/payment-dialogs';
import { PaymentsList } from '@/components/customer-accounts/payments-list';
import { CustomerTypeBadge } from '@/components/customers/customer-type-badge';
import { DateDisplay } from '@/components/date-display';
import { EmptyState } from '@/components/empty-state';
import { CatalogImage } from '@/components/images/catalog-image';
import { ImageLightbox } from '@/components/images/image-lightbox';
import { InfoCard, InfoItem } from '@/components/info-card';
import { MaintenanceRequestsTab } from '@/components/maintenance/maintenance-requests-tab';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import { PrintMenu } from '@/components/print-menu';
import type { PrintAction, PrintQuery } from '@/components/print-menu';
import { PreformCancelDialog } from '@/components/preforms/preform-cancel-dialog';
import { PreformStatusDialog } from '@/components/preforms/preform-status-dialog';
import { RemainingAmount } from '@/components/preforms/remaining-amount';
import { ProductionOrderSheet } from '@/components/production-orders/production-order-sheet';
import { ProductionOrderStatusBadge } from '@/components/production-orders/production-order-status-badge';
import { RecordActions } from '@/components/record-actions';
import { RecordTabs } from '@/components/record-tabs';
import { LineDestinations } from '@/components/preforms/line-destinations';
import { MixedLineReminder } from '@/components/production-orders/mixed-line-reminder';
import { PreformSupplierOrders } from '@/components/supplier-orders/preform-supplier-orders';
import type { RecordTab } from '@/components/record-tabs';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Skeleton } from '@/components/ui/skeleton';
import { UndoIcon } from '@/components/undo-icon';
import {
    WarehouseProgressBadge,
    WarehouseStateBadge,
} from '@/components/warehouse/warehouse-badges';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { formatMoney } from '@/lib/format';
import { isolateLtrRuns } from '@/lib/i18n';
import { toCents } from '@/lib/preforms';
import { show as customerShow } from '@/routes/customers';
import { destroy, edit, index, restore } from '@/routes/preforms';
import { destroy as reinstate } from '@/routes/preforms/cancellation';
import {
    preform as printPreform,
    preformOrders as printPreformOrders,
    preformWithOrders as printPreformWithOrders,
} from '@/routes/print';
import {
    generate,
    send,
    sendAll,
    show as orderShow,
} from '@/routes/production-orders';
import { show as profitShow } from '@/routes/profits';
import type {
    ActivityEntry,
    MaintenanceRequest,
    Payment,
    Preform,
    PreformLine,
    PreformOption,
    PreformStatus,
    PreformSupplierOrder,
    SupplierPrefillLine,
    ProductionOrder,
} from '@/types';

type PreformShowProps = {
    preform: Preform;
    payments: Payment[];
    /** Where money held on this cancelled preform can be moved. */
    transfer_targets: Preform[];
    production_orders?: ProductionOrder[];
    /** Goods ordered from outside suppliers: status and dates, no prices. */
    supplier_orders?: PreformSupplierOrder[];
    /** What the lines offer a new supplier order (supplier_orders.create). */
    supplier_prefill?: SupplierPrefillLine[];
    /** After-sales requests for this sale (maintenance.view). */
    maintenance?: MaintenanceRequest[];
    activity?: ActivityEntry[];
};

function LineRow({ line }: { line: PreformLine }) {
    const { t } = useTranslation();
    const byPieces = line.sale_unit === 'pieces';
    const images = line.images ?? [];
    const destinations = line.destinations ?? [];
    // Nothing is cancelled by itself when the source changes: say so instead.
    const stillWithFactory =
        line.source === 'supplier' &&
        destinations.some((d) => d.kind === 'factory' && d.order_id);
    const stillWithSupplier =
        line.source === 'factory' &&
        destinations.some((d) => d.kind === 'supplier' && d.order_id);
    const [viewing, setViewing] = useState<number | null>(null);

    return (
        <li className="flex gap-3 py-4 first:pt-0 last:pb-0">
            <CatalogImage
                image={line.photo}
                alt=""
                className="size-14 shrink-0 rounded-lg"
            />
            <div className="min-w-0 flex-1 space-y-1">
                <div className="flex items-baseline justify-between gap-3">
                    <p className="font-medium">
                        <bdi>{line.item_name}</bdi>
                    </p>
                    {line.line_total !== undefined && (
                        <Money
                            amount={line.line_total}
                            className="shrink-0 font-semibold"
                        />
                    )}
                </div>
                <p className="text-xs text-muted-foreground">
                    {line.type === 'custom'
                        ? t('preforms.custom_line')
                        : line.sale_unit === 'set'
                          ? t('showroom_display.full_set')
                          : t('showroom_display.pieces')}
                    {line.color && (
                        <>
                            {' · '}
                            <bdi>{line.color}</bdi>
                        </>
                    )}
                </p>
                <p className="text-xs text-muted-foreground">
                    {t('fields.made_by')}:{' '}
                    {t(`preforms.sources.${line.source}`)}
                </p>
                <LineDestinations destinations={destinations} />
                {(stillWithFactory || stillWithSupplier) && (
                    <p className="flex items-start gap-1.5 rounded-lg bg-warning-soft p-2 text-sm text-warning">
                        <TriangleAlert
                            aria-hidden="true"
                            className="mt-0.5 size-4 shrink-0"
                        />
                        {stillWithFactory
                            ? t('preforms.source_warning.factory_order')
                            : t('preforms.source_warning.supplier_order')}
                    </p>
                )}
                {!byPieces && line.unit_price !== undefined && (
                    <p className="text-sm text-muted-foreground tabular">
                        {line.quantity} × <Money amount={line.unit_price} />
                    </p>
                )}
                {byPieces && (
                    <ul className="space-y-0.5 text-sm text-muted-foreground">
                        {line.pieces?.map((piece) => (
                            <li
                                key={piece.id}
                                className="flex justify-between gap-3"
                            >
                                <span className="min-w-0">
                                    {piece.quantity} × <bdi>{piece.name}</bdi>
                                </span>
                                {piece.line_total !== undefined && (
                                    <Money amount={piece.line_total} />
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                {line.notes && (
                    <p className="text-sm whitespace-pre-line">
                        <span className="text-muted-foreground">
                            {t('fields.details')}:{' '}
                        </span>
                        <bdi>{line.notes}</bdi>
                    </p>
                )}
                {line.remarks && (
                    <p className="text-sm whitespace-pre-line">
                        <span className="text-muted-foreground">
                            {t('fields.notes')}:{' '}
                        </span>
                        <bdi>{line.remarks}</bdi>
                    </p>
                )}
                {images.length > 0 && (
                    <ul
                        aria-label={t('fields.images')}
                        className="flex flex-wrap gap-2 pt-1"
                    >
                        {images.map((image, position) => (
                            <li key={image.id}>
                                <button
                                    type="button"
                                    onClick={() => setViewing(position)}
                                    aria-label={`${t('images.view')}: ${line.item_name}`}
                                    className="block overflow-hidden rounded-lg border outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45"
                                >
                                    <CatalogImage
                                        image={image}
                                        alt=""
                                        className="size-14 pointer-coarse:size-16"
                                    />
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            {images.length > 0 && (
                <ImageLightbox
                    images={images.map((image) => ({
                        image,
                        alt: line.item_name,
                    }))}
                    open={viewing !== null}
                    startIndex={viewing ?? 0}
                    onOpenChange={(open) => !open && setViewing(null)}
                />
            )}
        </li>
    );
}

function ProductionOrdersTab({
    preform,
    orders,
}: {
    preform: Preform;
    orders: ProductionOrder[] | undefined;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [adding, setAdding] = useState(false);
    const [busy, setBusy] = useState(false);

    const post = (url: string): void =>
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );

    const canGenerate =
        preform.editable &&
        can('production_orders.create') &&
        preform.lines?.some(
            (line) => line.source !== 'supplier' && !line.has_production_order,
        );
    const drafts = orders?.filter((order) => order.status === 'draft') ?? [];
    const canSendAll =
        preform.editable && can('production_orders.send') && drafts.length > 0;

    return (
        <section className="space-y-4 rounded-xl border bg-card p-5 shadow-soft sm:p-6">
            {preform.editable && (
                <div className="flex flex-wrap gap-2">
                    {canGenerate && (
                        <Button
                            disabled={busy}
                            onClick={() => post(generate.url(preform.id))}
                        >
                            <Sparkles aria-hidden="true" />
                            {t('production_orders.generate')}
                        </Button>
                    )}
                    {can('production_orders.create') && (
                        <Button
                            variant="outline"
                            onClick={() => setAdding(true)}
                        >
                            <Plus aria-hidden="true" />
                            {t('production_orders.add')}
                        </Button>
                    )}
                    {canSendAll && (
                        <Button
                            variant="outline"
                            disabled={busy}
                            onClick={() => post(sendAll.url(preform.id))}
                        >
                            <Send aria-hidden="true" />
                            {t('production_orders.send_all', {
                                count: drafts.length,
                            })}
                        </Button>
                    )}
                </div>
            )}

            <Deferred
                data="production_orders"
                fallback={<Skeleton className="h-16 w-full" />}
            >
                {orders && orders.length > 0 ? (
                    <ul className="divide-y">
                        {orders.map((order) => (
                            <li
                                key={order.id}
                                className="flex flex-wrap items-center gap-x-3 gap-y-2 py-3 first:pt-0 last:pb-0"
                            >
                                <div className="min-w-40 flex-1">
                                    <Link
                                        href={orderShow(order.id)}
                                        className="touch-hitbox font-medium text-foreground underline-offset-4 hover:underline"
                                    >
                                        <bdi>{order.model_name}</bdi>
                                    </Link>
                                    <p className="text-xs text-muted-foreground">
                                        {t(
                                            `production_orders.types.${order.type}`,
                                        )}
                                        {order.color && (
                                            <>
                                                {' · '}
                                                <bdi>{order.color}</bdi>
                                            </>
                                        )}
                                    </p>
                                </div>
                                {order.review && (
                                    <StatusBadge variant="warning">
                                        {t('production_orders.review.badge')}
                                    </StatusBadge>
                                )}
                                {order.updated_after_sending_at && (
                                    <StatusBadge variant="warning">
                                        {t(
                                            'production_orders.updated_after_sending',
                                        )}
                                    </StatusBadge>
                                )}
                                <ProductionOrderStatusBadge
                                    status={order.status}
                                />
                                {order.mixed_line_reminder && (
                                    <MixedLineReminder className="order-last w-full" />
                                )}
                                {order.status === 'sent' && (
                                    <WarehouseStateBadge
                                        state={order.warehouse.state}
                                    />
                                )}
                                {order.status === 'draft' &&
                                    preform.editable &&
                                    can('production_orders.send') && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={busy}
                                            onClick={() =>
                                                post(send.url(order.id))
                                            }
                                        >
                                            <Send aria-hidden="true" />
                                            {t('production_orders.send')}
                                        </Button>
                                    )}
                            </li>
                        ))}
                    </ul>
                ) : (
                    <EmptyState
                        variant="plain"
                        icon={Factory}
                        title={t('production_orders.empty_title')}
                        description={t('production_orders.empty_for_preform')}
                        className="py-8"
                    />
                )}
            </Deferred>

            <ProductionOrderSheet
                open={adding}
                onOpenChange={setAdding}
                preformId={preform.id}
            />
        </section>
    );
}

/**
 * The preform's payments, with recording a payment (customer_accounts.create)
 * and, on a cancelled preform still holding money, refunding or moving it
 * (customer_accounts.update).
 */
function PaymentsTab({
    preform,
    payments,
    transferTargets,
}: {
    preform: Preform;
    payments: Payment[];
    transferTargets: Preform[];
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [recording, setRecording] = useState(false);
    const [refunding, setRefunding] = useState(false);
    const [moving, setMoving] = useState(false);
    const live = preform.deleted_at === null && preform.status !== 'cancelled';
    const canRecord =
        live &&
        can('customer_accounts.create') &&
        toCents(preform.remaining ?? '0') > 0;
    const holds =
        preform.deleted_at === null &&
        toCents(preform.held) > 0 &&
        can('customer_accounts.update');
    const held = {
        id: preform.id,
        number: preform.number,
        order_date: preform.order_date,
        held: preform.held ?? '0.00',
    };
    // Without customer accounts the server sends the first payment only.
    const allPayments = can('customer_accounts.view');

    return (
        <section className="space-y-4 rounded-xl border bg-card p-5 shadow-soft sm:p-6">
            {(canRecord || holds) && (
                <div className="flex flex-wrap items-center gap-2">
                    {canRecord && (
                        <Button onClick={() => setRecording(true)}>
                            <Plus aria-hidden="true" />
                            {t('payments.record')}
                        </Button>
                    )}
                    {holds && (
                        <>
                            <p className="w-full text-sm font-medium text-warning">
                                {t('customer_accounts.paid_on_cancelled', {
                                    amount: formatMoney(held.held),
                                })}
                            </p>
                            <Button
                                variant="outline"
                                onClick={() => setRefunding(true)}
                            >
                                <UndoIcon aria-hidden="true" />
                                {t('payments.refund')}
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() => setMoving(true)}
                            >
                                <ArrowRightLeft aria-hidden="true" />
                                {t('payments.move')}
                            </Button>
                        </>
                    )}
                </div>
            )}

            {!allPayments && (
                <p className="text-sm text-muted-foreground">
                    {t('preforms.first_payment_only')}
                </p>
            )}

            <PaymentsList
                payments={payments}
                emptyTitle={
                    allPayments ? undefined : t('preforms.no_first_payment')
                }
            />

            <RecordPaymentDialog
                open={recording}
                onClose={() => setRecording(false)}
                preforms={[
                    {
                        id: preform.id,
                        number: preform.number,
                        order_date: preform.order_date,
                        remaining: preform.remaining ?? '0.00',
                    },
                ]}
            />
            <RefundDialog
                preform={refunding ? held : null}
                onClose={() => setRefunding(false)}
            />
            <TransferDialog
                preform={moving ? held : null}
                targets={transferTargets.map((target) => ({
                    id: target.id,
                    number: target.number,
                    order_date: target.order_date,
                    remaining: target.remaining ?? '0.00',
                }))}
                onClose={() => setMoving(false)}
            />
        </section>
    );
}

export default function PreformShow({
    preform,
    payments,
    transfer_targets: transferTargets,
    production_orders: productionOrders,
    supplier_orders: supplierOrders,
    supplier_prefill: supplierPrefill,
    maintenance,
    activity,
}: PreformShowProps) {
    const { t } = useTranslation();
    const { can, hasRole } = useAuth();
    const [target, setTarget] = useState<Exclude<
        PreformStatus,
        'cancelled'
    > | null>(null);
    const [cancelling, setCancelling] = useState(false);
    const [reinstating, setReinstating] = useState(false);

    const name = `#${preform.number}`;
    const deleted = preform.deleted_at !== null;
    const canUpdate = can('preforms.update') && !deleted;
    const { customer } = preform;
    const hasDiscount = toCents(preform.discount_amount ?? '0') > 0;
    const preformOption: PreformOption = {
        id: preform.id,
        number: preform.number,
        customer_id: preform.customer_id,
        customer_name: customer?.name ?? '',
    };
    // "Print all" leaves cancelled orders out unless asked; with only
    // cancelled ones there is nothing to batch.
    const hasOrdersToPrint =
        can('production_orders.view') &&
        (productionOrders?.some((order) => order.status !== 'cancelled') ??
            false);
    const hasCancelledOrders =
        productionOrders?.some((order) => order.status === 'cancelled') ??
        false;
    const printActions: [PrintAction, ...PrintAction[]] = [
        {
            label: t('print.action'),
            url: (query) => printPreform.url(preform.id, { query }),
        },
        ...(hasOrdersToPrint
            ? [
                  {
                      label: t('print.all_orders'),
                      url: (query: PrintQuery) =>
                          printPreformOrders.url(preform.id, { query }),
                  },
                  {
                      label: t('print.preform_and_orders'),
                      url: (query: PrintQuery) =>
                          printPreformWithOrders.url(preform.id, { query }),
                  },
              ]
            : []),
    ];

    const tabs: RecordTab[] = [
        ...(can('production_orders.view')
            ? [
                  {
                      value: 'production_orders',
                      label: t('modules.production_orders.title'),
                      icon: Factory,
                      content: (
                          <ProductionOrdersTab
                              preform={preform}
                              orders={productionOrders}
                          />
                      ),
                  },
              ]
            : []),
        {
            value: 'supplier_orders',
            label: t('modules.supplier_orders.title'),
            icon: PackageSearch,
            content: (
                <PreformSupplierOrders
                    preform={preform}
                    orders={supplierOrders}
                    prefill={supplierPrefill}
                />
            ),
        },
        ...(can('maintenance.view') && customer
            ? [
                  {
                      value: 'maintenance',
                      label: t('modules.maintenance.title'),
                      icon: Wrench,
                      content: (
                          <MaintenanceRequestsTab
                              requests={maintenance}
                              customer={customer}
                              preform={preformOption}
                              canAdd={
                                  !deleted &&
                                  preform.status !== 'cancelled' &&
                                  customer.deleted_at === null
                              }
                          />
                      ),
                  },
              ]
            : []),
        {
            value: 'payments',
            label: t('preforms.payments'),
            icon: Wallet,
            content: (
                <PaymentsTab
                    preform={preform}
                    payments={payments}
                    transferTargets={transferTargets}
                />
            ),
        },
        {
            value: 'activity',
            label: t('activity.title'),
            icon: History,
            content: (
                <ActivityTimeline
                    entries={activity}
                    description={t('activity.description_record')}
                    record={{ type: 'preform', id: preform.id }}
                />
            ),
        },
    ];

    return (
        <>
            <Head title={isolateLtrRuns(`${t('preforms.singular')} ${name}`)} />

            <PageContainer>
                <PageHeader
                    breadcrumbs={[
                        { title: t('modules.preforms.title'), href: index() },
                        { title: name, href: '' },
                    ]}
                    title={isolateLtrRuns(`${t('preforms.singular')} ${name}`)}
                    meta={
                        deleted ? (
                            <StatusBadge variant="neutral">
                                {t('preforms.deleted_badge')}
                            </StatusBadge>
                        ) : (
                            <StatusBadge status={preform.status} />
                        )
                    }
                    actions={
                        <>
                            {!deleted && (
                                <PrintMenu
                                    actions={printActions}
                                    photos={hasOrdersToPrint}
                                    cancelled={
                                        hasOrdersToPrint && hasCancelledOrders
                                    }
                                />
                            )}
                            {canUpdate && preform.editable && (
                                <>
                                    <Button
                                        onClick={() => setTarget('archived')}
                                    >
                                        <PackageCheck aria-hidden="true" />
                                        {t('preforms.status_actions.archived')}
                                    </Button>
                                    <Button asChild variant="outline">
                                        <Link href={edit(preform.id)}>
                                            <Pencil aria-hidden="true" />
                                            {t('common.edit')}
                                        </Link>
                                    </Button>
                                </>
                            )}
                            {canUpdate && preform.status === 'archived' && (
                                <Button
                                    variant="outline"
                                    onClick={() => setTarget('active')}
                                >
                                    <RotateCcw aria-hidden="true" />
                                    {t('preforms.status_actions.reopen')}
                                </Button>
                            )}
                            {!deleted &&
                                preform.status === 'cancelled' &&
                                hasRole('admin') && (
                                    <Button
                                        variant="outline"
                                        onClick={() => setReinstating(true)}
                                    >
                                        <UndoIcon aria-hidden="true" />
                                        {t('preforms.cancellation.restore')}
                                    </Button>
                                )}
                            <RecordActions
                                name={name}
                                archived={deleted}
                                archive={
                                    can('preforms.delete')
                                        ? destroy(preform.id)
                                        : undefined
                                }
                                archiveDescription={t(
                                    'preforms.delete_description',
                                )}
                                archiveLabel={t('common.delete')}
                                archiveTitle={t('preforms.delete_title', {
                                    number: preform.number,
                                })}
                                restore={
                                    can('preforms.delete')
                                        ? restore(preform.id)
                                        : undefined
                                }
                            >
                                {canUpdate && preform.status === 'active' && (
                                    <DropdownMenuItem
                                        onSelect={() => setTarget('pending')}
                                    >
                                        <Hourglass aria-hidden="true" />
                                        {t('preforms.status_actions.pending')}
                                    </DropdownMenuItem>
                                )}
                                {canUpdate && preform.status === 'pending' && (
                                    <DropdownMenuItem
                                        onSelect={() => setTarget('active')}
                                    >
                                        <RotateCcw aria-hidden="true" />
                                        {t('preforms.status_actions.active')}
                                    </DropdownMenuItem>
                                )}
                                {!deleted &&
                                    preform.status !== 'cancelled' &&
                                    can('profits.view') && (
                                        <DropdownMenuItem asChild>
                                            <Link href={profitShow(preform.id)}>
                                                <TrendingUp aria-hidden="true" />
                                                {t('profits.view_profit')}
                                            </Link>
                                        </DropdownMenuItem>
                                    )}
                                {!deleted &&
                                    preform.editable &&
                                    can('preforms.cancel') && (
                                        <DropdownMenuItem
                                            variant="destructive"
                                            onSelect={() => setCancelling(true)}
                                        >
                                            <Ban aria-hidden="true" />
                                            {t('preforms.cancellation.action')}
                                        </DropdownMenuItem>
                                    )}
                            </RecordActions>
                        </>
                    }
                />

                {deleted && (
                    <div
                        role="status"
                        className="rounded-xl border border-warning/25 bg-warning-soft px-4 py-3 text-sm text-warning"
                    >
                        {t('preforms.deleted_notice')}
                    </div>
                )}

                {preform.status === 'cancelled' && (
                    <div
                        role="status"
                        className="space-y-1 rounded-xl border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger"
                    >
                        <p className="font-semibold">
                            {t('preforms.cancellation.notice_title')}
                        </p>
                        <p className="whitespace-pre-line">
                            <bdi>{preform.cancel_reason}</bdi>
                        </p>
                        {preform.cancelled_at && (
                            <p className="text-xs">
                                <DateDisplay value={preform.cancelled_at} />
                                {preform.cancelled_by &&
                                    ` · ${preform.cancelled_by.name}`}
                            </p>
                        )}
                        {preform.paid !== undefined && (
                            <p className="pt-1 font-medium">
                                {t('preforms.cancellation.amount_paid')}{' '}
                                <Money
                                    amount={preform.paid}
                                    className="font-semibold"
                                />
                            </p>
                        )}
                        {toCents(preform.paid ?? '0') > 0 && (
                            <p className="text-xs">
                                {t('preforms.cancellation.refund_hint')}
                            </p>
                        )}
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-2">
                    <InfoCard
                        title={t('fields.customer')}
                        icon={MapPin}
                        action={
                            customer && (
                                <CustomerTypeBadge type={customer.type} />
                            )
                        }
                    >
                        <InfoItem label={t('fields.name')}>
                            {customer &&
                                (can('customers.view') ? (
                                    <Link
                                        href={customerShow(customer.id)}
                                        className="touch-hitbox font-medium text-caramel-ink underline-offset-4 hover:underline"
                                    >
                                        <bdi>{customer.name}</bdi>
                                    </Link>
                                ) : (
                                    <bdi>{customer.name}</bdi>
                                ))}
                        </InfoItem>
                        <InfoItem label={t('fields.phone')}>
                            {customer && (
                                <PhoneLink phone={customer.phone} actions />
                            )}
                        </InfoItem>
                        <InfoItem label={t('fields.area')}>
                            {customer?.area?.name}
                        </InfoItem>
                        <InfoItem label={t('fields.floor')}>
                            {customer?.floor}
                        </InfoItem>
                        <InfoItem label={t('fields.address')} wide>
                            {customer?.address && <bdi>{customer.address}</bdi>}
                        </InfoItem>
                    </InfoCard>

                    <InfoCard title={t('common.details')} icon={CalendarDays}>
                        <InfoItem label={t('fields.order_date')}>
                            <DateDisplay value={preform.order_date} />
                        </InfoItem>
                        <InfoItem label={t('fields.delivery_date')}>
                            <DateDisplay
                                value={preform.delivery_date}
                                className="font-semibold"
                            />
                        </InfoItem>
                        {preform.warehouse_progress.state !== null && (
                            <InfoItem label={t('warehouse.in_warehouse')}>
                                <WarehouseProgressBadge
                                    progress={preform.warehouse_progress}
                                />
                            </InfoItem>
                        )}
                        <InfoItem label={t('fields.seller')}>
                            {preform.seller?.name}
                        </InfoItem>
                        <InfoItem label={t('fields.created_by')}>
                            {preform.created_by?.name}
                        </InfoItem>
                        <InfoItem label={t('fields.notes')} wide>
                            {preform.notes && <bdi>{preform.notes}</bdi>}
                        </InfoItem>
                    </InfoCard>
                </div>

                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <section className="rounded-xl border bg-card p-5 shadow-soft sm:p-6">
                        <h2 className="mb-4 text-sm font-semibold">
                            {t('preforms.lines')}
                        </h2>
                        <ul className="divide-y">
                            {preform.lines?.map((line) => (
                                <LineRow key={line.id} line={line} />
                            ))}
                        </ul>
                    </section>

                    {preform.total !== undefined && (
                        <section className="rounded-xl border bg-card p-5 shadow-soft sm:p-6">
                            <div className="mb-4 flex items-center gap-3">
                                <span className="flex size-8 items-center justify-center rounded-lg bg-caramel-soft">
                                    <CircleDollarSign
                                        aria-hidden="true"
                                        className="size-4 text-caramel-ink"
                                    />
                                </span>
                                <h2 className="text-sm font-semibold">
                                    {t('preforms.money_summary')}
                                </h2>
                            </div>
                            <dl className="space-y-2 text-sm">
                                <div className="flex justify-between gap-3">
                                    <dt className="text-muted-foreground">
                                        {t('fields.subtotal')}
                                    </dt>
                                    <dd>
                                        <Money amount={preform.subtotal} />
                                    </dd>
                                </div>
                                {hasDiscount && (
                                    <div className="flex justify-between gap-3">
                                        <dt className="text-muted-foreground">
                                            {t('fields.discount')}
                                            {preform.discount_type ===
                                                'percent' && (
                                                <span
                                                    dir="ltr"
                                                    className="ms-1 tabular"
                                                >
                                                    (
                                                    {Number(
                                                        preform.discount_value,
                                                    )}
                                                    %)
                                                </span>
                                            )}
                                        </dt>
                                        <dd>
                                            {/* One LTR run, so the minus stays before the amount in Arabic. */}
                                            <bdi
                                                dir="ltr"
                                                className="whitespace-nowrap"
                                            >
                                                −
                                                <Money
                                                    amount={
                                                        preform.discount_amount
                                                    }
                                                />
                                            </bdi>
                                        </dd>
                                    </div>
                                )}
                                <div className="flex justify-between gap-3 border-t pt-2 text-base font-semibold">
                                    <dt>{t('fields.total')}</dt>
                                    <dd>
                                        <Money amount={preform.total} />
                                    </dd>
                                </div>
                                <div className="flex justify-between gap-3">
                                    <dt className="text-muted-foreground">
                                        {t('fields.paid')}
                                    </dt>
                                    <dd>
                                        <Money amount={preform.paid} />
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between gap-3">
                                    <dt className="font-medium">
                                        {t('fields.remaining')}
                                    </dt>
                                    <dd>
                                        <RemainingAmount preform={preform} />
                                    </dd>
                                </div>
                            </dl>
                        </section>
                    )}
                </div>

                <RecordTabs label={name} tabs={tabs} />
            </PageContainer>

            <PreformStatusDialog
                preform={preform}
                target={target}
                onClose={() => setTarget(null)}
            />
            <PreformCancelDialog
                preform={preform}
                open={cancelling}
                onClose={() => setCancelling(false)}
            />
            {hasRole('admin') && (
                <ConfirmDialog
                    open={reinstating}
                    onOpenChange={setReinstating}
                    title={t('preforms.cancellation.restore_title', {
                        number: preform.number,
                    })}
                    description={t('preforms.cancellation.restore_description')}
                    confirmLabel={t('preforms.cancellation.restore')}
                    onConfirm={() =>
                        new Promise<void>((resolve) =>
                            router.delete(reinstate.url(preform.id), {
                                preserveScroll: true,
                                onFinish: () => resolve(),
                            }),
                        )
                    }
                />
            )}
        </>
    );
}
