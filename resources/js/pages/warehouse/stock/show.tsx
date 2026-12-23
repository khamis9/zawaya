import { Head, Link } from '@inertiajs/react';
import {
    ArchiveRestore,
    BadgeCheck,
    Boxes,
    Expand,
    History,
    NotebookText,
    PackageMinus,
    Pencil,
    Store,
} from 'lucide-react';
import { useState } from 'react';
import { ActivityTimeline } from '@/components/activity-timeline';
import { ArchivedNotice } from '@/components/archived-notice';
import { DateDisplay } from '@/components/date-display';
import { CatalogImage } from '@/components/images/catalog-image';
import { ImageLightbox } from '@/components/images/image-lightbox';
import { InfoCard, InfoItem } from '@/components/info-card';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { RecordActions } from '@/components/record-actions';
import { RecordTabs } from '@/components/record-tabs';
import { Button } from '@/components/ui/button';
import { UndoIcon } from '@/components/undo-icon';
import {
    canPutInShowroom,
    canReturnToShowroom,
} from '@/components/warehouse/stock-item-card';
import { PutInShowroomDialog } from '@/components/warehouse/put-in-showroom-dialog';
import { ReturnToShowroomDialog } from '@/components/warehouse/return-to-showroom-dialog';
import { StockItemSheet } from '@/components/warehouse/stock-item-sheet';
import { StockStatusBadge } from '@/components/warehouse/stock-status-badge';
import { StockStatusDialog } from '@/components/warehouse/stock-status-dialog';
import { WarehouseTabs } from '@/components/warehouse/warehouse-tabs';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { useCatalog } from '@/hooks/use-catalog';
import { Money } from '@/components/money';
import { show as customerShow } from '@/routes/customers';
import { show as modelShow } from '@/routes/models';
import { show as preformShow } from '@/routes/preforms';
import { show as displayItemShow } from '@/routes/showroom-display';
import { destroy, forceDelete, index, restore } from '@/routes/warehouse/stock';
import type { ActivityEntry, StockItem, StockStatus } from '@/types';

type StockShowProps = {
    item: StockItem;
    activity?: ActivityEntry[];
};

export default function StockShow({ item, activity }: StockShowProps) {
    const { t } = useTranslation();
    const { can, hasRole, seesPrices } = useAuth();
    const { categoryName, sizeName } = useCatalog();
    const [editing, setEditing] = useState(false);
    const [target, setTarget] = useState<StockStatus | null>(null);
    const [viewing, setViewing] = useState(false);
    const [returning, setReturning] = useState(false);
    const [putting, setPutting] = useState(false);
    const archived = item.deleted_at !== null;
    const canUpdate = can('warehouse.update') && !archived;

    return (
        <>
            <Head title={item.name} />

            <PageContainer>
                <PageHeader
                    breadcrumbs={[
                        {
                            title: t('modules.warehouse.title'),
                            href: index(),
                        },
                        { title: item.name, href: '' },
                    ]}
                    title={item.name}
                    description={item.color ?? undefined}
                    meta={
                        <StockStatusBadge
                            status={item.status}
                            archived={archived}
                        />
                    }
                    actions={
                        <>
                            {canUpdate && item.status === 'in_stock' && (
                                <>
                                    <Button onClick={() => setTarget('sold')}>
                                        <BadgeCheck aria-hidden="true" />
                                        {t('warehouse.stock.mark_sold')}
                                    </Button>
                                    <Button
                                        variant="outline"
                                        onClick={() => setTarget('removed')}
                                    >
                                        <PackageMinus aria-hidden="true" />
                                        {t('warehouse.stock.mark_removed')}
                                    </Button>
                                </>
                            )}
                            {canPutInShowroom(item, can) && (
                                <Button onClick={() => setPutting(true)}>
                                    <Store aria-hidden="true" />
                                    {t('warehouse.stock.put_in_showroom')}
                                </Button>
                            )}
                            {canReturnToShowroom(item, can) && (
                                <Button onClick={() => setReturning(true)}>
                                    <UndoIcon aria-hidden="true" />
                                    {t('warehouse.stock.return_to_showroom')}
                                </Button>
                            )}
                            {canUpdate && item.status !== 'in_stock' && (
                                <Button
                                    variant="outline"
                                    onClick={() => setTarget('in_stock')}
                                >
                                    <ArchiveRestore aria-hidden="true" />
                                    {t('warehouse.stock.put_back')}
                                </Button>
                            )}
                            {canUpdate && (
                                <Button
                                    variant="outline"
                                    onClick={() => setEditing(true)}
                                >
                                    <Pencil aria-hidden="true" />
                                    {t('common.edit')}
                                </Button>
                            )}
                            <RecordActions
                                name={item.name}
                                archived={archived}
                                archive={
                                    can('warehouse.delete')
                                        ? destroy(item.id)
                                        : undefined
                                }
                                archiveDescription={t(
                                    'warehouse.stock.archive_description',
                                )}
                                restore={
                                    can('warehouse.delete')
                                        ? restore(item.id)
                                        : undefined
                                }
                                purge={
                                    hasRole('admin')
                                        ? forceDelete(item.id)
                                        : undefined
                                }
                                purgeDescription={t(
                                    'warehouse.stock.delete_description',
                                )}
                            />
                        </>
                    }
                />

                <WarehouseTabs current="stock" />

                {archived && <ArchivedNotice />}

                <div className="grid gap-6 lg:grid-cols-5">
                    <div className="lg:col-span-3">
                        {item.image ? (
                            <button
                                type="button"
                                onClick={() => setViewing(true)}
                                className="group relative block w-full overflow-hidden rounded-xl border bg-card shadow-soft outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45"
                            >
                                <CatalogImage
                                    image={item.image}
                                    alt={item.name}
                                    size="medium"
                                    eager
                                    className="aspect-[4/3]"
                                />
                                <span className="absolute end-3 bottom-3 inline-flex items-center gap-1.5 rounded-full bg-black/55 px-3 py-1.5 text-xs font-medium text-white">
                                    <Expand
                                        aria-hidden="true"
                                        className="size-3.5"
                                    />
                                    {t('images.view')}
                                </span>
                                {item.image_source === 'model' && (
                                    <span className="absolute start-3 bottom-3 rounded-full bg-card/90 px-2.5 py-1 text-xs text-foreground backdrop-blur-sm">
                                        {t('images.model_photo')}
                                    </span>
                                )}
                            </button>
                        ) : (
                            <CatalogImage
                                image={null}
                                alt={t('images.no_photo')}
                                className="aspect-[4/3] rounded-xl border"
                            />
                        )}
                    </div>

                    <div className="flex flex-col gap-6 lg:col-span-2">
                        <InfoCard
                            title={t('common.details')}
                            icon={Boxes}
                            columns={1}
                        >
                            {item.model && (
                                <InfoItem label={t('fields.model')}>
                                    {seesPrices ? (
                                        <Link
                                            href={modelShow(item.model.id)}
                                            className="touch-hitbox font-medium text-caramel-ink underline-offset-4 hover:underline"
                                        >
                                            <bdi>{item.model.name}</bdi>
                                        </Link>
                                    ) : (
                                        <bdi>{item.model.name}</bdi>
                                    )}
                                </InfoItem>
                            )}
                            <InfoItem label={t('fields.quantity')}>
                                <span className="text-2xl font-semibold tabular">
                                    {item.quantity}
                                </span>
                            </InfoItem>
                            <InfoItem label={t('warehouse.stock.kind')}>
                                {t(`warehouse.stock.kinds.${item.kind}`)}
                            </InfoItem>
                            {item.customer && (
                                <InfoItem label={t('fields.customer')}>
                                    {can('customers.view') ? (
                                        <Link
                                            href={customerShow(
                                                item.customer.id,
                                            )}
                                            className="touch-hitbox font-medium text-caramel-ink underline-offset-4 hover:underline"
                                        >
                                            <bdi>{item.customer.name}</bdi>
                                        </Link>
                                    ) : (
                                        <bdi>{item.customer.name}</bdi>
                                    )}
                                </InfoItem>
                            )}
                            {item.preform && (
                                <InfoItem label={t('fields.preform')}>
                                    {can('preforms.view') ? (
                                        <Link
                                            href={preformShow(item.preform.id)}
                                            className="touch-hitbox font-medium text-caramel-ink tabular underline-offset-4 hover:underline"
                                        >
                                            #{item.preform.number}
                                        </Link>
                                    ) : (
                                        <span className="tabular">
                                            #{item.preform.number}
                                        </span>
                                    )}
                                </InfoItem>
                            )}
                            {item.reason && (
                                <InfoItem label={t('warehouse.stock.reason')}>
                                    <bdi>{item.reason}</bdi>
                                </InfoItem>
                            )}
                            {item.category && (
                                <InfoItem label={t('fields.category')}>
                                    {categoryName(item.category)}
                                </InfoItem>
                            )}
                            {(item.pieces ?? []).length > 0 && (
                                <InfoItem label={t('fields.pieces')} wide>
                                    <ul className="grid gap-1">
                                        {(item.pieces ?? []).map(
                                            (piece, index) => (
                                                <li key={piece.id ?? index}>
                                                    <bdi>
                                                        {piece.quantity} ×{' '}
                                                        {piece.name}
                                                        {piece.size_type &&
                                                            ` (${sizeName(piece.size_type)})`}
                                                        {piece.side &&
                                                            `, ${t(`production_orders.sides.${piece.side}`)}`}
                                                        {piece.length_cm !==
                                                            null &&
                                                            piece.depth_cm !==
                                                                null &&
                                                            `, ${piece.length_cm} × ${piece.depth_cm} cm`}
                                                    </bdi>
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                </InfoItem>
                            )}
                            {item.sale_price !== undefined && (
                                <InfoItem
                                    label={t('warehouse.stock.sale_price')}
                                >
                                    <Money amount={item.sale_price} />
                                </InfoItem>
                            )}
                            {item.cost_price !== undefined && (
                                <InfoItem
                                    label={t('warehouse.stock.cost_price')}
                                >
                                    <Money amount={item.cost_price} />
                                </InfoItem>
                            )}
                            <InfoItem label={t('fields.color')}>
                                {item.color && <bdi>{item.color}</bdi>}
                            </InfoItem>
                            <InfoItem label={t('fields.location')}>
                                {item.location && <bdi>{item.location}</bdi>}
                            </InfoItem>
                            <InfoItem label={t('fields.date_in')}>
                                <DateDisplay value={item.stocked_on} />
                            </InfoItem>
                            {item.status !== 'in_stock' &&
                                item.status_changed_on && (
                                    <InfoItem
                                        label={
                                            item.status === 'sold'
                                                ? t('warehouse.stock.date_sold')
                                                : t(
                                                      'warehouse.stock.date_removed',
                                                  )
                                        }
                                    >
                                        <DateDisplay
                                            value={item.status_changed_on}
                                        />
                                    </InfoItem>
                                )}
                            {item.showroom_display_item && (
                                <InfoItem
                                    label={t('warehouse.stock.from_showroom')}
                                >
                                    {can('showroom_display.view') ? (
                                        <Link
                                            href={displayItemShow(
                                                item.showroom_display_item.id,
                                            )}
                                            className="touch-hitbox font-medium text-caramel-ink underline-offset-4 hover:underline"
                                        >
                                            <bdi>
                                                {
                                                    item.showroom_display_item
                                                        .name
                                                }
                                            </bdi>
                                        </Link>
                                    ) : (
                                        <bdi>
                                            {item.showroom_display_item.name}
                                        </bdi>
                                    )}
                                </InfoItem>
                            )}
                            {item.status === 'sold' && item.sold_preform && (
                                <InfoItem label={t('fields.preform')}>
                                    {can('preforms.view') ? (
                                        <Link
                                            href={preformShow(
                                                item.sold_preform.id,
                                            )}
                                            className="touch-hitbox font-medium text-caramel-ink tabular underline-offset-4 hover:underline"
                                        >
                                            #{item.sold_preform.number}
                                        </Link>
                                    ) : (
                                        <span className="tabular">
                                            #{item.sold_preform.number}
                                        </span>
                                    )}
                                </InfoItem>
                            )}
                        </InfoCard>

                        <InfoCard
                            title={t('fields.notes')}
                            icon={NotebookText}
                            columns={1}
                        >
                            <InfoItem label={t('fields.notes')}>
                                {item.notes && <bdi>{item.notes}</bdi>}
                            </InfoItem>
                            {item.status_note && (
                                <InfoItem
                                    label={t('warehouse.stock.status_note')}
                                >
                                    <bdi>{item.status_note}</bdi>
                                </InfoItem>
                            )}
                            <InfoItem label={t('fields.created_by')}>
                                {item.created_by?.name}
                            </InfoItem>
                        </InfoCard>
                    </div>
                </div>

                <RecordTabs
                    label={item.name}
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
                                        type: 'stock_item',
                                        id: item.id,
                                    }}
                                />
                            ),
                        },
                    ]}
                />
            </PageContainer>

            {item.image && (
                <ImageLightbox
                    images={[{ image: item.image, alt: item.name }]}
                    open={viewing}
                    startIndex={0}
                    onOpenChange={setViewing}
                />
            )}
            {canUpdate && (
                <>
                    <StockItemSheet
                        open={editing}
                        onOpenChange={setEditing}
                        item={item}
                    />
                    <StockStatusDialog
                        item={item}
                        status={target}
                        onOpenChange={(open) => !open && setTarget(null)}
                    />
                    {canPutInShowroom(item, can) && (
                        <PutInShowroomDialog
                            item={item}
                            open={putting}
                            onOpenChange={setPutting}
                        />
                    )}
                    {canReturnToShowroom(item, can) && (
                        <ReturnToShowroomDialog
                            item={item}
                            open={returning}
                            onOpenChange={setReturning}
                        />
                    )}
                </>
            )}
        </>
    );
}
