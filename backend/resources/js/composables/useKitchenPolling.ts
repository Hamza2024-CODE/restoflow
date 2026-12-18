import { getCurrentInstance, onBeforeUnmount, ref } from 'vue';

export interface PollingOptions {
    baseIntervalMs?: number;
    maxBackoffMs?: number;
    inactiveIntervalMs?: number;
}

/**
 * Controlled polling scheduler with overlap locking, exponential backoff on failure,
 * visibility-aware slowdown/pause, and immediate resume fetch.
 */
export function useKitchenPolling(fetcher: () => Promise<void>, options: PollingOptions = {}) {
    const baseMs = ref(Math.max(2000, options.baseIntervalMs ?? 5000));
    const maxBackoffMs = options.maxBackoffMs ?? 30000;
    const inactiveIntervalMs = options.inactiveIntervalMs ?? 20000;

    const inFlight = ref(false);
    const isOffline = ref(false);
    const isPaused = ref(false);
    const consecutiveFailures = ref(0);
    const lastSuccessAt = ref<string | null>(null);

    let timer: ReturnType<typeof setTimeout> | null = null;
    let running = false;

    function computeNextDelay(): number {
        if (consecutiveFailures.value > 0) {
            return Math.min(maxBackoffMs, baseMs.value * Math.pow(2, consecutiveFailures.value));
        }
        if (isPaused.value) {
            return inactiveIntervalMs;
        }
        return baseMs.value;
    }

    function clearTimer(): void {
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    }

    function scheduleNext(): void {
        clearTimer();
        if (!running) return;
        timer = setTimeout(() => {
            void runOnce();
        }, computeNextDelay());
    }

    async function runOnce(): Promise<void> {
        if (inFlight.value) {
            return;
        }

        inFlight.value = true;
        try {
            await fetcher();
            consecutiveFailures.value = 0;
            isOffline.value = false;
            lastSuccessAt.value = new Date().toISOString();
        } catch {
            consecutiveFailures.value += 1;
            isOffline.value = true;
        } finally {
            inFlight.value = false;
            scheduleNext();
        }
    }

    function handleVisibilityChange(): void {
        if (typeof document === 'undefined') return;
        isPaused.value = document.visibilityState === 'hidden';
        if (!isPaused.value && running) {
            clearTimer();
            void runOnce();
        } else if (running) {
            scheduleNext();
        }
    }

    function start(): void {
        if (running) return;
        running = true;
        if (typeof document !== 'undefined') {
            isPaused.value = document.visibilityState === 'hidden';
            document.addEventListener('visibilitychange', handleVisibilityChange);
        }
        void runOnce();
    }

    function stop(): void {
        running = false;
        clearTimer();
        if (typeof document !== 'undefined') {
            document.removeEventListener('visibilitychange', handleVisibilityChange);
        }
    }

    function updateIntervalMs(ms: number): void {
        baseMs.value = Math.max(2000, Math.min(60000, ms));
    }

    if (getCurrentInstance()) {
        onBeforeUnmount(stop);
    }

    return {
        inFlight,
        isOffline,
        isPaused,
        consecutiveFailures,
        lastSuccessAt,
        baseMs,
        start,
        stop,
        runOnce,
        updateIntervalMs,
    };
}
