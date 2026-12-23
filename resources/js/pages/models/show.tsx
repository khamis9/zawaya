import { Deferred, Head } from '@inertiajs/react';
import {
    Expand,
    History,
    NotebookText,
    Pencil,
    Plus,
    Store,
    Tag,
} from 'lucide-react';
import { useState } from 'react';
import { ActivityTimeline } from '@/components/activity-timeline';
import { ArchivedNotice } from '@/components/archived-notice';
import { EmptyState } from '@/components/empty-state';
import { CatalogImage } from '@/components/images/catalog-image';
import { ImageLightbox } from '@/components/images/image-lightbox';
import { InfoCard, InfoItem } from '@/components/info-card';
import { CardGrid } from '@/components/models/model-card';
import { ModelPrice } from '@/components/models/model-price';
import { ModelSheet } from '@/components/models/model-sheet';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { RecordActions } from '@/components/record-actions';
import { RecordTabs } from '@/components/record-tabs';
import { DisplayItemCard } from '@/components/showroom-display/display-item-card';
import { DisplayItemSheet } from '@/components/showroom-display/display-item-sheet';
import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useAuth } from '@/hooks/use-auth';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { destroy, forceDelete, index, restore } from '@/routes/models';
import type {
    ActivityEntry,
    FurnitureModel,
    ShowroomDisplayItem,
} from '@/types';

type ModelShowProps = {
    model: FurnitureModel;
    display_items?: ShowroomDisplayItem[];
    activity?: ActivityEntry[];
};

export default function ModelShow({
    model,
    display_items: displayItems,
    activity,
}: ModelShowProps) {
    const { t } = useTranslation();
    const { categoryName, sizeName, layoutOf } = useCatalog();
    const { can, hasRole, seesPrices } = useAuth();
    const [editing, setEditing] = useState(false);
    const [displaying, setDisplaying] = useState(false);
    const [viewing, setViewing] = useState(false);
    const archived = model.deleted_at !== null;
    const canSeeCost = can('models.view_cost');
    const pieces = model.pieces ?? [];
    const isLivingRoom = layoutOf(model.category) === 'living_room';
    const canDisplay =
        can('showroom_display.create') && !archived && model.is_active;

    return (
        <>
            <Head title={model.name} />

            <PageContainer>
                <PageHeader
                    breadcrumbs={[
                        { title: t('modules.models.title'), href: index() },
                        { title: model.name, href: '' },
                    ]}
                    title={model.name}
                    description={categoryName(model.category)}
                    meta={
                        archived ? (
                            <StatusBadge variant="neutral">
                                {t('status.archived')}
                            </StatusBadge>
                        ) : (
                            !model.is_active && (
                                <StatusBadge variant="neutral">
                                    {t('status.inactive')}
                                </StatusBadge>
                            )
                        )
                    }
                    actions={
                        <>
                            {canDisplay && (
                                <Button
                                    variant="outline"
                                    onClick={() => setDisplaying(true)}
                                >
                                    <Store aria-hidden="true" />
                                    {t('models.put_on_display')}
                                </Button>
                            )}
                            {!archived && can('models.update') && (
                                <Button
                                    variant="outline"
                                    onClick={() => setEditing(true)}
                                >
                                    <Pencil aria-hidden="true" />
                                    {t('common.edit')}
                                </Button>
                            )}
                            <RecordActions
                                name={model.name}
                                archived={archived}
                                archive={
                                    can('models.delete')
                                        ? destroy(model.id)
                                        : undefined
                                }
                                archiveDescription={t(
                                    'models.archive_description',
                                )}
                                restore={
                                    can('models.delete')
                                        ? restore(model.id)
                                        : undefined
                                }
                                purge={
                                    hasRole('admin')
                                        ? forceDelete(model.id)
                                        : undefined
                                }
                                purgeDescription={t(
                                    'models.delete_description',
                                )}
                            />
                        </>
                    }
                />

                {archived && <ArchivedNotice />}

                <div className="grid gap-6 lg:grid-cols-5">
                    <div className="lg:col-span-3">
                        {model.photo ? (
                            <button
                                type="button"
                                onClick={() => setViewing(true)}
                                className="group relative block w-full overflow-hidden rounded-xl border bg-card shadow-soft outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45"
                            >
                                <CatalogImage
                                    image={model.photo}
                                    alt={model.name}
                                    size="medium"
                                    eager
                                    className="aspect-[4/3]"
                                />
                                <span className="absolute end-3 bottom-3 inline-flex items-center gap-1.5 rounded-full bg-black/55 px-3 py-1.5 text-xs font-medium text-white opacity-90 transition-opacity group-hover:opacity-100">
                                    <Expand
                                        aria-hidden="true"
                                        className="size-3.5"
                                    />
                                    {t('images.view')}
                                </span>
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
                        {seesPrices && (
                            <InfoCard
                                title={t('models.prices_title')}
                                icon={Tag}
                                columns={1}
                            >
                                {model.set_retail_price !== null ? (
                                    <>
                                        <InfoItem
                                            label={`${t('models.sold_as_set')} · ${t('fields.retail_price')}`}
                                        >
                                            <Money
                                                amount={model.set_retail_price}
                                                className="text-2xl font-semibold"
                                            />
                                        </InfoItem>
                                        <InfoItem
                                            label={t('fields.wholesale_price')}
                                        >
                                            {model.set_wholesale_price !==
                                            null ? (
                                                <Money
                                                    amount={
                                                        model.set_wholesale_price
                                                    }
                                                    className="text-base font-medium"
                                                />
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    {t(
                                                        'models.wholesale_same_as_retail',
                                                    )}
                                                </span>
                                            )}
                                        </InfoItem>
                                        {canSeeCost && (
                                            <InfoItem
                                                label={t('fields.cost_price')}
                                            >
                                                {model.set_cost_price && (
                                                    <Money
                                                        amount={
                                                            model.set_cost_price
                                                        }
                                                    />
                                                )}
                                            </InfoItem>
                                        )}
                                    </>
                                ) : (
                                    <>
                                        <InfoItem
                                            label={`${t('models.price_of_pieces')} · ${t('fields.retail_price')}`}
                                        >
                                            <ModelPrice
                                                model={model}
                                                className="text-2xl font-semibold"
                                            />
                                        </InfoItem>
                                        <InfoItem
                                            label={t('fields.wholesale_price')}
                                        >
                                            <ModelPrice
                                                model={model}
                                                type="wholesale"
                                                className="text-base font-medium"
                                            />
                                        </InfoItem>
                                    </>
                                )}
                            </InfoCard>
                        )}

                        <InfoCard
                            title={t('fields.description')}
                            icon={NotebookText}
                            columns={1}
                        >
                            <InfoItem label={t('fields.category')}>
                                {categoryName(model.category)}
                            </InfoItem>
                            <InfoItem label={t('fields.notes')}>
                                {model.description}
                            </InfoItem>
                        </InfoCard>
                    </div>
                </div>

                <section className="space-y-3">
                    <h2 className="text-sm font-semibold text-foreground">
                        {t('models.pieces_title')}
                    </h2>
                    {pieces.length > 0 ? (
                        <div className="overflow-hidden rounded-xl border bg-card shadow-soft">
                            <Table aria-label={t('models.pieces_title')}>
                                <TableHeader>
                                    <TableRow className="hover:bg-transparent">
                                        <TableHead>
                                            {t('fields.piece_name')}
                                        </TableHead>
                                        {isLivingRoom && (
                                            <TableHead>
                                                {t('fields.size_type')}
                                            </TableHead>
                                        )}
                                        {seesPrices && (
                                            <>
                                                <TableHead className="text-end">
                                                    {t('fields.retail_price')}
                                                </TableHead>
                                                <TableHead className="text-end">
                                                    {t(
                                                        'fields.wholesale_price',
                                                    )}
                                                </TableHead>
                                            </>
                                        )}
                                        {canSeeCost && (
                                            <TableHead className="text-end">
                                                {t('fields.cost_price')}
                                            </TableHead>
                                        )}
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {pieces.map((piece) => (
                                        <TableRow key={piece.id}>
                                            <TableCell className="font-medium">
                                                <bdi>{piece.name}</bdi>
                                            </TableCell>
                                            {isLivingRoom && (
                                                <TableCell>
                                                    {piece.size_type && (
                                                        <Badge variant="outline">
                                                            {sizeName(
                                                                piece.size_type,
                                                            )}
                                                        </Badge>
                                                    )}
                                                </TableCell>
                                            )}
                                            {seesPrices && (
                                                <>
                                                    <TableCell className="text-end">
                                                        <Money
                                                            amount={
                                                                piece.retail_price
                                                            }
                                                        />
                                                    </TableCell>
                                                    <TableCell className="text-end text-muted-foreground">
                                                        {piece.wholesale_price !==
                                                        null ? (
                                                            <Money
                                                                amount={
                                                                    piece.wholesale_price
                                                                }
                                                            />
                                                        ) : (
                                                            <span className="text-xs">
                                                                {t(
                                                                    'models.wholesale_same_as_retail',
                                                                )}
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                </>
                                            )}
                                            {canSeeCost && (
                                                <TableCell className="text-end text-muted-foreground">
                                                    <Money
                                                        amount={
                                                            piece.cost_price
                                                        }
                                                    />
                                                </TableCell>
                                            )}
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    ) : (
                        <p className="rounded-xl border bg-card px-4 py-3 text-sm text-muted-foreground">
                            {t('models.no_pieces')}
                        </p>
                    )}
                </section>

                <RecordTabs
                    label={model.name}
                    tabs={[
                        ...(can('showroom_display.view')
                            ? [
                                  {
                                      value: 'display',
                                      label: t('models.tabs.display'),
                                      icon: Store,
                                      content: (
                                          <Deferred
                                              data="display_items"
                                              fallback={
                                                  <CardGrid
                                                      label={t(
                                                          'models.tabs.display',
                                                      )}
                                                  >
                                                      {[0, 1, 2].map((key) => (
                                                          <li key={key}>
                                                              <Skeleton className="aspect-[4/3] rounded-xl" />
                                                          </li>
                                                      ))}
                                                  </CardGrid>
                                              }
                                          >
                                              {displayItems &&
                                              displayItems.length > 0 ? (
                                                  <CardGrid
                                                      label={t(
                                                          'models.tabs.display',
                                                      )}
                                                  >
                                                      {displayItems.map(
                                                          (item) => (
                                                              <li key={item.id}>
                                                                  <DisplayItemCard
                                                                      item={
                                                                          item
                                                                      }
                                                                  />
                                                              </li>
                                                          ),
                                                      )}
                                                  </CardGrid>
                                              ) : (
                                                  <EmptyState
                                                      icon={Store}
                                                      title={t(
                                                          'models.display_empty',
                                                      )}
                                                      className="py-10"
                                                      action={
                                                          canDisplay && (
                                                              <Button
                                                                  onClick={() =>
                                                                      setDisplaying(
                                                                          true,
                                                                      )
                                                                  }
                                                              >
                                                                  <Plus aria-hidden="true" />
                                                                  {t(
                                                                      'models.put_on_display',
                                                                  )}
                                                              </Button>
                                                          )
                                                      }
                                                  />
                                              )}
                                          </Deferred>
                                      ),
                                  },
                              ]
                            : []),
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
                                    record={{ type: 'model', id: model.id }}
                                />
                            ),
                        },
                    ]}
                />
            </PageContainer>

            {model.photo && (
                <ImageLightbox
                    images={[{ image: model.photo, alt: model.name }]}
                    open={viewing}
                    onOpenChange={setViewing}
                />
            )}
            {can('models.update') && (
                <ModelSheet
                    open={editing}
                    onOpenChange={setEditing}
                    model={model}
                />
            )}
            {canDisplay && (
                <DisplayItemSheet
                    open={displaying}
                    onOpenChange={setDisplaying}
                    model={model}
                />
            )}
        </>
    );
}
