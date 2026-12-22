<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { Head, router, Link } from '@inertiajs/vue3'
import { Check, Loader2, Copy } from 'lucide-vue-next'
import PageHeader from '../Components/PageHeader.vue'
import Card from '../Components/Card.vue'
import Btn from '../Components/Btn.vue'
import StatusBadge from '../Components/StatusBadge.vue'
import { http } from '../lib/http'
import { toast } from '../lib/toast'
import { number, date, dateTime } from '../lib/format'

const props = defineProps({
    state: Object, plans: Array, renewPlanId: Number, planChosen: Boolean, usage: Array, payments: Array,
    numbers: Array, keepNumbers: Array, pausedCount: Number, phone: String, mpesaReady: Boolean, paybill: String, pending: Object,
})
const phone = ref(props.phone)
const paying = ref(null)
const keep = ref([...props.keepNumbers])
const waiting = ref(props.pending)
const s = computed(() => props.state)
const statusLabel = { trialing: 'Trial', active: 'Active', expired: 'Ended', none: 'No plan' }
const tone = computed(() => ({ active: 'from-brand-50 border-brand-200 dark:from-brand-950/40 dark:border-brand-900', trialing: 'from-amber-50 border-amber-200 dark:from-amber-950/40 dark:border-amber-900' }[s.value.status] || 'from-red-50 border-red-200 dark:from-red-950/40 dark:border-red-900'))
const plural = (n, w) => `${n} ${w}${n === 1 ? '' : 's'}`

function pay(p) {
    paying.value = p.id
    router.post('/admin/billing/pay', { plan: p.id, phone: phone.value }, { preserveScroll: true, onFinish: () => (paying.value = null), onSuccess: () => (waiting.value = props.pending) })
}
function copy(text) { navigator.clipboard?.writeText(text); toast('Copied') }

let timer
onMounted(() => {
    timer = setInterval(async () => {
        if (!waiting.value || document.hidden) return
        const { data } = await http.get(`/admin/billing/payments/${waiting.value.id}`)
        if (data.data.pending) return
        waiting.value = null
        toast({ title: { paid: 'Payment received', cancelled: 'Payment cancelled' }[data.data.status] || 'Payment not completed', body: data.data.message, tone: data.data.status === 'paid' ? 'success' : data.data.status === 'cancelled' ? 'warning' : 'danger', timeout: 10000 })
        router.reload({ preserveScroll: true })
    }, 4000)
})
onBeforeUnmount(() => clearInterval(timer))
</script>

<template>
    <Head title="Plan & billing" />
    <PageHeader title="Plan & billing" description="Pay for WatNexus with M-Pesa. Message charges from Meta are billed separately to your WhatsApp account." />

    <div :class="['mb-6 flex flex-wrap justify-between gap-6 rounded-2xl border bg-gradient-to-br to-transparent p-6', tone]">
        <div>
            <p class="text-xs font-semibold tracking-wider text-gray-500 uppercase">Current plan</p>
            <h2 class="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold">{{ s.plan?.name ?? 'No plan yet' }} <span class="rounded-full bg-black/5 px-2.5 py-0.5 text-xs font-semibold dark:bg-white/10">{{ statusLabel[s.status] }}</span></h2>
            <p class="mt-1 max-w-2xl text-sm text-gray-700 dark:text-gray-300">
                <template v-if="s.status === 'trialing'">Your free trial ends {{ dateTime(s.ends_at) }} — {{ plural(s.days_left, 'day') }} left. Pay any time; the remaining trial days are added to your plan.</template>
                <template v-else-if="s.status === 'active'">Paid until {{ date(s.ends_at) }} ({{ plural(s.days_left, 'day') }} left). Paying again adds another {{ s.plan?.interval === 'yearly' ? 'year' : 'month' }}.</template>
                <template v-else-if="s.status === 'expired'">Ended {{ date(s.ends_at) }}. Sending messages is paused until you pay — your contacts, chats and templates are safe.</template>
                <template v-else>Choose a plan below to start sending.</template>
            </p>
        </div>
        <div class="min-w-48">
            <p class="text-xs font-semibold tracking-wider text-gray-500 uppercase">Credit</p>
            <p class="mt-1 text-2xl font-bold">KES {{ number(s.balance) }}</p>
            <p class="max-w-56 text-xs text-gray-500">Extra or partial payments are kept here and used for your next period.</p>
        </div>
    </div>

    <div v-if="waiting" class="mb-6 flex gap-4 rounded-2xl border border-sky-200 bg-sky-50 p-5 text-sm text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200">
        <Loader2 class="mt-0.5 size-5 shrink-0 animate-spin" />
        <div>
            <p class="font-semibold">Waiting for your M-Pesa PIN…</p>
            <p class="mt-1">We sent a prompt for KES {{ number(waiting.amount) }} to {{ waiting.phone }}. Enter your PIN on your phone; this page updates automatically.</p>
            <p class="mt-1 opacity-80">No prompt? Pay via Paybill below with account number <strong>{{ s.account }}</strong> — it's matched automatically. <button class="font-semibold underline" @click="waiting = null">Stop waiting</button></p>
        </div>
    </div>

    <Card title="Pay with M-Pesa" description="Get a PIN prompt on your phone, or pay from the M-Pesa menu with the Paybill details below." class="mb-6">
        <p v-if="!mpesaReady" class="mb-4 rounded-lg bg-amber-50 px-4 py-2.5 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">M-Pesa prompts are not switched on yet. You can still pay via Paybill below.</p>
        <label class="mb-5 block max-w-xs"><span class="label">M-Pesa phone number</span><input v-model="phone" type="tel" class="input" placeholder="0712 345 678" autocomplete="tel" inputmode="tel" /></label>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div v-for="p in plans" :key="p.id" :class="['relative flex flex-col gap-2 rounded-2xl border p-5', p.featured ? 'border-brand-500 ring-1 ring-brand-500/40' : 'border-gray-200 dark:border-gray-800', s.plan?.id === p.id && s.status === 'active' ? 'bg-brand-50/50 dark:bg-brand-950/20' : '']">
                <span v-if="p.featured" class="absolute -top-2.5 right-4 rounded-full bg-brand-500 px-2 py-0.5 text-[11px] font-bold text-white">Most popular</span>
                <h3 class="font-bold">{{ p.name }}</h3>
                <p class="text-2xl font-extrabold">KES {{ number(p.price) }} <span class="text-sm font-medium text-gray-500">/ {{ p.interval === 'yearly' ? 'year' : 'month' }}</span></p>
                <p v-if="p.savings" class="text-xs font-bold text-brand-700 dark:text-brand-400">{{ p.savings }}</p>
                <ul class="flex-1 space-y-1.5 text-sm">
                    <li class="flex gap-2"><Check class="mt-0.5 size-4 shrink-0 text-brand-600" />{{ p.numbers ?? 'Unlimited' }} WhatsApp {{ p.numbers === 1 ? 'number' : 'numbers' }}</li>
                    <li class="flex gap-2"><Check class="mt-0.5 size-4 shrink-0 text-brand-600" />{{ p.users ?? 'Unlimited' }} team {{ p.users === 1 ? 'member' : 'members' }}</li>
                    <li class="flex gap-2"><Check class="mt-0.5 size-4 shrink-0 text-brand-600" />{{ p.contacts ? number(p.contacts) : 'Unlimited' }} contacts</li>
                    <li class="flex gap-2"><Check class="mt-0.5 size-4 shrink-0 text-brand-600" />Campaigns, shared inbox, calls &amp; OTP API</li>
                </ul>
                <div v-if="Object.keys(p.over).length" class="rounded-lg bg-amber-50 p-2.5 text-xs text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                    <p class="font-semibold">Smaller than what you use</p>
                    <p v-for="(line, k) in p.over" :key="k">{{ line }}</p>
                    <p v-if="p.over.numbers">Only {{ p.numbers }} will keep sending — <a href="#numbers" class="underline">choose which</a>.</p>
                    <p v-if="p.over.contacts">Your contacts are kept, but you can't add new ones.</p>
                </div>
                <Btn :variant="p.featured ? 'primary' : 'secondary'" class="w-full" :loading="paying === p.id" :disabled="!!waiting" @click="pay(p)">
                    {{ p.due === 0 ? 'Activate with credit' : `${s.plan?.id === p.id && s.status === 'active' ? 'Renew' : 'Pay'} KES ${number(p.due)}` }}
                </Btn>
                <p v-if="p.due > 0 && p.due < p.price" class="text-xs text-gray-500">KES {{ number(s.balance) }} credit applied.</p>
            </div>
        </div>
    </Card>

    <Card v-if="numbers" id="numbers" title="WhatsApp numbers in your plan" class="mb-6" :description="s.plan?.numbers_limit !== null && s.plan && !s.plan.trial ? `You have ${numbers.length} connected numbers. Your ${s.plan.name} plan includes ${s.plan.numbers_limit}; the others are paused and can't send until you upgrade.` : `You have ${numbers.length} connected numbers. If you choose a plan with fewer numbers, the ones you tick keep sending and the others are paused.`">
        <p v-if="pausedCount" class="mb-4 rounded-lg bg-amber-50 px-4 py-2.5 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">{{ plural(pausedCount, 'number') }} paused by your plan limit. Messages from {{ pausedCount === 1 ? 'it' : 'them' }}, including chat replies, campaigns and OTPs, are blocked.</p>
        <div class="grid gap-2 sm:grid-cols-2">
            <label v-for="n in numbers" :key="n.id" class="flex cursor-pointer items-center gap-3 rounded-lg border border-gray-200 px-3 py-2.5 dark:border-gray-800">
                <input v-model="keep" type="checkbox" :value="n.id" class="size-4 accent-brand-600" />
                <span class="flex-1"><strong class="block text-sm">{{ n.phone_number }}</strong><span class="text-xs text-gray-500">{{ n.display_name || '—' }}{{ n.is_default ? ' · default' : '' }}</span></span>
                <StatusBadge :status="n.paused ? 'paused' : 'active'" :label="n.paused ? 'Paused' : 'Sending'" />
            </label>
        </div>
        <p class="mt-3 text-xs text-gray-500">Untick the numbers you can do without. If more are ticked than your plan includes, the default number counts first, then the oldest.</p>
        <template #footer><Btn variant="secondary" @click="router.post('/admin/billing/numbers', { numbers: keep }, { preserveScroll: true })">Save numbers</Btn></template>
    </Card>

    <Card title="Pay via Paybill" description="Works even without the prompt. Payments are matched to your account automatically within seconds." class="mb-6">
        <div class="grid gap-6 md:grid-cols-2">
            <ol class="list-decimal space-y-2 pl-5 text-sm">
                <li>Open M-Pesa → <strong>Lipa na M-Pesa</strong> → <strong>Pay Bill</strong></li>
                <li>Business number: <button class="rounded bg-gray-100 px-2 py-0.5 font-mono font-semibold tracking-wide dark:bg-gray-800" title="Copy" @click="copy(paybill)">{{ paybill }} <Copy class="inline size-3" /></button></li>
                <li>Account number: <button class="rounded bg-gray-100 px-2 py-0.5 font-mono font-semibold tracking-wide dark:bg-gray-800" title="Copy" @click="copy(s.account)">{{ s.account }} <Copy class="inline size-3" /></button></li>
                <li>Amount: the plan price, e.g. <strong>KES {{ number(plans.find((p) => p.id === renewPlanId)?.price ?? 2500) }}</strong><span v-if="renewPlanId"> for {{ plans.find((p) => p.id === renewPlanId)?.name }}</span></li>
                <li>Enter your PIN and confirm.</li>
            </ol>
            <div class="space-y-2 text-sm">
                <p class="font-semibold">Paybill payments pay for:</p>
                <div class="flex flex-wrap gap-2">
                    <button v-for="p in plans" :key="p.id" :class="['rounded-full border px-3 py-1 text-xs', renewPlanId === p.id ? 'border-brand-600 bg-brand-600 font-semibold text-white' : 'border-gray-300 dark:border-gray-700']" @click="router.post('/admin/billing/plan', { plan: p.id }, { preserveScroll: true })">{{ p.name }} · KES {{ number(p.price) }}</button>
                </div>
                <p v-if="!planChosen && plans.length" class="text-xs text-gray-500">Not chosen? The amount decides which plan it buys.</p>
                <p class="text-xs text-gray-500">Paying less keeps the money as credit until it adds up to the plan price; paying more carries the extra forward.</p>
            </div>
        </div>
    </Card>

    <div class="grid gap-6 lg:grid-cols-[1fr_1.6fr]">
        <Card title="Usage">
            <div class="space-y-4">
                <div v-for="row in usage" :key="row.label">
                    <div class="mb-1 flex justify-between text-sm"><span>{{ row.label }}</span><span>{{ number(row.used) }} / {{ row.limit ? number(row.limit) : '∞' }}</span></div>
                    <div class="h-2 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800"><div :class="['h-full rounded-full', row.limit && row.used / row.limit >= 0.9 ? 'bg-red-500' : 'bg-brand-500']" :style="{ width: (row.limit ? Math.min(100, (row.used / Math.max(1, row.limit)) * 100) : 0) + '%' }" /></div>
                </div>
            </div>
            <p class="mt-4 text-xs text-gray-500">Message charges from Meta are billed to your own card in WhatsApp Manager. <a href="/whatsapp-pricing" target="_blank" class="underline">How Meta pricing works</a></p>
        </Card>
        <Card title="Payments" :padded="false">
            <p v-if="!payments.length" class="p-5 text-sm text-gray-500">No payments yet.</p>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr><th class="th">Date</th><th class="th">Amount</th><th class="th">Method</th><th class="th">Receipt</th><th class="th">Status</th></tr></thead>
                    <tbody><tr v-for="p in payments" :key="p.id" class="border-t border-gray-100 dark:border-gray-800"><td class="td whitespace-nowrap">{{ dateTime(p.date) }}</td><td class="td">KES {{ number(p.amount) }}</td><td class="td">{{ p.method }}</td><td class="td font-mono text-xs">{{ p.receipt || '—' }}</td><td class="td"><StatusBadge :status="p.status" /></td></tr></tbody>
                </table>
            </div>
        </Card>
    </div>
</template>
