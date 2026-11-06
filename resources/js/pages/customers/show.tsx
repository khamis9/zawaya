import { Head } from '@inertiajs/react';
import {
    BookUser,
    History,
    MapPin,
    NotebookText,
    Pencil,
    Phone,
    ReceiptText,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import { ActivityTimeline } from '@/components/activity-timeline';
import { ArchivedNotice } from '@/components/archived-notice';
import { CustomerSheet } from '@/components/customers/customer-sheet';
import { CustomerTypeBadge } from '@/components/customers/customer-type-badge';
import { DateDisplay } from '@/components/date-display';
import { InfoCard, InfoItem } from '@/components/info-card';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import { RecordActions } from '@/components/record-actions';
import { RecordTabs } from '@/components/record-tabs';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { destroy, forceDelete, index, restore } from '@/routes/customers';
import type { ActivityEntry, Customer } from '@/types';

type CustomerShowProps = {
    customer: Customer;
    activity?: ActivityEntry[];
};

export default function CustomerShow({
    customer,
    activity,
}: CustomerShowProps) {
    const { t } = useTranslation();
    const { can, hasRole } = useAuth();
    const [editing, setEditing] = useState(false);
    const archived = customer.deleted_at !== null;

    return (
        <>
            <Head title={customer.name} />

            <PageContainer>
                <PageHeader
                    breadcrumbs={[
                        { title: t('modules.customers.title'), href: index() },
                        { title: customer.name, href: '' },
                    ]}
                    title={customer.name}
                    description={customer.company_name ?? undefined}
                    meta={
                        <>
                            <CustomerTypeBadge type={customer.type} />
                            {archived && (
                                <StatusBadge variant="neutral">
                                    {t('status.archived')}
                                </StatusBadge>
                            )}
                        </>
                    }
                    actions={
                        <>
                            {!archived && can('customers.update') && (
                                <Button
                                    variant="outline"
                                    onClick={() => setEditing(true)}
                                >
                                    <Pencil aria-hidden="true" />
                                    {t('common.edit')}
                                </Button>
                            )}
                            <RecordActions
                                name={customer.name}
                                archived={archived}
                                archive={
                                    can('customers.delete')
                                        ? destroy(customer.id)
                                        : undefined
                                }
                                archiveDescription={t(
                                    'customers.archive_description',
                                )}
                                restore={
                                    can('customers.delete')
                                        ? restore(customer.id)
                                        : undefined
                                }
                                purge={
                                    hasRole('admin')
                                        ? forceDelete(customer.id)
                                        : undefined
                                }
                                purgeDescription={t(
                                    'customers.delete_description',
                                )}
                            />
                        </>
                    }
                />

                {archived && <ArchivedNotice />}

                <div className="grid gap-6 lg:grid-cols-2">
                    <InfoCard title={t('customers.contact_title')} icon={Phone}>
                        <InfoItem label={t('fields.phone')}>
                            <PhoneLink phone={customer.phone} actions />
                        </InfoItem>
                        <InfoItem label={t('fields.phone_secondary')}>
                            {customer.phone_secondary && (
                                <PhoneLink
                                    phone={customer.phone_secondary}
                                    actions
                                />
                            )}
                        </InfoItem>
                        {customer.company_name && (
                            <InfoItem label={t('fields.company_name')} wide>
                                {customer.company_name}
                            </InfoItem>
                        )}
                    </InfoCard>

                    <InfoCard title={t('fields.address')} icon={MapPin}>
                        <InfoItem label={t('fields.area')}>
                            {customer.area?.name}
                        </InfoItem>
                        <InfoItem label={t('fields.floor')}>
                            {customer.floor}
                        </InfoItem>
                        <InfoItem label={t('fields.address')} wide>
                            {customer.address}
                        </InfoItem>
                    </InfoCard>

                    <InfoCard
                        title={t('common.details')}
                        icon={NotebookText}
                        className="lg:col-span-2"
                    >
                        <InfoItem label={t('fields.customer_type')}>
                            {t(`customers.types.${customer.type}`)}
                        </InfoItem>
                        <InfoItem label={t('fields.created_at')}>
                            <DateDisplay value={customer.created_at} />
                        </InfoItem>
                        <InfoItem label={t('fields.created_by')}>
                            {customer.created_by?.name}
                        </InfoItem>
                        <InfoItem label={t('fields.notes')} wide>
                            {customer.notes}
                        </InfoItem>
                    </InfoCard>
                </div>

                <RecordTabs
                    label={customer.name}
                    tabs={[
                        {
                            value: 'preforms',
                            label: t('modules.preforms.title'),
                            icon: ReceiptText,
                            comingWith: 'modules.preforms.title',
                        },
                        {
                            value: 'account',
                            label: t('customers.tabs.account'),
                            icon: BookUser,
                            comingWith: 'modules.customer_accounts.title',
                        },
                        {
                            value: 'maintenance',
                            label: t('modules.maintenance.title'),
                            icon: Wrench,
                            comingWith: 'modules.maintenance.title',
                        },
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
                                        type: 'customer',
                                        id: customer.id,
                                    }}
                                />
                            ),
                        },
                    ]}
                />
            </PageContainer>

            {can('customers.update') && (
                <CustomerSheet
                    open={editing}
                    onOpenChange={setEditing}
                    customer={customer}
                />
            )}
        </>
    );
}
