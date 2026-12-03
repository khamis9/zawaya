import { Head, Link, router } from '@inertiajs/react';
import {
    Ban,
    CalendarDays,
    CheckCheck,
    History,
    MessageCircle,
    NotebookText,
    Pencil,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import { ActivityTimeline } from '@/components/activity-timeline';
import { ArchivedNotice } from '@/components/archived-notice';
import { DateDisplay } from '@/components/date-display';
import { CatalogImage } from '@/components/images/catalog-image';
import { ImageLightbox } from '@/components/images/image-lightbox';
import { InfoCard, InfoItem } from '@/components/info-card';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PrintMenu } from '@/components/print-menu';
import { WarehouseStateBadge } from '@/components/warehouse/warehouse-badges';
import { WarehouseStateActions } from '@/components/warehouse/warehouse-state-actions';
import { RecordActions } from '@/components/record-actions';
import { RecordTabs } from '@/components/record-tabs';
import { SendWhatsAppDialog } from '@/components/supplier-orders/send-whatsapp-dialog';
import { SentBadge } from '@/components/supplier-orders/sent-badge';
import {
    CancelOrderDialog,
    ReceiveOrderDialog,
} from '@/components/supplier-orders/supplier-order-dialogs';
import { SupplierOrderSheet } from '@/components/supplier-orders/supplier-order-sheet';
import { SupplierOrderStatusBadge } from '@/components/supplier-orders/supplier-order-status-badge';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { UndoIcon } from '@/components/undo-icon';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { show as customerShow } from '@/routes/customers';
import { show as preformShow } from '@/routes/preforms';
import { show as supplierShow } from '@/routes/suppliers';
import { supplierOrder as printSupplierOrder } from '@/routes/print';
import {
    destroy,
    index,
    reopen,
    restore,
    sent,
} from '@/routes/supplier-orders';
import type { ActivityEntry, ImageValue, SupplierOrder } from '@/types';

type SupplierOrderShowProps = {
    order: SupplierOrder;
    /** Null when the supplier has no phone (or the order is cancelled). */
    whatsapp_url: string | null;
    activity?: ActivityEntry[];
};

export default function SupplierOrderShow({
    order,
    whatsapp_url: whatsappUrl,
    activity,
}: SupplierOrderShowProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [editing, setEditing] = useState(false);
    const [receiving, setReceiving] = useState(false);
    const [cancelling, setCancelling] = useState(false);
    const [busy, setBusy] = useState(false);
    const [sending, setSending] = useState(false);
    const [viewing, setViewing] = useState<{
        images: ImageValue[];
        start: number;
        alt: string;
    } | null>(null);

    const deleted = order.deleted_at !== null;
    const canUpdate = can('supplier_orders.update') && !deleted;
    // Linked to a preform: arrival and delivery are the warehouse's buttons.
    const linkedToWarehouse =
        order.preform_id !== null && order.warehouse.can_change && !deleted;
    const title = `${order.number} · ${order.supplier?.name ?? ''}`;

    const undoSending = (): void => {
        router.delete(sent.url(order.id), {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    };

    const canSend = !deleted && order.status !== 'cancelled';

    const undoReceipt = (): void => {
        router.post(
            reopen.url(order.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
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
                            title: t('modules.supplier_orders.title'),
                            href: index(),
                        },
                        { title: order.number, href: '' },
                    ]}
                    title={title}
                    description={t('supplier_orders.page_hint')}
                    meta={<SupplierOrderStatusBadge status={order.status} />}
                    actions={
                        <>
                            {!deleted && (
                                <PrintMenu
                                    photos
                                    prices
                                    actions={[
                                        {
                                            label: t(
                                                'supplier_orders.print_order',
                                            ),
                                            url: (query) =>
                                                printSupplierOrder.url(
                                                    order.id,
                                                    { query },
                                                ),
                                        },
                                    ]}
                                />
                            )}
                            {canSend && (
                                <span
                                    title={
                                        whatsappUrl
                                            ? undefined
                                            : t(
                                                  'supplier_orders.whatsapp.no_phone',
                                              )
                                    }
                                >
                                    <Button
                                        variant="outline"
                                        disabled={!whatsappUrl}
                                        onClick={() => setSending(true)}
                                    >
                                        <MessageCircle aria-hidden="true" />
                                        {t('supplier_orders.whatsapp.send')}
                                    </Button>
                                </span>
                            )}
                            {linkedToWarehouse && (
                                <WarehouseStateActions
                                    target={{
                                        kind: 'supplier',
                                        id: order.id,
                                        state: order.warehouse.state,
                                        arrived_on: order.warehouse.arrived_on,
                                    }}
                                />
                            )}
                            {canUpdate &&
                                order.can_receive &&
                                !linkedToWarehouse && (
                                    <Button onClick={() => setReceiving(true)}>
                                        <CheckCheck aria-hidden="true" />
                                        {t('supplier_orders.mark_received')}
                                    </Button>
                                )}
                            {canUpdate && order.editable && (
                                <Button
                                    variant="outline"
                                    onClick={() => setEditing(true)}
                                >
                                    <Pencil aria-hidden="true" />
                                    {t('common.edit')}
                                </Button>
                            )}
                            <RecordActions
                                name={order.number}
                                archived={deleted}
                                archive={
                                    can('supplier_orders.delete') &&
                                    order.can_delete
                                        ? destroy(order.id)
                                        : undefined
                                }
                                archiveDescription={t(
                                    'supplier_orders.delete_description',
                                )}
                                archiveLabel={t('common.delete')}
                                archiveTitle={t(
                                    'supplier_orders.delete_title',
                                    {
                                        number: order.number,
                                    },
                                )}
                                restore={
                                    can('supplier_orders.delete')
                                        ? restore(order.id)
                                        : undefined
                                }
                            >
                                {canUpdate &&
                                    order.can_undo_receipt &&
                                    !linkedToWarehouse && (
                                        <DropdownMenuItem
                                            disabled={busy}
                                            onSelect={undoReceipt}
                                        >
                                            <UndoIcon aria-hidden="true" />
                                            {t('supplier_orders.undo_receipt')}
                                        </DropdownMenuItem>
                                    )}
                                {canUpdate && order.can_cancel && (
                                    <DropdownMenuItem
                                        variant="destructive"
                                        onSelect={() => setCancelling(true)}
                                    >
                                        <Ban aria-hidden="true" />
                                        {t('supplier_orders.cancel_order')}
                                    </DropdownMenuItem>
                                )}
                            </RecordActions>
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
                            {t('supplier_orders.cancelled_notice')}
                            {order.cancel_reason && (
                                <span className="mt-1 block font-normal whitespace-pre-line">
                                    <bdi>{order.cancel_reason}</bdi>
                                </span>
                            )}
                        </p>
                    </div>
                )}

                {order.updated_after_sending_at &&
                    order.status === 'ordered' && (
                        <p
                            role="status"
                            className="flex items-start gap-2 rounded-xl bg-warning-soft px-4 py-3 text-sm font-medium text-warning"
                        >
                            <TriangleAlert
                                aria-hidden="true"
                                className="mt-0.5 size-4 shrink-0"
                            />
                            {t('supplier_orders.updated_after_sending')}
                        </p>
                    )}

                <div className="grid gap-6 lg:grid-cols-2">
                    <InfoCard
                        title={t('supplier_orders.order_title')}
                        icon={NotebookText}
                    >
                        <InfoItem label={t('fields.supplier')}>
                            {order.supplier && can('suppliers.view') ? (
                                <Link
                                    href={supplierShow(order.supplier.id)}
                                    className="touch-hitbox font-medium text-caramel-ink underline-offset-4 hover:underline"
                                >
                                    <bdi>{order.supplier.name}</bdi>
                                </Link>
                            ) : (
                                <bdi>{order.supplier?.name}</bdi>
                            )}
                        </InfoItem>
                        <InfoItem label={t('fields.voucher_number')}>
                            {order.voucher_number && (
                                <span dir="ltr" className="tabular">
                                    {order.voucher_number}
                                </span>
                            )}
                        </InfoItem>
                        <InfoItem label={t('fields.customer')}>
                            {order.customer &&
                                (can('customers.view') ? (
                                    <Link
                                        href={customerShow(order.customer.id)}
                                        className="touch-hitbox font-medium text-caramel-ink underline-offset-4 hover:underline"
                                    >
                                        <bdi>{order.customer.name}</bdi>
                                    </Link>
                                ) : (
                                    <bdi>{order.customer.name}</bdi>
                                ))}
                        </InfoItem>
                        <InfoItem label={t('fields.preform')}>
                            {order.preform &&
                                (can('preforms.view') ? (
                                    <Link
                                        href={preformShow(order.preform.id)}
                                        className="touch-hitbox font-medium text-caramel-ink tabular underline-offset-4 hover:underline"
                                    >
                                        #{order.preform.number}
                                    </Link>
                                ) : (
                                    <span className="tabular">
                                        #{order.preform.number}
                                    </span>
                                ))}
                        </InfoItem>
                    </InfoCard>

                    <InfoCard
                        title={t('supplier_orders.dates')}
                        icon={CalendarDays}
                    >
                        <InfoItem label={t('fields.order_date')}>
                            <DateDisplay value={order.ordered_on} />
                        </InfoItem>
                        <InfoItem label={t('fields.expected_receipt_date')}>
                            <DateDisplay value={order.expected_on} />
                        </InfoItem>
                        <InfoItem label={t('fields.received_on')}>
                            <DateDisplay
                                value={order.received_on}
                                className="font-semibold"
                            />
                        </InfoItem>
                        {order.preform_id !== null &&
                            order.status !== 'cancelled' && (
                                <InfoItem label={t('warehouse.in_warehouse')}>
                                    <span className="inline-flex flex-wrap items-center gap-x-2">
                                        <WarehouseStateBadge
                                            state={order.warehouse.state}
                                        />
                                        {order.warehouse.delivered_on && (
                                            <DateDisplay
                                                value={
                                                    order.warehouse.delivered_on
                                                }
                                            />
                                        )}
                                    </span>
                                </InfoItem>
                            )}
                        {order.status !== 'cancelled' && (
                            <InfoItem label={t('supplier_orders.sending')}>
                                <span className="flex flex-wrap items-center gap-2">
                                    <SentBadge sentOn={order.sent_at} />
                                    {order.sent_by && (
                                        <bdi className="text-muted-foreground">
                                            {order.sent_by.name}
                                        </bdi>
                                    )}
                                    {order.sent_at && canUpdate && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            disabled={busy}
                                            onClick={undoSending}
                                        >
                                            <UndoIcon aria-hidden="true" />
                                            {t('supplier_orders.undo_sent')}
                                        </Button>
                                    )}
                                </span>
                                {!whatsappUrl && !deleted && (
                                    <span className="block text-xs text-muted-foreground">
                                        {t('supplier_orders.whatsapp.no_phone')}
                                    </span>
                                )}
                            </InfoItem>
                        )}
                        <InfoItem label={t('fields.created_by')}>
                            {order.created_by?.name}
                        </InfoItem>
                    </InfoCard>
                </div>

                <section className="space-y-4 rounded-xl border bg-card p-4 shadow-soft sm:p-6">
                    <h2 className="text-sm font-semibold">
                        {t('fields.items')}
                    </h2>
                    <div className="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
                        <table className="w-full min-w-[28rem] text-sm">
                            <thead>
                                <tr className="border-b text-xs text-muted-foreground">
                                    <th className="py-2 pe-3 text-start font-medium">
                                        {t('supplier_orders.line_description')}
                                    </th>
                                    <th className="py-2 pe-3 text-end font-medium">
                                        {t('fields.quantity')}
                                    </th>
                                    <th className="py-2 pe-3 text-end font-medium">
                                        {t('fields.buy_price')}
                                    </th>
                                    <th className="py-2 text-end font-medium">
                                        {t('fields.line_total')}
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {order.lines?.map((line) => (
                                    <tr key={line.id} className="align-top">
                                        <td className="py-2.5 pe-3">
                                            <bdi>{line.description}</bdi>
                                            {line.details && (
                                                <span
                                                    dir="auto"
                                                    className="block text-xs whitespace-pre-line text-muted-foreground"
                                                >
                                                    {line.details}
                                                </span>
                                            )}
                                            {line.images.length > 0 && (
                                                <span className="mt-1.5 flex flex-wrap gap-2">
                                                    {line.images.map(
                                                        (image, position) => (
                                                            <button
                                                                key={image.id}
                                                                type="button"
                                                                aria-label={`${t('images.view')}: ${line.description}`}
                                                                onClick={() =>
                                                                    setViewing({
                                                                        images: line.images,
                                                                        start: position,
                                                                        alt: line.description,
                                                                    })
                                                                }
                                                                className="block overflow-hidden rounded-lg border outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45"
                                                            >
                                                                <CatalogImage
                                                                    image={
                                                                        image
                                                                    }
                                                                    alt=""
                                                                    className="size-14 pointer-coarse:size-16"
                                                                />
                                                            </button>
                                                        ),
                                                    )}
                                                </span>
                                            )}
                                        </td>
                                        <td className="py-2.5 pe-3 text-end tabular">
                                            {line.quantity}
                                        </td>
                                        <td className="py-2.5 pe-3 text-end whitespace-nowrap">
                                            <Money amount={line.unit_price} />
                                        </td>
                                        <td className="py-2.5 text-end whitespace-nowrap">
                                            <Money amount={line.line_total} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                <tr className="border-t">
                                    <th
                                        colSpan={3}
                                        className="py-3 pe-3 text-end font-medium"
                                    >
                                        {t('fields.total')}
                                    </th>
                                    <td className="py-3 text-end text-base font-semibold whitespace-nowrap">
                                        <Money amount={order.total} />
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    {order.notes && (
                        <p className="border-t pt-4 text-sm whitespace-pre-line">
                            <bdi>{order.notes}</bdi>
                        </p>
                    )}
                </section>

                <RecordTabs
                    label={order.number}
                    tabs={[
                        {
                            value: 'activity',
                            label: t('activity.title'),
                            icon: History,
                            content: (
                                <ActivityTimeline
                                    entries={activity}
                                    description={t(
                                        'activity.description_record',
                                    )}
                                    record={{
                                        type: 'supplier_order',
                                        id: order.id,
                                    }}
                                />
                            ),
                        },
                    ]}
                />
            </PageContainer>

            {whatsappUrl && (
                <SendWhatsAppDialog
                    open={sending}
                    onOpenChange={setSending}
                    orderId={order.id}
                    url={whatsappUrl}
                    canConfirm={canUpdate}
                />
            )}
            {viewing && (
                <ImageLightbox
                    images={viewing.images.map((image) => ({
                        image,
                        alt: viewing.alt,
                    }))}
                    open
                    startIndex={viewing.start}
                    onOpenChange={(open) => !open && setViewing(null)}
                />
            )}

            {canUpdate && order.editable && (
                <SupplierOrderSheet
                    open={editing}
                    onOpenChange={setEditing}
                    order={order}
                />
            )}
            {canUpdate && (
                <>
                    <ReceiveOrderDialog
                        order={order}
                        open={receiving}
                        onClose={() => setReceiving(false)}
                    />
                    <CancelOrderDialog
                        order={order}
                        open={cancelling}
                        onClose={() => setCancelling(false)}
                    />
                </>
            )}
        </>
    );
}
