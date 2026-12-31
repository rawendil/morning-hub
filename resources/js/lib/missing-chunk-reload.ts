import type { Router } from 'vue-router';

type PageLocation = Pick<Location, 'origin' | 'href' | 'assign' | 'reload'>;

const STORAGE_KEY = 'missing-chunk-reloaded-at';
const RELOAD_INTERVAL_MS = 60_000;

const recoveredErrors = new WeakSet<object>();

/**
 * A deploy replaces the hashed page files, so a tab opened before it asks for files that are gone.
 * When that happens, the page the user was going to is loaded from the server, with the new files.
 *
 * Call it before Sentry.init(), which reports router errors from its own handler: the error has to
 * be marked as recovered by then.
 *
 * @returns a function that stops the handling
 */
export function reloadOnMissingChunk(
    router: Router,
    location: PageLocation = window.location,
): () => void {
    const chunkErrors = new WeakSet<object>();

    const rememberChunkError = (event: VitePreloadErrorEvent) => {
        chunkErrors.add(event.payload);
    };

    window.addEventListener('vite:preloadError', rememberChunkError);

    const removeErrorHandler = router.onError((error, to) => {
        if (!isObject(error) || !chunkErrors.has(error) || !claimReload()) {
            return;
        }

        recoveredErrors.add(error);

        const target = new URL(to.fullPath, location.origin).href;

        // Assigning the current address would only scroll to its #hash instead of loading the page.
        if (target === location.href) {
            location.reload();
        } else {
            location.assign(target);
        }
    });

    return () => {
        window.removeEventListener('vite:preloadError', rememberChunkError);
        removeErrorHandler();
    };
}

export function isRecoveredByReload(error: unknown): boolean {
    return isObject(error) && recoveredErrors.has(error);
}

function isObject(value: unknown): value is object {
    return typeof value === 'object' && value !== null;
}

/**
 * Allows one reload per interval, so a file that is missing for good cannot cause a reload loop.
 */
function claimReload(): boolean {
    if (!navigator.onLine) {
        return false;
    }

    try {
        const reloadedAt = Number(sessionStorage.getItem(STORAGE_KEY) ?? 0);

        if (Date.now() - reloadedAt < RELOAD_INTERVAL_MS) {
            return false;
        }

        sessionStorage.setItem(STORAGE_KEY, String(Date.now()));

        return true;
    } catch {
        return false;
    }
}
