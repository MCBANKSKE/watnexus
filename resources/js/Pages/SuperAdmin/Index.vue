<script setup>
import { ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { Plus } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import DataTable from '../../Components/DataTable.vue'
import Btn from '../../Components/Btn.vue'
import Cell from '../../Components/Cell.vue'

const props = defineProps({ resource: Object, columns: Array, filterDefs: Array, bulkActions: Array, filters: Object, rows: Object })
const selected = ref([])
const base = `/super-admin/${props.resource.slug}`
function bulk(a) { router.post(`${base}/bulk/${a.key}`, { ids: selected.value }, { preserveScroll: true, onSuccess: () => (selected.value = []) }) }
</script>

<template>
    <Head :title="resource.title" />
    <PageHeader :title="resource.title" :description="resource.description">
        <Btn v-if="resource.creatable" :href="`${base}/create`" :icon="Plus">New {{ resource.singular.toLowerCase() }}</Btn>
    </PageHeader>
    <DataTable v-model:selected="selected" :selectable="bulkActions.length > 0" :page="rows" :columns="columns" :filters="filters" :search-placeholder="`Search ${resource.title.toLowerCase()}`" :empty="`No ${resource.title.toLowerCase()} found`" :row-href="(r) => (resource.hasDetail ? `${base}/${r.id}` : `${base}/${r.id}/edit`)">
        <template #filters="{ reload }">
            <select v-for="f in filterDefs" :key="f.key" class="input w-auto" :value="filters[f.key] ?? ''" @change="reload({ [f.key]: $event.target.value || undefined })">
                <option value="">{{ f.label }}: all</option>
                <option v-for="o in f.options" :key="o.value" :value="o.value">{{ o.label }}</option>
            </select>
        </template>
        <template #bulk><Btn v-for="a in bulkActions" :key="a.key" size="sm" variant="secondary" @click="bulk(a)">{{ a.label }}</Btn></template>
        <template v-for="c in columns" :key="c.key" #[`cell-${c.key}`]="{ row }"><Cell :type="c.type" :value="row[c.key]" :sub="row[`${c.key}_sub`]" /></template>
    </DataTable>
</template>
