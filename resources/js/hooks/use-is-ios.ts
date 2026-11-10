import { useSyncExternalStore } from 'react';

function subscribe(): () => void {
    return () => {};
}

/**
 * iPhone, iPod and iPad. Since iPadOS 13 Safari reports itself as a Mac, so a
 * "Mac" with a touch screen counts as an iPad.
 */
function isIos(): boolean {
    if (typeof navigator === 'undefined') {
        return false;
    }

    return (
        /iPad|iPhone|iPod/.test(navigator.userAgent) ||
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
    );
}

/**
 * Whether the browser is iOS/iPadOS, whose Safari applies its own margins and
 * page breaks to a web page but prints a PDF exactly as it is.
 *
 * The server can't know, so the first render says false (the same on the server
 * and in the browser) and the real answer arrives right after hydration.
 */
export function useIsIos(): boolean {
    return useSyncExternalStore(subscribe, isIos, () => false);
}
