import { Head, Link } from '@inertiajs/react';
import { Pencil, ReceiptText, TrendingUp, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { ActivityTimeline } from '@/components/activity-timeline';
import { DateDisplay } from '@/components/date-display';
import { InfoCard, InfoItem } from '@/components/info-card';
import { LineSummaryList } from '@/components/line-summary';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { LineCostDialog } from '@/components/profits/line-cost-dialog';
import { Percent, ProfitAmount } from '@/components/profits/profit-figures';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { show as customerShow } from '@/routes/customers';
import { show as preformShow } from '@/routes/preforms';
import { index } from '@/routes/profits';
import { show as supplierOrderShow } from '@/routes/supplier-orders';
import type { ActivityEntry, PreformProfit, ProfitLine } from '@/types';

type ProfitShowProps = {
    preform: PreformProfit;
    can_edit_cost: boolean;
    activity?: ActivityEntry[];
};

export default function ProfitShow({
    preform,
    can_edit_cost: canEdit,
    activity,
}: ProfitShowProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [editing, setEditing] = useState<ProfitLine | null>(null);
    const name = `#${preform.number}`;

    return (
        <>
            <Head title={`${t('modules.profits.title')} ${name}`} />

            <PageContainer>
                <PageHeader
                    breadcrumbs={[
                        { title: t('modules.profits.title'), href: index() },
                        { title: name, href: '' },
                    ]}
                    title={t('profits.show_title', { number: name })}
                    meta={
                        <>
                            <StatusBadge
                                status={
                                    preform.status as
                                        | 'active'
                                        | 'pending'
                                        | 'archived'
                                }
                            />
                            {preform.missing_cost && (
                                <StatusBadge variant="warning">
                                    {t('profits.missing_cost')}
                                </StatusBadge>
                            )}
                        </>
                    }
                    actions={
                        can('preforms.view') && (
                            <Button asChild variant="outline">
                                <Link href={preformShow(preform.id)}>
                                    <ReceiptText aria-hidden="true" />
                                    {t('profits.open_preform')}
                                </Link>
                            </Button>
                        )
                    }
                />

                <InfoCard title={t('profits.totals')} icon={TrendingUp}>
                    <InfoItem label={t('fields.customer')}>
                        {can('customers.view') ? (
                            <Link
                                href={customerShow(preform.customer.id)}
                                className="touch-hitbox font-medium text-caramel-ink underline-offset-4 hover:underline"
                            >
                                <bdi>{preform.customer.name}</bdi>
                            </Link>
                        ) : (
                            <bdi>{preform.customer.name}</bdi>
                        )}
                    </InfoItem>
                    <InfoItem label={t('fields.order_date')}>
                        <DateDisplay value={preform.order_date} />
                    </InfoItem>
                    <InfoItem label={t('fields.seller')}>
                        {preform.seller && <bdi>{preform.seller}</bdi>}
                    </InfoItem>
                    <InfoItem label={t('fields.subtotal')}>
                        <Money amount={preform.subtotal} />
                    </InfoItem>
                    <InfoItem label={t('fields.discount')}>
                        <Money amount={preform.discount} />
                    </InfoItem>
                    <InfoItem label={t('profits.sales')}>
                        <Money amount={preform.total} />
                    </InfoItem>
                    <InfoItem label={t('profits.cost')}>
                        <Money amount={preform.cost} />
                    </InfoItem>
                    <InfoItem label={t('profits.profit')}>
                        <span className="flex flex-wrap items-baseline gap-x-2 text-lg font-semibold">
                            <ProfitAmount amount={preform.profit} />
                            <Percent
                                value={preform.percent}
                                className="text-sm text-muted-foreground"
                            />
                        </span>
                    </InfoItem>
                </InfoCard>

                <section className="space-y-3">
                    <h2 className="text-sm font-semibold text-foreground">
                        {t('profits.lines')}
                    </h2>
                    {!canEdit && (
                        <p className="text-sm text-muted-foreground">
                            {t('profits.read_only')}
                        </p>
                    )}
                    <ul className="space-y-3">
                        {preform.lines.map((line) => (
                            <LineCard
                                key={line.id}
                                line={line}
                                onEdit={
                                    canEdit && line.has_own_cost
                                        ? () => setEditing(line)
                                        : undefined
                                }
                            />
                        ))}
                    </ul>
                    {preform.other_supplier_costs && (
                        <OtherSupplierCosts
                            costs={preform.other_supplier_costs}
                        />
                    )}
                </section>

                <ActivityTimeline
                    entries={activity}
                    description={t('profits.activity_description')}
                    record={{ type: 'preform', id: preform.id }}
                />
            </PageContainer>

            <LineCostDialog
                preformId={preform.id}
                line={editing}
                onClose={() => setEditing(null)}
            />
        </>
    );
}

function OtherSupplierCosts({
    costs,
}: {
    costs: NonNullable<PreformProfit['other_supplier_costs']>;
}) {
    const { t } = useTranslation();

    return (
        <div className="space-y-2 rounded-xl border bg-card p-4 shadow-soft sm:p-5">
            <div className="flex flex-wrap items-baseline justify-between gap-3">
                <h3 className="text-sm font-semibold">
                    {t('profits.other_supplier_costs')}
                </h3>
                <span className="font-semibold">
                    <Money amount={costs.amount} />
                </span>
            </div>
            <p className="text-xs text-muted-foreground">
                {t('profits.other_supplier_hint')}
            </p>
            <div className="space-y-0.5">
                {costs.orders.map((order) => (
                    <SupplierOrderNote key={order.order_id} order={order} />
                ))}
            </div>
        </div>
    );
}

/** A supplier order behind a cost: its number, supplier and amount. */
function SupplierOrderNote({
    order,
}: {
    order: {
        order_id: number;
        supplier: string | null;
        amount: string;
        unpriced: boolean;
    };
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const label = (
        <>
            <span dir="ltr" className="tabular">
                #{order.order_id}
            </span>{' '}
            <bdi>{order.supplier}</bdi>
        </>
    );

    return (
        <Note>
            {can('supplier_orders.view') ? (
                <Link
                    href={supplierOrderShow(order.order_id)}
                    className="touch-hitbox text-caramel-ink underline-offset-4 hover:underline"
                >
                    {label}
                </Link>
            ) : (
                label
            )}
            {': '}
            {order.unpriced ? (
                <span className="text-warning">{t('profits.unpriced')}</span>
            ) : (
                <Money amount={order.amount} />
            )}
        </Note>
    );
}

function LineCard({ line, onEdit }: { line: ProfitLine; onEdit?: () => void }) {
    const { t } = useTranslation();

    return (
        <li className="space-y-4 rounded-xl border bg-card p-4 shadow-soft sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 space-y-1">
                    <LineSummaryList lines={[line.summary]} />
                    <p className="text-xs text-muted-foreground">
                        {t('fields.made_by')}:{' '}
                        {t(`preforms.sources.${line.source}`)}
                    </p>
                </div>
                {onEdit && (
                    <Button variant="outline" size="sm" onClick={onEdit}>
                        <Pencil aria-hidden="true" />
                        {t('profits.edit_cost')}
                    </Button>
                )}
            </div>

            {line.source === 'factory' && line.supplier_orders.length > 0 && (
                <p className="flex items-start gap-1.5 rounded-lg bg-warning-soft p-2 text-sm text-warning">
                    <TriangleAlert
                        aria-hidden="true"
                        className="mt-0.5 size-4 shrink-0"
                    />
                    {t('preforms.source_warning.supplier_order')}
                </p>
            )}

            <dl className="grid grid-cols-2 gap-x-4 gap-y-3 text-sm md:grid-cols-4">
                <Figure label={t('profits.sale')}>
                    <Money amount={line.sale} />
                </Figure>
                <Figure label={t('profits.discount_share')}>
                    <Money amount={line.discount_share} />
                </Figure>
                <Figure label={t('profits.net')}>
                    <Money amount={line.net} />
                </Figure>
                {line.has_own_cost && (
                    <Figure label={t('profits.own_cost')}>
                        {line.own_cost !== null && (
                            <Money amount={line.own_cost} />
                        )}
                        {line.cost_source && line.own_cost !== null && (
                            <Note>
                                {t(`profits.sources.${line.cost_source}`)}
                            </Note>
                        )}
                        {line.own_cost === null && (
                            <Note warning>
                                {line.source === 'mixed'
                                    ? t('profits.enter_factory_part')
                                    : t('profits.missing_cost')}
                            </Note>
                        )}
                        {line.cost_incomplete && (
                            <Note warning>{t('profits.incomplete')}</Note>
                        )}
                        {line.cost_stale && (
                            <Note warning>{t('profits.stale')}</Note>
                        )}
                    </Figure>
                )}
                {line.has_supplier_cost && (
                    <Figure label={t('profits.supplier_cost')}>
                        {line.supplier_cost !== null &&
                            line.supplier_orders.length > 0 && (
                                <Money amount={line.supplier_cost} />
                            )}
                        {line.supplier_orders.map((order) => (
                            <SupplierOrderNote
                                key={order.line_id}
                                order={order}
                            />
                        ))}
                        {line.supplier_orders.length === 0 && (
                            <Note warning>
                                {t('profits.no_supplier_order')}
                            </Note>
                        )}
                    </Figure>
                )}
                <Figure label={t('profits.cost')}>
                    <Money amount={line.cost} />
                </Figure>
                <Figure label={t('profits.profit')}>
                    <span className="flex flex-wrap items-baseline gap-x-2 font-semibold">
                        <ProfitAmount amount={line.profit} />
                        <Percent
                            value={line.percent}
                            className="text-xs text-muted-foreground"
                        />
                    </span>
                </Figure>
            </dl>
        </li>
    );
}

function Figure({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="min-w-0 space-y-0.5">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="space-y-0.5">{children}</dd>
        </div>
    );
}

function Note({
    warning = false,
    children,
}: {
    warning?: boolean;
    children: React.ReactNode;
}) {
    return (
        <span
            className={
                warning
                    ? 'block text-xs text-warning'
                    : 'block text-xs text-muted-foreground'
            }
        >
            {children}
        </span>
    );
}
