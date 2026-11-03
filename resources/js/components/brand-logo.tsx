import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

type BrandLogoVariant = 'logo' | 'mark' | 'wordmark';

type BrandLogoProps = {
    variant?: BrandLogoVariant;
    className?: string;
    /** Decorative uses (next to visible brand text) hide the image from screen readers. */
    decorative?: boolean;
};

const sources: Record<BrandLogoVariant, { light: string; dark: string }> = {
    logo: {
        light: '/brand/zawaya-logo-color.svg',
        dark: '/brand/zawaya-logo-white.svg',
    },
    mark: {
        light: '/brand/zawaya-mark-color.svg',
        dark: '/brand/zawaya-mark-white.svg',
    },
    wordmark: {
        light: '/brand/zawaya-wordmark-color.svg',
        dark: '/brand/zawaya-wordmark-white.svg',
    },
};

/**
 * The Zawaya logo, swapping the color artwork (light surfaces) for the white
 * artwork (dark surfaces) with the theme, so it never flashes on load.
 */
export function BrandLogo({
    variant = 'logo',
    className,
    decorative = false,
}: BrandLogoProps) {
    const { t } = useTranslation();
    const alt = decorative ? '' : t('app.brand');

    return (
        <span className={cn('inline-flex shrink-0', className)}>
            <img
                src={sources[variant].light}
                alt={alt}
                draggable={false}
                className="h-full w-auto dark:hidden"
            />
            <img
                src={sources[variant].dark}
                alt={alt}
                draggable={false}
                className="hidden h-full w-auto dark:block"
            />
        </span>
    );
}
