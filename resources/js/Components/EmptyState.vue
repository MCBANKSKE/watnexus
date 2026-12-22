<script setup>
import { Inbox } from 'lucide-vue-next'
defineProps({ title: String, hint: String, icon: { type: [Object, Function], default: () => Inbox } })
</script>

<template>
    <div class="flex flex-col items-center px-6 py-12 text-center">
        <component :is="icon" class="size-10 text-gray-300 dark:text-gray-600" />
        <p class="mt-3 font-medium text-gray-700 dark:text-gray-300">{{ title }}</p>
        <p v-if="hint" class="mt-1 max-w-md text-sm text-gray-500">{{ hint }}</p>
        <div v-if="$slots.default" class="mt-4"><slot /></div>
    </div>
</template>
