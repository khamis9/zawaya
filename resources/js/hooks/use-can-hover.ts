import { useSyncExternalStore } from 'react';

const query =
    typeof window === 'undefined'
        ? undefined
        : window.matchMedia('(hover: hover) and (pointer: fine)');

function subscribe(callback: () => void): () => void {
    query?.addEventListener('change', callback);

    return () => query?.removeEventListener('change', callback);
}

/**
 * True on a device whose main pointer can hover (a mouse or trackpad), false on
 * touch screens. The server and the first client render say false, so
 * hover-only behaviour never changes the markup that hydrates.
 */
export function useCanHover(): boolean {
    return useSyncExternalStore(
        subscribe,
        () => query?.matches ?? false,
        () => false,
    );
}
