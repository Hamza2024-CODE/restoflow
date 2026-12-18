import { computed, onMounted, onUnmounted, ref } from 'vue';

interface BeforeInstallPromptEvent extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

export function usePwaInstall() {
    const deferredPrompt = ref<BeforeInstallPromptEvent | null>(null);
    const installOutcome = ref<'idle' | 'accepted' | 'dismissed' | 'ios_guide'>('idle');
    const isStandalone = ref(false);

    const isIos = computed(() => {
        if (typeof navigator === 'undefined') return false;
        return /iPad|iPhone|iPod/.test(navigator.userAgent);
    });

    function handleBeforeInstall(event: Event): void {
        event.preventDefault();
        deferredPrompt.value = event as BeforeInstallPromptEvent;
    }

    onMounted(() => {
        if (typeof window === 'undefined') return;
        isStandalone.value = window.matchMedia?.('(display-mode: standalone)').matches || (navigator as { standalone?: boolean }).standalone === true;
        window.addEventListener('beforeinstallprompt', handleBeforeInstall);
    });

    onUnmounted(() => {
        if (typeof window === 'undefined') return;
        window.removeEventListener('beforeinstallprompt', handleBeforeInstall);
    });

    async function promptInstall(): Promise<void> {
        if (deferredPrompt.value) {
            await deferredPrompt.value.prompt();
            const choice = await deferredPrompt.value.userChoice;
            installOutcome.value = choice.outcome === 'accepted' ? 'accepted' : 'dismissed';
            deferredPrompt.value = null;
            return;
        }
        installOutcome.value = 'ios_guide';
    }

    return {
        canPromptNativeInstall: computed(() => deferredPrompt.value !== null),
        isIos,
        isStandalone,
        installOutcome,
        promptInstall,
    };
}
