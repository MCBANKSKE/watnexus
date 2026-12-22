<script setup>
import { Head } from '@inertiajs/vue3'
import PageHeader from '../Components/PageHeader.vue'
import DataTable from '../Components/DataTable.vue'
import StatusBadge from '../Components/StatusBadge.vue'
import { dateTime } from '../lib/format'

defineProps({ conversations: Object, filters: Object, team: Array })
const columns = [
    { key: 'contact', label: 'Customer' },
    { key: 'last_message', label: 'Last message', class: 'hidden md:table-cell' },
    { key: 'status', label: 'Status' },
    { key: 'last_replied_by', label: 'Last reply by', class: 'hidden lg:table-cell' },
    { key: 'assigned_to', label: 'Assigned to', class: 'hidden xl:table-cell' },
    { key: 'last_message_at', label: 'Last activity' },
]
</script>

<template>
    <Head title="Conversation history" />
    <PageHeader title="Conversation history" description="Every chat, who replied last and who it's assigned to. Click a row to open it in Chat." />
    <DataTable :page="conversations" :columns="columns" :filters="filters" search-placeholder="Search customer or message" empty="No conversations yet" :row-href="(r) => `/admin/chat?conversation=${r.id}`">
        <template #filters="{ reload }">
            <select class="input w-auto" :value="filters.status ?? ''" @change="reload({ status: $event.target.value || undefined })"><option value="">All statuses</option><option value="open">Open</option><option value="pending">Pending</option><option value="closed">Closed</option></select>
            <select class="input w-auto" :value="filters.replied_by ?? ''" @change="reload({ replied_by: $event.target.value || undefined })"><option value="">Replied by anyone</option><option v-for="u in team" :key="u.value" :value="u.value">{{ u.label }}</option></select>
            <select class="input w-auto" :value="filters.assigned_to ?? ''" @change="reload({ assigned_to: $event.target.value || undefined })"><option value="">Assigned to anyone</option><option v-for="u in team" :key="u.value" :value="u.value">{{ u.label }}</option></select>
        </template>
        <template #cell-contact="{ row }"><p class="font-medium">{{ row.contact }}</p><p class="text-xs text-gray-500">{{ row.phone }}<span v-if="row.number"> · {{ row.number }}</span></p></template>
        <template #cell-last_message="{ row }"><span class="line-clamp-1 max-w-sm text-gray-500">{{ row.last_message }}</span></template>
        <template #cell-status="{ row }"><StatusBadge :status="row.status" /> <span v-if="row.unread" class="ml-1 rounded-full bg-brand-600 px-1.5 text-[11px] font-semibold text-white">{{ row.unread }}</span></template>
        <template #cell-last_replied_by="{ row }">{{ row.last_replied_by || '—' }}</template>
        <template #cell-assigned_to="{ row }">{{ row.assigned_to || '—' }}</template>
        <template #cell-last_message_at="{ row }"><span class="whitespace-nowrap text-gray-500">{{ dateTime(row.last_message_at) }}</span></template>
    </DataTable>
</template>
