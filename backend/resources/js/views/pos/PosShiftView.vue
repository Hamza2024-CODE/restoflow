<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { posService } from '@/services/posService';
import PosNavBar from '@/components/pos/PosNavBar.vue';
import PosShiftSummary from '@/components/pos/PosShiftSummary.vue';

const route = useRoute();
const darkMode = ref(localStorage.getItem('ros_pos_dark_mode') === 'true');
const report = ref<any>(null);
const errorMessage = ref('');

function toggleTheme(): void {
    darkMode.value = !darkMode.value;
    localStorage.setItem('ros_pos_dark_mode', darkMode.value ? 'true' : 'false');
}

onMounted(async () => {
    try {
        let sessionUuid = String(route.params.sessionUuid || '');
        if (!sessionUuid) {
            const list = await posService.listSessions();
            sessionUuid = list[0]?.uuid || '';
        }
        if (sessionUuid) {
            report.value = await posService.getSessionReport(sessionUuid);
        }
    } catch (err: any) {
        errorMessage.value = err?.response?.data?.message || 'Unable to load shift report.';
    }
});
</script>

<template>
    <div class="min-h-screen transition-colors" :class="darkMode ? 'dark bg-[#0F172A] text-slate-100' : 'bg-[#F8FAFC] text-[#0F172A]'">
        <PosNavBar :dark-mode="darkMode" @toggle-theme="toggleTheme" />

        <main class="mx-auto max-w-6xl space-y-5 px-4 py-6 lg:px-6">
            <div v-if="errorMessage" role="alert" class="rounded-xl border border-red-500/45 bg-red-600/15 px-4 py-3 text-xs font-semibold text-red-500">
                {{ errorMessage }}
            </div>

            <PosShiftSummary
                v-if="report"
                :report="report"
                :currency-code="report.session?.currency_code || 'DZD'"
                :currency-minor-unit="2"
                :dark-mode="darkMode"
            />
        </main>
    </div>
</template>
