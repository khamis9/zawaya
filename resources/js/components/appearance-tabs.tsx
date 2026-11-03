import type { HTMLAttributes } from 'react';
import { appearanceOptions } from '@/components/theme-toggle';
import { useAppearance } from '@/hooks/use-appearance';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

export default function AppearanceToggleTab({
    className = '',
    ...props
}: HTMLAttributes<HTMLDivElement>) {
    const { t } = useTranslation();
    const { appearance, updateAppearance } = useAppearance();

    return (
        <div
            role="radiogroup"
            aria-label={t('settings.appearance.title')}
            className={cn(
                'inline-flex gap-1 rounded-xl bg-muted p-1',
                className,
            )}
            {...props}
        >
            {appearanceOptions.map(({ value, icon: Icon, label }) => (
                <button
                    key={value}
                    type="button"
                    role="radio"
                    aria-checked={appearance === value}
                    onClick={() => updateAppearance(value)}
                    className={cn(
                        'flex h-9 items-center gap-2 rounded-lg px-3.5 text-sm transition-[color,background-color,box-shadow] duration-150 focus-visible:ring-[3px] focus-visible:ring-ring/45 focus-visible:outline-none pointer-coarse:h-11',
                        appearance === value
                            ? 'bg-card font-medium text-foreground shadow-soft'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    <Icon className="size-4" aria-hidden="true" />
                    {t(label)}
                </button>
            ))}
        </div>
    );
}
