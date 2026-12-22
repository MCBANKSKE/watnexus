<script setup>
import { ref, watch } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import { Plus, Upload, Trash2, Pencil } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import DataTable from '../../Components/DataTable.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import Btn from '../../Components/Btn.vue'
import Modal from '../../Components/Modal.vue'
import Field from '../../Components/Field.vue'
import ImportContacts from '../../Components/ImportContacts.vue'
import { confirm } from '../../lib/confirm'
import { http } from '../../lib/http'
import { number } from '../../lib/format'

const props = defineProps({ list: Object, contacts: Object, filters: Object, countries: Array, google: Object })
const selected = ref([])
const editing = ref(false)
const importing = ref(false)
const adding = ref(false)
const form = useForm({ name: props.list.name, description: props.list.description, is_active: props.list.is_active })
const columns = [{ key: 'name', label: 'Name' }, { key: 'phone', label: 'WhatsApp number' }, { key: 'email', label: 'Email', class: 'hidden md:table-cell' }, { key: 'status', label: 'Status' }]

// Add existing contacts
const search = ref('')
const candidates = ref([])
const picked = ref([])
let t
watch(search, () => { clearTimeout(t); t = setTimeout(loadCandidates, 250) })
async function loadCandidates() {
    candidates.value = (await http.get(`/admin/contact-lists/${props.list.id}/candidates`, { params: { search: search.value } })).data
}
function openAdd() { adding.value = true; picked.value = []; search.value = ''; loadCandidates() }
function addPicked() {
    router.post(`/admin/contact-lists/${props.list.id}/attach`, { ids: picked.value }, { preserveScroll: true, onSuccess: () => (adding.value = false) })
}
function removeSelected(ids) {
    router.post(`/admin/contact-lists/${props.list.id}/detach`, { ids }, { preserveScroll: true, onSuccess: () => (selected.value = []) })
}
async function destroy() {
    if (await confirm({ title: `Delete the list “${props.list.name}”?`, body: 'The contacts themselves are kept.', confirmLabel: 'Delete list', danger: true })) router.delete(`/admin/contact-lists/${props.list.id}`)
}
</script>

<template>
    <Head :title="list.name" />
    <PageHeader :title="list.name" :description="list.description || `${number(list.contacts_count)} contacts`" back="/admin/contact-lists">
        <Btn variant="ghost" :icon="Pencil" @click="editing = true">Edit</Btn>
        <Btn variant="ghost" :icon="Trash2" class="text-red-600" @click="destroy">Delete</Btn>
        <Btn variant="secondary" :icon="Upload" @click="importing = true">Import</Btn>
        <Btn :icon="Plus" @click="openAdd">Add contacts</Btn>
    </PageHeader>

    <DataTable v-model:selected="selected" selectable :page="contacts" :columns="columns" :filters="filters" search-placeholder="Search this list" empty="This list is empty" empty-hint="Add existing contacts or import a CSV file into this list.">
        <template #bulk><Btn size="sm" variant="secondary" @click="removeSelected(selected)">Remove from list</Btn></template>
        <template #cell-name="{ row }"><span class="font-medium">{{ row.name || row.whatsapp_name || '—' }}</span></template>
        <template #cell-status="{ row }"><StatusBadge :status="row.status" /></template>
        <template #actions="{ row }"><Btn size="sm" variant="ghost" @click="removeSelected([row.id])">Remove</Btn></template>
    </DataTable>

    <Modal :show="editing" title="Edit list" @close="editing = false">
        <form id="edit-list" class="space-y-4" @submit.prevent="form.put(`/admin/contact-lists/${list.id}`, { onSuccess: () => (editing = false) })">
            <Field v-model="form.name" label="Name" required :error="form.errors.name" />
            <Field v-model="form.description" type="textarea" :rows="2" label="Description" />
            <Field v-model="form.is_active" type="toggle" label="Active" />
        </form>
        <template #footer><Btn variant="secondary" @click="editing = false">Cancel</Btn><Btn type="submit" form="edit-list" :loading="form.processing">Save</Btn></template>
    </Modal>

    <Modal :show="adding" title="Add contacts to this list" @close="adding = false">
        <input v-model="search" type="search" class="input mb-3" placeholder="Search name or number" />
        <div class="max-h-72 space-y-1 overflow-y-auto">
            <label v-for="c in candidates" :key="c.id" class="flex cursor-pointer items-center gap-2.5 rounded-lg px-2 py-1.5 hover:bg-gray-50 dark:hover:bg-gray-800">
                <input v-model="picked" type="checkbox" :value="c.id" class="size-4 accent-brand-600" /> <span class="text-sm">{{ c.label }}</span>
            </label>
            <p v-if="!candidates.length" class="py-6 text-center text-sm text-gray-500">No more contacts to add.</p>
        </div>
        <template #footer><Btn variant="secondary" @click="adding = false">Cancel</Btn><Btn :disabled="!picked.length" @click="addPicked">Add {{ picked.length || '' }}</Btn></template>
    </Modal>

    <ImportContacts :show="importing" :countries="countries" :lists="[]" :list-id="list.id" :google="google" @close="importing = false" />
</template>
