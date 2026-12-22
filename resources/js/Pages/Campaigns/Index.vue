<script setup>
import { onMounted, onBeforeUnmount } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { Plus } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import DataTable from '../../Components/DataTable.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import Btn from '../../Components/Btn.vue'
import { number, dateTime } from '../../lib/format'

const props = defineProps({ campaigns: Object, filters: Object })
const columns = [
    { key: 'name', label: 'Campaign' },
    { key: 'status', label: 'Status' },
    { key: 'total', label: 'Recipients' },
    { key: 'delivered', label: 'Delivered', class: 'hidden md:table-cell' },
    { key: 'read', label: 'Read', class: 'hidden md:table-cell' },
    { key: 'failed', label: 'Failed', class: 'hidden lg:table-cell' },
    { key: 'when', label: 'When', class: 'hidden lg:table-cell' },
]
// Keep numbers fresh while something is sending.
let timer
onMounted(() => {
    timer = setInterval(() => {
        if (!document.hidden && props.campaigns.data.some((c) => ['running', 'scheduled'].includes(c.status))) router.reload({ only: ['campaigns'], preserveScroll: true })
    }, 5000)
})
onBeforeUnmount(() => clearInterval(timer))
</script>

<template>
    <Head title="Bulk campaigns" />
    <PageHeader title="Bulk campaigns" description="Send an approved template to your contact lists, now or on a schedule.">
        <Btn href="/admin/campaigns/create" :icon="Plus">New campaign</Btn>
    </PageHeader>
    <DataTable :page="campaigns" :columns="columns" :filters="filters" search-placeholder="Search campaigns" empty="No campaigns yet" empty-hint="Create a campaign to message many customers at once with an approved template." :row-href="(r) => `/admin/campaigns/${r.id}`">
        <template #filters="{ reload }">
            <select class="input w-auto" :value="filters.status ?? ''" @change="reload({ status: $event.target.value || undefined })">
                <option value="">All statuses</option><option value="draft">Draft</option><option value="scheduled">Scheduled</option><option value="running">Sending</option><option value="completed">Completed</option><option value="failed">Failed</option>
            </select>
        </template>
        <template #cell-name="{ row }"><p class="font-medium">{{ row.name }}</p><p class="font-mono text-xs text-gray-500">{{ row.template }}</p></template>
        <template #cell-status="{ row }"><StatusBadge :status="row.status" :label="row.status === 'running' ? 'Sending' : undefined" /></template>
        <template #cell-total="{ row }">{{ number(row.total) }}</template>
        <template #cell-delivered="{ row }">{{ number(row.delivered) }} <span v-if="row.total" class="text-xs text-gray-500">{{ row.delivered_pct }}%</span></template>
        <template #cell-read="{ row }">{{ number(row.read) }}</template>
        <template #cell-failed="{ row }"><span :class="row.failed ? 'font-medium text-red-600' : ''">{{ number(row.failed) }}</span></template>
        <template #cell-when="{ row }"><span class="text-gray-500">{{ row.status === 'scheduled' ? 'Sends ' + dateTime(row.scheduled_at) : dateTime(row.started_at || row.created_at) }}</span></template>
    </DataTable>
</template>
