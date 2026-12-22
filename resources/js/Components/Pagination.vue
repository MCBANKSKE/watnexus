<script setup>
import { Link } from '@inertiajs/vue3'
defineProps({ page: Object }) // a Laravel paginator
</script>

<template>
    <div v-if="page && page.last_page > 1" class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-4 py-3 text-sm dark:border-gray-800">
        <p class="text-gray-500">Showing {{ page.from }}–{{ page.to }} of {{ page.total }}</p>
        <nav class="flex flex-wrap gap-1">
            <template v-for="(l, i) in page.links" :key="i">
                <Link v-if="l.url" :href="l.url" preserve-scroll preserve-state
                      :class="['rounded-md px-2.5 py-1', l.active ? 'bg-brand-600 text-white' : 'text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800']" v-html="l.label" />
                <span v-else class="px-2.5 py-1 text-gray-400" v-html="l.label" />
            </template>
        </nav>
    </div>
</template>
