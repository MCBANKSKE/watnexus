<script setup>
import { ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { Plus, Upload, MessageCircle, Pencil } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import DataTable from '../../Components/DataTable.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import Btn from '../../Components/Btn.vue'
import ImportContacts from '../../Components/ImportContacts.vue'
import { confirm } from '../../lib/confirm'
import { http, errorMessage } from '../../lib/http'
import { toast } from '../../lib/toast'
import { number } from '../../lib/format'

const props = defineProps({ contacts: Object, filters: Object, lists: Array, countries: Array, total: Number, google: Object })
const selected = ref([])
const importing = ref(false)
const bulkList = ref(null)
const columns = [
    { key: 'name', label: 'Name' },
    { key: 'phone', label: 'WhatsApp number' },
    { key: 'country', label: 'Country', class: 'hidden lg:table-cell' },
    { key: 'email', label: 'Email', class: 'hidden xl:table-cell' },
    { key: 'lists', label: 'Lists', class: 'hidden md:table-cell' },
    { key: 'status', label: 'Status' },
]

function addToList() {
    if (!bulkList.value) return toast('Pick a list first.', 'warning')
    router.post('/admin/contacts/bulk', { action: 'add_to_list', ids: selected.value, list_id: bulkList.value }, { preserveScroll: true, onSuccess: () => (selected.value = []) })
}
async function remove() {
    if (await confirm({ title: `Delete ${selected.value.length} contact(s)?`, body: 'They are removed from your lists. Their chats stay.', confirmLabel: 'Delete', danger: true }))
        router.post('/admin/contacts/bulk', { action: 'delete', ids: selected.value }, { preserveScroll: true, onSuccess: () => (selected.value = []) })
}
async function chat(row) {
    try {
        const { data } = await http.post('/admin/chat/conversations', { contact_id: row.id })
        router.visit(`/admin/chat?conversation=${data.data.id}`)
    } catch (e) { toast({ title: 'Could not open the chat', body: errorMessage(e), tone: 'danger' }) }
}
</script>

<template>
    <Head title="Contacts" />
    <PageHeader title="Contacts" :description="`${number(total)} customers you can message on WhatsApp.`">
        <Btn variant="secondary" :icon="Upload" @click="importing = true">Import</Btn>
        <Btn href="/admin/contacts/create" :icon="Plus">New contact</Btn>
    </PageHeader>

    <DataTable v-model:selected="selected" selectable :page="contacts" :columns="columns" :filters="filters" search-placeholder="Search name, number or email" empty="No contacts yet" empty-hint="Import a CSV file or add contacts one by one. Customers who message you are added automatically." :row-href="(r) => `/admin/contacts/${r.id}/edit`">
        <template #filters="{ reload }">
            <select class="input w-auto" :value="filters.status ?? ''" @change="reload({ status: $event.target.value || undefined })">
                <option value="">All statuses</option><option value="active">Active</option><option value="blocked">Blocked</option><option value="archived">Archived</option>
            </select>
            <select v-if="lists.length" class="input w-auto" :value="filters.list ?? ''" @change="reload({ list: $event.target.value || undefined })">
                <option value="">All lists</option><option v-for="l in lists" :key="l.id" :value="l.id">{{ l.name }}</option>
            </select>
        </template>
        <template #bulk>
            <select v-model="bulkList" class="input w-auto py-1.5"><option :value="null">Add to list…</option><option v-for="l in lists" :key="l.id" :value="l.id">{{ l.name }}</option></select>
            <Btn size="sm" variant="secondary" @click="addToList">Add</Btn>
            <Btn size="sm" variant="danger" @click="remove">Delete</Btn>
        </template>
        <template #cell-name="{ row }">
            <p class="font-medium">{{ row.name || row.whatsapp_name || '—' }}</p>
            <p v-if="row.name && row.whatsapp_name && row.whatsapp_name !== row.name" class="text-xs text-gray-500">WhatsApp: {{ row.whatsapp_name }}</p>
        </template>
        <template #cell-lists="{ row }">
            <div class="flex flex-wrap gap-1"><span v-for="l in row.lists" :key="l.id" class="rounded-full bg-gray-100 px-2 py-0.5 text-xs dark:bg-gray-800">{{ l.name }}</span><span v-if="!row.lists.length" class="text-gray-400">—</span></div>
        </template>
        <template #cell-status="{ row }"><StatusBadge :status="row.status" /></template>
        <template #actions="{ row }">
            <button class="rounded-lg p-1.5 text-gray-500 hover:bg-gray-100 hover:text-brand-700 dark:hover:bg-gray-800" title="Open chat" @click="chat(row)"><MessageCircle class="size-4" /></button>
            <button class="rounded-lg p-1.5 text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800" title="Edit" @click="router.visit(`/admin/contacts/${row.id}/edit`)"><Pencil class="size-4" /></button>
        </template>
    </DataTable>

    <ImportContacts :show="importing" :countries="countries" :lists="lists" :google="google" @close="importing = false" />
</template>
