<script setup>
import { ref, reactive, onMounted } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import { Plus, Signal, RefreshCw, XCircle, Pencil, Trash2, BadgeCheck, MessageSquare, Star, Ban, Smartphone } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import Btn from '../../Components/Btn.vue'
import Modal from '../../Components/Modal.vue'
import Field from '../../Components/Field.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import EmptyState from '../../Components/EmptyState.vue'
import { confirm } from '../../lib/confirm'
import { dateTime } from '../../lib/format'

defineProps({ accounts: Array })
const opts = { preserveScroll: true }

// Manual setup / edit
const accountModal = reactive({ open: false, account: null })
const accountForm = useForm({ name: '', business_account_id: '', access_token: '', token_expires_at: '' })
function openAccount(a = null) {
    accountModal.account = a
    accountForm.defaults({ name: a?.name ?? '', business_account_id: a?.business_account_id ?? '', access_token: '', token_expires_at: a?.token_expires_at?.slice(0, 16) ?? '' }).reset()
    accountForm.clearErrors()
    accountModal.open = true
}
function saveAccount() {
    const done = { ...opts, onSuccess: () => (accountModal.open = false) }
    accountModal.account ? accountForm.put(`/admin/whatsapp-accounts/${accountModal.account.id}`, done) : accountForm.post('/admin/whatsapp-accounts', done)
}

// Add number
const addModal = reactive({ open: false, account: null })
const addForm = useForm({ country_code: '254', phone_number: '', verified_name: '', code_method: 'SMS' })
function openAdd(a) { addModal.account = a; addForm.reset(); addModal.open = true }

// Verify number
const verifyModal = reactive({ open: false, number: null })
const verifyForm = useForm({ code: '', pin: '' })
function openVerify(n) { verifyModal.number = n; verifyForm.reset(); verifyModal.open = true }

async function act(url, question) {
    if (!question || (await confirm(question))) router.post(url, {}, opts)
}
async function sendCode(n) {
    router.post(`/admin/phone-numbers/${n.id}/send-code`, { code_method: 'SMS' }, opts)
}
async function removeAccount(a) {
    if (await confirm({ title: `Remove ${a.name}?`, body: 'Its numbers stop working in WatNexus. Chats stay.', confirmLabel: 'Remove', danger: true })) router.delete(`/admin/whatsapp-accounts/${a.id}`, opts)
}
const expiry = (iso) => (!iso ? null : new Date(iso) < new Date() ? 'text-red-600' : new Date(iso) - Date.now() < 14 * 864e5 ? 'text-amber-600' : 'text-gray-500')
// /admin/whatsapp-accounts?manual=1 (from the Connect WhatsApp page) opens manual setup.
onMounted(() => new URLSearchParams(location.search).has('manual') && openAccount())
</script>

<template>
    <Head title="WhatsApp accounts" />
    <PageHeader title="WhatsApp accounts" description="Your WhatsApp Business Accounts (WABAs) and their phone numbers.">
        <Btn variant="secondary" @click="openAccount()">Manual setup</Btn>
        <Btn href="/whatsapp/connect" external :icon="Plus">Connect WhatsApp</Btn>
    </PageHeader>

    <div v-if="!accounts.length" class="card"><EmptyState :icon="Smartphone" title="No WhatsApp account connected" hint="Connect with Meta sign-in or a QR code from the WhatsApp Business app."><Btn href="/whatsapp/connect" external :icon="Plus">Connect WhatsApp</Btn></EmptyState></div>

    <div class="space-y-6">
        <section v-for="a in accounts" :key="a.id" class="card">
            <header class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-gray-800">
                <div>
                    <h2 class="flex items-center gap-2 text-base font-semibold">{{ a.name }} <StatusBadge :status="a.status" /></h2>
                    <p class="mt-0.5 text-xs text-gray-500">WABA ID <span class="font-mono">{{ a.business_account_id }}</span> · connected {{ dateTime(a.created_at) }}<span v-if="a.token_expires_at" :class="expiry(a.token_expires_at)"> · token expires {{ dateTime(a.token_expires_at) }}</span></p>
                </div>
                <div class="flex flex-wrap gap-1.5">
                    <Btn size="sm" variant="ghost" :icon="Signal" @click="act(`/admin/whatsapp-accounts/${a.id}/test`)">Test</Btn>
                    <Btn size="sm" variant="ghost" :icon="RefreshCw" @click="act(`/admin/whatsapp-accounts/${a.id}/sync`)">Sync numbers</Btn>
                    <Btn size="sm" variant="ghost" :icon="Pencil" @click="openAccount(a)">Edit</Btn>
                    <Btn v-if="a.connected" size="sm" variant="ghost" :icon="XCircle" class="text-red-600" @click="act(`/admin/whatsapp-accounts/${a.id}/disconnect`, { title: 'Disconnect this account?', body: 'Messages stop sending and arriving until you connect again.', confirmLabel: 'Disconnect', danger: true })">Disconnect</Btn>
                    <Btn v-else size="sm" variant="ghost" :icon="Trash2" class="text-red-600" @click="removeAccount(a)">Remove</Btn>
                    <Btn size="sm" variant="secondary" :icon="Plus" @click="openAdd(a)">Add number</Btn>
                </div>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr><th class="th">Number</th><th class="th">Display name</th><th class="th">Status</th><th class="th hidden md:table-cell">Quality</th><th class="th hidden md:table-cell">Tier</th><th class="th"></th></tr></thead>
                    <tbody>
                        <tr v-for="n in a.numbers" :key="n.id" class="border-t border-gray-100 dark:border-gray-800">
                            <td class="td"><p class="font-medium">{{ n.phone_number }} <Star v-if="n.is_default" class="inline size-3.5 fill-amber-400 text-amber-400" /></p><p class="font-mono text-[11px] text-gray-400">{{ n.phone_number_id }}</p></td>
                            <td class="td">{{ n.display_name || '—' }}<p v-if="n.name_status" class="text-xs text-gray-500">Name: {{ n.name_status }}</p></td>
                            <td class="td"><StatusBadge :status="n.status" /></td>
                            <td class="td hidden md:table-cell">{{ n.quality_rating || '—' }}</td>
                            <td class="td hidden md:table-cell">{{ n.messaging_limit || '—' }}</td>
                            <td class="td">
                                <div class="flex justify-end gap-1">
                                    <Btn v-if="n.status !== 'connected' && !n.code_verified" size="sm" variant="ghost" :icon="MessageSquare" @click="sendCode(n)">Send code</Btn>
                                    <Btn v-if="n.status !== 'connected'" size="sm" :icon="BadgeCheck" @click="openVerify(n)">Verify &amp; activate</Btn>
                                    <Btn v-if="n.status === 'connected' && !n.is_default" size="sm" variant="ghost" :icon="Star" @click="act(`/admin/phone-numbers/${n.id}/default`)">Make default</Btn>
                                    <Btn v-if="n.status === 'connected'" size="sm" variant="ghost" :icon="Ban" class="text-red-600" @click="act(`/admin/phone-numbers/${n.id}/deregister`, { title: 'Deregister this number?', body: 'It will stop sending and receiving messages through WatNexus.', confirmLabel: 'Deregister', danger: true })">Deregister</Btn>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!a.numbers.length"><td colspan="6" class="td py-8 text-center text-gray-500">No numbers. Press “Sync numbers” or “Add number”.</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <Modal :show="accountModal.open" :title="accountModal.account ? 'Edit WhatsApp account' : 'Manual setup'" description="Advanced setup for teams that already have a Meta system-user token. Prefer “Connect WhatsApp” to use Meta sign-in or a QR code." @close="accountModal.open = false">
        <form id="account-form" class="space-y-4" @submit.prevent="saveAccount">
            <Field v-model="accountForm.name" label="Account name" required placeholder="e.g. Main Business Account" :error="accountForm.errors.name" />
            <Field v-model="accountForm.business_account_id" label="WhatsApp Business Account ID (WABA ID)" required placeholder="e.g. 102290129340398" hint="Meta Business Manager → Accounts → WhatsApp accounts." :error="accountForm.errors.business_account_id" />
            <Field v-model="accountForm.access_token" type="password" label="Access token" :required="!accountModal.account" :hint="accountModal.account ? 'Leave blank to keep the existing token.' : 'System-user token with the whatsapp_business_messaging permission.'" :error="accountForm.errors.access_token" />
            <Field v-model="accountForm.token_expires_at" type="datetime-local" label="Token expires at (optional)" />
        </form>
        <template #footer><Btn variant="secondary" @click="accountModal.open = false">Cancel</Btn><Btn type="submit" form="account-form" :loading="accountForm.processing">{{ accountModal.account ? 'Save' : 'Connect' }}</Btn></template>
    </Modal>

    <Modal :show="addModal.open" title="Add phone number" description="The number must receive an SMS or voice call and must not be registered on another WhatsApp account (delete it from WhatsApp / the WhatsApp Business app first)." @close="addModal.open = false">
        <form id="add-form" class="space-y-4" @submit.prevent="addForm.post(`/admin/whatsapp-accounts/${addModal.account.id}/numbers`, { ...opts, onSuccess: () => (addModal.open = false) })">
            <div class="grid grid-cols-[7rem_1fr] gap-3">
                <Field v-model="addForm.country_code" label="Country code" required placeholder="254" :error="addForm.errors.country_code" />
                <Field v-model="addForm.phone_number" type="tel" label="Number (without country code)" required placeholder="712345678" :error="addForm.errors.phone_number" />
            </div>
            <Field v-model="addForm.verified_name" label="Display name" required hint="Shown to customers. Must follow Meta's display name guidelines and match your business." :error="addForm.errors.verified_name" />
            <Field v-model="addForm.code_method" type="select" label="Send the verification code by" :options="[{ value: 'SMS', label: 'SMS' }, { value: 'VOICE', label: 'Voice call' }]" />
        </form>
        <template #footer><Btn variant="secondary" @click="addModal.open = false">Cancel</Btn><Btn type="submit" form="add-form" :loading="addForm.processing">Send code</Btn></template>
    </Modal>

    <Modal :show="verifyModal.open" title="Verify & activate" @close="verifyModal.open = false">
        <form id="verify-form" class="space-y-4" @submit.prevent="verifyForm.post(`/admin/phone-numbers/${verifyModal.number.id}/verify`, { ...opts, onSuccess: () => (verifyModal.open = false) })">
            <Field v-if="!verifyModal.number?.code_verified" v-model="verifyForm.code" label="Verification code" required :error="verifyForm.errors.code" />
            <Field v-model="verifyForm.pin" type="password" label="Two-step verification PIN" hint="6 digits. Leave empty to generate one. If the number already has two-step verification, enter that PIN." :error="verifyForm.errors.pin" />
        </form>
        <template #footer><Btn variant="secondary" @click="verifyModal.open = false">Cancel</Btn><Btn type="submit" form="verify-form" :loading="verifyForm.processing">Activate</Btn></template>
    </Modal>
</template>
