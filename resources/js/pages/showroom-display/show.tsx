import { Head, Link } from '@inertiajs/react';
import {
    ArchiveRestore,
    BadgeCheck,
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
import type { LightboxImage } from '@/components/images/image-lightbox';
import { InfoCard, InfoItem } from '@/components/info-card';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { RecordActions } from '@/components/record-actions';
import { RecordTabs } from '@/components/record-tabs';
import { DisplayItemSheet } from '@/components/showroom-display/display-item-sheet';
import { DisplayStatusBadge } from '@/components/showroom-display/display-status-badge';
import { DisplayStatusDialog } from '@/components/showroom-display/display-status-dialog';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { QuantityMark } from '@/components/showroom-display/quantity-mark';
import { displayedSummary, displayItemName } from '@/lib/catalog';
import { show as customerShow } from '@/routes/customers';
import { show as modelShow } from '@/routes/models';
import { show as preformShow } from '@/routes/preforms';
import {
    destroy,
    forceDelete,
    index,
    restore,
} from '@/routes/showroom-display';
import { show as stockShow } from '@/routes/warehouse/stock';
import type {
    ActivityEntry,
    DisplayStatus,
    FurnitureModel,
    ShowroomDisplayItem,
} from '@/types';

type DisplayItemShowProps = {
    item: ShowroomDisplayItem;
    /** Null for a supplier's item. */
    model: FurnitureModel | null;
    activity?: ActivityEntry[];
};

export default function DisplayItemShow({
    item,
    model,
    activity,
}: DisplayItemShowProps) {
    const { t } = useTranslation();
    const { can, hasRole } = useAuth();
    const [editing, setEditing] = useState(false);
    const [target, setTarget] = useState<DisplayStatus | null>(null);
    const [viewing, setViewing] = useState<number | null>(null);
    const archived = item.deleted_at !== null;
    const canUpdate = can('showroom_display.update') && !archived;
    const name = displayItemName(item);

    // The item's own photo first, then the model's.
    const photos: LightboxImage[] = [
        ...(item.photo
            ? [
                  {
                      image: item.photo,
                      alt: item.color ? `${name}, ${item.color}` : name,
                  },
              ]
            : []),
        ...(model?.photo
            ? [
                  {
                      image: model.photo,
                      alt: name,
                      caption: t('images.model_photo'),
                  },
              ]
            : []),
    ];

    return (
        <>
            <Head title={name} />

            <PageContainer>
                <PageHeader
                    breadcrumbs={[
                        {
                            title: t('modules.showroom_display.title'),
                            href: index(),
                        },
                        { title: name, href: '' },
                    ]}
                    title={name}
                    description={item.color ?? undefined}
                    meta={
                        <>
                            <DisplayStatusBadge
                                status={item.status}
                                saleChannel={item.sale_channel}
                                archived={archived}
                            />
                            <QuantityMark item={item} />
                        </>
                    }
                    actions={
                        <>
                            {canUpdate && item.status === 'on_display' && (
                                <>
                                    <Button onClick={() => setTarget('sold')}>
                                        <BadgeCheck aria-hidden="true" />
                                        {t('showroom_display.mark_sold')}
                                    </Button>
                                    <Button
                                        variant="outline"
                                        onClick={() => setTarget('removed')}
                                    >
                                        <PackageMinus aria-hidden="true" />
                                        {t('showroom_display.mark_removed')}
                                    </Button>
                                </>
                            )}
                            {canUpdate && item.status !== 'on_display' && (
                                <Button
                                    variant="outline"
                                    onClick={() => setTarget('on_display')}
                                >
                                    <ArchiveRestore aria-hidden="true" />
                                    {t('showroom_display.put_back')}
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
                                name={name}
                                archived={archived}
                                archive={
                                    can('showroom_display.delete')
                                        ? destroy(item.id)
                                        : undefined
                                }
                                archiveDescription={t(
                                    'showroom_display.archive_description',
                                )}
                                restore={
                                    can('showroom_display.delete')
                                        ? restore(item.id)
                                        : undefined
                                }
                                purge={
                                    hasRole('admin')
                                        ? forceDelete(item.id)
                                        : undefined
                                }
                                purgeDescription={t(
                                    'showroom_display.delete_description',
                                )}
                            />
                        </>
                    }
                />

                {archived && <ArchivedNotice />}

                <div className="grid gap-6 lg:grid-cols-5">
                    <div className="space-y-3 lg:col-span-3">
                        {item.image ? (
                            <button
                                type="button"
                                onClick={() => setViewing(0)}
                                className="group relative block w-full overflow-hidden rounded-xl border bg-card shadow-soft outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45"
                            >
                                <CatalogImage
                                    image={item.image}
                                    alt={photos[0]?.alt ?? name}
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
                        {photos.length > 1 && (
                            <ul className="flex gap-2">
                                {photos.map((photo, position) => (
                                    <li key={photo.image.id}>
                                        <button
                                            type="button"
                                            onClick={() => setViewing(position)}
                                            className="block overflow-hidden rounded-lg border outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45"
                                            aria-label={`${t('images.view')}: ${photo.caption ?? photo.alt}`}
                                        >
                                            <CatalogImage
                                                image={photo.image}
                                                alt=""
                                                className="h-16 w-20"
                                            />
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <div className="flex flex-col gap-6 lg:col-span-2">
                        <InfoCard
                            title={t('common.details')}
                            icon={Store}
                            columns={1}
                        >
                            {model ? (
                                <InfoItem label={t('fields.model')}>
                                    <Link
                                        href={modelShow(model.id)}
                                        className="touch-hitbox font-medium text-caramel-ink underline-offset-4 hover:underline"
                                    >
                                        {name}
                                    </Link>
                                    {model.deleted_at && (
                                        <span className="ms-2 text-xs text-muted-foreground">
                                            {t(
                                                'showroom_display.model_archived',
                                            )}
                                        </span>
                                    )}
                                </InfoItem>
                            ) : (
                                item.supplier_item && (
                                    <InfoItem label={t('fields.supplier')}>
                                        <bdi>
                                            {item.supplier_item.supplier.name}
                                        </bdi>
                                    </InfoItem>
                                )
                            )}
                            <InfoItem label={t('fields.displayed')}>
                                <bdi>{displayedSummary(item, t)}</bdi>
                            </InfoItem>
                            <InfoItem label={t('fields.color')}>
                                {item.color}
                            </InfoItem>
                            {item.price !== undefined && (
                                <InfoItem label={t('fields.display_price')}>
                                    <Money
                                        amount={item.price}
                                        className="text-2xl font-semibold"
                                    />
                                </InfoItem>
                            )}
                            <InfoItem label={t('fields.displayed_on')}>
                                <DateDisplay value={item.displayed_on} />
                            </InfoItem>
                            {item.status !== 'on_display' &&
                                item.status_changed_on && (
                                    <InfoItem
                                        label={
                                            item.status === 'sold'
                                                ? t(
                                                      'showroom_display.date_sold',
                                                  )
                                                : t(
                                                      'showroom_display.date_removed',
                                                  )
                                        }
                                    >
                                        <DateDisplay
                                            value={item.status_changed_on}
                                        />
                                    </InfoItem>
                                )}
                            {item.status === 'sold' && (
                                <>
                                    <InfoItem
                                        label={t('showroom_display.sold_to')}
                                    >
                                        {item.sold_customer &&
                                            (can('customers.view') ? (
                                                <Link
                                                    href={customerShow(
                                                        item.sold_customer.id,
                                                    )}
                                                    className="touch-hitbox font-medium text-caramel-ink underline-offset-4 hover:underline"
                                                >
                                                    <bdi>
                                                        {
                                                            item.sold_customer
                                                                .name
                                                        }
                                                    </bdi>
                                                </Link>
                                            ) : (
                                                <bdi>
                                                    {item.sold_customer.name}
                                                </bdi>
                                            ))}
                                    </InfoItem>
                                    {item.sold_preform && (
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
                                </>
                            )}
                            {item.status === 'removed' && item.stock_item && (
                                <InfoItem
                                    label={t('showroom_display.stock_item')}
                                >
                                    {can('warehouse.view') ? (
                                        <Link
                                            href={stockShow(item.stock_item.id)}
                                            className="touch-hitbox font-medium text-caramel-ink underline-offset-4 hover:underline"
                                        >
                                            <bdi>{item.stock_item.name}</bdi>
                                        </Link>
                                    ) : (
                                        <bdi>{item.stock_item.name}</bdi>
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
                                {item.notes}
                            </InfoItem>
                            <InfoItem label={t('fields.created_by')}>
                                {item.created_by?.name}
                            </InfoItem>
                        </InfoCard>
                    </div>
                </div>

                <RecordTabs
                    label={name}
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
                                        type: 'display_item',
                                        id: item.id,
                                    }}
                                />
                            ),
                        },
                    ]}
                />
            </PageContainer>

            {photos.length > 0 && (
                <ImageLightbox
                    images={photos}
                    open={viewing !== null}
                    startIndex={viewing ?? 0}
                    onOpenChange={(open) => !open && setViewing(null)}
                />
            )}
            {canUpdate && (
                <>
                    <DisplayItemSheet
                        open={editing}
                        onOpenChange={setEditing}
                        item={item}
                        model={model}
                    />
                    <DisplayStatusDialog
                        item={item}
                        status={target}
                        onOpenChange={(open) => !open && setTarget(null)}
                    />
                </>
            )}
        </>
    );
}
