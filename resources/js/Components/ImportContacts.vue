<script setup>
// "Import CSV": upload a file with phone,name,email columns.
import { useForm, usePage } from '@inertiajs/vue3'
import { Download } from 'lucide-vue-next'
import Modal from './Modal.vue'
import Btn from './Btn.vue'
import Field from './Field.vue'

const props = defineProps({ show: Boolean, countries: Array, lists: Array, listId: Number })
const emit = defineEmits(['close'])
const page = usePage()
const form = useForm({ file: null, country: page.props.company?.country || 'KE', list_id: props.listId ?? null })

function submit() {
    form.post('/admin/contacts/import', { forceFormData: true, preserveScroll: true, onSuccess: () => { form.reset('file'); emit('close') } })
}
</script>

<template>
    <Modal :show="show" title="Import contacts from a CSV file" description='One contact per row. Only "phone" is required; "name" and "email" are optional. Existing contacts with the same number are updated, not duplicated.' width="max-w-2xl" @close="emit('close')">
        <div class="mb-5 rounded-xl border border-gray-200 p-4 dark:border-gray-800">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm font-semibold">How your file should look</p>
                <a href="/samples/watnexus-contacts-sample.csv" download class="inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 hover:underline"><Download class="size-4" /> Download sample CSV</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left font-mono text-xs">
                    <thead><tr class="border-b border-gray-200 dark:border-gray-700"><th class="py-1 pr-4">phone</th><th class="py-1 pr-4">name</th><th class="py-1">email</th></tr></thead>
                    <tbody class="text-gray-600 dark:text-gray-400">
                        <tr><td class="py-1 pr-4">254712345678</td><td class="pr-4">Amina Wanjiru</td><td>amina@example.com</td></tr>
                        <tr><td class="py-1 pr-4">+254 733 912 450</td><td class="pr-4">Brian Otieno</td><td></td></tr>
                        <tr><td class="py-1 pr-4">0701334870</td><td class="pr-4">Grace Mwangi</td><td>grace@example.com</td></tr>
                        <tr><td class="py-1 pr-4">+447700900123</td><td class="pr-4">Oliver Smith</td><td>oliver@example.co.uk</td></tr>
                    </tbody>
                </table>
            </div>
            <ul class="mt-3 list-disc space-y-0.5 pl-5 text-xs text-gray-500">
                <li>The first row is the header: <code>phone,name,email</code> (any order).</li>
                <li>Numbers can have spaces, +, or a leading 0. Local numbers use the country you pick below.</li>
                <li>Save from Excel or Google Sheets as <strong>CSV (comma separated)</strong>.</li>
            </ul>
        </div>
        <form id="import-form" class="space-y-4" @submit.prevent="submit">
            <div>
                <label class="label">CSV file <span class="text-red-500">*</span></label>
                <input type="file" accept=".csv,text/csv,text/plain" required class="input file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-1 file:text-sm" @change="form.file = $event.target.files[0]" />
                <p v-if="form.errors.file" class="error">{{ form.errors.file }}</p>
            </div>
            <Field v-model="form.country" type="select" label="Country for local numbers" :options="countries" hint="Numbers written with + and a country code (e.g. +44…, +1…) keep their own country." />
            <Field v-if="!listId" v-model="form.list_id" type="select" label="Add to list (optional)" placeholder="No list" :options="lists.map((l) => ({ value: l.id, label: l.name }))" />
        </form>
        <template #footer>
            <Btn variant="secondary" @click="emit('close')">Cancel</Btn>
            <Btn type="submit" form="import-form" :loading="form.processing">Import</Btn>
        </template>
    </Modal>
</template>
