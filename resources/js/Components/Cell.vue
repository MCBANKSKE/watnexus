<script setup>
// Renders one value by column type (Super Admin tables and detail fields).
import { Check, Minus } from 'lucide-vue-next'
import StatusBadge from './StatusBadge.vue'
import { number, dateTime, ago } from '../lib/format'
defineProps({ type: { type: String, default: 'text' }, value: null, sub: null })
</script>

<template>
    <template v-if="type === 'sub'"><p class="font-medium">{{ value ?? '—' }}</p><p v-if="sub" class="text-xs text-gray-500">{{ sub }}</p></template>
    <StatusBadge v-else-if="type === 'badge'" :status="value == null ? '' : String(value)" />
    <span v-else-if="type === 'number'">{{ value == null ? '—' : number(value) }}</span>
    <span v-else-if="type === 'datetime'" class="whitespace-nowrap">{{ value ? dateTime(value) : '—' }}</span>
    <span v-else-if="type === 'ago'" class="whitespace-nowrap text-gray-500" :title="value ? dateTime(value) : ''">{{ value ? ago(value) : '—' }}</span>
    <span v-else-if="type === 'mono'" class="font-mono text-xs">{{ value || '—' }}</span>
    <span v-else-if="type === 'bool'"><Check v-if="value" class="size-4 text-brand-600" /><Minus v-else class="size-4 text-gray-300" /></span>
    <p v-else-if="type === 'pre'" class="whitespace-pre-wrap">{{ value || '—' }}</p>
    <span v-else>{{ value === null || value === undefined || value === '' ? '—' : value }}</span>
</template>
