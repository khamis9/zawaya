import type { LucideIcon } from 'lucide-react';
import { Monitor, Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { useTranslation } from '@/hooks/use-translation';
import type { TranslationKey } from '@/lib/i18n';

export const appearanceOptions: {
    value: Appearance;
    icon: LucideIcon;
    label: TranslationKey;
}[] = [
    { value: 'light', icon: Sun, label: 'appearance.light' },
    { value: 'dark', icon: Moon, label: 'appearance.dark' },
    { value: 'system', icon: Monitor, label: 'appearance.system' },
];

export function ThemeToggle() {
    const { t } = useTranslation();
    const { appearance, updateAppearance } = useAppearance();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    className="text-muted-foreground hover:text-foreground"
                >
                    {/* CSS picks the icon: the server cannot know the visitor's theme. */}
                    <Sun aria-hidden="true" className="dark:hidden" />
                    <Moon aria-hidden="true" className="hidden dark:block" />
                    <span className="sr-only">{t('appearance.toggle')}</span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-44">
                <DropdownMenuRadioGroup
                    value={appearance}
                    onValueChange={(value) =>
                        updateAppearance(value as Appearance)
                    }
                >
                    {appearanceOptions.map(({ value, icon: Icon, label }) => (
                        <DropdownMenuRadioItem key={value} value={value}>
                            <Icon aria-hidden="true" />
                            {t(label)}
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
