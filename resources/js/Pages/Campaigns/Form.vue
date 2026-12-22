<script setup>
import { ref, computed, watch } from 'vue'
import { Head, useForm, Link } from '@inertiajs/vue3'
import { X, Search, Banknote, FileSpreadsheet, Download, CheckCircle2 } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import Card from '../../Components/Card.vue'
import Field from '../../Components/Field.vue'
import Btn from '../../Components/Btn.vue'
import { http, errorMessage } from '../../lib/http'
import { previewText } from '../../lib/campaignPreview'

const props = defineProps({ campaign: Object, numbers: Array, templates: Array, lists: Array, tokens: Array })
const c = props.campaign
const localInput = (iso) => (iso ? new Date(new Date(iso).getTime() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16) : '')
const form = useForm({
    name: c?.name ?? '',
    description: c?.description ?? '',
    whatsapp_phone_number_id: c?.whatsapp_phone_number_id ?? null,
    message_template_id: c?.message_template_id ?? null,
    template_variables: c?.template_variables ?? [],
    header_media_url: c?.header_media_url ?? '',
    button_param: c?.button_param ?? '',
    lists: c?.list_ids ?? [],
    contacts: c?.contact_options?.map((o) => o.id) ?? [],
    scheduled_at: localInput(c?.scheduled_at),
})
const template = computed(() => props.templates.find((t) => t.id === form.message_template_id))
watch(template, (t) => {
    const n = t?.variables ?? 0
    form.template_variables = Array.from({ length: n }, (_, i) => form.template_variables[i] ?? '')
})
const preview = computed(() => previewText(template.value?.body, form.template_variables))

// Individual contacts picker
const chosen = ref(c?.contact_options ?? [])
const q = ref('')
const results = ref([])
let t
watch(q, () => { clearTimeout(t); t = setTimeout(async () => { results.value = q.value ? (await http.get('/admin/campaigns/contacts', { params: { search: q.value } })).data : [] }, 250) })
function pick(o) { if (!form.contacts.includes(o.id)) { form.contacts.push(o.id); chosen.value.push(o) } q.value = '' }
function unpick(id) { form.contacts = form.contacts.filter((x) => x !== id); chosen.value = chosen.value.filter((o) => o.id !== id) }
// Upload customers from Excel/CSV: becomes a new list, selected automatically.
const allLists = ref([...props.lists])
const upload = ref({ busy: false, error: '', done: null })
const fileInput = ref(null)
async function uploadFile(e) {
    const file = e.target.files[0]
    if (!file) return
    upload.value = { busy: true, error: '', done: null }
    const body = new FormData()
    body.append('file', file)
    try {
        const { data } = await http.post('/admin/campaigns/audience-upload', body)
        allLists.value = [data.list, ...allLists.value]
        if (!form.lists.includes(data.list.id)) form.lists = [...form.lists, data.list.id]
        upload.value = { busy: false, error: '', done: data }
        if (template.value?.variables && form.template_variables.every((v) => !v)) form.template_variables[0] = '{{contact.first_name}}'
    } catch (err) {
        upload.value = { busy: false, error: errorMessage(err, 'Upload failed. Please try again.'), done: null }
    }
    e.target.value = ''
}
function toggleList(id) { form.lists = form.lists.includes(id) ? form.lists.filter((x) => x !== id) : [...form.lists, id] }

// Cost estimate
const estimate = ref(null)
let et
watch(() => [form.message_template_id, form.lists.join(), form.contacts.join()], () => {
    clearTimeout(et)
    et = setTimeout(async () => {
        if (!form.message_template_id || (!form.lists.length && !form.contacts.length)) return (estimate.value = null)
        estimate.value = (await http.get('/admin/campaigns/estimate', { params: { template_id: form.message_template_id, lists: form.lists, contacts: form.contacts } })).data.data
    }, 300)
}, { immediate: true })

function submit() {
    const data = (d) => ({ ...d, scheduled_at: d.scheduled_at ? new Date(d.scheduled_at).toISOString() : null })
    c ? form.transform(data).put(`/admin/campaigns/${c.id}`) : form.transform(data).post('/admin/campaigns')
}
function insertToken(i, token) { form.template_variables[i] = (form.template_variables[i] || '') + token }
const cancel = c ? `/admin/campaigns/${c.id}` : '/admin/campaigns'
</script>

<template>
    <Head :title="c ? 'Edit campaign' : 'New campaign'" />
    <PageHeader :title="c ? `Edit ${c.name}` : 'New campaign'" :back="cancel" />
    <form class="max-w-4xl space-y-6" @submit.prevent="submit">
        <Card title="Campaign">
            <div class="grid gap-5 sm:grid-cols-2">
                <Field v-model="form.name" label="Name" required :error="form.errors.name" placeholder="e.g. December offers" />
                <Field v-model="form.whatsapp_phone_number_id" type="select" label="Send from" placeholder="Default sender" :options="numbers" hint="Only connected numbers can send." :error="form.errors.whatsapp_phone_number_id" />
                <div class="sm:col-span-2"><Field v-model="form.description" type="textarea" :rows="2" label="Description (optional)" /></div>
            </div>
        </Card>

        <Card title="Message" description="Bulk messages must use a template approved by Meta. Personalise each message with variables.">
            <div class="space-y-5">
                <Field v-model="form.message_template_id" type="select" label="Template" required placeholder="Choose an approved template…" :options="templates.map((t) => ({ value: t.id, label: t.label }))" :error="form.errors.message_template_id" />
                <p v-if="!templates.length" class="text-sm text-gray-500">No approved templates yet. <Link href="/admin/templates/create" class="link">Create one</Link> and submit it to Meta.</p>
                <div v-if="template" class="grid gap-5 lg:grid-cols-2">
                    <div class="space-y-3">
                        <div v-for="(v, i) in form.template_variables" :key="i">
                            <label class="label" v-text="`Variable {{${i + 1}}}`" />
                            <input v-model="form.template_variables[i]" class="input" required placeholder="e.g. {{contact.first_name}} or SALE20" />
                            <div class="mt-1 flex flex-wrap gap-1">
                                <button v-for="tk in tokens" :key="tk.token" type="button" class="rounded bg-gray-100 px-1.5 py-0.5 text-[11px] text-gray-600 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300" @click="insertToken(i, tk.token)">+ {{ tk.label }}</button>
                            </div>
                            <p v-if="form.errors[`template_variables.${i}`]" class="error">{{ form.errors[`template_variables.${i}`] }}</p>
                        </div>
                        <p v-if="!form.template_variables.length" class="text-sm text-gray-500">This template has no variables.</p>
                    </div>
                    <div class="rounded-2xl bg-[#efeae2] p-4 dark:bg-gray-900">
                        <p class="mb-2 text-xs text-gray-500">Preview for an example customer, Jane Wanjiku</p>
                        <p class="rounded-xl rounded-tl-sm bg-white p-2.5 text-sm whitespace-pre-wrap text-gray-900 shadow-sm dark:bg-gray-800 dark:text-gray-100">{{ preview }}</p>
                    </div>
                </div>
                <details class="text-sm">
                    <summary class="cursor-pointer text-gray-600 dark:text-gray-400">Media header or dynamic button</summary>
                    <div class="mt-3 grid gap-5 sm:grid-cols-2">
                        <Field v-model="form.header_media_url" type="url" label="Header media URL" hint="Only for templates with an image, video or document header." :error="form.errors.header_media_url" />
                        <Field v-model="form.button_param" label="Dynamic button value" hint="Only for templates with a dynamic URL or coupon-code button." />
                    </div>
                </details>
            </div>
        </Card>

        <Card title="Audience" description="Recipients from all selected lists and contacts are de-duplicated. Blocked or archived contacts are skipped.">
            <p class="label">Contact lists</p>
            <div class="flex flex-wrap gap-2">
                <button v-for="l in allLists" :key="l.id" type="button" :class="['rounded-full border px-3 py-1 text-sm', form.lists.includes(l.id) ? 'border-brand-600 bg-brand-50 text-brand-800 dark:bg-brand-900/40 dark:text-brand-300' : 'border-gray-300 text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800']" @click="toggleList(l.id)">{{ l.name }} <span class="opacity-60">{{ l.count }}</span></button>
                <p v-if="!allLists.length" class="text-sm text-gray-500">No lists yet. <Link href="/admin/contact-lists" class="link">Create one</Link>.</p>
            </div>
            <p v-if="form.errors.lists" class="error">{{ form.errors.lists }}</p>
            <div class="mt-4 rounded-lg border border-dashed border-gray-300 p-4 dark:border-gray-700">
                <div class="flex flex-wrap items-center gap-3">
                    <FileSpreadsheet class="size-8 shrink-0 text-brand-600" />
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-gray-900 dark:text-gray-100">Send to customers from an Excel file</p>
                        <p class="text-xs text-gray-500">Columns: <b>Name</b> and <b>Phone</b>. Numbers like 0712 345 678 or +254 712 345 678 both work. The names fill in “First name” in your message.</p>
                    </div>
                    <a href="/samples/watnexus-campaign-sample.xlsx" class="link inline-flex items-center gap-1 text-sm" download><Download class="size-4" />Sample</a>
                    <Btn type="button" variant="secondary" size="sm" :icon="FileSpreadsheet" :loading="upload.busy" @click="fileInput.click()">Upload Excel / CSV</Btn>
                    <input ref="fileInput" type="file" class="hidden" accept=".xlsx,.csv,.ods,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" aria-label="Upload Excel or CSV" @change="uploadFile" />
                </div>
                <p v-if="upload.error" class="error mt-2">{{ upload.error }}</p>
                <div v-if="upload.done" class="mt-3 flex gap-2 rounded-lg bg-brand-50 p-3 text-sm text-brand-900 dark:bg-brand-900/30 dark:text-brand-200">
                    <CheckCircle2 class="mt-0.5 size-4 shrink-0" />
                    <div>
                        <p><b>{{ upload.done.list.count }}</b> customer(s) added to the list “{{ upload.done.list.name }}”, which is now selected. {{ upload.done.named }} have a name.</p>
                        <p v-if="upload.done.skipped" class="mt-1 text-amber-800 dark:text-amber-300">{{ upload.done.skipped }} row(s) skipped: {{ upload.done.errors.join(' ') }}</p>
                    </div>
                </div>
            </div>
            <p class="label mt-5">Individual contacts</p>
            <div class="relative">
                <Search class="pointer-events-none absolute top-2.5 left-3 size-4 text-gray-400" />
                <input v-model="q" type="search" class="input pl-9" placeholder="Search a name or number to add" />
                <div v-if="results.length" class="absolute z-10 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-900">
                    <button v-for="r in results" :key="r.id" type="button" class="block w-full px-3 py-2 text-left text-sm hover:bg-gray-50 dark:hover:bg-gray-800" @click="pick(r)">{{ r.label }}</button>
                </div>
            </div>
            <div v-if="chosen.length" class="mt-2 flex flex-wrap gap-1.5">
                <span v-for="o in chosen" :key="o.id" class="inline-flex items-center gap-1 rounded-full bg-gray-100 py-0.5 pr-1 pl-2.5 text-xs dark:bg-gray-800">{{ o.label }}<button type="button" class="rounded-full p-0.5 hover:bg-gray-200 dark:hover:bg-gray-700" :aria-label="`Remove ${o.label}`" @click="unpick(o.id)"><X class="size-3" /></button></span>
            </div>
            <div v-if="estimate" class="mt-5 flex gap-3 rounded-lg bg-sky-50 p-3 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-200">
                <Banknote class="mt-0.5 size-5 shrink-0" />
                <div>
                    <p class="font-semibold">Estimated Meta cost</p>
                    <p>{{ estimate.summary || 'No active recipients selected yet.' }}</p>
                    <p class="mt-1 text-xs opacity-80">Meta charges only delivered messages and bills your WhatsApp account directly; WatNexus adds nothing. <a :href="estimate.rates_url" target="_blank" class="underline">Rates</a></p>
                    <p v-if="!estimate.payment_method" class="mt-1 font-semibold">Make sure a payment method is added in <a :href="estimate.billing_url" target="_blank" class="underline">Meta billing</a>, or the messages will fail.</p>
                </div>
            </div>
        </Card>

        <Card title="Schedule">
            <Field v-model="form.scheduled_at" type="datetime-local" label="Send at (optional)" hint="Leave empty and press “Send now” on the next page, or pick a time to send automatically." :error="form.errors.scheduled_at" />
        </Card>

        <div class="flex justify-end gap-2">
            <Btn variant="secondary" :href="cancel">Cancel</Btn>
            <Btn type="submit" :loading="form.processing">{{ form.scheduled_at ? 'Save & schedule' : 'Save campaign' }}</Btn>
        </div>
    </form>
</template>
