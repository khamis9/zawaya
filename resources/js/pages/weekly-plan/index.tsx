import { Head, router } from '@inertiajs/react';
import {
    CalendarRange,
    ChevronLeft,
    ChevronRight,
    RefreshCw,
} from 'lucide-react';
import { useId, useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { DateInput } from '@/components/form/date-field';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PrintMenu } from '@/components/print-menu';
import type { PrintQuery } from '@/components/print-menu';
import { Button } from '@/components/ui/button';
import {
    DeliveriesSection,
    FactorySection,
    MaintenanceSection,
    MoneySection,
    SuppliersSection,
    WarehouseSection,
} from '@/components/weekly-plan/plan-sections';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { addDays, formatDate, formatDateTime, startOfWeek } from '@/lib/format';
import type { WeeklyPlan, WeeklyPlanSection } from '@/lib/weekly-plan';
import { sectionIcons, sectionTitle } from '@/lib/weekly-plan';
import { weeklyPlan as printWeeklyPlan } from '@/routes/print';
import { index, regenerate } from '@/routes/weekly-plan';

type Props = {
    /** The Monday of the week shown. */
    week_start: string;
    /** The Monday of this week. */
    current_week: string;
    plan: WeeklyPlan | null;
    /** Mondays that have a plan, newest first. */
    weeks: string[];
    sees_amounts: boolean;
    factory_view: boolean;
};

export default function WeeklyPlanIndex({
    week_start: weekStart,
    current_week: currentWeek,
    plan,
    weeks,
    sees_amounts: seesAmounts,
}: Props) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const dateId = useId();
    const [confirming, setConfirming] = useState(false);
    const [generating, setGenerating] = useState(false);
    const weekEnd = addDays(weekStart, 6);
    const sections = plan
        ? (Object.keys(plan.sections) as WeeklyPlanSection[])
        : [];
    const canGenerate = can('weekly_plan.regenerate');

    const go = (week: string) =>
        router.get(
            index.url({ query: { week } }),
            {},
            { preserveScroll: true },
        );

    const generate = () =>
        router.post(
            regenerate.url(weekStart),
            {},
            {
                preserveScroll: true,
                onStart: () => setGenerating(true),
                onFinish: () => setGenerating(false),
            },
        );

    return (
        <>
            <Head title={t('weekly_plan.title')} />

            <PageContainer className="max-w-5xl">
                <PageHeader
                    title={t('weekly_plan.title')}
                    description={t('weekly_plan.week_of', {
                        from: formatDate(weekStart),
                        to: formatDate(weekEnd),
                    })}
                    actions={
                        plan && (
                            <div className="flex flex-wrap gap-2">
                                {canGenerate && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setConfirming(true)}
                                    >
                                        <RefreshCw aria-hidden="true" />
                                        {t('weekly_plan.regenerate')}
                                    </Button>
                                )}
                                <PrintMenu
                                    actions={[
                                        {
                                            label: t('weekly_plan.print_whole'),
                                            url: (query) =>
                                                printWeeklyPlan.url(weekStart, {
                                                    query,
                                                }),
                                        },
                                        ...sections.map((section) => ({
                                            label: t(
                                                'weekly_plan.print_section',
                                                {
                                                    section: t(
                                                        sectionTitle(section),
                                                    ),
                                                },
                                            ),
                                            url: (query: PrintQuery) =>
                                                printWeeklyPlan.url(weekStart, {
                                                    query: {
                                                        ...query,
                                                        section,
                                                    },
                                                }),
                                        })),
                                    ]}
                                />
                            </div>
                        )
                    }
                />

                <div className="flex flex-wrap items-center gap-2">
                    <div className="flex items-center gap-1">
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => go(addDays(weekStart, -7))}
                            aria-label={t('weekly_plan.previous_week')}
                        >
                            <ChevronLeft
                                aria-hidden="true"
                                className="rtl:-scale-x-100"
                            />
                        </Button>
                        <Button
                            variant="outline"
                            disabled={weekStart === currentWeek}
                            onClick={() => go(currentWeek)}
                        >
                            {t('weekly_plan.this_week')}
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => go(addDays(weekStart, 7))}
                            aria-label={t('weekly_plan.next_week')}
                        >
                            <ChevronRight
                                aria-hidden="true"
                                className="rtl:-scale-x-100"
                            />
                        </Button>
                    </div>
                    <div className="w-44">
                        <label htmlFor={dateId} className="sr-only">
                            {t('weekly_plan.go_to_week')}
                        </label>
                        <DateInput
                            id={dateId}
                            value={weekStart}
                            onChange={(next) => {
                                if (next && startOfWeek(next) !== weekStart) {
                                    go(startOfWeek(next));
                                }
                            }}
                        />
                    </div>
                    {plan && (
                        <p className="text-sm text-muted-foreground">
                            {plan.generated_by
                                ? t('weekly_plan.generated_by', {
                                      date: formatDateTime(plan.generated_at),
                                      name: plan.generated_by,
                                  })
                                : t('weekly_plan.generated_on', {
                                      date: formatDateTime(plan.generated_at),
                                  })}
                        </p>
                    )}
                </div>

                {plan === null ? (
                    <EmptyState
                        icon={CalendarRange}
                        title={t('weekly_plan.empty_title')}
                        description={
                            weeks.length > 0 &&
                            weekStart < weeks[weeks.length - 1]
                                ? t('weekly_plan.empty_past')
                                : t('weekly_plan.empty_description')
                        }
                        action={
                            canGenerate && (
                                <Button
                                    type="button"
                                    onClick={generate}
                                    disabled={generating}
                                >
                                    <RefreshCw aria-hidden="true" />
                                    {t('weekly_plan.generate_now')}
                                </Button>
                            )
                        }
                    />
                ) : (
                    <>
                        {sections.length > 1 && (
                            <nav
                                aria-label={t('weekly_plan.sections_label')}
                                className="-mt-2 flex flex-wrap gap-2"
                            >
                                {sections.map((section) => {
                                    const Icon = sectionIcons[section];

                                    return (
                                        <a
                                            key={section}
                                            href={`#plan-${section}`}
                                            className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1.5 text-sm text-muted-foreground transition-colors duration-150 hover:border-primary/50 hover:text-foreground pointer-coarse:min-h-11 pointer-coarse:py-2.5"
                                        >
                                            <Icon
                                                aria-hidden="true"
                                                className="size-4"
                                            />
                                            {t(sectionTitle(section))}
                                        </a>
                                    );
                                })}
                            </nav>
                        )}

                        <div className="flex flex-col gap-6">
                            {plan.sections.factory && (
                                <FactorySection
                                    weekStart={weekStart}
                                    content={plan.sections.factory}
                                />
                            )}
                            {plan.sections.deliveries && (
                                <DeliveriesSection
                                    weekStart={weekStart}
                                    content={plan.sections.deliveries}
                                    seesAmounts={seesAmounts}
                                />
                            )}
                            {plan.sections.suppliers && (
                                <SuppliersSection
                                    weekStart={weekStart}
                                    content={plan.sections.suppliers}
                                />
                            )}
                            {plan.sections.maintenance && (
                                <MaintenanceSection
                                    weekStart={weekStart}
                                    content={plan.sections.maintenance}
                                />
                            )}
                            {plan.sections.warehouse && (
                                <WarehouseSection
                                    weekStart={weekStart}
                                    content={plan.sections.warehouse}
                                />
                            )}
                            {plan.sections.money && (
                                <MoneySection
                                    weekStart={weekStart}
                                    content={plan.sections.money}
                                />
                            )}
                        </div>
                    </>
                )}
            </PageContainer>

            <ConfirmDialog
                open={confirming}
                onOpenChange={setConfirming}
                title={t('weekly_plan.regenerate_title')}
                description={t('weekly_plan.regenerate_description')}
                confirmLabel={t('weekly_plan.regenerate')}
                onConfirm={() =>
                    new Promise<void>((resolve) =>
                        router.post(
                            regenerate.url(weekStart),
                            {},
                            { preserveScroll: true, onFinish: () => resolve() },
                        ),
                    )
                }
            />
        </>
    );
}
