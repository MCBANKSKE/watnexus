<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import { PhoneIncoming, PhoneOutgoing, PhoneMissed, PhoneCall, Clock, Info } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import DataTable from '../../Components/DataTable.vue'
import Stat from '../../Components/Stat.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import Avatar from '../../Components/Avatar.vue'
import { dateTime, duration, number } from '../../lib/format'

const props = defineProps({ calls: Object, filters: Object, stats: Object, calling_enabled: Boolean, has_numbers: Boolean })
const columns = [
    { key: 'contact', label: 'Customer' },
    { key: 'direction', label: 'Call' },
    { key: 'status', label: 'Result' },
    { key: 'duration', label: 'Length' },
    { key: 'agent', label: 'Agent', class: 'hidden md:table-cell' },
    { key: 'created_at', label: 'When' },
]
const tabs = [{ key: 'all', label: 'All' }, { key: 'missed', label: 'Missed' }, { key: 'inbound', label: 'Incoming' }, { key: 'outbound', label: 'Outgoing' }]
const icon = (c) => (c.status === 'missed' ? PhoneMissed : c.direction === 'inbound' ? PhoneIncoming : PhoneOutgoing)
</script>

<template>
    <Head title="Calls" />
    <PageHeader title="WhatsApp calls" description="Customers can call your WhatsApp number and you answer here in the browser. You can also call customers who allowed it from their chat." />

    <div v-if="!calling_enabled" class="mb-6 flex gap-3 rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200">
        <Info class="mt-0.5 size-5 shrink-0" />
        <div>
            <p class="font-semibold">Calls are off on your numbers</p>
            <p class="mt-0.5">Turn on WhatsApp calls for a number under <Link href="/admin/phone-numbers" class="underline">Phone numbers</Link>. Customers then see a call button in your chat, and calls ring for everyone signed in to WatNexus. In Meta, also subscribe the app's webhook to the <strong>calls</strong> field.</p>
        </div>
    </div>

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <Stat label="Calls today" :value="number(stats.today)" :icon="PhoneCall" />
        <Stat label="Missed, last 7 days" :value="number(stats.missed)" :icon="PhoneMissed" tone="red" />
        <Stat label="Talk time, last 30 days" :value="`${number(stats.talk_minutes)} min`" :icon="Clock" tone="blue" />
    </div>

    <DataTable :page="calls" :columns="columns" :filters="filters" search-placeholder="Search customer name or number" empty="No calls yet" empty-hint="Calls appear here as soon as a customer calls your WhatsApp number." :row-href="(c) => c.conversation_id ? `/admin/chat?conversation=${c.conversation_id}` : null">
        <template #filters="{ reload }">
            <div class="flex gap-1">
                <button v-for="t in tabs" :key="t.key" :class="['rounded-lg px-3 py-1.5 text-sm font-medium', filters.filter === t.key ? 'bg-brand-50 text-brand-800 dark:bg-brand-900/40 dark:text-brand-300' : 'text-gray-600 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-800']" @click="reload({ filter: t.key })">{{ t.label }}</button>
            </div>
        </template>
        <template #cell-contact="{ row }">
            <div class="flex items-center gap-3">
                <Avatar :name="row.contact?.name" :seed="row.contact?.phone" size="size-9" />
                <div><p class="font-medium">{{ row.contact?.name || 'Unknown' }}</p><p class="text-xs text-gray-500">{{ row.contact?.phone }}</p></div>
            </div>
        </template>
        <template #cell-direction="{ row }">
            <span class="flex items-center gap-1.5"><component :is="icon(row)" :class="['size-4', row.status === 'missed' ? 'text-red-500' : 'text-gray-500']" /> {{ row.direction === 'inbound' ? 'Incoming' : 'Outgoing' }}</span>
        </template>
        <template #cell-status="{ row }"><StatusBadge :status="row.status" :label="{ ended: 'Answered', answered: 'In progress', rejected: row.direction === 'inbound' ? 'Declined' : 'Not answered' }[row.status]" /></template>
        <template #cell-duration="{ row }">{{ row.duration ? duration(row.duration) : '—' }}</template>
        <template #cell-agent="{ row }">{{ row.answered_by?.name || row.started_by?.name || '—' }}</template>
        <template #cell-created_at="{ row }"><span class="whitespace-nowrap text-gray-500">{{ dateTime(row.created_at) }}</span></template>
    </DataTable>
</template>
