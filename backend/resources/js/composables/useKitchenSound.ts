import { ref } from 'vue';

export type KitchenAlertKind = 'new_order' | 'urgent_order' | 'delayed_order' | 'cancelled_order';

const SOUND_STORAGE_KEY = 'ros_kds_sound_enabled';

/**
 * Safe Web Audio API synthesizer respecting browser autoplay restrictions:
 * stays muted until explicitly unlocked by user interaction and deduplicates event IDs.
 */
export function useKitchenSound() {
    const soundEnabled = ref(localStorage.getItem(SOUND_STORAGE_KEY) === 'true');
    const audioUnlocked = ref(false);
    const audioSupported = ref(typeof window !== 'undefined' && Boolean((window as any).AudioContext || (window as any).webkitAudioContext));
    const seenEvents = new Set<string>();
    let ctx: AudioContext | null = null;

    function ensureContext(): AudioContext | null {
        if (typeof window === 'undefined') return null;
        const AudioCtor = (window as any).AudioContext || (window as any).webkitAudioContext;
        if (!AudioCtor) {
            audioSupported.value = false;
            return null;
        }
        if (!ctx) {
            ctx = new AudioCtor();
        }
        if (ctx && ctx.state === 'suspended') {
            ctx.resume().catch(() => {});
        }
        return ctx;
    }

    function enableAndUnlock(): void {
        soundEnabled.value = true;
        localStorage.setItem(SOUND_STORAGE_KEY, 'true');
        const audio = ensureContext();
        audioUnlocked.value = Boolean(audio);
        if (audio) {
            playToneSequence([587.33, 880], 0.09);
        }
    }

    function mute(): void {
        soundEnabled.value = false;
        localStorage.setItem(SOUND_STORAGE_KEY, 'false');
    }

    function toggle(): void {
        if (soundEnabled.value) {
            mute();
        } else {
            enableAndUnlock();
        }
    }

    function playToneSequence(freqs: number[], stepDurationSec = 0.11): void {
        const audio = ensureContext();
        if (!audio) return;

        try {
            const start = audio.currentTime;
            freqs.forEach((freq, idx) => {
                const osc = audio.createOscillator();
                const gain = audio.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, start + idx * stepDurationSec);
                gain.gain.setValueAtTime(0.08, start + idx * stepDurationSec);
                gain.gain.exponentialRampToValueAtTime(0.001, start + (idx + 1) * stepDurationSec);
                osc.connect(gain);
                gain.connect(audio.destination);
                osc.start(start + idx * stepDurationSec);
                osc.stop(start + (idx + 1) * stepDurationSec + 0.02);
            });
        } catch {
            audioSupported.value = false;
        }
    }

    function notifyEvent(eventKey: string, kind: KitchenAlertKind): boolean {
        if (seenEvents.has(eventKey)) {
            return false;
        }
        seenEvents.add(eventKey);

        // Keep memory bounded across multi-hour kitchen shifts
        if (seenEvents.size > 1000) {
            const first = seenEvents.values().next().value;
            if (first !== undefined) seenEvents.delete(first);
        }

        if (!soundEnabled.value || !audioUnlocked.value) {
            return false;
        }

        const pattern: Record<KitchenAlertKind, number[]> = {
            new_order: [659.25, 880],
            urgent_order: [880, 659.25, 987.77],
            delayed_order: [523.25, 523.25],
            cancelled_order: [392, 311.13],
        };

        playToneSequence(pattern[kind], 0.12);
        return true;
    }

    return {
        soundEnabled,
        audioUnlocked,
        audioSupported,
        seenEvents,
        enableAndUnlock,
        mute,
        toggle,
        notifyEvent,
    };
}
