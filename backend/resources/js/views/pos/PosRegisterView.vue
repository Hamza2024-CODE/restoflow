<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { ArrowDownLeft, ArrowUpRight, Lock, Plus, Unlock, Vault } from 'lucide-vue-next';
import { formatPosMinor, posService, type CashRegisterRecord, type CashRegisterSessionRecord } from '@/services/posService';
import PosNavBar from '@/components/pos/PosNavBar.vue';
import type { LocaleCode } from '@/types';

const { t, locale } = useI18n();
const darkMode = ref(localStorage.getItem('ros_pos_dark_mode') === 'true');
const registers = ref<CashRegisterRecord[]>([]);
const sessions = ref<CashRegisterSessionRecord[]>([]);
const errorMessage = ref('');
const openingFloat = ref<Record<string, number>>({});
const closingActual = ref<Record<string, number>>({});
const movementAmount = ref<Record<string, number>>({});
const movementReason = ref<Record<string, string>>({});
const newRegForm = ref({ code: '', name_en: '', name_fr: '', name_ar: '', location: '' });

function pickName(map: Record<string, string | undefined> | undefined): string {
    if (!map) return '';
    const loc = locale.value as LocaleCode;
    return map[loc] || map.en || map.fr || map.ar || '';
}

function toggleTheme(): void {
    darkMode.value = !darkMode.value;
    localStorage.setItem('ros_pos_dark_mode', darkMode.value ? 'true' : 'false');
}

async function loadData(): Promise<void> {
    try {
        const [regs, sess] = await Promise.all([posService.listRegisters(), posService.listSessions()]);
        registers.value = regs;
        sessions.value = sess;
        regs.forEach((r) => {
            if (openingFloat.value[r.uuid] === undefined) openingFloat.value[r.uuid] = 0;
            if (r.open_session && closingActual.value[r.uuid] === undefined) {
                closingActual.value[r.uuid] = r.open_session.expected_cash_minor;
            }
        });
    } catch (err: any) {
        errorMessage.value = err?.response?.data?.message || 'Unable to load cash registers.';
    }
}

async function createRegister(): Promise<void> {
    if (!newRegForm.value.code.trim() || !newRegForm.value.name_en.trim()) return;
    errorMessage.value = '';
    try {
        await posService.createRegister({
            code: newRegForm.value.code.trim().toUpperCase(),
            name: {
                en: newRegForm.value.name_en.trim(),
                fr: newRegForm.value.name_fr.trim() || newRegForm.value.name_en.trim(),
                ar: newRegForm.value.name_ar.trim() || newRegForm.value.name_en.trim(),
            },
            location: newRegForm.value.location.trim() || undefined,
        });
        newRegForm.value = { code: '', name_en: '', name_fr: '', name_ar: '', location: '' };
        await loadData();
    } catch (err: any) {
        errorMessage.value = err?.response?.data?.message || 'Failed to create register.';
    }
}

async function openShift(reg: CashRegisterRecord): Promise<void> {
    errorMessage.value = '';
    try {
        await posService.openRegister(reg.uuid, Number(openingFloat.value[reg.uuid] || 0));
        await loadData();
    } catch (err: any) {
        errorMessage.value = err?.response?.data?.message || 'Unable to open shift.';
    }
}

async function closeShift(reg: CashRegisterRecord): Promise<void> {
    errorMessage.value = '';
    try {
        await posService.closeRegister(reg.uuid, Number(closingActual.value[reg.uuid] || 0));
        await loadData();
    } catch (err: any) {
        errorMessage.value = err?.response?.data?.message || 'Unable to close shift.';
    }
}

async function submitCashMove(session: CashRegisterSessionRecord, kind: 'in' | 'out'): Promise<void> {
    const amt = Number(movementAmount.value[session.uuid] || 0);
    const reason = (movementReason.value[session.uuid] || '').trim();
    if (amt <= 0 || !reason) return;
    errorMessage.value = '';
    try {
        if (kind === 'in') await posService.cashIn(session.uuid, amt, reason);
        else await posService.cashOut(session.uuid, amt, reason);
        movementAmount.value[session.uuid] = 0;
        movementReason.value[session.uuid] = '';
        await loadData();
    } catch (err: any) {
        errorMessage.value = err?.response?.data?.message || 'Failed to post cash movement.';
    }
}

onMounted(loadData);
</script>

<template>
    <div class="min-h-screen transition-colors" :class="darkMode ? 'dark bg-[#0F172A] text-slate-100' : 'bg-[#F8FAFC] text-[#0F172A]'">
        <PosNavBar :dark-mode="darkMode" @toggle-theme="toggleTheme" />

        <main class="mx-auto max-w-6xl space-y-6 px-4 py-6 lg:px-6">
            <div v-if="errorMessage" role="alert" class="rounded-xl border border-red-500/45 bg-red-600/15 px-4 py-3 text-xs font-semibold text-red-500">
                {{ errorMessage }}
            </div>

            <!-- Create Register Bar -->
            <section class="rounded-2xl border p-4" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <h2 class="mb-3 flex items-center gap-2 text-sm font-extrabold">
                    <Vault class="h-4 w-4 text-(--ros-primary)" />
                    <span>{{ t('pos.create_register') }}</span>
                </h2>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-5">
                    <input v-model="newRegForm.code" type="text" :placeholder="t('pos.register_code')" class="rounded-xl border px-3 py-2 text-xs uppercase" :class="darkMode ? 'border-slate-700 bg-slate-950' : 'border-slate-300'" />
                    <input v-model="newRegForm.name_en" type="text" :placeholder="t('pos.register_name_en')" class="rounded-xl border px-3 py-2 text-xs" :class="darkMode ? 'border-slate-700 bg-slate-950' : 'border-slate-300'" />
                    <input v-model="newRegForm.name_fr" type="text" :placeholder="t('pos.register_name_fr')" class="rounded-xl border px-3 py-2 text-xs" :class="darkMode ? 'border-slate-700 bg-slate-950' : 'border-slate-300'" />
                    <input v-model="newRegForm.name_ar" dir="rtl" type="text" :placeholder="t('pos.register_name_ar')" class="rounded-xl border px-3 py-2 text-xs" :class="darkMode ? 'border-slate-700 bg-slate-950' : 'border-slate-300'" />
                    <button type="button" class="inline-flex items-center justify-center gap-1 rounded-xl bg-(--ros-primary) px-4 py-2 text-xs font-bold text-white" @click="createRegister">
                        <Plus class="h-3.5 w-3.5" />
                        <span>{{ t('pos.create_register') }}</span>
                    </button>
                </div>
            </section>

            <!-- Active Cash Registers Grid -->
            <section class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <article
                    v-for="reg in registers"
                    :key="reg.uuid"
                    class="rounded-2xl border p-5"
                    :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h3 class="text-base font-extrabold">{{ pickName(reg.name) }}</h3>
                            <p class="font-mono text-xs opacity-65">{{ reg.code }} <span v-if="reg.location">· {{ reg.location }}</span></p>
                        </div>
                        <span
                            class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-bold"
                            :class="reg.open_session ? 'bg-emerald-500/15 text-emerald-500' : 'bg-slate-500/15 text-slate-400'"
                        >
                            <Unlock v-if="reg.open_session" class="h-3 w-3" />
                            <Lock v-else class="h-3 w-3" />
                            <span>{{ reg.open_session ? t('pos.register_open') : t('pos.register_closed') }}</span>
                        </span>
                    </div>

                    <div v-if="reg.open_session" class="mt-4 space-y-3">
                        <div class="rounded-xl border p-3 text-xs" :class="darkMode ? 'border-slate-800 bg-slate-950' : 'border-slate-200 bg-slate-50'">
                            <div class="flex justify-between">
                                <span>{{ t('pos.expected_cash') }}</span>
                                <span class="font-mono font-extrabold text-emerald-500">{{ formatPosMinor(reg.open_session.expected_cash_minor, reg.open_session.currency_code) }}</span>
                            </div>
                        </div>

                        <!-- Cash In / Out -->
                        <div class="flex flex-wrap gap-2">
                            <input v-model.number="movementAmount[reg.open_session.uuid]" type="number" min="1" :placeholder="t('pos.movement_amount')" class="w-28 rounded-xl border px-2.5 py-2 text-xs font-mono" :class="darkMode ? 'border-slate-700 bg-slate-950' : 'border-slate-300'" />
                            <input v-model="movementReason[reg.open_session.uuid]" type="text" :placeholder="t('pos.movement_reason')" class="flex-1 rounded-xl border px-2.5 py-2 text-xs" :class="darkMode ? 'border-slate-700 bg-slate-950' : 'border-slate-300'" />
                            <button type="button" class="inline-flex items-center gap-1 rounded-xl bg-emerald-600 px-3 py-2 text-xs font-bold text-white" @click="submitCashMove(reg.open_session!, 'in')">
                                <ArrowDownLeft class="h-3.5 w-3.5" />
                                <span>{{ t('pos.cash_in') }}</span>
                            </button>
                            <button type="button" class="inline-flex items-center gap-1 rounded-xl bg-amber-500 px-3 py-2 text-xs font-bold text-slate-950" @click="submitCashMove(reg.open_session!, 'out')">
                                <ArrowUpRight class="h-3.5 w-3.5" />
                                <span>{{ t('pos.cash_out') }}</span>
                            </button>
                        </div>

                        <!-- Close Shift -->
                        <div class="flex flex-wrap items-center gap-2 border-t pt-3" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                            <input v-model.number="closingActual[reg.uuid]" type="number" min="0" :placeholder="t('pos.actual_cash')" class="flex-1 rounded-xl border px-3 py-2 text-xs font-mono" :class="darkMode ? 'border-slate-700 bg-slate-950' : 'border-slate-300'" />
                            <button type="button" class="rounded-xl bg-red-600 px-4 py-2 text-xs font-bold text-white" @click="closeShift(reg)">
                                {{ t('pos.close_shift') }}
                            </button>
                            <RouterLink :to="`/restaurant/pos/shifts/${reg.open_session.uuid}`" class="rounded-xl border px-3 py-2 text-xs font-bold">
                                {{ t('pos.view_shift_report') }}
                            </RouterLink>
                        </div>
                    </div>

                    <div v-else class="mt-4 flex items-center gap-2">
                        <input v-model.number="openingFloat[reg.uuid]" type="number" min="0" :placeholder="t('pos.opening_float')" class="flex-1 rounded-xl border px-3 py-2 text-xs font-mono" :class="darkMode ? 'border-slate-700 bg-slate-950' : 'border-slate-300'" />
                        <button type="button" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white" @click="openShift(reg)">
                            {{ t('pos.open_shift') }}
                        </button>
                    </div>
                </article>
            </section>

            <!-- Recent Shift History -->
            <section class="overflow-x-auto rounded-2xl border p-4" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <h2 class="mb-3 text-sm font-extrabold">{{ t('pos.shift_history') }}</h2>
                <table class="w-full text-xs">
                    <thead class="border-b opacity-75" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                        <tr>
                            <th class="py-2 text-start">{{ t('pos.register_col') }}</th>
                            <th class="py-2 text-start">{{ t('pos.cashier_label') }}</th>
                            <th class="py-2 text-start">{{ t('common.status') }}</th>
                            <th class="py-2 text-end">{{ t('pos.expected_cash') }}</th>
                            <th class="py-2 text-end">{{ t('pos.cash_difference') }}</th>
                            <th class="py-2 text-end">{{ t('pos.view_shift_report') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="s in sessions" :key="s.uuid" class="border-b last:border-0" :class="darkMode ? 'border-slate-800/70' : 'border-slate-100'">
                            <td class="py-2.5 font-bold">{{ s.cash_register?.code }}</td>
                            <td class="py-2.5">{{ s.opener?.name }}</td>
                            <td class="py-2.5 uppercase font-bold">{{ s.status }}</td>
                            <td class="py-2.5 text-end font-mono">{{ formatPosMinor(s.expected_cash_minor, s.currency_code) }}</td>
                            <td class="py-2.5 text-end font-mono">{{ s.cash_difference_minor !== null ? formatPosMinor(s.cash_difference_minor, s.currency_code) : '--' }}</td>
                            <td class="py-2.5 text-end">
                                <RouterLink :to="`/restaurant/pos/shifts/${s.uuid}`" class="font-bold text-(--ros-primary) hover:underline">
                                    {{ t('pos.view_shift_report') }}
                                </RouterLink>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </main>
    </div>
</template>
