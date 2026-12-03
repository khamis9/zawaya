import { Money } from '@/components/money';
import { toCents } from '@/lib/preforms';
import { cn } from '@/lib/utils';

/** A profit amount, in the danger ink when it is a loss. */
export function ProfitAmount({
    amount,
    className,
}: {
    amount: string;
    className?: string;
}) {
    return (
        <Money
            amount={amount}
            className={cn(className, toCents(amount) < 0 && 'text-danger')}
        />
    );
}

/** A margin to one decimal; nothing for a sale of $0. */
export function Percent({
    value,
    className,
}: {
    value: number | null;
    className?: string;
}) {
    if (value === null) {
        return null;
    }

    return (
        <span
            dir="ltr"
            className={cn('tabular', value < 0 && 'text-danger', className)}
        >
            {value.toFixed(1)}%
        </span>
    );
}
