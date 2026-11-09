import { usePage } from '@inertiajs/react';
import { Camera, ImagePlus, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { useRef, useState } from 'react';
import type { Control, FieldPath, FieldValues } from 'react-hook-form';
import { Controller } from 'react-hook-form';
import { CatalogImage } from '@/components/images/catalog-image';
import { LocalPreview } from '@/components/images/image-field';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/hooks/use-translation';
import { isAcceptedImage, megabytes, prepareImage } from '@/lib/image-compress';
import type { ImageValue } from '@/types';

/** The form value of a `MultiImageField`: files to add and saved photos to remove. */
export type MultiImageValue = {
    files: File[];
    remove: number[];
};

export const emptyMultiImageValue: MultiImageValue = { files: [], remove: [] };

type MultiImageFieldProps<TValues extends FieldValues> = {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    control: Control<TValues, any, any>;
    name: FieldPath<TValues>;
    label: string;
    description?: ReactNode;
    /** The photos already saved. */
    current: ImageValue[];
    alt: string;
    /** How many photos the record can hold. */
    max?: number;
};

const tile =
    'relative aspect-square overflow-hidden rounded-lg border bg-card outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45';

/**
 * Several photos for one record: a grid of previews with add and remove.
 * Takes a photo or picks several on touch screens; large photos are resized
 * in the browser first, as with `ImageField`.
 */
export function MultiImageField<TValues extends FieldValues>({
    control,
    name,
    label,
    description,
    current,
    alt,
    max = 20,
}: MultiImageFieldProps<TValues>) {
    const { t } = useTranslation();
    const maxBytes = usePage().props.uploads.max_image_bytes;
    const browseRef = useRef<HTMLInputElement>(null);
    const cameraRef = useRef<HTMLInputElement>(null);
    const [preparing, setPreparing] = useState(false);
    const [localError, setLocalError] = useState<string | null>(null);

    return (
        <Controller
            control={control}
            name={name}
            render={({ field, fieldState }) => {
                const value: MultiImageValue =
                    field.value ?? emptyMultiImageValue;
                const kept = current.filter(
                    (image) => !value.remove.includes(image.id),
                );
                const remaining = max - kept.length - value.files.length;

                const accept = async (list: FileList | null): Promise<void> => {
                    setLocalError(null);

                    const files = Array.from(list ?? []).slice(0, remaining);

                    if (files.length === 0) {
                        return;
                    }

                    if (!files.every(isAcceptedImage)) {
                        setLocalError(t('images.wrong_type'));

                        return;
                    }

                    setPreparing(true);
                    const prepared = await Promise.all(files.map(prepareImage));
                    setPreparing(false);

                    if (prepared.some((file) => file.size > maxBytes)) {
                        setLocalError(
                            t('images.too_large', {
                                size: megabytes(maxBytes),
                            }),
                        );

                        return;
                    }

                    field.onChange({
                        ...value,
                        files: [...value.files, ...prepared],
                    });
                };

                const error = localError ?? fieldState.error?.message;

                return (
                    <Field data-invalid={Boolean(error)}>
                        <FieldLabel>{label}</FieldLabel>

                        <input
                            ref={browseRef}
                            type="file"
                            accept="image/*"
                            multiple
                            className="sr-only"
                            tabIndex={-1}
                            aria-hidden="true"
                            onChange={(event) => {
                                void accept(event.target.files);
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
                                void accept(event.target.files);
                                event.target.value = '';
                            }}
                        />

                        <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                            {kept.map((image) => (
                                <li key={image.id} className={tile}>
                                    <CatalogImage
                                        image={image}
                                        alt={alt}
                                        className="size-full"
                                    />
                                    <RemoveButton
                                        label={t('images.remove')}
                                        onClick={() =>
                                            field.onChange({
                                                ...value,
                                                remove: [
                                                    ...value.remove,
                                                    image.id,
                                                ],
                                            })
                                        }
                                    />
                                </li>
                            ))}
                            {value.files.map((file, position) => (
                                <li
                                    key={`${file.name}-${position}`}
                                    className={tile}
                                >
                                    <div className="size-full [&>div]:aspect-auto [&>div]:h-full">
                                        <LocalPreview file={file} alt={alt} />
                                    </div>
                                    <RemoveButton
                                        label={t('images.remove')}
                                        onClick={() =>
                                            field.onChange({
                                                ...value,
                                                files: value.files.filter(
                                                    (_, index) =>
                                                        index !== position,
                                                ),
                                            })
                                        }
                                    />
                                </li>
                            ))}
                            {remaining > 0 && (
                                <li>
                                    <button
                                        type="button"
                                        disabled={preparing}
                                        onClick={() =>
                                            browseRef.current?.click()
                                        }
                                        className={`${tile} flex w-full flex-col items-center justify-center gap-1 border-dashed border-input text-xs text-muted-foreground hover:bg-accent`}
                                    >
                                        {preparing ? (
                                            <Spinner />
                                        ) : (
                                            <ImagePlus
                                                aria-hidden="true"
                                                className="size-5 text-caramel-ink"
                                            />
                                        )}
                                        {t('images.add')}
                                    </button>
                                </li>
                            )}
                            {remaining > 0 && (
                                <li className="hidden pointer-coarse:block">
                                    <button
                                        type="button"
                                        disabled={preparing}
                                        onClick={() =>
                                            cameraRef.current?.click()
                                        }
                                        className={`${tile} flex w-full flex-col items-center justify-center gap-1 border-dashed border-input text-xs text-muted-foreground`}
                                    >
                                        <Camera
                                            aria-hidden="true"
                                            className="size-5 text-caramel-ink"
                                        />
                                        {t('images.take_photo')}
                                    </button>
                                </li>
                            )}
                        </ul>

                        {description && (
                            <FieldDescription>{description}</FieldDescription>
                        )}
                        {error && <FieldError>{error}</FieldError>}
                    </Field>
                );
            }}
        />
    );
}

function RemoveButton({
    label,
    onClick,
}: {
    label: string;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="absolute end-1 top-1 flex size-7 items-center justify-center rounded-full bg-black/60 text-white outline-none hover:bg-black/75 focus-visible:ring-[3px] focus-visible:ring-ring/45 pointer-coarse:size-9"
        >
            <X aria-hidden="true" className="size-4" />
            <span className="sr-only">{label}</span>
        </button>
    );
}
