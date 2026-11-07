import { Money } from '@/components/money';
import { Trans } from '@/components/trans';
import { useTranslation } from '@/hooks/use-translation';
import { modelHeadlinePrice } from '@/lib/catalog';
import { cn } from '@/lib/utils';
import type { FurnitureModel } from '@/types';

/**
 * A model's headline price: the full-set retail price, or "From $X" for
 * models sold by piece only.
 */
export function ModelPrice({
    model,
    className,
}: {
    model: FurnitureModel;
    className?: string;
}) {
    const { t } = useTranslation();
    const { amount, from } = modelHeadlinePrice(model);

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
            {from ? (
                <Trans
                    k="models.from_price"
                    values={{ price: <Money amount={amount} /> }}
                />
            ) : (
                <Money amount={amount} />
            )}
        </span>
    );
}
