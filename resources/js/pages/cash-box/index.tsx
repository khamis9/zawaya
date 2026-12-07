import { Head, Link, router } from '@inertiajs/react';
import {
    Ban,
    Coins,
    HandCoins,
    Landmark,
    Printer,
    Smartphone,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import {
    CloseDayDialog,
    ReopenDayDialog,
} from '@/components/cash-box/close-day-dialog';
import {
    CashEntryDialog,
    VoidEntryDialog,
} from '@/components/cash-box/cash-entry-dialog';
import { DateRangeFilter } from '@/components/data-table/date-range-filter';
import { DateInput } from '@/components/form/date-field';
import { DateDisplay } from '@/components/date-display';
import { StatCard } from '@/components/dashboard/stat-card';
import { EmptyState } from '@/components/empty-state';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useIsIos } from '@/hooks/use-is-ios';
import { useTranslation } from '@/hooks/use-translation';
import { formatDate, formatMoney, todayIsoDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index } from '@/routes/cash-box';
import { cashReport } from '@/routes/print';
import type {
    CashAdvance,
    CashBoxClosing,
    CashBoxEntryType,
    CashBoxRow,
} from '@/types';

type Filters = {
    from: string | null;
    to: string | null;
    direction: string | null;
    method: string | null;
    type: string | null;
    employee: number | null;
};

type CashBoxIndexProps = {
    balances: {
        cash: string;
        whish: string;
        total: string;
        open_advances: string;
    };
    rows: CashBoxRow[];
    filters: Filters;
    pagination: { page: number; last_page: number; total: number };
    type_filters: string[];
    can_manage: boolean;
    categories: string[];
    opening_exists: boolean;
    employees: { id: number; name: string }[];
    open_advances: CashAdvance[];
    closings: CashBoxClosing[];
    unclosed_day: string | null;
    today: string;
    is_admin: boolean;
};

const ALL = 'all';

export default function CashBoxIndex({
    balances,
    rows,
    filters,
    pagination,
    type_filters: typeFilters,
    can_manage: canManage,
    categories,
    opening_exists: openingExists,
    employees,
    open_advances: openAdvances,
    closings,
    unclosed_day: unclosedDay,
    today,
    is_admin: isAdmin,
}: CashBoxIndexProps) {
    const { t } = useTranslation();
    const isIos = useIsIos();
    const [adding, setAdding] = useState<CashBoxEntryType | null>(null);
    const [voiding, setVoiding] = useState<CashBoxRow | null>(null);
    const [closingDay, setClosingDay] = useState<string | null>(null);
    const [reopening, setReopening] = useState<CashBoxClosing | null>(null);
    const [reportDate, setReportDate] = useState<string | null>(today);

    const visit = (changes: Partial<Filters> & { page?: number }) => {
        const next = { ...filters, ...changes };
        const query = Object.fromEntries(
            Object.entries(next).filter(
                ([, value]) => value !== null && value !== '',
            ),
        );

        router.get(index.url(), query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const validReport =
        reportDate !== null && /^\d{4}-\d{2}-\d{2}$/.test(reportDate);
    const hasFilters = Object.values(filters).some((value) => value !== null);
    const buttons: { type: CashBoxEntryType; primary?: boolean }[] = [
        { type: 'expense', primary: true },
        { type: 'advance' },
        { type: 'advance_return' },
        { type: 'deposit' },
        ...(openingExists ? [] : [{ type: 'opening_balance' as const }]),
        { type: 'adjustment' },
    ];

    const typeLabel = (type: string) =>
        t(`cash_box.types.${type}` as 'cash_box.types.expense');

    return (
        <>
            <Head title={t('modules.cash_box.title')} />

            <PageContainer>
                <PageHeader
                    title={t('modules.cash_box.title')}
                    description={t('modules.cash_box.description')}
                    actions={
                        canManage && (
                            <>
                                {buttons.map(({ type, primary }) => (
                                    <Button
                                        key={type}
                                        variant={
                                            primary ? 'default' : 'outline'
                                        }
                                        onClick={() => setAdding(type)}
                                    >
                                        {typeLabel(type)}
                                    </Button>
                                ))}
                                <Button
                                    variant="outline"
                                    onClick={() => setClosingDay(today)}
                                >
                                    {t('cash_box.closing.close_day')}
                                </Button>
                            </>
                        )
                    }
                />

                {unclosedDay && (
                    <div
                        role="alert"
                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-warning/40 bg-warning-soft px-4 py-3 text-sm text-warning"
                    >
                        <span>
                            {t('cash_box.closing.unclosed', {
                                date: formatDate(unclosedDay),
                            })}
                        </span>
                        {canManage && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => setClosingDay(unclosedDay)}
                            >
                                {t('cash_box.closing.close_it')}
                            </Button>
                        )}
                    </div>
                )}

                <ul className="flex flex-wrap gap-4">
                    <StatCard
                        label={t('cash_box.balance_cash')}
                        hint={t('cash_box.balance_cash_hint')}
                        icon={Wallet}
                        value={formatMoney(balances.cash)}
                        isMoney
                    />
                    <StatCard
                        label={t('cash_box.balance_whish')}
                        hint={t('cash_box.balance_whish_hint')}
                        icon={Smartphone}
                        value={formatMoney(balances.whish)}
                        isMoney
                    />
                    <StatCard
                        label={t('cash_box.balance_total')}
                        hint={t('cash_box.balance_total_hint')}
                        icon={Landmark}
                        value={formatMoney(balances.total)}
                        isMoney
                    />
                    <StatCard
                        label={t('cash_box.open_advances')}
                        hint={t('cash_box.open_advances_hint')}
                        icon={HandCoins}
                        value={formatMoney(balances.open_advances)}
                        isMoney
                    />
                </ul>

                <div className="flex flex-wrap items-center gap-2">
                    <span className="text-sm text-muted-foreground">
                        {t('cash_box.closing.report_date')}
                    </span>
                    <DateInput
                        value={reportDate}
                        onChange={setReportDate}
                        max={today}
                        className="w-44"
                    />
                    {validReport ? (
                        <Button variant="outline" asChild>
                            <a
                                href={withPdfOnIos(
                                    cashReport.url(reportDate as string),
                                    isIos,
                                )}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer aria-hidden="true" />
                                {t('cash_box.closing.print_report')}
                            </a>
                        </Button>
                    ) : (
                        <Button variant="outline" disabled>
                            <Printer aria-hidden="true" />
                            {t('cash_box.closing.print_report')}
                        </Button>
                    )}
                </div>

                <Tabs defaultValue="movements" className="space-y-4">
                    <TabsList>
                        <TabsTrigger value="movements">
                            {t('cash_box.closing.tabs.movements')}
                        </TabsTrigger>
                        <TabsTrigger value="days">
                            {t('cash_box.closing.tabs.days')}
                        </TabsTrigger>
                    </TabsList>
                    <TabsContent value="movements" className="space-y-4">
                        <div className="flex flex-wrap items-center gap-2">
                            <DateRangeFilter
                                label={t('cash_box.filters.dates')}
                                from={filters.from}
                                to={filters.to}
                                onChange={(from, to) =>
                                    visit({ from, to, page: 1 })
                                }
                            />
                            <FilterSelect
                                label={t('cash_box.filters.direction')}
                                value={filters.direction}
                                options={[
                                    { value: 'in', label: t('cash_box.in') },
                                    { value: 'out', label: t('cash_box.out') },
                                ]}
                                onChange={(direction) =>
                                    visit({ direction, page: 1 })
                                }
                            />
                            <FilterSelect
                                label={t('cash_box.filters.method')}
                                value={filters.method}
                                options={(['cash', 'whish'] as const).map(
                                    (value) => ({
                                        value,
                                        label: t(`preforms.methods.${value}`),
                                    }),
                                )}
                                onChange={(method) =>
                                    visit({ method, page: 1 })
                                }
                            />
                            <FilterSelect
                                label={t('cash_box.filters.type')}
                                value={filters.type}
                                options={typeFilters.map((value) => ({
                                    value,
                                    label: typeLabel(value),
                                }))}
                                onChange={(type) => visit({ type, page: 1 })}
                            />
                            <FilterSelect
                                label={t('cash_box.filters.employee')}
                                value={
                                    filters.employee === null
                                        ? null
                                        : String(filters.employee)
                                }
                                options={employees.map((employee) => ({
                                    value: String(employee.id),
                                    label: employee.name,
                                }))}
                                onChange={(employee) =>
                                    visit({
                                        employee:
                                            employee === null
                                                ? null
                                                : Number(employee),
                                        page: 1,
                                    })
                                }
                            />
                            {hasFilters && (
                                <Button
                                    variant="ghost"
                                    onClick={() =>
                                        router.get(
                                            index.url(),
                                            {},
                                            { replace: true },
                                        )
                                    }
                                >
                                    {t('table.clear_filters')}
                                </Button>
                            )}
                        </div>

                        {rows.length === 0 ? (
                            <EmptyState
                                icon={Coins}
                                title={t('cash_box.empty_title')}
                                description={t('cash_box.empty_description')}
                            />
                        ) : (
                            <div className="space-y-3">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>
                                                {t('fields.date')}
                                            </TableHead>
                                            <TableHead>
                                                {t('cash_box.fields.type')}
                                            </TableHead>
                                            <TableHead>
                                                {t('cash_box.fields.party')}
                                            </TableHead>
                                            <TableHead>
                                                {t('fields.payment_method')}
                                            </TableHead>
                                            <TableHead className="text-end">
                                                {t('cash_box.in')}
                                            </TableHead>
                                            <TableHead className="text-end">
                                                {t('cash_box.out')}
                                            </TableHead>
                                            <TableHead>
                                                <span className="sr-only">
                                                    {t('common.actions')}
                                                </span>
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {rows.map((row) => (
                                            <TableRow
                                                key={row.key}
                                                className={cn(
                                                    row.voided &&
                                                        'text-muted-foreground',
                                                )}
                                            >
                                                <TableCell>
                                                    <DateDisplay
                                                        value={row.date}
                                                    />
                                                </TableCell>
                                                <TableCell>
                                                    <div className="space-y-1">
                                                        <span
                                                            className={cn(
                                                                row.voided &&
                                                                    'line-through',
                                                            )}
                                                        >
                                                            {typeLabel(
                                                                row.type,
                                                            )}
                                                        </span>
                                                        {row.voided && (
                                                            <div>
                                                                <StatusBadge variant="neutral">
                                                                    {t(
                                                                        'cash_box.voided',
                                                                    )}
                                                                </StatusBadge>
                                                            </div>
                                                        )}
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <Party row={row} />
                                                </TableCell>
                                                <TableCell>
                                                    {t(
                                                        `preforms.methods.${row.method}`,
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-end">
                                                    {row.direction === 'in' && (
                                                        <Money
                                                            amount={row.amount}
                                                            className={cn(
                                                                row.voided &&
                                                                    'line-through',
                                                            )}
                                                        />
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-end">
                                                    {row.direction ===
                                                        'out' && (
                                                        <Money
                                                            amount={row.amount}
                                                            className={cn(
                                                                row.voided &&
                                                                    'line-through',
                                                            )}
                                                        />
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-end whitespace-nowrap">
                                                    {row.voucher_url && (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            asChild
                                                        >
                                                            <a
                                                                href={withPdfOnIos(
                                                                    row.voucher_url,
                                                                    isIos,
                                                                )}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                            >
                                                                <Printer aria-hidden="true" />
                                                                {row.type ===
                                                                'advance_return'
                                                                    ? t(
                                                                          'cash_box.print_receipt',
                                                                      )
                                                                    : t(
                                                                          'cash_box.print_voucher',
                                                                      )}
                                                            </a>
                                                        </Button>
                                                    )}
                                                    {row.can_void && (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                setVoiding(row)
                                                            }
                                                        >
                                                            <Ban aria-hidden="true" />
                                                            {t('cash_box.void')}
                                                        </Button>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>

                                {pagination.last_page > 1 && (
                                    <div className="flex items-center justify-between gap-3">
                                        <Button
                                            variant="outline"
                                            disabled={pagination.page <= 1}
                                            onClick={() =>
                                                visit({
                                                    page: pagination.page - 1,
                                                })
                                            }
                                        >
                                            {t('table.previous_page')}
                                        </Button>
                                        <span className="text-sm text-muted-foreground tabular">
                                            {t('table.page_of', {
                                                page: pagination.page,
                                                pages: pagination.last_page,
                                            })}
                                        </span>
                                        <Button
                                            variant="outline"
                                            disabled={
                                                pagination.page >=
                                                pagination.last_page
                                            }
                                            onClick={() =>
                                                visit({
                                                    page: pagination.page + 1,
                                                })
                                            }
                                        >
                                            {t('table.next_page')}
                                        </Button>
                                    </div>
                                )}
                            </div>
                        )}
                    </TabsContent>
                    <TabsContent value="days">
                        <DaysTable
                            closings={closings}
                            isAdmin={isAdmin}
                            isIos={isIos}
                            onReopen={setReopening}
                        />
                    </TabsContent>
                </Tabs>
            </PageContainer>

            {canManage && (
                <>
                    <CashEntryDialog
                        type={adding}
                        onClose={() => setAdding(null)}
                        categories={categories}
                        employees={employees}
                        openAdvances={openAdvances}
                    />
                    <VoidEntryDialog
                        entry={voiding}
                        onClose={() => setVoiding(null)}
                    />
                    <CloseDayDialog
                        open={closingDay !== null}
                        initialDate={closingDay ?? todayIsoDate()}
                        onClose={() => setClosingDay(null)}
                    />
                    <ReopenDayDialog
                        closing={reopening}
                        onClose={() => setReopening(null)}
                    />
                </>
            )}
        </>
    );
}

/** iPhone and iPad print a PDF exactly, a web page with their own margins. */
function withPdfOnIos(url: string, isIos: boolean): string {
    return isIos ? `${url}${url.includes('?') ? '&' : '?'}format=pdf` : url;
}

function DaysTable({
    closings,
    isAdmin,
    isIos,
    onReopen,
}: {
    closings: CashBoxClosing[];
    isAdmin: boolean;
    isIos: boolean;
    onReopen: (closing: CashBoxClosing) => void;
}) {
    const { t } = useTranslation();

    if (closings.length === 0) {
        return (
            <EmptyState
                icon={Coins}
                title={t('cash_box.closing.empty_title')}
                description={t('cash_box.closing.empty_description')}
            />
        );
    }

    return (
        <Table>
            <TableHeader>
                <TableRow>
                    <TableHead>{t('fields.date')}</TableHead>
                    <TableHead className="text-end">
                        {t('cash_box.closing.expected')}
                    </TableHead>
                    <TableHead className="text-end">
                        {t('cash_box.closing.counted')}
                    </TableHead>
                    <TableHead className="text-end">
                        {t('cash_box.closing.difference')}
                    </TableHead>
                    <TableHead>{t('cash_box.closing.closed_by')}</TableHead>
                    <TableHead>
                        <span className="sr-only">{t('common.actions')}</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {closings.map((closing) => (
                    <TableRow key={closing.id}>
                        <TableCell>
                            <DateDisplay value={closing.date} />
                            {closing.note && (
                                <div className="text-xs text-muted-foreground">
                                    <bdi>{closing.note}</bdi>
                                </div>
                            )}
                        </TableCell>
                        <TableCell className="text-end">
                            <Money amount={closing.expected_cash} />
                        </TableCell>
                        <TableCell className="text-end">
                            <Money amount={closing.counted_cash} />
                        </TableCell>
                        <TableCell className="text-end">
                            <Money
                                amount={closing.difference}
                                className={cn(
                                    Number(closing.difference) !== 0 &&
                                        'font-medium text-danger',
                                )}
                            />
                        </TableCell>
                        <TableCell>
                            {closing.closed_by && (
                                <bdi>{closing.closed_by}</bdi>
                            )}
                        </TableCell>
                        <TableCell className="text-end whitespace-nowrap">
                            <Button variant="ghost" size="sm" asChild>
                                <a
                                    href={withPdfOnIos(
                                        closing.report_url,
                                        isIos,
                                    )}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Printer aria-hidden="true" />
                                    {t('cash_box.closing.report')}
                                </a>
                            </Button>
                            {isAdmin && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => onReopen(closing)}
                                >
                                    {t('cash_box.closing.reopen')}
                                </Button>
                            )}
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}

function Party({ row }: { row: CashBoxRow }) {
    const name = row.party ? <bdi>{row.party}</bdi> : null;
    const detail = row.detail;

    return (
        <div className="space-y-0.5">
            {row.link && name ? (
                <Link
                    href={row.link}
                    className="font-medium text-foreground underline-offset-4 hover:underline"
                >
                    {name}
                </Link>
            ) : (
                name
            )}
            {detail && (
                <div className="text-xs text-muted-foreground">
                    <CategoryText row={row} />
                </div>
            )}
            {row.note && (
                <div className="text-xs text-muted-foreground">
                    <bdi>{row.note}</bdi>
                </div>
            )}
            {row.voided && row.void_reason && (
                <div className="text-xs">
                    <bdi>{row.void_reason}</bdi>
                </div>
            )}
        </div>
    );
}

/** A preform number, or an expense category (a suggested one is translated). */
function CategoryText({ row }: { row: CashBoxRow }) {
    const { t } = useTranslation();
    const suggested = [
        'stationery',
        'transport',
        'salaries',
        'maintenance',
        'utilities',
        'other',
    ];

    if (
        row.type === 'expense' &&
        row.detail &&
        suggested.includes(row.detail)
    ) {
        return (
            <>
                {t(
                    `cash_box.categories.${row.detail}` as 'cash_box.categories.other',
                )}
            </>
        );
    }

    return <bdi className="tabular">{row.detail}</bdi>;
}

function FilterSelect({
    label,
    value,
    options,
    onChange,
}: {
    label: string;
    value: string | null;
    options: { value: string; label: string }[];
    onChange: (value: string | null) => void;
}) {
    const { t } = useTranslation();

    return (
        <Select
            value={value ?? ALL}
            onValueChange={(next) => onChange(next === ALL ? null : next)}
        >
            <SelectTrigger
                aria-label={label}
                className={cn(
                    'w-auto min-w-36 flex-1 sm:flex-none',
                    value !== null && 'border-primary/60 bg-caramel-soft/50',
                )}
            >
                <SelectValue placeholder={label} />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={ALL}>
                    {label}: {t('cash_box.filters.all')}
                </SelectItem>
                {options.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
