import { formatNumber } from '@/lib/format';
import type { ShowroomDisplayItem } from '@/types';

/** "× 3" after an item's name, only when more than one is on display. */
export function QuantityMark({ item }: { item: ShowroomDisplayItem }) {
    if ((item.quantity ?? 1) <= 1) {
        return null;
    }

    return (
        <span className="ms-1.5 font-normal text-muted-foreground tabular">
            × {formatNumber(item.quantity)}
        </span>
    );
}
