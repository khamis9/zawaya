import { Money } from '@/components/money';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { modelPrice } from '@/lib/catalog';
import { cn } from '@/lib/utils';
import type { CustomerType, FurnitureModel } from '@/types';

/**
 * A model's one price: the set retail price, or the sum of its pieces'
 * retail prices when it has no set price (never "From $X"). Pass
 * `type="wholesale"` where wholesale prices are shown. Nothing at all for
 * someone without `models.view`, who isn't sent prices.
 */
export function ModelPrice({
    model,
    type = 'retail',
    className,
}: {
    model: FurnitureModel;
    type?: CustomerType;
    className?: string;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const amount = modelPrice(model, type);

    if (!can('models.view')) {
        return null;
    }

    if (amount === null) {
        return (
            <span
                className={cn(
                    'text-sm font-normal text-muted-foreground',
                    className,
                )}
            >
                {t('models.price_on_request')}
            </span>
        );
    }

    return (
        <span className={className}>
            <Money amount={amount} />
        </span>
    );
}
