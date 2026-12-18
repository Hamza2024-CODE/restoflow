<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DeveloperLayout from '@/components/DeveloperLayout.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const settings = ref<Array<{ id: number; key: string; group: string; valueJson: string }>>([]);
const feedback = ref<string | null>(null);

async function load(): Promise<void> {
    const { data } = await api.get('/developer/settings');
    settings.value = data.data.map((s: any) => ({
        id: s.id,
        key: s.key,
        group: s.group,
        valueJson: JSON.stringify(s.value, null, 2),
    }));
}

async function saveSetting(item: { key: string; group: string; valueJson: string }): Promise<void> {
    const parsed = JSON.parse(item.valueJson);
    await api.patch('/developer/settings', {
        key: item.key,
        group: item.group,
        value: parsed,
    });
    feedback.value = `Saved ${item.key}`;
}

onMounted(load);
</script>

<template>
    <DeveloperLayout>
        <h2 class="text-xl font-bold text-(--ros-text-primary)">{{ t('dev.nav.settings') }}</h2>
        <div v-if="feedback" class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-medium text-emerald-800">{{ feedback }}</div>

        <div class="mt-6 grid gap-5 md:grid-cols-2">
            <div v-for="item in settings" :key="item.key" class="rounded-2xl border border-(--ros-border) bg-white p-5 text-xs">
                <p class="font-mono font-bold text-(--ros-primary)">{{ item.key }}</p>
                <p class="text-[11px] text-(--ros-text-secondary)">Group: {{ item.group }}</p>
                <textarea v-model="item.valueJson" rows="6" class="mt-3 w-full rounded-xl border border-(--ros-border) bg-(--ros-bg-light) p-3 font-mono text-[11px]" />
                <button type="button" class="mt-3 rounded-xl bg-(--ros-bg-dark) px-4 py-2 font-semibold text-white" @click="saveSetting(item)">
                    {{ t('dev.actions.save') }}
                </button>
            </div>
        </div>
    </DeveloperLayout>
</template>
