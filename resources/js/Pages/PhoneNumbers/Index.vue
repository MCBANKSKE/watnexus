<script setup>
import { ref, reactive } from 'vue'
import { Head, router, Link } from '@inertiajs/vue3'
import { QrCode, Phone, PhoneOff, RefreshCw, Star, Trash2, Download, Copy, Plus, Info } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import Btn from '../../Components/Btn.vue'
import Modal from '../../Components/Modal.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import EmptyState from '../../Components/EmptyState.vue'
import { confirm } from '../../lib/confirm'
import { http, errorMessage } from '../../lib/http'
import { toast } from '../../lib/toast'
import { number } from '../../lib/format'

defineProps({ numbers: Array })
const link = reactive({ open: false, number: null, data: null })
const copied = ref(null)

async function openLink(n) {
    Object.assign(link, { open: true, number: n, data: null })
    try { link.data = (await http.get(`/admin/phone-numbers/${n.id}/chat-link`)).data.data } catch (e) { toast({ title: 'Could not make the link', body: errorMessage(e), tone: 'danger' }) }
}
function copy(text, key) { navigator.clipboard?.writeText(text); copied.value = key; setTimeout(() => (copied.value = null), 1500) }

async function toggleCalls(n) {
    const on = !n.calling_enabled
    const ok = await confirm(on
        ? { title: `Turn on WhatsApp calls for ${n.label}?`, body: 'Customers will see a call button in your WhatsApp chat. Calls ring for everyone signed in to WatNexus, and you answer in the browser (allow the microphone). In your Meta app, the webhook must also be subscribed to the "calls" field.', confirmLabel: 'Turn on calls' }
        : { title: `Turn off WhatsApp calls for ${n.label}?`, body: 'Customers will no longer be able to call this number on WhatsApp.', confirmLabel: 'Turn off', danger: true })
    if (ok) router.post(`/admin/phone-numbers/${n.id}/calling`, { enabled: on }, { preserveScroll: true })
}
async function sync(n) {
    if (await confirm({ title: 'Sync old chats from the WhatsApp Business app', body: n.sync_note, confirmLabel: 'Sync old chats' })) router.post(`/admin/phone-numbers/${n.id}/sync-old-chats`, {}, { preserveScroll: true })
}
async function remove(n) {
    if (await confirm({ title: `Remove ${n.label}?`, body: 'Its chats stay, but you can no longer send from it in WatNexus. The number stays registered with WhatsApp; connect it again any time.', confirmLabel: 'Remove', danger: true })) router.delete(`/admin/phone-numbers/${n.id}`, { preserveScroll: true })
}
const qualityTone = { GREEN: 'bg-green-500', YELLOW: 'bg-amber-400', ORANGE: 'bg-orange-500', RED: 'bg-red-500' }
</script>

<template>
    <Head title="Phone numbers" />
    <PageHeader title="Phone numbers" description="Your WhatsApp Business numbers. Share a chat link so customers message you first — then you reply free for 24 hours.">
        <Btn href="/whatsapp/connect" external :icon="Plus">Connect a number</Btn>
    </PageHeader>

    <EmptyState v-if="!numbers.length" title="No numbers yet" hint="Connect your WhatsApp Business number to start chatting and sending campaigns.">
        <Btn href="/whatsapp/connect" external :icon="Plus">Connect WhatsApp</Btn>
    </EmptyState>

    <div class="grid gap-4 lg:grid-cols-2">
        <div v-for="n in numbers" :key="n.id" class="card p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="flex items-center gap-2 text-lg font-semibold">{{ n.phone_number }} <span v-if="n.is_default" class="rounded bg-brand-50 px-1.5 py-0.5 text-[11px] font-medium text-brand-700 dark:bg-brand-900/40 dark:text-brand-300">Default sender</span></p>
                    <p class="truncate text-sm text-gray-500">{{ n.display_name || 'No verified name' }} · {{ n.account }}</p>
                </div>
                <div class="flex flex-col items-end gap-1">
                    <StatusBadge :status="n.status" />
                    <StatusBadge v-if="n.plan === 'paused'" status="paused" label="Paused — over plan limit" />
                </div>
            </div>
            <dl class="mt-4 grid grid-cols-3 gap-3 text-sm">
                <div><dt class="text-xs text-gray-500">Quality</dt><dd class="mt-0.5 flex items-center gap-1.5"><span v-if="n.quality_rating" :class="['size-2 rounded-full', qualityTone[n.quality_rating?.toUpperCase()] || 'bg-gray-400']" />{{ n.quality_rating || '—' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Tier</dt><dd class="mt-0.5">{{ n.messaging_limit || '—' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Chats</dt><dd class="mt-0.5">{{ number(n.chats) }}</dd></div>
            </dl>
            <div class="mt-4 flex items-center justify-between gap-3 rounded-lg bg-gray-50 px-3 py-2.5 text-sm dark:bg-gray-800/60">
                <span class="flex items-center gap-2"><Phone class="size-4 text-gray-500" /> WhatsApp calls <strong :class="n.calling_enabled ? 'text-brand-700 dark:text-brand-400' : 'text-gray-500'">{{ n.calling_enabled ? 'On' : 'Off' }}</strong></span>
                <Btn size="sm" :variant="n.calling_enabled ? 'secondary' : 'primary'" :icon="n.calling_enabled ? PhoneOff : Phone" :disabled="n.status !== 'connected'" @click="toggleCalls(n)">{{ n.calling_enabled ? 'Turn off' : 'Turn on' }}</Btn>
            </div>
            <p v-if="n.is_default && numbers.length > 1" class="mt-3 flex items-center gap-1.5 text-xs text-gray-500"><Info class="size-3.5" /> API messages and OTP codes go from this number unless the request or the API key picks another.</p>
            <p v-if="n.api_keys?.length" class="mt-3 flex items-center gap-1.5 text-xs text-gray-500"><Info class="size-3.5" /> API keys that send from this number: <strong>{{ n.api_keys.join(', ') }}</strong></p>
            <p v-if="n.app_sync" class="mt-3 flex items-center gap-1.5 text-xs text-gray-500"><Info class="size-3.5" /> WhatsApp Business app import: <strong>{{ n.app_sync }}</strong></p>
            <div class="mt-4 flex flex-wrap gap-2">
                <Btn size="sm" variant="secondary" :icon="QrCode" @click="openLink(n)">Chat link &amp; QR</Btn>
                <Btn v-if="n.coexistence" size="sm" variant="secondary" :icon="RefreshCw" @click="sync(n)">Sync old chats</Btn>
                <Btn v-if="!n.is_default && n.status === 'connected'" size="sm" variant="ghost" :icon="Star" @click="router.post(`/admin/phone-numbers/${n.id}/default`, {}, { preserveScroll: true })">Make default</Btn>
                <Btn size="sm" variant="ghost" :icon="Trash2" class="ml-auto text-red-600" @click="remove(n)">Remove</Btn>
            </div>
            <p v-if="n.plan === 'paused'" class="mt-3 text-xs text-red-600">Your plan includes fewer numbers. <Link href="/admin/billing" class="underline">Upgrade or choose numbers</Link>.</p>
        </div>
    </div>

    <Modal :show="link.open" :title="link.number ? `Let customers message ${link.number.phone_number}` : ''" description="When a customer messages you first, you can reply freely for 24 hours — no template needed. Share this on receipts, your shop counter, flyers, your website and social media." @close="link.open = false">
        <div v-if="link.data" class="space-y-5">
            <div v-if="link.data.qr" class="flex flex-col items-center gap-3">
                <img :src="link.data.qr" :alt="`WhatsApp QR code for ${link.number.phone_number}`" class="size-56 rounded-2xl bg-white p-2 ring-1 ring-gray-200" />
                <Btn size="sm" variant="secondary" :icon="Download" :href="link.data.qr" :download="link.data.file" external>Download QR code</Btn>
                <p class="text-center text-xs text-gray-500">Scanning opens WhatsApp with “{{ link.data.greeting }}” ready to send.</p>
            </div>
            <div v-for="[key, label, url] in [['plain', 'Chat link', link.data.plain], ['text', 'Link with a greeting', link.data.with_text]]" :key="key">
                <p class="label">{{ label }}</p>
                <div class="flex gap-2"><code class="input truncate font-mono text-xs leading-6">{{ url }}</code><Btn size="sm" variant="secondary" :icon="Copy" @click="copy(url, key)">{{ copied === key ? 'Copied!' : 'Copy' }}</Btn></div>
            </div>
            <p class="text-xs text-gray-500">Tip: Click-to-WhatsApp ads on Facebook and Instagram open a 72-hour free window when the customer messages you from the ad.</p>
        </div>
        <div v-else class="py-10 text-center text-sm text-gray-500">Making your link…</div>
        <template #footer><Btn variant="secondary" @click="link.open = false">Close</Btn></template>
    </Modal>
</template>
