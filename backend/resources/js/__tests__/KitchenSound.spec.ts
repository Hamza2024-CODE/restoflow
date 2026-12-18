import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { useKitchenSound } from '@/composables/useKitchenSound';

function mockAudioContext(): { startSpy: ReturnType<typeof vi.fn> } {
    const startSpy = vi.fn();
    class FakeAudioContext {
        state = 'running';
        currentTime = 0;
        destination = {};
        resume = vi.fn().mockResolvedValue(undefined);
        createOscillator() {
            return {
                type: 'sine',
                frequency: { setValueAtTime: vi.fn() },
                connect: vi.fn(),
                start: startSpy,
                stop: vi.fn(),
            };
        }
        createGain() {
            return {
                gain: { setValueAtTime: vi.fn(), exponentialRampToValueAtTime: vi.fn() },
                connect: vi.fn(),
            };
        }
    }
    (window as any).AudioContext = FakeAudioContext;
    return { startSpy };
}

describe('useKitchenSound composable', () => {
    beforeEach(() => {
        localStorage.clear();
        delete (window as any).AudioContext;
        delete (window as any).webkitAudioContext;
    });

    afterEach(() => {
        vi.restoreAllMocks();
    });

    it('stays silent until explicitly unlocked and deduplicates identical polling event IDs', () => {
        const { startSpy } = mockAudioContext();
        const sound = useKitchenSound();

        // Even before unlock, events do NOT trigger audio playback
        expect(sound.notifyEvent('new:ord-1', 'new_order')).toBe(false);
        expect(startSpy).not.toHaveBeenCalled();

        // User clicks Enable Sound -> unlocks AudioContext and plays confirmation chime (2 notes)
        sound.enableAndUnlock();
        expect(sound.soundEnabled.value).toBe(true);
        expect(sound.audioUnlocked.value).toBe(true);
        expect(localStorage.getItem('ros_kds_sound_enabled')).toBe('true');
        const unlockCount = startSpy.mock.calls.length;
        expect(unlockCount).toBe(2);

        // Fresh event plays chime
        expect(sound.notifyEvent('new:ord-2', 'urgent_order')).toBe(true);
        expect(startSpy.mock.calls.length).toBe(unlockCount + 3);

        // Repeated identical event from polling must NOT replay sound
        expect(sound.notifyEvent('new:ord-2', 'urgent_order')).toBe(false);
        expect(startSpy.mock.calls.length).toBe(unlockCount + 3);

        // Mute suppresses future sounds and persists preference
        sound.mute();
        expect(sound.soundEnabled.value).toBe(false);
        expect(localStorage.getItem('ros_kds_sound_enabled')).toBe('false');
        expect(sound.notifyEvent('new:ord-3', 'new_order')).toBe(false);
    });

    it('falls back gracefully without throwing when Web Audio API is unavailable', () => {
        const sound = useKitchenSound();
        expect(sound.audioSupported.value).toBe(false);
        sound.toggle();
        expect(sound.audioUnlocked.value).toBe(false);
        expect(() => sound.notifyEvent('new:ord-x', 'delayed_order')).not.toThrow();
    });
});
