import { Deferred, Link } from '@inertiajs/react';
import { Plus, Wrench } from 'lucide-react';
import { useState } from 'react';
import { DateDisplay } from '@/components/date-display';
import { EmptyState } from '@/components/empty-state';
import { MaintenanceSheet } from '@/components/maintenance/maintenance-sheet';
import { MaintenanceStatusBadge } from '@/components/maintenance/maintenance-status-badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { show } from '@/routes/maintenance';
import type { Customer, MaintenanceRequest, PreformOption } from '@/types';

/**
 * The Maintenance tab of a customer or a preform: their after-sales requests,
 * newest first, and "New request" (maintenance.create) with the customer, and
 * the preform when there is one, already filled in.
 */
export function MaintenanceRequestsTab({
    requests,
    customer,
    preform,
    canAdd,
}: {
    /** The deferred `maintenance` prop. */
    requests: MaintenanceRequest[] | undefined;
    customer: Customer;
    /** Set on a preform's page. */
    preform?: PreformOption;
    /** False when the customer or preform can't take new requests. */
    canAdd: boolean;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [creating, setCreating] = useState(false);
    const allowed = canAdd && can('maintenance.create');

    const newButton = allowed && (
        <Button variant="outline" onClick={() => setCreating(true)}>
            <Plus aria-hidden="true" />
            {t('maintenance.new')}
        </Button>
    );

    return (
        <section className="rounded-xl border bg-card p-5 shadow-soft sm:p-6">
            <Deferred
                data="maintenance"
                fallback={<Skeleton className="h-16 w-full" />}
            >
                {requests && requests.length > 0 ? (
                    <div className="space-y-4">
                        {newButton}
                        <ul className="divide-y">
                            {requests.map((request) => (
                                <li
                                    key={request.id}
                                    className="flex flex-wrap items-start gap-x-4 gap-y-2 py-3 first:pt-0 last:pb-0"
                                >
                                    <div className="min-w-48 flex-1 space-y-1">
                                        <Link
                                            href={show(request.id)}
                                            className="touch-hitbox line-clamp-2 font-medium text-foreground underline-offset-4 hover:underline"
                                        >
                                            <bdi>{request.details}</bdi>
                                        </Link>
                                        <p className="flex flex-wrap gap-x-3 text-xs text-muted-foreground">
                                            <span>
                                                {t('fields.request_date')}:{' '}
                                                <DateDisplay
                                                    value={request.requested_on}
                                                />
                                            </span>
                                            {request.visit_on && (
                                                <span>
                                                    {t('fields.visit_date')}:{' '}
                                                    <DateDisplay
                                                        value={request.visit_on}
                                                    />
                                                </span>
                                            )}
                                            {!preform && request.preform && (
                                                <span className="tabular">
                                                    #{request.preform.number}
                                                </span>
                                            )}
                                        </p>
                                    </div>
                                    <MaintenanceStatusBadge
                                        status={request.status}
                                        archived={request.deleted_at !== null}
                                    />
                                </li>
                            ))}
                        </ul>
                    </div>
                ) : (
                    <EmptyState
                        variant="plain"
                        icon={Wrench}
                        title={t('maintenance.tab_empty')}
                        action={newButton}
                        className="py-8"
                    />
                )}
            </Deferred>

            {allowed && (
                <MaintenanceSheet
                    open={creating}
                    onOpenChange={setCreating}
                    customer={customer}
                    preform={preform ?? null}
                />
            )}
        </section>
    );
}
