import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { useKitchenPolling } from '@/composables/useKitchenPolling';

describe('useKitchenPolling composable', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    it('prevents overlapping in-flight requests and handles exponential backoff on offline failure', async () => {
        let resolveFirst!: () => void;
        const slowFetcher = vi.fn().mockImplementationOnce(
            () =>
                new Promise<void>((resolve) => {
                    resolveFirst = resolve;
                })
        );

        const polling = useKitchenPolling(slowFetcher, { baseIntervalMs: 5000, maxBackoffMs: 20000 });
        const p1 = polling.runOnce();
        const p2 = polling.runOnce(); // Overlap while inFlight === true

        expect(polling.inFlight.value).toBe(true);
        expect(slowFetcher).toHaveBeenCalledTimes(1);

        resolveFirst();
        await Promise.all([p1, p2]);
        expect(polling.inFlight.value).toBe(false);
        expect(polling.isOffline.value).toBe(false);

        // Next call fails -> marks offline and increments failure counter
        slowFetcher.mockRejectedValueOnce(new Error('Network down'));
        await polling.runOnce();
        expect(polling.isOffline.value).toBe(true);
        expect(polling.consecutiveFailures.value).toBe(1);

        // Recovery resets failure count and clears offline flag
        slowFetcher.mockResolvedValueOnce(undefined);
        await polling.runOnce();
        expect(polling.isOffline.value).toBe(false);
        expect(polling.consecutiveFailures.value).toBe(0);

        polling.stop();
    });

    it('pauses interval speed when tab becomes hidden and resumes immediately when visible', async () => {
        const fetcher = vi.fn().mockResolvedValue(undefined);
        let visState: DocumentVisibilityState = 'visible';
        Object.defineProperty(document, 'visibilityState', {
            configurable: true,
            get: () => visState,
        });

        const polling = useKitchenPolling(fetcher, { baseIntervalMs: 5000, inactiveIntervalMs: 20000 });
        polling.start();
        await Promise.resolve();
        expect(fetcher).toHaveBeenCalledTimes(1);

        visState = 'hidden';
        document.dispatchEvent(new Event('visibilitychange'));
        expect(polling.isPaused.value).toBe(true);

        visState = 'visible';
        document.dispatchEvent(new Event('visibilitychange'));
        await Promise.resolve();
        expect(polling.isPaused.value).toBe(false);
        expect(fetcher.mock.calls.length).toBeGreaterThanOrEqual(2);

        polling.updateIntervalMs(999999);
        expect(polling.baseMs.value).toBe(60000);
        polling.updateIntervalMs(100);
        expect(polling.baseMs.value).toBe(2000);

        polling.stop();
    });
});
