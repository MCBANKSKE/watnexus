<script setup>
defineProps({ label: String, value: [String, Number], hint: String, icon: [Object, Function], tone: { type: String, default: 'brand' } })
</script>

<template>
    <div class="card p-5">
        <div class="flex items-center justify-between gap-3">
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ label }}</p>
            <component :is="icon" v-if="icon" :class="['size-5', tone === 'brand' ? 'text-brand-600' : tone === 'red' ? 'text-red-500' : tone === 'amber' ? 'text-amber-500' : 'text-sky-500']" />
        </div>
        <p class="mt-2 text-2xl font-semibold tracking-tight">{{ value }}</p>
        <p v-if="hint" class="mt-1 text-xs text-gray-500">{{ hint }}</p>
    </div>
</template>
