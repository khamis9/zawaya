import { Money } from '@/components/money';
import { toCents } from '@/lib/preforms';
import type { Preform } from '@/types';

/**
 * What the customer still owes, highlighted when above zero. A cancelled
 * preform is no longer owed, so nothing is shown for it.
 */
export function RemainingAmount({ preform }: { preform: Preform }) {
    if (preform.status === 'cancelled') {
        return <span aria-hidden="true" className="text-muted-foreground" />;
    }

    return (
        <Money
            amount={preform.remaining}
            className={
                toCents(preform.remaining) > 0
                    ? 'rounded-md bg-warning-soft px-1.5 py-0.5 font-semibold text-warning'
                    : 'text-muted-foreground'
            }
        />
    );
}
