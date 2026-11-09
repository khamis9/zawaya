import { Minus, Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';

/**
 * A quantity with − and + buttons, sized for fingers on a showroom tablet.
 * Reads the live value through `getValue` so quick double taps both count.
 */
export function QuantityStepper({
    value,
    getValue,
    onChange,
    label,
    min = 0,
    max = 999,
}: {
    value: number;
    getValue?: () => number;
    onChange: (next: number) => void;
    /** What is being counted, for screen readers. */
    label: string;
    min?: number;
    max?: number;
}) {
    const { t } = useTranslation();

    const step = (delta: number): void =>
        onChange(Math.max(min, Math.min(max, (getValue?.() ?? value) + delta)));

    return (
        <div
            className="flex items-center gap-1"
            role="group"
            aria-label={label}
        >
            <Button
                type="button"
                variant="outline"
                size="icon-sm"
                disabled={value <= min}
                onClick={() => step(-1)}
                aria-label={`${t('common.decrease')}: ${label}`}
            >
                <Minus aria-hidden="true" />
            </Button>
            <output
                aria-live="polite"
                className="w-8 text-center text-sm font-semibold tabular"
            >
                {value}
            </output>
            <Button
                type="button"
                variant="outline"
                size="icon-sm"
                disabled={value >= max}
                onClick={() => step(1)}
                aria-label={`${t('common.increase')}: ${label}`}
            >
                <Plus aria-hidden="true" />
            </Button>
        </div>
    );
}
