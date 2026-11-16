/**
 * Client-side preparation of photos before upload. Camera photos are often
 * 4 to 12 MB; resizing them in the browser keeps uploads fast on the showroom's
 * connection and under the server's limit.
 */

/** Photo types the server accepts. */
export const ACCEPTED_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

/** Photos at or below this size and dimension are sent as they are. */
const RESIZE_ABOVE_BYTES = 1.5 * 1024 * 1024;

/** The longest side after resizing (the server's largest conversion is 1600px). */
const MAX_DIMENSION = 2560;

const JPEG_QUALITY = 0.85;

export function isAcceptedImage(file: File): boolean {
    return ACCEPTED_IMAGE_TYPES.includes(file.type);
}

/**
 * Resize a large photo to at most 2560px and re-encode it as JPEG. Small
 * photos, unsupported browsers and any failure return the original file, so
 * this never blocks an upload.
 */
export async function prepareImage(file: File): Promise<File> {
    if (!isAcceptedImage(file) || typeof createImageBitmap === 'undefined') {
        return file;
    }

    try {
        const bitmap = await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
        const scale = Math.min(
            1,
            MAX_DIMENSION / Math.max(bitmap.width, bitmap.height),
        );

        if (file.size <= RESIZE_ABOVE_BYTES && scale === 1) {
            bitmap.close();

            return file;
        }

        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);

        const context = canvas.getContext('2d');

        if (!context) {
            bitmap.close();

            return file;
        }

        // JPEG has no transparency: transparent PNG areas become white.
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob(resolve, 'image/jpeg', JPEG_QUALITY),
        );

        if (!blob || blob.size >= file.size) {
            return file;
        }

        return new File([blob], `${file.name.replace(/\.[^.]+$/, '')}.jpg`, {
            type: 'image/jpeg',
            lastModified: Date.now(),
        });
    } catch {
        return file;
    }
}

/** Bytes as megabytes for messages ("10", "1.5"). */
export function megabytes(bytes: number): string {
    const value = bytes / (1024 * 1024);

    return Number.isInteger(value) ? String(value) : value.toFixed(1);
}
