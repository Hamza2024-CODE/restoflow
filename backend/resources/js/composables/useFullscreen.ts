import { onMounted, onUnmounted, ref } from 'vue';

/**
 * Provides reactive cross-browser fullscreen mode toggling for dashboards and public views.
 */
export function useFullscreen() {
    const isFullscreen = ref(false);

    function syncState(): void {
        if (typeof document === 'undefined') return;
        const doc = document as Document & { webkitFullscreenElement?: Element | null };
        isFullscreen.value = Boolean(document.fullscreenElement || doc.webkitFullscreenElement);
    }

    async function toggleFullscreen(): Promise<void> {
        if (typeof document === 'undefined') return;
        const doc = document as Document & {
            webkitFullscreenElement?: Element | null;
            webkitExitFullscreen?: () => Promise<void> | void;
        };
        const root = document.documentElement as HTMLElement & {
            webkitRequestFullscreen?: () => Promise<void> | void;
        };

        try {
            if (!document.fullscreenElement && !doc.webkitFullscreenElement) {
                if (typeof root.requestFullscreen === 'function') {
                    await root.requestFullscreen();
                } else if (typeof root.webkitRequestFullscreen === 'function') {
                    await root.webkitRequestFullscreen();
                }
            } else if (typeof document.exitFullscreen === 'function') {
                await document.exitFullscreen();
            } else if (typeof doc.webkitExitFullscreen === 'function') {
                await doc.webkitExitFullscreen();
            }
        } catch {
            // Browser rejected fullscreen request (e.g., headless test or unsupported iframe)
        } finally {
            syncState();
        }
    }

    onMounted(() => {
        if (typeof document === 'undefined') return;
        syncState();
        document.addEventListener('fullscreenchange', syncState);
        document.addEventListener('webkitfullscreenchange', syncState);
    });

    onUnmounted(() => {
        if (typeof document === 'undefined') return;
        document.removeEventListener('fullscreenchange', syncState);
        document.removeEventListener('webkitfullscreenchange', syncState);
    });

    return {
        isFullscreen,
        toggleFullscreen,
    };
}
