<script setup>
import { Head, router } from '@inertiajs/vue3'
import { Plus, RefreshCw } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import DataTable from '../../Components/DataTable.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import Btn from '../../Components/Btn.vue'
import { ago } from '../../lib/format'

defineProps({ templates: Object, filters: Object })
const columns = [
    { key: 'name', label: 'Name' },
    { key: 'category', label: 'Category', class: 'hidden sm:table-cell' },
    { key: 'language', label: 'Language', class: 'hidden md:table-cell' },
    { key: 'status', label: 'Meta status' },
    { key: 'body', label: 'Text', class: 'hidden lg:table-cell' },
    { key: 'synced_at', label: 'Synced', class: 'hidden xl:table-cell' },
]
const syncing = { value: false }
</script>

<template>
    <Head title="Message templates" />
    <PageHeader title="Message templates" description="WhatsApp needs a Meta-approved template to start a conversation or send a campaign.">
        <Btn variant="secondary" :icon="RefreshCw" @click="router.post('/admin/templates/sync', {}, { preserveScroll: true })">Sync from Meta</Btn>
        <Btn href="/admin/templates/create" :icon="Plus">New template</Btn>
    </PageHeader>
    <DataTable :page="templates" :columns="columns" :filters="filters" search-placeholder="Search templates" empty="No templates yet" empty-hint="Create a template and submit it to Meta, or sync the ones you already have in WhatsApp Manager." :row-href="(r) => `/admin/templates/${r.id}`">
        <template #filters="{ reload }">
            <select class="input w-auto" :value="filters.status ?? ''" @change="reload({ status: $event.target.value || undefined })">
                <option value="">All statuses</option><option value="draft">Draft</option><option value="pending">Pending review</option><option value="approved">Approved</option><option value="rejected">Rejected</option><option value="paused">Paused</option><option value="disabled">Disabled</option>
            </select>
            <select class="input w-auto" :value="filters.category ?? ''" @change="reload({ category: $event.target.value || undefined })">
                <option value="">All categories</option><option value="marketing">Marketing</option><option value="utility">Utility</option><option value="authentication">Authentication</option>
            </select>
        </template>
        <template #cell-name="{ row }"><span class="font-mono text-[13px] font-medium">{{ row.name }}</span></template>
        <template #cell-category="{ row }"><span class="capitalize">{{ row.category }}</span></template>
        <template #cell-status="{ row }">
            <StatusBadge :status="row.status" />
            <p v-if="row.rejection_reason" class="mt-0.5 max-w-56 truncate text-xs text-red-600" :title="row.rejection_reason">{{ row.rejection_reason }}</p>
        </template>
        <template #cell-body="{ row }"><span class="line-clamp-1 max-w-sm text-gray-500">{{ row.body }}</span></template>
        <template #cell-synced_at="{ row }"><span class="text-gray-500">{{ row.synced_at ? ago(row.synced_at) : '—' }}</span></template>
    </DataTable>
</template>
