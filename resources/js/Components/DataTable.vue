<script setup>
// A server-paginated table. Search and filters live in the URL query, so
// links and the back button keep them.
import { ref, watch } from 'vue'
import { router, Link } from '@inertiajs/vue3'
import { Search } from 'lucide-vue-next'
import Pagination from './Pagination.vue'
import EmptyState from './EmptyState.vue'

const props = defineProps({
    page: Object, // Laravel paginator: { data, links, from, to, total, last_page }
    rows: Array, // or plain rows without pagination
    columns: Array, // [{ key, label, class }]
    filters: { type: Object, default: () => ({}) }, // current query values
    searchable: { type: Boolean, default: true },
    searchPlaceholder: { type: String, default: 'Search…' },
    rowHref: Function,
    empty: { type: String, default: 'Nothing here yet.' },
    emptyHint: String,
    selectable: Boolean,
})
const selected = defineModel('selected', { type: Array, default: () => [] })
function toggleAll(e) {
    selected.value = e.target.checked ? list().map((r) => r.id) : []
}
function toggle(id) {
    selected.value = selected.value.includes(id) ? selected.value.filter((x) => x !== id) : [...selected.value, id]
}

const search = ref(props.filters.search ?? '')
let timer
watch(search, (value) => {
    clearTimeout(timer)
    timer = setTimeout(() => reload({ search: value || undefined }), 300)
})

function reload(changes) {
    router.get(window.location.pathname, { ...props.filters, ...changes, page: undefined }, { preserveState: true, preserveScroll: true, replace: true })
}
defineExpose({ reload })

const list = () => props.page?.data ?? props.rows ?? []
</script>

<template>
    <div class="card overflow-hidden">
        <div v-if="searchable || $slots.filters" class="flex flex-wrap items-center gap-2 border-b border-gray-100 p-3 dark:border-gray-800">
            <div v-if="searchable" class="relative min-w-52 flex-1">
                <Search class="pointer-events-none absolute top-2.5 left-3 size-4 text-gray-400" />
                <input v-model="search" type="search" class="input pl-9" :placeholder="searchPlaceholder" />
            </div>
            <slot name="filters" :reload="reload" />
        </div>
        <div v-if="selectable && selected.length" class="flex flex-wrap items-center gap-2 border-b border-gray-100 bg-brand-50/60 px-4 py-2 text-sm dark:border-gray-800 dark:bg-brand-900/20">
            <span class="font-medium">{{ selected.length }} selected</span>
            <slot name="bulk" :selected="selected" :clear="() => (selected = [])" />
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-100 dark:divide-gray-800">
                <thead class="bg-gray-50/80 dark:bg-gray-900/60">
                    <tr><th v-if="selectable" class="th w-10"><input type="checkbox" class="size-4 accent-brand-600" aria-label="Select all" :checked="list().length && selected.length === list().length" @change="toggleAll" /></th><th v-for="c in columns" :key="c.key" :class="['th', c.class]">{{ c.label }}</th><th v-if="$slots.actions" class="th text-right"><span class="sr-only">Actions</span></th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    <tr v-for="row in list()" :key="row.id" :class="['group', rowHref ? 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/50' : '']" @click="rowHref && router.visit(rowHref(row))">
                        <td v-if="selectable" class="td w-10" @click.stop><input type="checkbox" class="size-4 accent-brand-600" :checked="selected.includes(row.id)" aria-label="Select row" @change="toggle(row.id)" /></td>
                        <td v-for="c in columns" :key="c.key" :class="['td', c.class]">
                            <slot :name="`cell-${c.key}`" :row="row" :value="row[c.key]">{{ row[c.key] ?? '—' }}</slot>
                        </td>
                        <td v-if="$slots.actions" class="td text-right whitespace-nowrap" @click.stop><slot name="actions" :row="row" /></td>
                    </tr>
                </tbody>
            </table>
            <EmptyState v-if="!list().length" :title="empty" :hint="emptyHint"><slot name="empty" /></EmptyState>
        </div>
        <Pagination :page="page" />
    </div>
</template>
