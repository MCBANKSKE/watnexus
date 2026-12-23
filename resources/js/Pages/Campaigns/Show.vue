<script setup>
import { ref, onMounted, onBeforeUnmount, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { Send, Pencil, Copy, Trash2, X } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import Card from '../../Components/Card.vue'
import Btn from '../../Components/Btn.vue'
import { previewText } from '../../lib/campaignPreview'
import Stat from '../../Components/Stat.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import DataTable from '../../Components/DataTable.vue'
import { confirm } from '../../lib/confirm'
import { http } from '../../lib/http'
import { number, dateTime } from '../../lib/format'

const props = defineProps({ campaign: Object, recipients: Object, filters: Object, sendNote: Object })
const stats = ref({ ...props.campaign })
// After Send now / reloads the server sends fresh campaign data: use it (this also starts live polling).
watch(() => props.campaign, (c) => { stats.value = { ...c } })
const columns = [
    { key: 'name', label: 'Recipient' },
    { key: 'status', label: 'Status' },
    { key: 'sent_at', label: 'Sent', class: 'hidden md:table-cell' },
    { key: 'delivered_at', label: 'Delivered', class: 'hidden lg:table-cell' },
    { key: 'read_at', label: 'Read', class: 'hidden lg:table-cell' },
    { key: 'error', label: 'Error', class: 'hidden md:table-cell' },
]

async function send() {
    const n = props.sendNote
    let body = 'Every recipient will receive the template message. This cannot be undone.'
    if (n?.summary) body += `\n\nEstimated cost: ${n.summary}`
    if (n && !n.payment_method) body += '\n\nCheck that a payment method is added in Meta billing, or these messages will fail.'
    if (await confirm({ title: 'Send this campaign now?', body, confirmLabel: 'Send now' })) router.post(`/admin/campaigns/${props.campaign.id}/send`, {}, { preserveScroll: true })
}
async function destroy() {
    if (await confirm({ title: 'Delete this campaign?', confirmLabel: 'Delete', danger: true })) router.delete(`/admin/campaigns/${props.campaign.id}`)
}

let timer
onMounted(() => {
    timer = setInterval(async () => {
        if (document.hidden || !['running', 'scheduled'].includes(stats.value.status)) return
        const was = stats.value.status
        stats.value = (await http.get(`/admin/campaigns/${props.campaign.id}/stats`)).data.data
        if (was !== stats.value.status || stats.value.status === 'running') router.reload({ only: ['recipients', 'campaign'], preserveScroll: true })
    }, 4000)
})
onBeforeUnmount(() => clearInterval(timer))
</script>

<template>
    <Head :title="campaign.name" />
    <PageHeader :title="campaign.name" :description="campaign.description" back="/admin/campaigns">
        <Btn v-if="campaign.status !== 'running'" variant="ghost" :icon="Trash2" class="text-red-600" @click="destroy">Delete</Btn>
        <Btn variant="secondary" :icon="Copy" @click="router.post(`/admin/campaigns/${campaign.id}/duplicate`)">Duplicate</Btn>
        <Btn v-if="campaign.status === 'scheduled'" variant="secondary" :icon="X" @click="router.post(`/admin/campaigns/${campaign.id}/cancel-schedule`)">Cancel schedule</Btn>
        <Btn v-if="campaign.can_send" variant="secondary" :icon="Pencil" :href="`/admin/campaigns/${campaign.id}/edit`">Edit</Btn>
        <Btn v-if="campaign.can_send" :icon="Send" @click="send">Send now</Btn>
    </PageHeader>

    <div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
        <Stat label="Recipients" :value="number(stats.total)" />
        <Stat label="Queued" :value="number(stats.queued)" tone="amber" />
        <Stat label="Sent" :value="number(stats.sent)" tone="blue" />
        <Stat label="Delivered" :value="number(stats.delivered)" :hint="stats.total ? `${stats.delivered_pct}%` : null" />
        <Stat label="Read" :value="number(stats.read)" :hint="stats.total ? `${stats.read_pct}%` : null" tone="blue" />
        <Stat label="Failed" :value="number(stats.failed)" tone="red" />
    </div>

    <div class="mb-6 grid gap-6 lg:grid-cols-[1fr_22rem]">
        <Card>
            <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">Status</dt><dd class="mt-1"><StatusBadge :status="stats.status" :label="stats.status === 'running' ? 'Sending' : undefined" /></dd></div>
                <div><dt class="text-gray-500">Template</dt><dd class="mt-1 font-mono text-xs">{{ campaign.template }}</dd></div>
                <div><dt class="text-gray-500">Send from</dt><dd class="mt-1">{{ campaign.number || 'Default sender' }}</dd></div>
                <div><dt class="text-gray-500">Lists</dt><dd class="mt-1">{{ campaign.lists.map((l) => l.name).join(', ') || '—' }}</dd></div>
                <div v-if="campaign.scheduled_at"><dt class="text-gray-500">Scheduled for</dt><dd class="mt-1">{{ dateTime(campaign.scheduled_at) }}</dd></div>
                <div v-if="campaign.started_at"><dt class="text-gray-500">Started</dt><dd class="mt-1">{{ dateTime(campaign.started_at) }}</dd></div>
                <div v-if="campaign.completed_at"><dt class="text-gray-500">Finished</dt><dd class="mt-1">{{ dateTime(campaign.completed_at) }}</dd></div>
            </dl>
            <p v-if="sendNote?.summary" class="mt-5 rounded-lg bg-sky-50 p-3 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-200"><strong>Estimated cost:</strong> {{ sendNote.summary }}</p>
        </Card>
        <div class="rounded-2xl bg-[#efeae2] p-4 dark:bg-gray-900">
            <p class="rounded-xl rounded-tl-sm bg-white p-2.5 text-sm whitespace-pre-wrap text-gray-900 shadow-sm dark:bg-gray-800 dark:text-gray-100">{{ previewText(campaign.template_body, campaign.template_variables) }}</p>
        </div>
    </div>

    <h2 class="mb-3 text-base font-semibold">Recipients</h2>
    <DataTable :page="recipients" :columns="columns" :filters="filters" search-placeholder="Search recipients" :empty="campaign.can_send ? 'Not sent yet' : 'No recipients'" :empty-hint="campaign.can_send ? 'Recipients appear here once the campaign is sent.' : null">
        <template #filters="{ reload }">
            <select class="input w-auto" :value="filters.status ?? ''" @change="reload({ status: $event.target.value || undefined })">
                <option value="">All</option><option value="queued">Queued</option><option value="sent">Sent</option><option value="delivered">Delivered</option><option value="read">Read</option><option value="failed">Failed</option><option value="cancelled">Skipped</option>
            </select>
        </template>
        <template #cell-name="{ row }"><p class="font-medium">{{ row.name || '—' }}</p><p class="text-xs text-gray-500">{{ row.phone }}</p></template>
        <template #cell-status="{ row }"><StatusBadge :status="row.status" :label="row.status === 'cancelled' ? 'Skipped' : undefined" /></template>
        <template #cell-sent_at="{ row }"><span class="text-gray-500">{{ row.sent_at ? dateTime(row.sent_at) : '—' }}</span></template>
        <template #cell-delivered_at="{ row }"><span class="text-gray-500">{{ row.delivered_at ? dateTime(row.delivered_at) : '—' }}</span></template>
        <template #cell-read_at="{ row }"><span class="text-gray-500">{{ row.read_at ? dateTime(row.read_at) : '—' }}</span></template>
        <template #cell-error="{ row }"><span class="line-clamp-2 max-w-xs text-xs text-red-600" :title="row.error">{{ row.error || '' }}</span></template>
    </DataTable>
</template>
