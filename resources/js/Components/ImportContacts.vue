<script setup>
// "Import": step 1 get the sample CSV (or import from Google), step 2 upload the filled file.
// Also shows the Google review dialog after the user comes back from Google (?google=review).
import { ref, watch } from 'vue'
import { useForm, usePage, router } from '@inertiajs/vue3'
import { Download, Upload, ArrowLeft, FileSpreadsheet } from 'lucide-vue-next'
import Modal from './Modal.vue'
import Btn from './Btn.vue'
import Field from './Field.vue'

const props = defineProps({ show: Boolean, countries: Array, lists: Array, listId: Number, google: { type: Object, default: () => ({ enabled: false, review: null }) } })
const emit = defineEmits(['close'])
const page = usePage()
const SAMPLE = '/samples/watnexus-contacts-sample.csv'
const step = ref(1)
const form = useForm({ file: null, country: page.props.company?.country || 'KE', list_id: props.listId ?? null })
const gForm = useForm({ country: page.props.company?.country || 'KE', list_id: props.listId ?? null })

watch(() => props.show, (v) => v && (step.value = 1))

function downloaded() { setTimeout(() => (step.value = 2), 400) }
function close() { form.reset('file'); emit('close') }
function submit() {
    form.post('/admin/contacts/import', { forceFormData: true, preserveScroll: true, onSuccess: close })
}
function googleHref() { return `/admin/contacts/google${props.listId ? `?list=${props.listId}` : ''}` }
function importGoogle() { gForm.post('/admin/contacts/google/import') }
function discardGoogle() { router.delete('/admin/contacts/google') }
</script>

<template>
    <Modal :show="show" :title="step === 1 ? 'Import contacts · Step 1 of 2' : 'Import contacts · Step 2 of 2'" :description="step === 1 ? 'Download the sample file, fill in your contacts, then upload it in the next step.' : 'Upload the file you filled in. Contacts with a number you already have are updated, not duplicated.'" width="max-w-2xl" @close="close">
        <template v-if="step === 1">
            <div class="rounded-xl border-2 border-dashed border-brand-300 bg-brand-50/50 p-5 text-center dark:border-brand-800 dark:bg-brand-950/20">
                <FileSpreadsheet class="mx-auto size-10 text-brand-600" />
                <p class="mt-2 font-semibold">Start with the sample file</p>
                <p class="mx-auto mt-1 max-w-md text-sm text-gray-600 dark:text-gray-400">Open it in Excel or Google Sheets, replace the example rows with your contacts, and save it (Excel <strong>.xlsx</strong> or <strong>CSV</strong> both work).</p>
                <a :href="SAMPLE" download class="mt-4 inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700" @click="downloaded"><Download class="size-4" /> Download sample CSV</a>
            </div>
            <div class="mt-5 overflow-x-auto rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                <p class="mb-2 text-sm font-semibold">What's inside</p>
                <table class="w-full text-left font-mono text-xs">
                    <thead><tr class="border-b border-gray-200 dark:border-gray-700"><th class="py-1 pr-4">phone</th><th class="py-1 pr-4">name</th><th class="py-1">email</th></tr></thead>
                    <tbody class="text-gray-600 dark:text-gray-400">
                        <tr><td class="py-1 pr-4">254712345678</td><td class="pr-4">Amina Wanjiru</td><td>amina@example.com</td></tr>
                        <tr><td class="py-1 pr-4">+254 733 912 450</td><td class="pr-4">Brian Otieno</td><td></td></tr>
                        <tr><td class="py-1 pr-4">0701334870</td><td class="pr-4">Grace Mwangi</td><td>grace@example.com</td></tr>
                    </tbody>
                </table>
                <p class="mt-2 text-xs text-gray-500">Only <code>phone</code> is required. Numbers may have spaces, + or a leading 0.</p>
            </div>
            <div v-if="google.enabled" class="mt-5 flex flex-wrap items-center gap-3 rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                <svg class="size-6 shrink-0" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>
                <div class="min-w-48 flex-1"><p class="text-sm font-semibold">Contacts saved in Google?</p><p class="text-xs text-gray-500">Sign in with Google and pick the account. You will see the contacts before anything is imported.</p></div>
                <Btn variant="secondary" :href="googleHref()" external>Import from Google</Btn>
            </div>
        </template>

        <form v-else id="import-form" class="space-y-4" @submit.prevent="submit">
            <div>
                <label class="label">Your filled-in Excel or CSV file <span class="text-red-500">*</span></label>
                <input type="file" accept=".xlsx,.ods,.csv,text/csv,text/plain,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required class="input file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-1 file:text-sm" @change="form.file = $event.target.files[0]" />
                <p v-if="form.errors.file" class="error">{{ form.errors.file }}</p>
                <p class="hint">Excel (.xlsx), or a CSV exported from Google Contacts or your phone.</p>
            </div>
            <Field v-model="form.country" type="select" label="Country for local numbers" :options="countries" hint="Numbers written with + and a country code (e.g. +44…, +1…) keep their own country." />
            <Field v-if="!listId" v-model="form.list_id" type="select" label="Add to list (optional)" placeholder="No list" :options="lists.map((l) => ({ value: l.id, label: l.name }))" />
        </form>

        <template #footer>
            <template v-if="step === 1">
                <Btn variant="ghost" class="mr-auto" @click="step = 2">I already have my file</Btn>
                <Btn variant="secondary" @click="close">Cancel</Btn>
                <Btn :icon="Upload" @click="step = 2">Next: upload</Btn>
            </template>
            <template v-else>
                <Btn variant="ghost" class="mr-auto" :icon="ArrowLeft" @click="step = 1">Back</Btn>
                <Btn variant="secondary" @click="close">Cancel</Btn>
                <Btn type="submit" form="import-form" :loading="form.processing" :disabled="!form.file">Import</Btn>
            </template>
        </template>
    </Modal>

    <Modal :show="!!google.review" title="Import from Google Contacts" :description="google.review ? `Found ${google.review.count} phone number(s) in ${google.review.account}.` : ''" width="max-w-2xl" @close="discardGoogle">
        <template v-if="google.review">
            <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-800">
                <table class="w-full text-left text-sm">
                    <thead><tr><th class="th">Name</th><th class="th">Phone</th><th class="th hidden sm:table-cell">Email</th></tr></thead>
                    <tbody>
                        <tr v-for="(r, i) in google.review.sample" :key="i" class="border-t border-gray-100 dark:border-gray-800"><td class="td">{{ r.name || '—' }}</td><td class="td font-mono text-xs">{{ r.phone }}</td><td class="td hidden text-gray-500 sm:table-cell">{{ r.email || '—' }}</td></tr>
                    </tbody>
                </table>
                <p v-if="google.review.count > google.review.sample.length" class="border-t border-gray-100 px-4 py-2 text-xs text-gray-500 dark:border-gray-800">…and {{ google.review.count - google.review.sample.length }} more</p>
            </div>
            <form id="google-form" class="mt-4 space-y-4" @submit.prevent="importGoogle">
                <Field v-model="gForm.country" type="select" label="Country for local numbers" :options="countries" />
                <Field v-if="!listId" v-model="gForm.list_id" type="select" label="Add to list (optional)" placeholder="No list" :options="lists.map((l) => ({ value: l.id, label: l.name }))" />
            </form>
        </template>
        <template #footer>
            <Btn variant="secondary" @click="discardGoogle">Cancel</Btn>
            <Btn type="submit" form="google-form" :loading="gForm.processing">Import {{ google.review?.count }} contacts</Btn>
        </template>
    </Modal>
</template>
