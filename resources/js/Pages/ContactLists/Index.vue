<script setup>
import { ref } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import { Plus } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import DataTable from '../../Components/DataTable.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import Btn from '../../Components/Btn.vue'
import Modal from '../../Components/Modal.vue'
import Field from '../../Components/Field.vue'
import { number } from '../../lib/format'

defineProps({ lists: Object, filters: Object })
const creating = ref(false)
const form = useForm({ name: '', description: '', is_active: true })
const columns = [
    { key: 'name', label: 'Name' },
    { key: 'contacts_count', label: 'Contacts' },
    { key: 'description', label: 'Description', class: 'hidden md:table-cell' },
    { key: 'is_active', label: 'Status' },
]
</script>

<template>
    <Head title="Contact lists" />
    <PageHeader title="Contact lists" description="Group contacts to send campaigns to the right people.">
        <Btn :icon="Plus" @click="creating = true">New list</Btn>
    </PageHeader>
    <DataTable :page="lists" :columns="columns" :filters="filters" search-placeholder="Search lists" empty="No lists yet" empty-hint="Create a list, then add contacts to it or import a CSV straight into it." :row-href="(r) => `/admin/contact-lists/${r.id}`">
        <template #cell-name="{ row }"><span class="font-medium">{{ row.name }}</span></template>
        <template #cell-contacts_count="{ row }">{{ number(row.contacts_count) }}</template>
        <template #cell-description="{ row }"><span class="line-clamp-1 text-gray-500">{{ row.description || '—' }}</span></template>
        <template #cell-is_active="{ row }"><StatusBadge :status="row.is_active ? 'active' : 'inactive'" /></template>
    </DataTable>

    <Modal :show="creating" title="New contact list" @close="creating = false">
        <form id="list-form" class="space-y-4" @submit.prevent="form.post('/admin/contact-lists', { onSuccess: () => (creating = false) })">
            <Field v-model="form.name" label="Name" required :error="form.errors.name" placeholder="e.g. VIP customers" />
            <Field v-model="form.description" type="textarea" :rows="2" label="Description" />
            <Field v-model="form.is_active" type="toggle" label="Active" />
        </form>
        <template #footer>
            <Btn variant="secondary" @click="creating = false">Cancel</Btn>
            <Btn type="submit" form="list-form" :loading="form.processing">Create list</Btn>
        </template>
    </Modal>
</template>
