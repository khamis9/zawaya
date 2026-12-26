import { Head, Link, router } from '@inertiajs/react';
import {
    Ban,
    CalendarDays,
    History,
    MapPin,
    NotebookText,
    Pencil,
    Ruler,
    Send,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import { ActivityTimeline } from '@/components/activity-timeline';
import { ArchivedNotice } from '@/components/archived-notice';
import { DateDisplay } from '@/components/date-display';
import { CatalogImage } from '@/components/images/catalog-image';
import { ImageLightbox } from '@/components/images/image-lightbox';
import type { LightboxImage } from '@/components/images/image-lightbox';
import { InfoCard, InfoItem } from '@/components/info-card';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { WarehouseStateBadge } from '@/components/warehouse/warehouse-badges';
import { WarehouseStateActions } from '@/components/warehouse/warehouse-state-actions';
import { PhoneLink } from '@/components/phone-link';
import { PrintMenu } from '@/components/print-menu';
import { ProductionOrderCancelDialog } from '@/components/production-orders/production-order-cancel-dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { MixedLineReminder } from '@/components/production-orders/mixed-line-reminder';
import { ProductionOrderReviewBanner } from '@/components/production-orders/production-order-review-banner';
import { ProductionOrderSheet } from '@/components/production-orders/production-order-sheet';
import { ProductionOrderStatusBadge } from '@/components/production-orders/production-order-status-badge';
import { RecordActions } from '@/components/record-actions';
import { RecordTabs } from '@/components/record-tabs';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useAuth } from '@/hooks/use-auth';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { measurementsText } from '@/lib/catalog';
import { show as preformShow } from '@/routes/preforms';
import { productionOrder as printOrder } from '@/routes/print';
import {
    destroy,
    forceDelete,
    index,
    restore,
    send,
} from '@/routes/production-orders';
import type {
    ActivityEntry,
    FactoryProductionOrder,
    ImageValue,
    ProductionOrder,
    ProductionOrderItem,
} from '@/types';

type ProductionOrderShowProps =
    | { order: FactoryProductionOrder; factory_view: true; activity?: never }
    | {
          order: ProductionOrder;
          factory_view: false;
          activity?: ActivityEntry[];
      };

/** Photos in a grid; tapping one opens it full screen. */
function ImageGrid({ images, alt }: { images: ImageValue[]; alt: string }) {
    const { t } = useTranslation();
    const [viewing, setViewing] = useState<number | null>(null);

    if (images.length === 0) {
        return null;
    }

    const lightbox: LightboxImage[] = images.map((image) => ({ image, alt }));

    return (
        <>
            <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-5">
                {images.map((image, position) => (
                    <li key={image.id}>
                        <button
                            type="button"
                            onClick={() => setViewing(position)}
                            aria-label={`${t('images.view')}: ${alt}`}
                            className="block w-full overflow-hidden rounded-lg border outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45"
                        >
                            <CatalogImage
                                image={image}
                                alt=""
                                className="aspect-square"
                            />
                        </button>
                    </li>
                ))}
            </ul>
            <ImageLightbox
                images={lightbox}
                open={viewing !== null}
                startIndex={viewing ?? 0}
                onOpenChange={(open) => !open && setViewing(null)}
            />
        </>
    );
}

/** "280 × 95 cm", and the side when there is one. */
function Measurements({ item }: { item: ProductionOrderItem }) {
    const { t } = useTranslation();
    const measurements = measurementsText(item.length_cm, item.depth_cm);

    if (!measurements && !item.side) {
        return null;
    }

    return (
        <p className="text-sm text-muted-foreground">
            {measurements && (
                <span dir="ltr" className="tabular">
                    {measurements} {t('common.cm')}
                </span>
            )}
            {measurements && item.side && ' · '}
            {item.side && t(`production_orders.sides.${item.side}`)}
        </p>
    );
}

/** Named rows with their quantity, measurements, notes and photos. */
function PieceList({ items }: { items: FactoryProductionOrder['items'] }) {
    return (
        <ul className="grid gap-3 sm:grid-cols-2">
            {(items ?? []).map((item) => (
                <li key={item.id} className="space-y-2 rounded-lg border p-3">
                    <p className="flex items-baseline justify-between gap-3 font-medium">
                        <bdi>{item.name}</bdi>
                        <span className="shrink-0 font-semibold tabular">
                            × {item.quantity}
                        </span>
                    </p>
                    <Measurements item={item} />
                    {item.notes && (
                        <p className="text-sm whitespace-pre-line text-muted-foreground">
                            <bdi>{item.notes}</bdi>
                        </p>
                    )}
                    <ImageGrid images={item.images} alt={item.name ?? ''} />
                </li>
            ))}
        </ul>
    );
}

function OrderPieces({ order }: { order: FactoryProductionOrder }) {
    const { t } = useTranslation();
    const { sizes, sizeName } = useCatalog();
    const items = order.items ?? [];

    if (order.type === 'living_room') {
        // The sizes on the order, in the order the sizes are listed.
        const position = new Map(sizes.map((size, index) => [size.key, index]));
        const sized = items
            .filter((item) => item.size_type !== null)
            .sort(
                (first, second) =>
                    (position.get(first.size_type ?? '') ?? sizes.length) -
                    (position.get(second.size_type ?? '') ?? sizes.length),
            );
        const unsized = items.filter((item) => item.size_type === null);

        if (sized.length === 0 && unsized.length === 0) {
            return (
                <p className="text-sm text-muted-foreground">
                    {t('production_orders.no_pieces')}
                </p>
            );
        }

        return (
            <div className="space-y-3">
                {sized.length > 0 && (
                    <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {sized.map((item) => (
                            <li
                                key={item.id}
                                className="space-y-2 rounded-lg border border-primary/50 bg-caramel-soft/50 p-3"
                            >
                                <p className="flex items-baseline justify-between gap-3 font-medium">
                                    <bdi>{sizeName(item.size_type)}</bdi>
                                    <span className="shrink-0 font-heading text-2xl font-semibold tabular">
                                        {item.quantity}
                                    </span>
                                </p>
                                <Measurements item={item} />
                                <ImageGrid
                                    images={item.images}
                                    alt={sizeName(item.size_type)}
                                />
                            </li>
                        ))}
                    </ul>
                )}
                {unsized.length > 0 && <PieceList items={unsized} />}
            </div>
        );
    }

    if (items.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                {t('production_orders.no_pieces')}
            </p>
        );
    }

    return <PieceList items={items} />;
}

export default function ProductionOrderShow(props: ProductionOrderShowProps) {
    const { order, factory_view: factoryView } = props;
    const { t } = useTranslation();
    const { can, hasRole } = useAuth();
    const [editing, setEditing] = useState(false);
    const [sending, setSending] = useState(false);
    const [cancelling, setCancelling] = useState(false);

    const showroomOrder = factoryView ? null : (order as ProductionOrder);
    const deleted = showroomOrder?.deleted_at != null;
    const number = `#${order.preform_number}`;
    const title = `${number} · ${order.model_name}`;

    const canEdit =
        showroomOrder?.editable === true &&
        !deleted &&
        can('production_orders.update');
    // An order the factory has is cancelled, never deleted.
    const canCancel =
        showroomOrder !== null &&
        !deleted &&
        order.sent_at !== null &&
        order.status !== 'cancelled' &&
        can('production_orders.update');
    const canSend =
        showroomOrder?.editable === true &&
        !deleted &&
        order.status === 'draft' &&
        can('production_orders.send');

    const sendToFactory = (): void => {
        router.post(
            send.url(order.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
            },
        );
    };

    return (
        <>
            <Head title={title} />

            <PageContainer>
                <PageHeader
                    breadcrumbs={[
                        {
                            title: t('modules.production_orders.title'),
                            href: index(),
                        },
                        { title: number, href: '' },
                    ]}
                    title={title}
                    description={t(`production_orders.types.${order.type}`)}
                    meta={<ProductionOrderStatusBadge status={order.status} />}
                    actions={
                        <>
                            {!deleted && (
                                <PrintMenu
                                    photos
                                    actions={[
                                        {
                                            label: t('print.action'),
                                            url: (query) =>
                                                printOrder.url(order.id, {
                                                    query,
                                                }),
                                        },
                                    ]}
                                />
                            )}
                            {!deleted && order.warehouse.can_change && (
                                <WarehouseStateActions
                                    target={{
                                        kind: 'production',
                                        id: order.id,
                                        state: order.warehouse.state,
                                        arrived_on: order.warehouse.arrived_on,
                                    }}
                                />
                            )}
                            {showroomOrder && (
                                <>
                                    {canSend && (
                                        <Button
                                            disabled={sending}
                                            onClick={sendToFactory}
                                        >
                                            {sending ? (
                                                <Spinner />
                                            ) : (
                                                <Send aria-hidden="true" />
                                            )}
                                            {t('production_orders.send')}
                                        </Button>
                                    )}
                                    {canEdit && (
                                        <Button
                                            variant="outline"
                                            onClick={() => setEditing(true)}
                                        >
                                            <Pencil aria-hidden="true" />
                                            {t('common.edit')}
                                        </Button>
                                    )}
                                    <RecordActions
                                        name={order.model_name}
                                        archived={deleted}
                                        archive={
                                            can('production_orders.delete') &&
                                            order.sent_at === null
                                                ? destroy(order.id)
                                                : undefined
                                        }
                                        archiveDescription={t(
                                            'production_orders.archive_description',
                                        )}
                                        restore={
                                            can('production_orders.delete')
                                                ? restore(order.id)
                                                : undefined
                                        }
                                        purge={
                                            hasRole('admin')
                                                ? forceDelete(order.id)
                                                : undefined
                                        }
                                        purgeDescription={t(
                                            'production_orders.delete_description',
                                        )}
                                    >
                                        {canCancel && (
                                            <DropdownMenuItem
                                                variant="destructive"
                                                onSelect={() =>
                                                    setCancelling(true)
                                                }
                                            >
                                                <Ban aria-hidden="true" />
                                                {t('production_orders.cancel')}
                                            </DropdownMenuItem>
                                        )}
                                    </RecordActions>
                                </>
                            )}
                        </>
                    }
                />

                {deleted && <ArchivedNotice />}

                {order.status === 'cancelled' && (
                    <div
                        role="status"
                        className="flex items-start gap-3 rounded-xl border border-danger/25 bg-danger-soft px-4 py-3 text-sm font-medium text-danger"
                    >
                        <Ban
                            aria-hidden="true"
                            className="mt-0.5 size-4 shrink-0"
                        />
                        <p>
                            {t('production_orders.cancelled_notice')}
                            {order.cancel_reason && (
                                <span className="mt-1 block font-normal whitespace-pre-line">
                                    <bdi>{order.cancel_reason}</bdi>
                                </span>
                            )}
                        </p>
                    </div>
                )}

                {showroomOrder?.mixed_line_reminder && !deleted && (
                    <MixedLineReminder />
                )}

                {showroomOrder?.line_source === 'supplier' &&
                    order.status !== 'cancelled' &&
                    !deleted && (
                        <p
                            role="status"
                            className="flex items-start gap-2 rounded-xl bg-warning-soft px-4 py-3 text-sm font-medium text-warning"
                        >
                            <TriangleAlert
                                aria-hidden="true"
                                className="mt-0.5 size-4 shrink-0"
                            />
                            {t('preforms.source_warning.factory_order')}
                        </p>
                    )}

                {showroomOrder?.review && !deleted && (
                    <ProductionOrderReviewBanner
                        changes={showroomOrder.review.changes}
                        onUpdate={canEdit ? () => setEditing(true) : undefined}
                    />
                )}

                {order.updated_after_sending_at && (
                    <div
                        role="status"
                        className="flex items-start gap-3 rounded-xl border border-warning/25 bg-warning-soft px-4 py-3 text-sm text-warning"
                    >
                        <TriangleAlert
                            aria-hidden="true"
                            className="mt-0.5 size-4 shrink-0"
                        />
                        <p>
                            <span className="font-semibold">
                                {t('production_orders.updated_after_sending')}
                            </span>
                            {' · '}
                            <DateDisplay
                                value={order.updated_after_sending_at}
                                withTime
                            />
                        </p>
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-2">
                    <InfoCard title={t('fields.customer')} icon={MapPin}>
                        <InfoItem label={t('fields.name')}>
                            <bdi>{order.customer_name}</bdi>
                        </InfoItem>
                        {showroomOrder?.customer_phone && (
                            <InfoItem label={t('fields.phone')}>
                                <PhoneLink
                                    phone={showroomOrder.customer_phone}
                                    actions
                                />
                            </InfoItem>
                        )}
                        <InfoItem label={t('fields.area')}>
                            {order.customer_area}
                        </InfoItem>
                        <InfoItem label={t('fields.floor')}>
                            {order.customer_floor}
                        </InfoItem>
                        <InfoItem label={t('fields.address')} wide>
                            {order.customer_address && (
                                <bdi>{order.customer_address}</bdi>
                            )}
                        </InfoItem>
                    </InfoCard>

                    <InfoCard
                        title={t('production_orders.dates')}
                        icon={CalendarDays}
                    >
                        <InfoItem label={t('fields.preform_number')}>
                            {showroomOrder && can('preforms.view') ? (
                                <Link
                                    href={preformShow(showroomOrder.preform_id)}
                                    className="touch-hitbox font-medium text-caramel-ink tabular underline-offset-4 hover:underline"
                                >
                                    {number}
                                </Link>
                            ) : (
                                <span className="font-medium tabular">
                                    {number}
                                </span>
                            )}
                        </InfoItem>
                        <InfoItem label={t('fields.order_date')}>
                            <DateDisplay value={order.order_date} />
                        </InfoItem>
                        <InfoItem label={t('fields.delivery_date')}>
                            <DateDisplay
                                value={order.delivery_date}
                                className="text-base font-semibold"
                            />
                        </InfoItem>
                        {order.sent_at && (
                            <InfoItem label={t('production_orders.sent_on')}>
                                <DateDisplay value={order.sent_at} withTime />
                                {showroomOrder?.sent_by &&
                                    ` · ${showroomOrder.sent_by.name}`}
                            </InfoItem>
                        )}
                        {order.sent_at && order.status !== 'cancelled' && (
                            <InfoItem label={t('warehouse.in_warehouse')}>
                                <span className="inline-flex flex-wrap items-center gap-x-2">
                                    <WarehouseStateBadge
                                        state={order.warehouse.state}
                                    />
                                    {order.warehouse.state !== 'waiting' && (
                                        <DateDisplay
                                            value={
                                                order.warehouse.delivered_on ??
                                                order.warehouse.arrived_on
                                            }
                                        />
                                    )}
                                </span>
                            </InfoItem>
                        )}
                        {showroomOrder?.warehouse_note && (
                            <InfoItem label={t('warehouse.receipt_note')}>
                                <bdi>{showroomOrder.warehouse_note}</bdi>
                            </InfoItem>
                        )}
                    </InfoCard>
                </div>

                <section className="space-y-4 rounded-xl border bg-card p-5 shadow-soft sm:p-6">
                    <div className="flex items-center gap-3">
                        <span className="flex size-8 items-center justify-center rounded-lg bg-caramel-soft">
                            <Ruler
                                aria-hidden="true"
                                className="size-4 text-caramel-ink"
                            />
                        </span>
                        <h2 className="text-sm font-semibold">
                            {order.type === 'living_room'
                                ? t('production_orders.quantity_per_size')
                                : order.type === 'bedroom'
                                  ? t('production_orders.boxes')
                                  : t('fields.pieces')}
                        </h2>
                    </div>
                    <OrderPieces order={order} />
                </section>

                <InfoCard
                    title={t('fields.details')}
                    icon={NotebookText}
                    columns={1}
                >
                    <InfoItem label={t('fields.furniture_color')}>
                        {order.color && <bdi>{order.color}</bdi>}
                    </InfoItem>
                    <InfoItem label={t('fields.details')}>
                        {order.details && <bdi>{order.details}</bdi>}
                    </InfoItem>
                    <InfoItem label={t('fields.notes')}>
                        {order.remarks && <bdi>{order.remarks}</bdi>}
                    </InfoItem>
                </InfoCard>

                {(order.images?.length ?? 0) > 0 && (
                    <section className="space-y-4 rounded-xl border bg-card p-5 shadow-soft sm:p-6">
                        <h2 className="text-sm font-semibold">
                            {t('fields.images')}
                        </h2>
                        <ImageGrid
                            images={order.images ?? []}
                            alt={order.model_name}
                        />
                    </section>
                )}

                {showroomOrder && (
                    <RecordTabs
                        label={title}
                        tabs={[
                            {
                                value: 'activity',
                                label: t('activity.title'),
                                icon: History,
                                content: (
                                    <ActivityTimeline
                                        entries={props.activity}
                                        description={t(
                                            'activity.description_record',
                                        )}
                                        record={{
                                            type: 'production_order',
                                            id: order.id,
                                        }}
                                    />
                                ),
                            },
                        ]}
                    />
                )}
            </PageContainer>

            {showroomOrder && canCancel && (
                <ProductionOrderCancelDialog
                    order={showroomOrder}
                    open={cancelling}
                    onClose={() => setCancelling(false)}
                />
            )}
            {showroomOrder && canEdit && (
                <ProductionOrderSheet
                    open={editing}
                    onOpenChange={setEditing}
                    order={showroomOrder}
                />
            )}
        </>
    );
}
