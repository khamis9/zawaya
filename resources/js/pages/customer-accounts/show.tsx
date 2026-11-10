import { Head, Link } from '@inertiajs/react';
import { AccountView } from '@/components/customer-accounts/account-view';
import { CustomerTypeBadge } from '@/components/customers/customer-type-badge';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import { StatusBadge } from '@/components/status-badge';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { index } from '@/routes/customer-accounts';
import { show as customerShow } from '@/routes/customers';
import type { Customer, CustomerAccount } from '@/types';

type CustomerAccountShowProps = {
    customer: Customer;
    account: CustomerAccount;
};

export default function CustomerAccountShow({
    customer,
    account,
}: CustomerAccountShowProps) {
    const { t } = useTranslation();
    const { can } = useAuth();

    return (
        <>
            <Head
                title={`${t('customer_accounts.singular')} · ${customer.name}`}
            />

            <PageContainer>
                <PageHeader
                    breadcrumbs={[
                        {
                            title: t('modules.customer_accounts.title'),
                            href: index(),
                        },
                        { title: customer.name, href: '' },
                    ]}
                    title={customer.name}
                    meta={
                        <>
                            <CustomerTypeBadge type={customer.type} />
                            {customer.deleted_at && (
                                <StatusBadge variant="neutral">
                                    {t('status.archived')}
                                </StatusBadge>
                            )}
                        </>
                    }
                    description={
                        <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <PhoneLink phone={customer.phone} />
                            {customer.area?.name && (
                                <bdi>{customer.area.name}</bdi>
                            )}
                            {can('customers.view') && (
                                <Link
                                    href={customerShow(customer.id)}
                                    className="touch-hitbox font-medium text-caramel-ink underline-offset-4 hover:underline"
                                >
                                    {t('customer_accounts.open_customer')}
                                </Link>
                            )}
                        </span>
                    }
                />

                <AccountView customerId={customer.id} account={account} />
            </PageContainer>
        </>
    );
}
