import { Deferred, Head, Link } from '@inertiajs/react';
import {
    BookUser,
    History,
    MapPin,
    NotebookText,
    Pencil,
    Phone,
    Plus,
    ReceiptText,
    Store,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import { ActivityTimeline } from '@/components/activity-timeline';
import { ArchivedNotice } from '@/components/archived-notice';
import { AccountView } from '@/components/customer-accounts/account-view';
import { CustomerSheet } from '@/components/customers/customer-sheet';
import { CustomerTypeBadge } from '@/components/customers/customer-type-badge';
import { DateDisplay } from '@/components/date-display';
import { EmptyState } from '@/components/empty-state';
import { InfoCard, InfoItem } from '@/components/info-card';
import { MaintenanceRequestsTab } from '@/components/maintenance/maintenance-requests-tab';
import { ShowroomPurchasesTab } from '@/components/customers/showroom-purchases-tab';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import { RemainingAmount } from '@/components/preforms/remaining-amount';
import { RecordActions } from '@/components/record-actions';
import { RecordTabs } from '@/components/record-tabs';
import type { RecordTab } from '@/components/record-tabs';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { destroy, forceDelete, index, restore } from '@/routes/customers';
import {
    create as createPreform,
    show as preformShow,
} from '@/routes/preforms';
import type {
    ActivityEntry,
    Customer,
    CustomerAccount,
    MaintenanceRequest,
    Preform,
    ShowroomDisplayItem,
} from '@/types';

type CustomerShowProps = {
    customer: Customer;
    preforms?: Preform[];
    /** After-sales requests; sent to people with maintenance.view. */
    maintenance?: MaintenanceRequest[];
    /** Display pieces bought off the showroom floor; sent to people with showroom_display.view. */
    display_items?: ShowroomDisplayItem[];
    activity?: ActivityEntry[];
    /** Only sent to people with customer_accounts.view. */
    account?: CustomerAccount;
};

function CustomerPreforms({
    customer,
    preforms,
}: {
    customer: Customer;
    preforms: Preform[] | undefined;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const newButton = can('preforms.create') &&
        customer.deleted_at === null && (
            <Button asChild variant="outline">
                <Link
                    href={createPreform({ query: { customer: customer.id } })}
                >
                    <Plus aria-hidden="true" />
                    {t('preforms.new')}
                </Link>
            </Button>
        );

    return (
        <section className="rounded-xl border bg-card p-5 shadow-soft sm:p-6">
            <Deferred
                data="preforms"
                fallback={<Skeleton className="h-16 w-full" />}
            >
                {preforms && preforms.length > 0 ? (
                    <div className="space-y-4">
                        {newButton}
                        <ul className="divide-y">
                            {preforms.map((preform) => (
                                <li
                                    key={preform.id}
                                    className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3 first:pt-0 last:pb-0"
                                >
                                    <Link
                                        href={preformShow(preform.id)}
                                        className="touch-hitbox font-semibold tabular underline-offset-4 hover:underline"
                                    >
                                        #{preform.number}
                                    </Link>
                                    <StatusBadge status={preform.status} />
                                    <DateDisplay
                                        value={preform.delivery_date}
                                        className="text-sm text-muted-foreground"
                                    />
                                    <span className="ms-auto flex items-center gap-3">
                                        <Money
                                            amount={preform.total}
                                            className="font-medium"
                                        />
                                        <RemainingAmount preform={preform} />
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                ) : (
                    <EmptyState
                        variant="plain"
                        icon={ReceiptText}
                        title={t('preforms.customer_empty')}
                        action={newButton}
                        className="py-8"
                    />
                )}
            </Deferred>
        </section>
    );
}

export default function CustomerShow({
    customer,
    preforms,
    maintenance,
    display_items,
    activity,
    account,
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
                        ...(can('preforms.view')
                            ? ([
                                  {
                                      value: 'preforms',
                                      label: t('modules.preforms.title'),
                                      icon: ReceiptText,
                                      content: (
                                          <CustomerPreforms
                                              customer={customer}
                                              preforms={preforms}
                                          />
                                      ),
                                  },
                              ] satisfies RecordTab[])
                            : []),
                        ...(can('customer_accounts.view')
                            ? ([
                                  {
                                      value: 'account',
                                      label: t('customers.tabs.account'),
                                      icon: BookUser,
                                      content: (
                                          <Deferred
                                              data="account"
                                              fallback={
                                                  <Skeleton className="h-40 w-full rounded-xl" />
                                              }
                                          >
                                              {account ? (
                                                  <AccountView
                                                      customerId={customer.id}
                                                      account={account}
                                                  />
                                              ) : (
                                                  <Skeleton className="h-40 w-full rounded-xl" />
                                              )}
                                          </Deferred>
                                      ),
                                  },
                              ] satisfies RecordTab[])
                            : []),
                        ...(can('maintenance.view')
                            ? ([
                                  {
                                      value: 'maintenance',
                                      label: t('modules.maintenance.title'),
                                      icon: Wrench,
                                      content: (
                                          <MaintenanceRequestsTab
                                              requests={maintenance}
                                              customer={customer}
                                              canAdd={!archived}
                                          />
                                      ),
                                  },
                              ] satisfies RecordTab[])
                            : []),
                        ...(can('showroom_display.view')
                            ? ([
                                  {
                                      value: 'showroom',
                                      label: t('customers.tabs.showroom'),
                                      icon: Store,
                                      content: (
                                          <ShowroomPurchasesTab
                                              items={display_items}
                                          />
                                      ),
                                  },
                              ] satisfies RecordTab[])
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
