import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import type { Router } from 'vue-router';
import {
    isRecoveredByReload,
    reloadOnMissingChunk,
} from '@/lib/missing-chunk-reload';

const ORIGIN = 'https://example.test';

/** Fails the way Vite's import wrapper does: announces the error, then throws it. */
function missingChunk(error: Error) {
    return () => {
        const event = new Event('vite:preloadError', { cancelable: true });
        window.dispatchEvent(Object.assign(event, { payload: error }));

        return Promise.reject(error);
    };
}

function fakeLocation(path: string) {
    return {
        origin: ORIGIN,
        href: ORIGIN + path,
        assign: vi.fn(),
        reload: vi.fn(),
    };
}

describe('reloadOnMissingChunk', () => {
    let router: Router;
    let stop: () => void;
    let chunkError: Error;
    let location: ReturnType<typeof fakeLocation>;

    beforeEach(async () => {
        vi.useFakeTimers();
        sessionStorage.clear();

        chunkError = new TypeError('any browser-specific message');
        location = fakeLocation('/');
        router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/', component: { template: '<div />' } },
                { path: '/guide', component: missingChunk(chunkError) },
                {
                    path: '/broken',
                    component: () => Promise.reject(new Error('page bug')),
                },
            ],
        });
        stop = reloadOnMissingChunk(router, location);

        await router.push('/');
    });

    afterEach(() => {
        stop();
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    const open = (path: string) => router.push(path).catch(() => undefined);

    it('loads the page the user was going to from the server', async () => {
        await open('/guide?tab=two#timer');

        expect(location.assign).toHaveBeenCalledExactlyOnceWith(
            `${ORIGIN}/guide?tab=two#timer`,
        );
        expect(isRecoveredByReload(chunkError)).toBe(true);
    });

    it('reloads when the address already points at the missing page', async () => {
        location.href = `${ORIGIN}/guide#timer`;

        await open('/guide#timer');

        expect(location.reload).toHaveBeenCalledOnce();
        expect(location.assign).not.toHaveBeenCalled();
    });

    it('does not reload again when the first reload did not help', async () => {
        await open('/guide');
        location.assign.mockClear();

        const secondError = new TypeError('still missing');
        router.addRoute({
            path: '/again',
            component: missingChunk(secondError),
        });
        await open('/again');

        expect(location.assign).not.toHaveBeenCalled();
        expect(isRecoveredByReload(secondError)).toBe(false);
    });

    it('reloads again after a later deploy', async () => {
        await open('/guide');
        vi.advanceTimersByTime(60_000);
        await open('/guide');

        expect(location.assign).toHaveBeenCalledTimes(2);
    });

    it('leaves other navigation errors alone', async () => {
        await open('/broken');

        expect(location.assign).not.toHaveBeenCalled();
        expect(location.reload).not.toHaveBeenCalled();
    });

    it('keeps the running page when the browser is offline', async () => {
        vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false);

        await open('/guide');

        expect(location.assign).not.toHaveBeenCalled();
        expect(isRecoveredByReload(chunkError)).toBe(false);
    });

    it('does not reload when it cannot remember that it did', async () => {
        vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
            throw new DOMException('blocked');
        });

        await open('/guide');

        expect(location.assign).not.toHaveBeenCalled();
    });
});

describe('isRecoveredByReload', () => {
    it('accepts anything Sentry may pass as the original exception', () => {
        expect(isRecoveredByReload(undefined)).toBe(false);
        expect(isRecoveredByReload('text')).toBe(false);
        expect(isRecoveredByReload(new Error('unrelated'))).toBe(false);
    });
});
