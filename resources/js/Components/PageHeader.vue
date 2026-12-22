<script setup>
import { Link } from '@inertiajs/vue3'
import { ArrowLeft } from 'lucide-vue-next'
defineProps({ title: String, description: String, back: String })
</script>

<template>
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <Link v-if="back" :href="back" class="mb-1 inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-800 dark:hover:text-gray-200"><ArrowLeft class="size-4" /> Back</Link>
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">{{ title }}</h1>
            <p v-if="description" class="mt-1 max-w-3xl text-sm text-gray-500 dark:text-gray-400">{{ description }}</p>
            <slot name="below" />
        </div>
        <div v-if="$slots.default" class="flex flex-wrap items-center gap-2"><slot /></div>
    </div>
</template>
