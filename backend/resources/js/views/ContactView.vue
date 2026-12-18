<script setup lang="ts">
import { reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { AlertCircle, CheckCircle2, Mail } from 'lucide-vue-next';
import PublicLayout from '@/components/PublicLayout.vue';
import { useScrollEffects } from '@/composables/useScrollEffects';
import { api } from '@/services/api';

const { t } = useI18n();
const contactRoot = ref<HTMLElement | null>(null);
useScrollEffects(contactRoot);

const form = reactive({
    name: '',
    email: '',
    phone: '',
    restaurant_name: '',
    subject: '',
    message: '',
});

const loading = ref(false);
const error = ref<string | null>(null);
const submittedUuid = ref<string | null>(null);

async function submit(): Promise<void> {
    error.value = null;
    submittedUuid.value = null;
    loading.value = true;
    try {
        const { data } = await api.post('/public/contact', form);
        submittedUuid.value = data.inquiry_uuid;
        form.name = '';
        form.email = '';
        form.phone = '';
        form.restaurant_name = '';
        form.subject = '';
        form.message = '';
    } catch (err: any) {
        const firstErr = err?.response?.data?.errors ? Object.values(err.response.data.errors).flat()[0] : null;
        error.value = (firstErr as string) || err?.response?.data?.message || 'Unable to submit inquiry.';
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <PublicLayout>
        <div ref="contactRoot" class="relative overflow-hidden">
            <div class="pointer-events-none absolute -top-20 start-1/4 h-80 w-80 rounded-full bg-blue-400/20 blur-3xl" />
            <div class="pointer-events-none absolute bottom-10 end-1/4 h-72 w-72 rounded-full bg-emerald-400/15 blur-3xl" />

            <section class="relative mx-auto max-w-4xl px-6 pt-28 pb-16 sm:px-10">
                <div class="ros-glass scroll-reveal rounded-3xl p-6 sm:p-10">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-(--ros-primary)">
                        <Mail class="h-5 w-5" />
                    </span>
                    <div>
                        <h1 class="text-2xl font-bold text-(--ros-text-primary)">{{ t('public.contact_title') }}</h1>
                        <p class="text-xs text-(--ros-text-secondary)">{{ t('public.contact_subtitle') }}</p>
                    </div>
                </div>

                <div v-if="submittedUuid" class="mt-5 flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-xs text-emerald-800">
                    <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-(--ros-success)" />
                    <span>{{ t('public.contact_sent', { uuid: submittedUuid }) }}</span>
                </div>

                <div v-if="error" class="mt-5 flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 p-3.5 text-xs text-red-800">
                    <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-(--ros-danger)" />
                    <span>{{ error }}</span>
                </div>

                <form class="mt-6 grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                    <div>
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.owner_name') }}</label>
                        <input v-model="form.name" type="text" required class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2 text-sm focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.email') }}</label>
                        <input v-model="form.email" type="email" required class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2 text-sm focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.owner_phone') }}</label>
                        <input v-model="form.phone" type="tel" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2 text-sm focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.restaurant_name') }}</label>
                        <input v-model="form.restaurant_name" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2 text-sm focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.subject') }}</label>
                        <input v-model="form.subject" type="text" required class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2 text-sm focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.message') }}</label>
                        <textarea v-model="form.message" rows="5" required minlength="10" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2 text-sm focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <div class="sm:col-span-2">
                        <button
                            type="submit"
                            :disabled="loading"
                            class="w-full rounded-xl bg-(--ros-primary) px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-(--ros-primary-hover) disabled:opacity-60"
                        >
                            {{ loading ? t('auth.loading') : t('public.contact_submit') }}
                        </button>
                    </div>
                </form>
                </div>
            </section>
        </div>
    </PublicLayout>
</template>
