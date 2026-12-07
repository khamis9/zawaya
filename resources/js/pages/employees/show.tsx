import { Head } from '@inertiajs/react';
import {
    HandCoins,
    History,
    IdCard,
    MapPin,
    Pencil,
    Phone,
} from 'lucide-react';
import { useState } from 'react';
import { ActivityTimeline } from '@/components/activity-timeline';
import { ArchivedNotice } from '@/components/archived-notice';
import { DateDisplay } from '@/components/date-display';
import { EmployeeSheet } from '@/components/employees/employee-sheet';
import { CatalogImage } from '@/components/images/catalog-image';
import { ImageLightbox } from '@/components/images/image-lightbox';
import { InfoCard, InfoItem } from '@/components/info-card';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import { RecordActions } from '@/components/record-actions';
import { RecordTabs } from '@/components/record-tabs';
import { StatusBadge } from '@/components/status-badge';
import { SupplierStatusBadge } from '@/components/suppliers/supplier-status-badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { destroy, index, restore } from '@/routes/employees';
import type { ActivityEntry, CashAdvance, Employee } from '@/types';

type EmployeeShowProps = {
    employee: Employee;
    /** Null without the cash box permission. */
    advances: CashAdvance[] | null;
    activity?: ActivityEntry[];
};

export default function EmployeeShow({
    employee,
    advances,
    activity,
}: EmployeeShowProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [editing, setEditing] = useState(false);
    const [viewing, setViewing] = useState<number | null>(null);
    const archived = employee.deleted_at !== null;
    const canManage = can('employees.manage');
    const images = employee.images ?? [];

    return (
        <>
            <Head title={employee.full_name} />

            <PageContainer>
                <PageHeader
                    breadcrumbs={[
                        { title: t('modules.employees.title'), href: index() },
                        { title: employee.full_name, href: '' },
                    ]}
                    title={employee.full_name}
                    meta={
                        archived ? (
                            <StatusBadge variant="neutral">
                                {t('status.archived')}
                            </StatusBadge>
                        ) : (
                            <SupplierStatusBadge active={employee.is_active} />
                        )
                    }
                    actions={
                        canManage && (
                            <>
                                {!archived && (
                                    <Button
                                        variant="outline"
                                        onClick={() => setEditing(true)}
                                    >
                                        <Pencil aria-hidden="true" />
                                        {t('common.edit')}
                                    </Button>
                                )}
                                <RecordActions
                                    name={employee.full_name}
                                    archived={archived}
                                    archive={destroy(employee.id)}
                                    archiveDescription={t(
                                        'employees.archive_description',
                                    )}
                                    restore={restore(employee.id)}
                                />
                            </>
                        )
                    }
                />

                {archived && <ArchivedNotice />}

                <div className="grid gap-6 lg:grid-cols-2">
                    <InfoCard
                        title={t('employees.personal_title')}
                        icon={IdCard}
                    >
                        <InfoItem label={t('fields.father_name')}>
                            {employee.father_name}
                        </InfoItem>
                        <InfoItem label={t('fields.mother_name')}>
                            {employee.mother_name}
                        </InfoItem>
                        <InfoItem label={t('fields.marital_status')}>
                            {employee.marital_status &&
                                t(
                                    `employees.marital.${employee.marital_status}`,
                                )}
                        </InfoItem>
                        <InfoItem label={t('fields.created_at')}>
                            <DateDisplay value={employee.created_at} />
                        </InfoItem>
                    </InfoCard>

                    <InfoCard title={t('customers.contact_title')} icon={Phone}>
                        <InfoItem label={t('fields.phone')}>
                            <PhoneLink phone={employee.phone} actions />
                        </InfoItem>
                        <InfoItem label={t('fields.phone_secondary')}>
                            {employee.phone_secondary && (
                                <PhoneLink
                                    phone={employee.phone_secondary}
                                    actions
                                />
                            )}
                        </InfoItem>
                        <InfoItem label={t('fields.address')} wide>
                            {employee.address}
                        </InfoItem>
                    </InfoCard>

                    <InfoCard
                        title={t('employees.work_title')}
                        icon={MapPin}
                        className="lg:col-span-2"
                    >
                        {canManage && (
                            <InfoItem label={t('fields.salary')}>
                                <Money amount={employee.salary} />
                            </InfoItem>
                        )}
                        <InfoItem label={t('fields.previous_workplace')}>
                            {employee.previous_workplace}
                        </InfoItem>
                        <InfoItem label={t('fields.notes')} wide>
                            {employee.notes}
                        </InfoItem>
                        <InfoItem label={t('fields.id_photo')} wide>
                            {images.length > 0 && (
                                <div className="flex flex-wrap gap-3">
                                    {images.map((image, position) => (
                                        <button
                                            key={image.id}
                                            type="button"
                                            onClick={() => setViewing(position)}
                                            className="size-32 overflow-hidden rounded-lg border outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                        >
                                            <CatalogImage
                                                image={image}
                                                alt={employee.full_name}
                                                className="size-full object-cover"
                                            />
                                        </button>
                                    ))}
                                </div>
                            )}
                        </InfoItem>
                    </InfoCard>
                </div>

                <RecordTabs
                    label={employee.full_name}
                    tabs={[
                        ...(advances === null
                            ? []
                            : [
                                  {
                                      value: 'advances',
                                      label: t('employees.advances.title'),
                                      icon: HandCoins,
                                      content: (
                                          <AdvancesList advances={advances} />
                                      ),
                                  },
                              ]),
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
                                        type: 'employee',
                                        id: employee.id,
                                    }}
                                />
                            ),
                        },
                    ]}
                />
            </PageContainer>

            {images.length > 0 && (
                <ImageLightbox
                    images={images.map((image) => ({
                        image,
                        alt: employee.full_name,
                    }))}
                    open={viewing !== null}
                    startIndex={viewing ?? 0}
                    onOpenChange={(open) => !open && setViewing(null)}
                />
            )}

            {canManage && (
                <EmployeeSheet
                    open={editing}
                    onOpenChange={setEditing}
                    employee={employee}
                />
            )}
        </>
    );
}

function AdvancesList({ advances }: { advances: CashAdvance[] }) {
    const { t } = useTranslation();

    if (advances.length === 0) {
        return (
            <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                {t('employees.advances.empty')}
            </p>
        );
    }

    const open = advances.reduce(
        (sum, advance) => sum + Number(advance.open),
        0,
    );

    return (
        <div className="space-y-3">
            <p className="flex justify-between gap-3 rounded-lg bg-muted px-3 py-2 text-sm">
                <span className="text-muted-foreground">
                    {t('employees.advances.open_total')}
                </span>
                <Money amount={open} className="font-semibold" />
            </p>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('fields.date')}</TableHead>
                        <TableHead className="text-end">
                            {t('fields.amount')}
                        </TableHead>
                        <TableHead className="text-end">
                            {t('employees.advances.returned')}
                        </TableHead>
                        <TableHead className="text-end">
                            {t('employees.advances.open')}
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {advances.map((advance) => (
                        <TableRow key={advance.id}>
                            <TableCell>
                                <DateDisplay value={advance.date} />
                                {advance.note && (
                                    <div className="text-xs text-muted-foreground">
                                        <bdi>{advance.note}</bdi>
                                    </div>
                                )}
                            </TableCell>
                            <TableCell className="text-end">
                                <Money amount={advance.amount} />
                            </TableCell>
                            <TableCell className="text-end">
                                <Money amount={advance.returned} />
                            </TableCell>
                            <TableCell className="text-end">
                                {Number(advance.open) > 0 ? (
                                    <Money
                                        amount={advance.open}
                                        className="font-semibold"
                                    />
                                ) : (
                                    <StatusBadge variant="success">
                                        {t('employees.advances.settled')}
                                    </StatusBadge>
                                )}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}
