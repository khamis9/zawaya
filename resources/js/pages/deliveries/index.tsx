import { Head, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, TriangleAlert } from 'lucide-react';
import { useId, useState } from 'react';
import { DeliveryDayColumn } from '@/components/deliveries/delivery-day';
import type { DraggedDelivery } from '@/components/deliveries/delivery-day';
import { DeliveryDialog } from '@/components/deliveries/delivery-dialogs';
import type { DeliveryDialogKind } from '@/components/deliveries/delivery-dialogs';
import { DateInput } from '@/components/form/date-field';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PrintMenu } from '@/components/print-menu';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useTranslation } from '@/hooks/use-translation';
import { addDays, formatDate, startOfWeek } from '@/lib/format';
import { deliverySheet } from '@/routes/print';
import { index, reorder } from '@/routes/deliveries';
import type { Delivery, DeliveryDay } from '@/types';

type DeliveriesIndexProps = {
    /** The day shown, or any day of the week shown. yyyy-MM-dd */
    date: string;
    view: 'day' | 'week';
    today: string;
    days: DeliveryDay[];
    overdue: { count: number; oldest: string | null };
    shows_amounts: boolean;
};

const ISO = /^\d{4}-\d{2}-\d{2}$/;

export default function DeliveriesIndex({
    date,
    view,
    today,
    days,
    overdue,
    shows_amounts: showsAmounts,
}: DeliveriesIndexProps) {
    const { t } = useTranslation();
    const dateId = useId();
    const [dragged, setDragged] = useState<DraggedDelivery>(null);
    const [dialog, setDialog] = useState<{
        kind: DeliveryDialogKind;
        delivery: Delivery;
    } | null>(null);

    const step = view === 'week' ? 7 : 1;
    const first = days[0]?.date ?? date;
    const last = days[days.length - 1]?.date ?? date;

    const go = (next: { date?: string; view?: 'day' | 'week' }): void => {
        router.get(
            index.url(),
            { date: next.date ?? date, view: next.view ?? view },
            {
                preserveState: true,
                preserveScroll: true,
                only: ['days', 'date', 'view', 'today', 'overdue'],
            },
        );
    };

    const reorderDay = (day: DeliveryDay, ids: number[]): void => {
        router
            .optimistic<{ days: DeliveryDay[] }>((props) => ({
                days: props.days.map((current) =>
                    current.date === day.date
                        ? {
                              ...current,
                              deliveries: ids.flatMap((id) =>
                                  current.deliveries.filter(
                                      (delivery) => delivery.id === id,
                                  ),
                              ),
                          }
                        : current,
                ),
            }))
            .put(
                reorder.url(),
                { date: day.date, ids },
                { preserveScroll: true, preserveState: true, only: ['days'] },
            );
    };

    return (
        <>
            <Head title={t('modules.deliveries.title')} />

            <PageContainer className="max-w-7xl">
                <PageHeader
                    title={t('modules.deliveries.title')}
                    description={t('modules.deliveries.description')}
                    actions={
                        <PrintMenu
                            amounts={showsAmounts}
                            actions={[
                                {
                                    label: t('print.delivery_sheet'),
                                    url: (query) =>
                                        deliverySheet.url({
                                            query: { date, ...query },
                                        }),
                                },
                            ]}
                        />
                    }
                />

                <div className="flex flex-wrap items-center gap-2">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        size="lg"
                        value={view}
                        onValueChange={(next) =>
                            (next === 'day' || next === 'week') &&
                            next !== view &&
                            go({ view: next })
                        }
                        aria-label={t('deliveries.view_label')}
                    >
                        <ToggleGroupItem value="day">
                            {t('deliveries.view_day')}
                        </ToggleGroupItem>
                        <ToggleGroupItem value="week">
                            {t('deliveries.view_week')}
                        </ToggleGroupItem>
                    </ToggleGroup>

                    <div className="flex items-center gap-1">
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() =>
                                go({
                                    date: addDays(
                                        view === 'week' ? first : date,
                                        -step,
                                    ),
                                })
                            }
                            aria-label={t(
                                view === 'week'
                                    ? 'deliveries.previous_week'
                                    : 'deliveries.previous_day',
                            )}
                        >
                            <ChevronLeft
                                aria-hidden="true"
                                className="rtl:-scale-x-100"
                            />
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => go({ date: today })}
                        >
                            {t('deliveries.today')}
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() =>
                                go({
                                    date: addDays(
                                        view === 'week' ? first : date,
                                        step,
                                    ),
                                })
                            }
                            aria-label={t(
                                view === 'week'
                                    ? 'deliveries.next_week'
                                    : 'deliveries.next_day',
                            )}
                        >
                            <ChevronRight
                                aria-hidden="true"
                                className="rtl:-scale-x-100"
                            />
                        </Button>
                    </div>

                    <div className="w-44">
                        <label htmlFor={dateId} className="sr-only">
                            {t('deliveries.go_to_date')}
                        </label>
                        <DateInput
                            id={dateId}
                            value={date}
                            onChange={(next) =>
                                next !== null &&
                                ISO.test(next) &&
                                next !== date &&
                                go({
                                    date:
                                        view === 'week'
                                            ? startOfWeek(next)
                                            : next,
                                })
                            }
                        />
                    </div>

                    {view === 'week' && (
                        <p className="text-sm text-muted-foreground tabular">
                            {t('deliveries.week_of', {
                                from: formatDate(first),
                                to: formatDate(last),
                            })}
                        </p>
                    )}
                </div>

                {overdue.count > 0 && overdue.oldest && (
                    <div
                        role="status"
                        className="flex flex-wrap items-center gap-3 rounded-xl border border-warning/25 bg-warning-soft px-4 py-3 text-sm text-warning"
                    >
                        <TriangleAlert
                            aria-hidden="true"
                            className="size-4 shrink-0"
                        />
                        <p className="min-w-0 flex-1">
                            <span className="font-semibold">
                                {t('deliveries.overdue', {
                                    count: overdue.count,
                                })}
                            </span>
                            <span className="block font-normal">
                                {t('deliveries.overdue_hint')}
                            </span>
                        </p>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                go({
                                    date: overdue.oldest ?? date,
                                    view: 'day',
                                })
                            }
                        >
                            {t('deliveries.go_to_oldest')}
                        </Button>
                    </div>
                )}

                <div
                    className={
                        view === 'week'
                            ? 'grid items-start gap-x-4 gap-y-8 xl:grid-cols-7'
                            : 'max-w-3xl'
                    }
                >
                    {days.map((day) => (
                        <DeliveryDayColumn
                            key={day.date}
                            day={day}
                            today={today}
                            compact={view === 'week'}
                            dragged={dragged}
                            onDragChange={setDragged}
                            onReorder={reorderDay}
                            onAction={(kind, delivery) =>
                                setDialog({ kind, delivery })
                            }
                        />
                    ))}
                </div>
            </PageContainer>

            <DeliveryDialog
                kind={dialog?.kind ?? null}
                delivery={dialog?.delivery ?? null}
                onClose={() => setDialog(null)}
            />
        </>
    );
}
