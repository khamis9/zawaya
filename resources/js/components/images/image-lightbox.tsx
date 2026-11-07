import * as DialogPrimitive from '@radix-ui/react-dialog';
import { ChevronLeft, ChevronRight, XIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import type { ImageValue } from '@/types';

export type LightboxImage = {
    image: ImageValue;
    alt: string;
    /** A short caption under the photo (e.g. "Model photo"). */
    caption?: string;
};

type ImageLightboxProps = {
    images: LightboxImage[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Which photo to open on. */
    startIndex?: number;
};

const navButton =
    'absolute top-1/2 z-10 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-black/45 text-white transition-colors hover:bg-black/65 focus-visible:ring-[3px] focus-visible:ring-white/60 focus-visible:outline-none';

/**
 * Full-screen photo viewer. With several photos, the arrows and the arrow keys
 * follow the reading direction (in Arabic, "next" is on the left).
 */
export function ImageLightbox({
    images,
    open,
    onOpenChange,
    startIndex = 0,
}: ImageLightboxProps) {
    const { t, isRtl } = useTranslation();
    const [index, setIndex] = useState(startIndex);
    const count = images.length;
    const current = images[Math.min(index, count - 1)];

    useEffect(() => {
        if (open) {
            setIndex(startIndex);
        }
    }, [open, startIndex]);

    const go = (step: number): void =>
        setIndex((value) => (value + step + count) % count);

    if (!current) {
        return null;
    }

    return (
        <DialogPrimitive.Root open={open} onOpenChange={onOpenChange}>
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-black/88 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0" />
                <DialogPrimitive.Content
                    className="fixed inset-0 z-50 flex flex-col items-center justify-center p-4 outline-none sm:p-10"
                    // The content fills the screen, so a click on the dark area closes it here.
                    onClick={(event) => {
                        if (event.target === event.currentTarget) {
                            onOpenChange(false);
                        }
                    }}
                    onKeyDown={(event) => {
                        if (count < 2) {
                            return;
                        }

                        if (event.key === 'ArrowRight') {
                            go(isRtl ? -1 : 1);
                        } else if (event.key === 'ArrowLeft') {
                            go(isRtl ? 1 : -1);
                        }
                    }}
                >
                    <DialogPrimitive.Title className="sr-only">
                        {t('images.lightbox_title', { name: current.alt })}
                    </DialogPrimitive.Title>
                    <DialogPrimitive.Description className="sr-only">
                        {count > 1
                            ? t('images.counter', {
                                  current: index + 1,
                                  total: count,
                              })
                            : current.alt}
                    </DialogPrimitive.Description>

                    <figure className="flex max-h-full min-h-0 flex-col items-center gap-3">
                        <img
                            key={current.image.id}
                            src={current.image.medium}
                            alt={current.alt}
                            className="max-h-[calc(100svh-8rem)] max-w-full rounded-lg object-contain shadow-raised motion-safe:animate-in motion-safe:fade-in-0"
                        />
                        {(current.caption || count > 1) && (
                            <figcaption className="flex items-center gap-3 text-sm text-white/80">
                                {current.caption && (
                                    <span>{current.caption}</span>
                                )}
                                {count > 1 && (
                                    <span className="tabular">
                                        {t('images.counter', {
                                            current: index + 1,
                                            total: count,
                                        })}
                                    </span>
                                )}
                            </figcaption>
                        )}
                    </figure>

                    {count > 1 && (
                        <>
                            <button
                                type="button"
                                onClick={() => go(-1)}
                                className={cn(navButton, 'start-3 sm:start-6')}
                            >
                                <ChevronLeft
                                    aria-hidden="true"
                                    className="size-5 rtl:-scale-x-100"
                                />
                                <span className="sr-only">
                                    {t('images.previous')}
                                </span>
                            </button>
                            <button
                                type="button"
                                onClick={() => go(1)}
                                className={cn(navButton, 'end-3 sm:end-6')}
                            >
                                <ChevronRight
                                    aria-hidden="true"
                                    className="size-5 rtl:-scale-x-100"
                                />
                                <span className="sr-only">
                                    {t('images.next')}
                                </span>
                            </button>
                        </>
                    )}

                    <DialogPrimitive.Close className="absolute end-3 top-3 inline-flex size-11 items-center justify-center rounded-full bg-black/45 text-white transition-colors hover:bg-black/65 focus-visible:ring-[3px] focus-visible:ring-white/60 focus-visible:outline-none sm:end-6 sm:top-6">
                        <XIcon aria-hidden="true" className="size-5" />
                        <span className="sr-only">{t('common.close')}</span>
                    </DialogPrimitive.Close>
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}
