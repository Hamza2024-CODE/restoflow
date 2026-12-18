<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { FileText, Receipt } from 'lucide-vue-next';
import type { InvoiceFormat } from '@/services/invoiceService';

defineProps<{
    modelValue: InvoiceFormat;
}>();

const emit = defineEmits<{
    (e: 'update:modelValue', format: InvoiceFormat): void;
}>();

const { t } = useI18n();

const options: Array<{ value: InvoiceFormat; labelKey: string; width: string; icon: typeof FileText }> = [
    { value: 'a4', labelKey: 'invoices.format_a4', width: '210x297mm', icon: FileText },
    { value: 'thermal_80mm', labelKey: 'invoices.format_80mm', width: '80mm', icon: Receipt },
    { value: 'thermal_58mm', labelKey: 'invoices.format_58mm', width: '58mm', icon: Receipt },
];
</script>

<template>
    <div class="inline-flex flex-wrap gap-2" role="group" aria-label="Invoice print format">
        <button
            v-for="opt in options"
            :key="opt.value"
            type="button"
            class="inline-flex items-center gap-2 rounded-xl border px-3.5 py-2 text-sm font-medium transition"
            :class="
                modelValue === opt.value
                    ? 'border-(--ros-primary) bg-(--ros-primary) text-white'
                    : 'border-(--ros-border) bg-white text-(--ros-text-primary) hover:border-(--ros-primary)'
            "
            :aria-pressed="modelValue === opt.value"
            @click="emit('update:modelValue', opt.value)"
        >
            <component :is="opt.icon" class="h-4 w-4 shrink-0" />
            <span>{{ t(opt.labelKey) }}</span>
            <span class="font-mono text-xs opacity-80">{{ opt.width }}</span>
        </button>
    </div>
</template>
