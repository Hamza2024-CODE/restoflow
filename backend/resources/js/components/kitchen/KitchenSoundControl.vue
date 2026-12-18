<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { Volume2, VolumeX } from 'lucide-vue-next';

defineProps<{
    soundEnabled: boolean;
    audioUnlocked: boolean;
    audioSupported: boolean;
    darkMode: boolean;
}>();

const emit = defineEmits<{
    (e: 'toggle'): void;
}>();

const { t } = useI18n();
</script>

<template>
    <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-(--ros-primary)"
        :class="
            soundEnabled && audioUnlocked
                ? 'border-emerald-500/40 bg-emerald-500/15 text-emerald-600 dark:text-emerald-300'
                : soundEnabled && !audioUnlocked
                  ? 'border-amber-500/40 bg-amber-500/15 text-amber-700 dark:text-amber-300'
                  : darkMode
                    ? 'border-slate-700 bg-slate-800 text-slate-300 hover:bg-slate-700'
                    : 'border-(--ros-border) bg-white text-(--ros-text-secondary) hover:bg-slate-50'
        "
        @click="emit('toggle')"
    >
        <Volume2 v-if="soundEnabled" class="h-4 w-4 shrink-0" />
        <VolumeX v-else class="h-4 w-4 shrink-0" />
        <span v-if="!audioSupported">{{ t('kds.sound_unavailable') }}</span>
        <span v-else-if="soundEnabled && !audioUnlocked">{{ t('kds.sound_enable') }}</span>
        <span v-else-if="soundEnabled">{{ t('kds.sound_on') }}</span>
        <span v-else>{{ t('kds.sound_muted') }}</span>
    </button>
</template>
