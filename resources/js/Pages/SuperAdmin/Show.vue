<script setup>
import { Head, Link } from '@inertiajs/vue3'
import { Pencil } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import Card from '../../Components/Card.vue'
import Btn from '../../Components/Btn.vue'
import Cell from '../../Components/Cell.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import ActionButton from '../../Components/ActionButton.vue'

const props = defineProps({ resource: Object, id: [Number, String], detail: Object, actions: Array, editable: Boolean })
const base = `/super-admin/${props.resource.slug}`
const grid = { 1: '', 2: 'sm:grid-cols-2', 3: 'sm:grid-cols-2 lg:grid-cols-3', 4: 'sm:grid-cols-2 lg:grid-cols-4', 6: 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-6' }
const json = (v) => JSON.stringify(v, null, 2)
</script>

<template>
    <Head :title="detail.title" />
    <PageHeader :title="detail.title" :description="detail.subtitle" :back="base">
        <StatusBadge v-if="detail.badge" :status="detail.badge" class="self-center" />
        <ActionButton v-for="a in actions" :key="a.key" :action="a" :url="`${base}/${id}/actions/${a.key}`" />
        <Btn v-if="editable" :href="`${base}/${id}/edit`" :icon="Pencil">Edit</Btn>
    </PageHeader>
    <div class="space-y-6">
        <template v-for="(s, i) in detail.sections" :key="i">
            <Card v-if="s.fields" :title="s.title">
                <dl :class="['grid gap-x-6 gap-y-4 text-sm', grid[s.columns || 3]]">
                    <div v-for="(f, j) in s.fields" :key="j" :class="f[2] === 'pre' ? 'col-span-full' : ''"><dt class="text-xs text-gray-500">{{ f[0] }}</dt><dd class="mt-1 break-words"><Cell :type="f[2] || 'text'" :value="f[1]" /></dd></div>
                </dl>
            </Card>
            <Card v-else-if="s.table" :title="`${s.title} (${s.table.rows.length})`" :padded="false">
                <p v-if="!s.table.rows.length" class="p-5 text-sm text-gray-500">None.</p>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr><th v-for="c in s.table.columns" :key="c.key" class="th">{{ c.label }}</th></tr></thead>
                        <tbody>
                            <tr v-for="r in s.table.rows" :key="r.id" class="border-t border-gray-100 dark:border-gray-800">
                                <td v-for="(c, k) in s.table.columns" :key="c.key" class="td">
                                    <Link v-if="k === 0 && s.table.link" :href="`/super-admin/${s.table.link}/${r.id}`" class="hover:underline"><Cell :type="c.type" :value="r[c.key]" :sub="r[`${c.key}_sub`]" /></Link>
                                    <Cell v-else :type="c.type" :value="r[c.key]" :sub="r[`${c.key}_sub`]" />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Card>
            <Card v-else-if="'json' in s" :title="s.title" :padded="false">
                <pre class="max-h-[32rem] overflow-auto rounded-b-xl bg-[#0c1714] p-4 text-xs leading-relaxed text-[#d7f5e5]">{{ json(s.json) }}</pre>
            </Card>
        </template>
    </div>
</template>
