import type { ReactNode } from 'react';
import { EmptyValue } from '@/components/not-set';
import { formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';

type MoneyProps = {
    /** A USD amount; decimal strings from Laravel ("1250.00") are accepted. */
    amount: number | string | null | undefined;
    className?: string;
    /** Rendered when the amount is missing (default: Not set / blank). */
    fallback?: ReactNode;
};

/**
 * A USD amount such as $1,250.00. Always rendered in LTR order with tabular
 * digits so it reads and aligns the same in Arabic.
 */
export function Money({ amount, className, fallback }: MoneyProps) {
    const formatted = formatMoney(amount);

    if (formatted === '') {
        return fallback === undefined ? <EmptyValue /> : <>{fallback}</>;
    }

    return (
        <bdi dir="ltr" className={cn('whitespace-nowrap tabular', className)}>
            {formatted}
        </bdi>
    );
}
