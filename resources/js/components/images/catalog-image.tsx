import { useState } from 'react';
import { BrandLogo } from '@/components/brand-logo';
import { cn } from '@/lib/utils';
import type { ImageValue } from '@/types';

type CatalogImageProps = {
    image: ImageValue | null;
    alt: string;
    /** `thumb` (≤640px) for cards and lists, `medium` (≤1600px) for detail pages. */
    size?: 'thumb' | 'medium';
    /** Fill the box (cards) or show the whole photo (detail pages). */
    fit?: 'cover' | 'contain';
    /** Load right away (the main photo of a page) instead of lazily. */
    eager?: boolean;
    className?: string;
};

/**
 * A product photo, or the brand-mark placeholder when there is none (or it
 * fails to load). The box keeps its size either way, so layouts don't jump.
 */
export function CatalogImage({
    image,
    alt,
    size = 'thumb',
    fit = 'cover',
    eager = false,
    className,
}: CatalogImageProps) {
    const [failed, setFailed] = useState(false);
    const showImage = image !== null && !failed;

    return (
        <div
            className={cn(
                'relative overflow-hidden bg-muted',
                !showImage && 'bg-caramel-soft/60',
                className,
            )}
        >
            {showImage ? (
                <img
                    src={image[size]}
                    alt={alt}
                    loading={eager ? 'eager' : 'lazy'}
                    decoding="async"
                    onError={() => setFailed(true)}
                    className={cn(
                        'size-full',
                        fit === 'cover' ? 'object-cover' : 'object-contain',
                    )}
                />
            ) : (
                <div
                    role="img"
                    aria-label={alt}
                    className="flex size-full items-center justify-center"
                >
                    <BrandLogo
                        variant="mark"
                        decorative
                        className="h-[clamp(1.75rem,22%,3.5rem)] opacity-45"
                    />
                </div>
            )}
        </div>
    );
}
