import { Head } from '@inertiajs/react';
import {
    History,
    Boxes,
    MapPin,
    NotebookText,
    PackageSearch,
    Pencil,
    Phone,
    Scale,
} from 'lucide-react';
import { useState } from 'react';
import { ActivityTimeline } from '@/components/activity-timeline';
import { ArchivedNotice } from '@/components/archived-notice';
import { DateDisplay } from '@/components/date-display';
import { InfoCard, InfoItem } from '@/components/info-card';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import { RecordActions } from '@/components/record-actions';
import { RecordTabs } from '@/components/record-tabs';
import { StatusBadge } from '@/components/status-badge';
import { CategoryList } from '@/components/suppliers/category-list';
import { SupplierSheet } from '@/components/suppliers/supplier-sheet';
import { SupplierStatusBadge } from '@/components/suppliers/supplier-status-badge';
import { SupplierAccountView } from '@/components/supplier-orders/supplier-account-view';
import { SupplierItemsTab } from '@/components/supplier-items/supplier-items-tab';
import { SupplierOrdersTab } from '@/components/supplier-orders/supplier-orders-tab';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { destroy, forceDelete, index, restore } from '@/routes/suppliers';
import type {
    ActivityEntry,
    Supplier,
    SupplierAccount,
    SupplierItem,
} from '@/types';

type SupplierShowProps = {
    supplier: Supplier;
    /** Orders, payments and the ledger; only sent with supplier_orders.view. */
    account: SupplierAccount | null;
    /** Their catalog; null without supplier_items.view. */
    items: SupplierItem[] | null;
    activity?: ActivityEntry[];
};

export default function SupplierShow({
    supplier,
    account,
    items,
    activity,
}: SupplierShowProps) {
    const { t } = useTranslation();
    const { can, hasRole } = useAuth();
    const [editing, setEditing] = useState(false);
    const archived = supplier.deleted_at !== null;

    return (
        <>
            <Head title={supplier.name} />

            <PageContainer>
                <PageHeader
                    breadcrumbs={[
                        { title: t('modules.suppliers.title'), href: index() },
                        { title: supplier.name, href: '' },
                    ]}
                    title={supplier.name}
                    description={supplier.contact_person ?? undefined}
                    meta={
                        archived ? (
                            <StatusBadge variant="neutral">
                                {t('status.archived')}
                            </StatusBadge>
                        ) : (
                            <SupplierStatusBadge active={supplier.is_active} />
                        )
                    }
                    actions={
                        <>
                            {!archived && can('suppliers.update') && (
                                <Button
                                    variant="outline"
                                    onClick={() => setEditing(true)}
                                >
                                    <Pencil aria-hidden="true" />
                                    {t('common.edit')}
                                </Button>
                            )}
                            <RecordActions
                                name={supplier.name}
                                archived={archived}
                                archive={
                                    can('suppliers.delete')
                                        ? destroy(supplier.id)
                                        : undefined
                                }
                                archiveDescription={t(
                                    'suppliers.archive_description',
                                )}
                                restore={
                                    can('suppliers.delete')
                                        ? restore(supplier.id)
                                        : undefined
                                }
                                purge={
                                    hasRole('admin')
                                        ? forceDelete(supplier.id)
                                        : undefined
                                }
                                purgeDescription={t(
                                    'suppliers.delete_description',
                                )}
                            />
                        </>
                    }
                />

                {archived && <ArchivedNotice />}

                <div className="grid gap-6 lg:grid-cols-2">
                    <InfoCard title={t('customers.contact_title')} icon={Phone}>
                        <InfoItem label={t('fields.contact_person')}>
                            {supplier.contact_person}
                        </InfoItem>
                        <InfoItem label={t('fields.phone')}>
                            <PhoneLink phone={supplier.phone} actions />
                        </InfoItem>
                        <InfoItem label={t('fields.phone_secondary')}>
                            {supplier.phone_secondary && (
                                <PhoneLink
                                    phone={supplier.phone_secondary}
                                    actions
                                />
                            )}
                        </InfoItem>
                    </InfoCard>

                    <InfoCard title={t('fields.address')} icon={MapPin}>
                        <InfoItem label={t('fields.area')}>
                            {supplier.area?.name}
                        </InfoItem>
                        <InfoItem label={t('fields.address')} wide>
                            {supplier.address}
                        </InfoItem>
                    </InfoCard>

                    <InfoCard
                        title={t('common.details')}
                        icon={NotebookText}
                        className="lg:col-span-2"
                    >
                        <InfoItem label={t('suppliers.supplies_title')} wide>
                            <CategoryList
                                categories={supplier.categories}
                                note={supplier.categories_note}
                            />
                        </InfoItem>
                        <InfoItem label={t('fields.created_at')}>
                            <DateDisplay value={supplier.created_at} />
                        </InfoItem>
                        <InfoItem label={t('fields.created_by')}>
                            {supplier.created_by?.name}
                        </InfoItem>
                        <InfoItem label={t('fields.notes')} wide>
                            {supplier.notes}
                        </InfoItem>
                    </InfoCard>
                </div>

                <RecordTabs
                    label={supplier.name}
                    tabs={[
                        ...(account
                            ? [
                                  {
                                      value: 'orders',
                                      label: t('modules.supplier_orders.title'),
                                      icon: PackageSearch,
                                      content: (
                                          <SupplierOrdersTab
                                              supplier={supplier}
                                              orders={account.orders}
                                          />
                                      ),
                                  },
                                  {
                                      value: 'balance',
                                      label: t('suppliers.tabs.balance'),
                                      icon: Scale,
                                      content: (
                                          <SupplierAccountView
                                              supplierId={supplier.id}
                                              account={account}
                                          />
                                      ),
                                  },
                              ]
                            : []),
                        ...(items
                            ? [
                                  {
                                      value: 'items',
                                      label: t('modules.supplier_items.title'),
                                      icon: Boxes,
                                      content: (
                                          <SupplierItemsTab
                                              supplier={supplier}
                                              items={items}
                                          />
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
                                    record={{
                                        type: 'supplier',
                                        id: supplier.id,
                                    }}
                                />
                            ),
                        },
                    ]}
                />
            </PageContainer>

            {can('suppliers.update') && (
                <SupplierSheet
                    open={editing}
                    onOpenChange={setEditing}
                    supplier={supplier}
                />
            )}
        </>
    );
}
