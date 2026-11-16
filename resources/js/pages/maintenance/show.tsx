import { Head, Link } from '@inertiajs/react';
import {
    Ban,
    CalendarCheck,
    CalendarClock,
    CheckCheck,
    History,
    MapPin,
    NotebookText,
    Pencil,
    RotateCcw,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import { ActivityTimeline } from '@/components/activity-timeline';
import { ArchivedNotice } from '@/components/archived-notice';
import { DateDisplay } from '@/components/date-display';
import { CatalogImage } from '@/components/images/catalog-image';
import { ImageLightbox } from '@/components/images/image-lightbox';
import { InfoCard, InfoItem } from '@/components/info-card';
import { MaintenanceSheet } from '@/components/maintenance/maintenance-sheet';
import { MaintenanceStatusBadge } from '@/components/maintenance/maintenance-status-badge';
import { MaintenanceStatusDialog } from '@/components/maintenance/maintenance-status-dialog';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import { RecordActions } from '@/components/record-actions';
import { RecordTabs } from '@/components/record-tabs';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { formatDate } from '@/lib/format';
import { show as customerShow } from '@/routes/customers';
import { destroy, forceDelete, index, restore } from '@/routes/maintenance';
import { show as preformShow } from '@/routes/preforms';
import type {
    ActivityEntry,
    MaintenanceRequest,
    MaintenanceStatus,
} from '@/types';

type MaintenanceShowProps = {
    maintenance: MaintenanceRequest;
    activity?: ActivityEntry[];
};

export default function MaintenanceShow({
    maintenance: request,
    activity,
}: MaintenanceShowProps) {
    const { t } = useTranslation();
    const { can, hasRole } = useAuth();
    const [editing, setEditing] = useState(false);
    const [target, setTarget] = useState<MaintenanceStatus | null>(null);
    const [viewing, setViewing] = useState<number | null>(null);
    const archived = request.deleted_at !== null;
    const canUpdate = can('maintenance.update') && !archived;
    const { customer, preform } = request;
    const name = customer?.name ?? '';
    const images = request.images ?? [];

    return (
        <>
            <Head title={name} />

            <PageContainer>
                <PageHeader
                    breadcrumbs={[
                        {
                            title: t('modules.maintenance.title'),
                            href: index(),
                        },
                        { title: name, href: '' },
                    ]}
                    title={name}
                    description={t('maintenance.request_from', {
                        date: formatDate(request.requested_on),
                    })}
                    meta={
                        <MaintenanceStatusBadge
                            status={request.status}
                            archived={archived}
                        />
                    }
                    actions={
                        <>
                            {canUpdate && request.status === 'open' && (
                                <Button onClick={() => setTarget('scheduled')}>
                                    <CalendarClock aria-hidden="true" />
                                    {t('maintenance.schedule.action')}
                                </Button>
                            )}
                            {canUpdate && request.editable && (
                                <Button
                                    variant={
                                        request.status === 'open'
                                            ? 'outline'
                                            : 'default'
                                    }
                                    onClick={() => setTarget('done')}
                                >
                                    <CheckCheck aria-hidden="true" />
                                    {t('maintenance.done.action')}
                                </Button>
                            )}
                            {canUpdate && !request.editable && (
                                <Button
                                    variant="outline"
                                    onClick={() => setTarget('open')}
                                >
                                    <RotateCcw aria-hidden="true" />
                                    {t('maintenance.reopen.action')}
                                </Button>
                            )}
                            {canUpdate && request.editable && (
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
                                    can('maintenance.delete')
                                        ? destroy(request.id)
                                        : undefined
                                }
                                archiveDescription={t(
                                    'maintenance.archive_description',
                                )}
                                restore={
                                    can('maintenance.delete')
                                        ? restore(request.id)
                                        : undefined
                                }
                                purge={
                                    hasRole('admin')
                                        ? forceDelete(request.id)
                                        : undefined
                                }
                                purgeDescription={t(
                                    'maintenance.delete_description',
                                )}
                            >
                                {canUpdate &&
                                    request.status === 'scheduled' && (
                                        <DropdownMenuItem
                                            onSelect={() =>
                                                setTarget('scheduled')
                                            }
                                        >
                                            <CalendarCheck aria-hidden="true" />
                                            {t('maintenance.schedule.change')}
                                        </DropdownMenuItem>
                                    )}
                                {canUpdate && request.editable && (
                                    <DropdownMenuItem
                                        variant="destructive"
                                        onSelect={() => setTarget('cancelled')}
                                    >
                                        <Ban aria-hidden="true" />
                                        {t('maintenance.cancel.action')}
                                    </DropdownMenuItem>
                                )}
                            </RecordActions>
                        </>
                    }
                />

                {archived && <ArchivedNotice />}

                {request.status === 'cancelled' && request.cancel_reason && (
                    <div
                        role="status"
                        className="space-y-1 rounded-xl border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger"
                    >
                        <p className="font-semibold">
                            {t('maintenance.cancelled_notice')}
                        </p>
                        <p className="whitespace-pre-line">
                            <bdi>{request.cancel_reason}</bdi>
                        </p>
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-2">
                    <InfoCard title={t('fields.customer')} icon={MapPin}>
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
                            {customer?.phone && (
                                <PhoneLink phone={customer.phone} actions />
                            )}
                        </InfoItem>
                        <InfoItem label={t('fields.area')}>
                            {customer?.area && <bdi>{customer.area}</bdi>}
                        </InfoItem>
                        <InfoItem label={t('fields.floor')}>
                            {customer?.floor}
                        </InfoItem>
                        <InfoItem label={t('fields.address')} wide>
                            {customer?.address && <bdi>{customer.address}</bdi>}
                        </InfoItem>
                    </InfoCard>

                    <InfoCard title={t('common.details')} icon={Wrench}>
                        <InfoItem label={t('fields.request_date')}>
                            <DateDisplay value={request.requested_on} />
                        </InfoItem>
                        <InfoItem label={t('fields.visit_date')}>
                            {request.visit_on && (
                                <DateDisplay
                                    value={request.visit_on}
                                    className="font-semibold"
                                />
                            )}
                        </InfoItem>
                        <InfoItem label={t('fields.handled_by')}>
                            {request.handled_by && (
                                <bdi>{request.handled_by}</bdi>
                            )}
                        </InfoItem>
                        <InfoItem label={t('maintenance.original_preform')}>
                            {preform &&
                                (can('preforms.view') ? (
                                    <Link
                                        href={preformShow(preform.id)}
                                        className="touch-hitbox font-medium text-caramel-ink tabular underline-offset-4 hover:underline"
                                    >
                                        #{preform.number}
                                    </Link>
                                ) : (
                                    <span className="tabular">
                                        #{preform.number}
                                    </span>
                                ))}
                        </InfoItem>
                        {request.status === 'done' && (
                            <>
                                <InfoItem label={t('fields.completed_on')}>
                                    {request.completed_on && (
                                        <DateDisplay
                                            value={request.completed_on}
                                        />
                                    )}
                                </InfoItem>
                                <InfoItem
                                    label={t('fields.resolution_note')}
                                    wide
                                >
                                    {request.resolution_note && (
                                        <bdi className="whitespace-pre-line">
                                            {request.resolution_note}
                                        </bdi>
                                    )}
                                </InfoItem>
                            </>
                        )}
                        <InfoItem label={t('fields.created_by')}>
                            {request.created_by?.name}
                        </InfoItem>
                    </InfoCard>

                    <InfoCard
                        title={t('fields.details')}
                        icon={NotebookText}
                        className="lg:col-span-2"
                    >
                        <InfoItem label={t('fields.details')} wide>
                            <bdi className="whitespace-pre-line">
                                {request.details}
                            </bdi>
                        </InfoItem>
                    </InfoCard>
                </div>

                {images.length > 0 && (
                    <section className="space-y-3 rounded-xl border bg-card p-5 shadow-soft sm:p-6">
                        <h2 className="text-sm font-semibold">
                            {t('fields.images')}
                        </h2>
                        <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-6">
                            {images.map((image, position) => (
                                <li key={image.id}>
                                    <button
                                        type="button"
                                        onClick={() => setViewing(position)}
                                        aria-label={`${t('images.view')}: ${name}`}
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
                    </section>
                )}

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
                                        type: 'maintenance',
                                        id: request.id,
                                    }}
                                />
                            ),
                        },
                    ]}
                />
            </PageContainer>

            {images.length > 0 && (
                <ImageLightbox
                    images={images.map((image) => ({ image, alt: name }))}
                    open={viewing !== null}
                    startIndex={viewing ?? 0}
                    onOpenChange={(open) => !open && setViewing(null)}
                />
            )}
            {canUpdate && (
                <>
                    <MaintenanceSheet
                        open={editing}
                        onOpenChange={setEditing}
                        request={request}
                    />
                    <MaintenanceStatusDialog
                        request={request}
                        status={target}
                        onOpenChange={(open) => !open && setTarget(null)}
                    />
                </>
            )}
        </>
    );
}
