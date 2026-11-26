import { usePage } from '@inertiajs/react';
import { Camera, ImagePlus, Images, RefreshCw, Trash2 } from 'lucide-react';
import type { DragEvent, ReactNode } from 'react';
import { useEffect, useId, useRef, useState } from 'react';
import type { Control, FieldPath, FieldValues } from 'react-hook-form';
import { Controller } from 'react-hook-form';
import { CatalogImage } from '@/components/images/catalog-image';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { UndoIcon } from '@/components/undo-icon';
import { useTranslation } from '@/hooks/use-translation';
import { isAcceptedImage, megabytes, prepareImage } from '@/lib/image-compress';
import { cn } from '@/lib/utils';
import type { ImageValue } from '@/types';

/** The form value of an `ImageField`: a new file to upload, or a request to remove the current photo. */
export type ImageFieldValue = {
    file: File | null;
    remove: boolean;
};

export const emptyImageValue: ImageFieldValue = { file: null, remove: false };

type ImageFieldProps<TValues extends FieldValues> = {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    control: Control<TValues, any, any>;
    name: FieldPath<TValues>;
    label: string;
    description?: ReactNode;
    /** The photo already saved, shown until it is replaced or removed. */
    current: ImageValue | null;
    /** Alt text for the preview (usually the record's name). */
    alt: string;
    /** Upload progress in percent while the form is being sent. */
    progress?: number | null;
    className?: string;
};

/**
 * Pick one photo: drag and drop or browse on a computer; take a photo or pick
 * one from the gallery on a tablet or phone. Large photos are resized in the
 * browser first. Shows a preview, replace and remove, and upload progress.
 */
export function ImageField<TValues extends FieldValues>({
    control,
    name,
    label,
    description,
    current,
    alt,
    progress = null,
    className,
}: ImageFieldProps<TValues>) {
    const { t } = useTranslation();
    const maxBytes = usePage().props.uploads.max_image_bytes;
    const id = useId();
    const browseRef = useRef<HTMLInputElement>(null);
    const cameraRef = useRef<HTMLInputElement>(null);
    const [preparing, setPreparing] = useState(false);
    const [localError, setLocalError] = useState<string | null>(null);
    const [dragging, setDragging] = useState(false);

    return (
        <Controller
            control={control}
            name={name}
            render={({ field, fieldState }) => {
                const value: ImageFieldValue = field.value ?? emptyImageValue;

                const accept = async (
                    file: File | undefined,
                ): Promise<void> => {
                    setLocalError(null);

                    if (!file) {
                        return;
                    }

                    if (!isAcceptedImage(file)) {
                        setLocalError(t('images.wrong_type'));

                        return;
                    }

                    setPreparing(true);
                    const prepared = await prepareImage(file);
                    setPreparing(false);

                    if (prepared.size > maxBytes) {
                        setLocalError(
                            t('images.too_large', {
                                size: megabytes(maxBytes),
                            }),
                        );

                        return;
                    }

                    field.onChange({ file: prepared, remove: false });
                };

                const onDrop = (event: DragEvent<HTMLDivElement>): void => {
                    event.preventDefault();
                    setDragging(false);
                    void accept(event.dataTransfer.files[0]);
                };

                const hasNew = value.file !== null;
                const showsCurrent =
                    !hasNew && current !== null && !value.remove;
                const error = localError ?? fieldState.error?.message;

                return (
                    <Field
                        data-invalid={error !== undefined && error !== null}
                        className={className}
                    >
                        <FieldLabel id={`${id}-label`}>{label}</FieldLabel>

                        {/* Hidden pickers: one for files/gallery, one that opens the camera. */}
                        <input
                            ref={browseRef}
                            type="file"
                            accept="image/*"
                            className="sr-only"
                            tabIndex={-1}
                            aria-hidden="true"
                            onChange={(event) => {
                                void accept(event.target.files?.[0]);
                                event.target.value = '';
                            }}
                        />
                        <input
                            ref={cameraRef}
                            type="file"
                            accept="image/*"
                            capture="environment"
                            className="sr-only"
                            tabIndex={-1}
                            aria-hidden="true"
                            onChange={(event) => {
                                void accept(event.target.files?.[0]);
                                event.target.value = '';
                            }}
                        />

                        {hasNew || showsCurrent ? (
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-start">
                                <div className="relative w-full max-w-56 shrink-0 overflow-hidden rounded-lg border">
                                    {hasNew ? (
                                        <LocalPreview
                                            file={value.file as File}
                                            alt={alt}
                                        />
                                    ) : (
                                        <CatalogImage
                                            image={current}
                                            alt={alt}
                                            className="aspect-[4/3]"
                                        />
                                    )}
                                    {progress !== null && hasNew && (
                                        <div className="absolute inset-x-0 bottom-0 bg-black/55 px-2.5 py-1.5 text-xs text-white">
                                            <span className="tabular">
                                                {t('images.uploading', {
                                                    percent:
                                                        Math.round(progress),
                                                })}
                                            </span>
                                            <span className="mt-1 block h-1 overflow-hidden rounded-full bg-white/25">
                                                <span
                                                    className="block h-full rounded-full bg-primary transition-[width] duration-150"
                                                    style={{
                                                        width: `${progress}%`,
                                                    }}
                                                />
                                            </span>
                                        </div>
                                    )}
                                </div>
                                <div className="flex flex-wrap gap-2 sm:flex-col">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            browseRef.current?.click()
                                        }
                                    >
                                        <RefreshCw aria-hidden="true" />
                                        {t('images.replace')}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="hidden pointer-coarse:inline-flex"
                                        onClick={() =>
                                            cameraRef.current?.click()
                                        }
                                    >
                                        <Camera aria-hidden="true" />
                                        {t('images.take_photo')}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="text-destructive hover:text-destructive"
                                        onClick={() => {
                                            setLocalError(null);
                                            field.onChange({
                                                file: null,
                                                remove: current !== null,
                                            });
                                        }}
                                    >
                                        <Trash2 aria-hidden="true" />
                                        {t('images.remove')}
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <div
                                role="group"
                                aria-labelledby={`${id}-label`}
                                onDragOver={(event) => {
                                    event.preventDefault();
                                    setDragging(true);
                                }}
                                onDragLeave={() => setDragging(false)}
                                onDrop={onDrop}
                                className={cn(
                                    'flex flex-col items-center justify-center gap-3 rounded-lg border border-dashed bg-card px-4 py-6 text-center transition-colors duration-150',
                                    dragging
                                        ? 'border-primary bg-caramel-soft/50'
                                        : 'border-input',
                                )}
                            >
                                {preparing ? (
                                    <span className="inline-flex items-center gap-2 text-sm text-muted-foreground">
                                        <Spinner />
                                        {t('images.preparing')}
                                    </span>
                                ) : (
                                    <>
                                        <span className="flex size-11 items-center justify-center rounded-full bg-caramel-soft">
                                            <ImagePlus
                                                aria-hidden="true"
                                                className="size-5 text-caramel-ink"
                                            />
                                        </span>
                                        {/* Computers: drop or browse. */}
                                        <p className="text-sm text-muted-foreground pointer-coarse:hidden">
                                            {t('images.drop')}{' '}
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    browseRef.current?.click()
                                                }
                                                className="touch-hitbox font-medium text-caramel-ink underline-offset-4 hover:underline focus-visible:underline focus-visible:outline-none"
                                            >
                                                {t('images.browse')}
                                            </button>
                                        </p>
                                        {/* Tablets and phones: camera or gallery. */}
                                        <div className="hidden flex-wrap justify-center gap-2 pointer-coarse:flex">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    cameraRef.current?.click()
                                                }
                                            >
                                                <Camera aria-hidden="true" />
                                                {t('images.take_photo')}
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    browseRef.current?.click()
                                                }
                                            >
                                                <Images aria-hidden="true" />
                                                {t('images.choose_photo')}
                                            </Button>
                                        </div>
                                    </>
                                )}
                                {value.remove && (
                                    <p className="flex flex-wrap items-center justify-center gap-x-2 text-xs text-muted-foreground">
                                        {t('images.removed_notice')}
                                        <button
                                            type="button"
                                            onClick={() =>
                                                field.onChange(emptyImageValue)
                                            }
                                            className="touch-hitbox inline-flex items-center gap-1 font-medium text-caramel-ink underline-offset-4 hover:underline"
                                        >
                                            <UndoIcon
                                                aria-hidden="true"
                                                className="size-3.5"
                                            />
                                            {t('images.undo_remove')}
                                        </button>
                                    </p>
                                )}
                            </div>
                        )}

                        <FieldDescription>
                            {description ??
                                t('images.hint', { size: megabytes(maxBytes) })}
                        </FieldDescription>
                        {error && <FieldError>{error}</FieldError>}
                    </Field>
                );
            }}
        />
    );
}

/** Shows a just-picked file without uploading it. */
export function LocalPreview({ file, alt }: { file: File; alt: string }) {
    const [url, setUrl] = useState<string | null>(null);

    useEffect(() => {
        const objectUrl = URL.createObjectURL(file);
        setUrl(objectUrl);

        return () => URL.revokeObjectURL(objectUrl);
    }, [file]);

    return (
        <div className="aspect-[4/3] bg-muted">
            {url && (
                <img src={url} alt={alt} className="size-full object-cover" />
            )}
        </div>
    );
}
