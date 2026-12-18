<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DeveloperLayout from '@/components/DeveloperLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const loading = ref(true);
const tickets = ref<any[]>([]);
const inquiries = ref<any[]>([]);
const replyText = ref<Record<number, string>>({});

async function load(): Promise<void> {
    loading.value = true;
    try {
        const [tRes, iRes] = await Promise.all([
            api.get('/developer/support/tickets'),
            api.get('/developer/support/inquiries'),
        ]);
        tickets.value = tRes.data.data;
        inquiries.value = iRes.data.data;
    } finally {
        loading.value = false;
    }
}

async function sendReply(ticketId: number): Promise<void> {
    const body = replyText.value[ticketId]?.trim();
    if (!body) return;
    await api.post(`/developer/support/tickets/${ticketId}/reply`, { body });
    replyText.value[ticketId] = '';
    await load();
}

async function resolveInquiry(inquiryId: number): Promise<void> {
    await api.patch(`/developer/support/inquiries/${inquiryId}`, { status: 'resolved' });
    await load();
}

onMounted(load);
</script>

<template>
    <DeveloperLayout>
        <h2 class="text-2xl font-bold text-(--ros-text-primary)">{{ t('dev.nav.support') }}</h2>

        <SkeletonLoader v-if="loading" variant="cards" :columns="2" :count="4" class="mt-6" />

        <div v-else class="mt-6 grid gap-6 lg:grid-cols-2">
            <div class="space-y-4">
                <h3 class="text-sm font-bold">{{ t('dev.support_view.tickets_heading') }}</h3>
                <div v-for="ticket in tickets" :key="ticket.id" class="ros-glass rounded-3xl p-5 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="font-mono font-bold text-(--ros-primary)">{{ ticket.ticket_number }}</span>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 font-mono">{{ ticket.status }}</span>
                    </div>
                    <p class="mt-2 font-bold text-(--ros-text-primary)">{{ ticket.subject }}</p>
                    <p class="text-(--ros-text-secondary)">{{ ticket.restaurant?.name }} — {{ ticket.author?.email }}</p>
                    <div class="mt-3 space-y-2 border-t border-(--ros-border) pt-3">
                        <div v-for="msg in ticket.messages" :key="msg.id" class="rounded-xl bg-white/80 p-2.5">
                            <p class="font-semibold">{{ msg.sender?.name }}</p>
                            <p class="mt-0.5 text-(--ros-text-secondary)">{{ msg.body }}</p>
                        </div>
                    </div>
                    <div class="mt-3 flex gap-2">
                        <input
                            v-model="replyText[ticket.id]"
                            type="text"
                            :placeholder="t('dev.support_view.reply_placeholder')"
                            class="flex-1 rounded-xl border border-(--ros-border) bg-white px-3 py-1.5"
                        />
                        <button type="button" class="rounded-xl bg-(--ros-primary) px-3.5 py-1.5 font-semibold text-white" @click="sendReply(ticket.id)">
                            {{ t('dev.actions.reply') }}
                        </button>
                    </div>
                </div>
            </div>

            <div class="space-y-4">
                <h3 class="text-sm font-bold">{{ t('dev.support_view.inquiries_heading') }}</h3>
                <div v-for="inq in inquiries" :key="inq.id" class="ros-glass rounded-3xl p-5 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-(--ros-text-primary)">{{ inq.subject }}</span>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 font-mono">{{ inq.status }}</span>
                    </div>
                    <p class="mt-1 text-(--ros-text-secondary)">{{ inq.name }} ({{ inq.email }}) — {{ inq.restaurant_name || '-' }}</p>
                    <p class="mt-2 rounded-xl bg-white/80 p-3 text-(--ros-text-primary)">{{ inq.message }}</p>
                    <button
                        v-if="inq.status !== 'resolved'"
                        type="button"
                        class="mt-3 rounded-xl bg-(--ros-success) px-3.5 py-1.5 font-semibold text-white"
                        @click="resolveInquiry(inq.id)"
                    >
                        {{ t('dev.support_view.mark_resolved') }}
                    </button>
                </div>
            </div>
        </div>
    </DeveloperLayout>
</template>
