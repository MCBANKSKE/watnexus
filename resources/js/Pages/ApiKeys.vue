<script setup>
import { ref, watch, computed } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import { Plus, Zap, RotateCw, Ban, Check, Trash2, Copy, BookOpen } from 'lucide-vue-next'
import PageHeader from '../Components/PageHeader.vue'
import Btn from '../Components/Btn.vue'
import Modal from '../Components/Modal.vue'
import Field from '../Components/Field.vue'
import StatusBadge from '../Components/StatusBadge.vue'
import EmptyState from '../Components/EmptyState.vue'
import { confirm } from '../lib/confirm'
import { toast } from '../lib/toast'
import { ago, date } from '../lib/format'

const props = defineProps({ keys: Array, senderOptions: Array, permissionOptions: Array, webhook: Object, newKey: String, docsUrl: String })
const opts = { preserveScroll: true }
const creating = ref(false)
const hooking = ref(false)
const shownKey = ref(props.newKey)
watch(() => props.newKey, (k) => k && (shownKey.value = k))
const form = useForm({ name: '', full_access: true, permissions: [], allowed_ips: '', expires_in_days: '', sender_id: '' })
// "" = the company's default sender (Phone numbers page).
const senderChoices = computed(() => [{ value: '', label: 'Default sender (set on Phone numbers)' }, ...props.senderOptions.map((o) => ({ value: o.value, label: o.account ? `${o.label} · ${o.account}` : o.label }))])
function setSender(k, id) { router.post(`/admin/api-keys/${k.id}/sender`, { sender_id: id || null }, opts) }
const hook = useForm({ ...props.webhook })

function create() { form.post('/admin/api-keys', { ...opts, onSuccess: () => { creating.value = false; form.reset() } }) }
async function rotate(k) { if (await confirm({ title: `Rotate “${k.name}”?`, body: 'The current secret stops working immediately.', confirmLabel: 'Rotate' })) router.post(`/admin/api-keys/${k.id}/rotate`, {}, opts) }
async function toggle(k) { if (!k.active || (await confirm({ title: `Revoke “${k.name}”?`, body: 'Apps using it stop working immediately. You can restore it later.', confirmLabel: 'Revoke', danger: true }))) router.post(`/admin/api-keys/${k.id}/toggle`, {}, opts) }
async function remove(k) { if (await confirm({ title: `Delete “${k.name}”?`, confirmLabel: 'Delete', danger: true })) router.delete(`/admin/api-keys/${k.id}`, opts) }
function copy(t) { navigator.clipboard?.writeText(t); toast('Copied') }
</script>

<template>
    <Head title="API keys" />
    <PageHeader title="API keys" description="Send WhatsApp messages and OTP codes from your own systems.">
        <Btn :href="docsUrl" blank variant="ghost" :icon="BookOpen">API docs</Btn>
        <Btn variant="secondary" :icon="Zap" @click="hooking = true">Webhook settings</Btn>
        <Btn :icon="Plus" @click="creating = true">Create API key</Btn>
    </PageHeader>

    <div class="card overflow-x-auto">
        <EmptyState v-if="!keys.length" title="No API keys yet" hint="Create a key to call the WatNexus API from your website or app." />
        <table v-else class="w-full text-sm">
            <thead><tr><th class="th">Name</th><th class="th">Key</th><th class="th">Sends from</th><th class="th hidden md:table-cell">Permissions</th><th class="th">Status</th><th class="th hidden lg:table-cell">Last used</th><th class="th hidden lg:table-cell">Expires</th><th class="th"></th></tr></thead>
            <tbody>
                <tr v-for="k in keys" :key="k.id" class="border-t border-gray-100 dark:border-gray-800">
                    <td class="td font-medium">{{ k.name }}<p v-if="k.creator" class="text-xs font-normal text-gray-500">by {{ k.creator }}</p></td>
                    <td class="td font-mono text-xs">{{ k.prefix }}.••••••••</td>
                    <td class="td">
                        <select v-if="senderOptions.length > 1 || k.sender_id" class="input py-1 text-xs" :value="k.sender_id ?? ''" :aria-label="`Number ${k.name} sends from`" @change="setSender(k, $event.target.value)">
                            <option v-for="o in senderChoices" :key="o.value" :value="o.value">{{ o.label }}</option>
                        </select>
                        <span v-else class="text-xs text-gray-500">Default sender</span>
                        <p v-if="k.sender && k.sender.includes('not connected')" class="mt-1 text-xs text-amber-600">{{ k.sender }}</p>
                    </td>
                    <td class="td hidden md:table-cell"><div class="flex flex-wrap gap-1"><span v-for="p in k.permissions" :key="p" class="rounded-full bg-gray-100 px-2 py-0.5 text-xs dark:bg-gray-800">{{ p }}</span></div></td>
                    <td class="td"><StatusBadge :status="k.active ? 'active' : 'inactive'" :label="k.active ? 'Active' : 'Revoked'" /></td>
                    <td class="td hidden text-gray-500 lg:table-cell">{{ k.last_used_at ? ago(k.last_used_at) : 'Never' }}</td>
                    <td class="td hidden text-gray-500 lg:table-cell">{{ k.expires_at ? date(k.expires_at) : 'Never' }}</td>
                    <td class="td"><div class="flex justify-end gap-1">
                        <Btn size="sm" variant="ghost" :icon="RotateCw" @click="rotate(k)">Rotate</Btn>
                        <Btn size="sm" variant="ghost" :icon="k.active ? Ban : Check" :class="k.active ? 'text-red-600' : ''" @click="toggle(k)">{{ k.active ? 'Revoke' : 'Restore' }}</Btn>
                        <button class="rounded-lg p-1.5 text-gray-400 hover:text-red-600" :aria-label="`Delete ${k.name}`" @click="remove(k)"><Trash2 class="size-4" /></button>
                    </div></td>
                </tr>
            </tbody>
        </table>
    </div>

    <Modal :show="!!shownKey" title="Copy your API key now" description="This is the only time the full key is shown. Store it somewhere safe, like your server's environment settings." @close="shownKey = null">
        <div class="flex gap-2"><code class="input font-mono text-xs leading-6 break-all">{{ shownKey }}</code><Btn variant="secondary" :icon="Copy" @click="copy(shownKey)">Copy</Btn></div>
        <template #footer><Btn @click="shownKey = null">I've copied it</Btn></template>
    </Modal>

    <Modal :show="creating" title="Create API key" @close="creating = false">
        <form id="key-form" class="space-y-4" @submit.prevent="create">
            <Field v-model="form.name" label="Key name" required placeholder="e.g. Production website" :error="form.errors.name" />
            <Field v-model="form.full_access" type="toggle" label="Full access" hint="Turn off to choose exactly what this key may do." />
            <div v-if="!form.full_access">
                <p class="label">Permissions</p>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label v-for="p in permissionOptions" :key="p.value" class="flex items-center gap-2 text-sm"><input v-model="form.permissions" type="checkbox" :value="p.value" class="size-4 accent-brand-600" />{{ p.label }}</label>
                </div>
                <p v-if="form.errors.permissions" class="error">{{ form.errors.permissions }}</p>
            </div>
            <Field v-if="senderOptions.length > 1" v-model="form.sender_id" type="select" :options="senderChoices" label="Send from" hint="The WhatsApp number this key's messages go out from when a request doesn't name one (phone_number_id). Templates must be approved on that number's business account." :error="form.errors.sender_id" />
            <Field v-model="form.allowed_ips" label="Allowed IPs (optional)" placeholder="203.0.113.10, 203.0.113.0/24" hint="Separate with commas. Leave empty to allow any IP." />
            <Field v-model="form.expires_in_days" type="number" :min="1" label="Expires after (days, optional)" />
        </form>
        <template #footer><Btn variant="secondary" @click="creating = false">Cancel</Btn><Btn type="submit" form="key-form" :loading="form.processing">Create key</Btn></template>
    </Modal>

    <Modal :show="hooking" title="Webhook settings" description="We POST message status updates (sent, delivered, read, failed) and incoming customer messages to this URL. Each request is signed with the X-WatNexus-Signature header (HMAC-SHA256 of the body using your secret)." @close="hooking = false">
        <form id="hook-form" class="space-y-4" @submit.prevent="hook.post('/admin/api-keys/webhook', { ...opts, onSuccess: () => (hooking = false) })">
            <Field v-model="hook.url" type="url" label="Webhook URL" placeholder="https://example.com/whatsapp/webhook" :error="hook.errors.url" />
            <Field v-model="hook.secret" label="Signing secret" hint="Keep this secret; use it to verify the signature." :error="hook.errors.secret" />
        </form>
        <template #footer><Btn variant="secondary" @click="hooking = false">Cancel</Btn><Btn type="submit" form="hook-form" :loading="hook.processing">Save</Btn></template>
    </Modal>
</template>
