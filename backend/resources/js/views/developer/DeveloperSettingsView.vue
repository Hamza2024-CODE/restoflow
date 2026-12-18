<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DeveloperLayout from '@/components/DeveloperLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const loading = ref(true);
const settings = ref<Array<{ id: number; key: string; group: string; valueJson: string }>>([]);
const feedback = ref<string | null>(null);

async function load(): Promise<void> {
    loading.value = true;
    try {
        const { data } = await api.get('/developer/settings');
        settings.value = data.data.map((s: any) => ({
            id: s.id,
            key: s.key,
            group: s.group,
            valueJson: JSON.stringify(s.value, null, 2),
        }));
    } finally {
        loading.value = false;
    }
}

async function saveSetting(item: { key: string; group: string; valueJson: string }): Promise<void> {
    const parsed = JSON.parse(item.valueJson);
    await api.patch('/developer/settings', {
        key: item.key,
        group: item.group,
        value: parsed,
    });
    feedback.value = t('dev.settings_view.saved_msg', { key: item.key });
}

onMounted(load);
</script>

<template>
    <DeveloperLayout>
        <h2 class="text-2xl font-bold text-(--ros-text-primary)">{{ t('dev.nav.settings') }}</h2>
        <div v-if="feedback" class="mt-4 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-medium text-emerald-800">{{ feedback }}</div>

        <SkeletonLoader v-if="loading" variant="cards" :columns="2" :count="4" class="mt-6" />

        <div v-else class="mt-6 grid gap-5 md:grid-cols-2">
            <div v-for="item in settings" :key="item.key" class="ros-glass rounded-3xl p-5 text-xs">
                <p class="font-mono font-bold text-(--ros-primary)">{{ item.key }}</p>
                <p class="text-[11px] text-(--ros-text-secondary)">{{ t('dev.settings_view.group_label') }}: {{ item.group }}</p>
                <textarea v-model="item.valueJson" rows="6" dir="ltr" class="mt-3 w-full rounded-xl border border-(--ros-border) bg-white p-3 font-mono text-[11px]" />
                <button type="button" class="mt-3 rounded-xl bg-(--ros-bg-dark) px-4 py-2 font-semibold text-white" @click="saveSetting(item)">
                    {{ t('dev.actions.save') }}
                </button>
            </div>
        </div>
    </DeveloperLayout>
</template>
