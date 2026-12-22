<script setup>
import { ref, reactive, computed, watch, nextTick, onMounted, onBeforeUnmount, h } from 'vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import {
    Search, Plus, RefreshCw, ArrowLeft, Phone, PhoneIncoming, PhoneOutgoing, PhoneMissed, Info, Paperclip, Send, X, FileText,
    Check, CheckCheck, Clock, AlertCircle, Download, Ban, UserCheck, Pencil, FileImage, Loader2, MessageSquarePlus, Wifi, WifiOff,
} from 'lucide-vue-next'
import AppLayout from '../Layouts/AppLayout.vue'
import Avatar from '../Components/Avatar.vue'
import Modal from '../Components/Modal.vue'
import Btn from '../Components/Btn.vue'
import Field from '../Components/Field.vue'
import { http, errorMessage } from '../lib/http'
import { toast } from '../lib/toast'
import { on, joinCompany } from '../lib/live'
import { isLive } from '../lib/realtime'
import { start as startCall, calls } from '../lib/calls'
import { shortWhen, time, date, dateTime, ago, duration, number as fmt } from '../lib/format'

defineOptions({ layout: (h_, page) => h_(AppLayout, { bleed: true }, () => page) })

const props = defineProps({ numbers: Array, templates: Array, countries: Array, syncable: Array, initial: Number, live: Boolean })
const page = usePage()
const canManage = computed(() => page.props.auth?.can_manage)

// ---------------------------------------------------------------- list
const filters = [
    { key: 'open', label: 'Open' }, { key: 'unread', label: 'Unread' }, { key: 'pending', label: 'Pending' },
    { key: 'closed', label: 'Closed' }, { key: 'all', label: 'All' },
]
const list = reactive({ items: [], counts: {}, page: 1, lastPage: 1, loading: false, filter: 'open', search: '', number: null })
const numbers = ref(props.numbers)

async function loadList(reset = true) {
    if (list.loading && !reset) return
    list.loading = true
    const pageNo = reset ? 1 : list.page + 1
    try {
        const { data } = await http.get('/admin/chat/conversations', { params: { filter: list.filter, search: list.search || undefined, number: list.number || undefined, page: pageNo } })
        const d = data.data
        list.items = reset ? d.items : [...list.items, ...d.items.filter((i) => !list.items.some((x) => x.id === i.id))]
        list.counts = d.counts
        list.page = d.page
        list.lastPage = d.last_page
    } catch (e) {
        toast({ title: 'Could not load chats', body: errorMessage(e), tone: 'danger' })
    } finally {
        list.loading = false
    }
}

async function loadNumbers() {
    try { numbers.value = (await http.get('/admin/chat/numbers')).data.data } catch (e) {}
}

let searchTimer
watch(() => list.search, () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => loadList(), 300) })
watch(() => [list.filter, list.number], () => loadList())

function onListScroll(e) {
    const el = e.target
    if (el.scrollTop + el.clientHeight > el.scrollHeight - 200 && list.page < list.lastPage) loadList(false)
}

// ---------------------------------------------------------------- chat
const selected = ref(null) // conversation detail
const messages = ref([])
const chatCalls = ref([])
const hasMore = ref(false)
const loadingChat = ref(false)
const loadingOlder = ref(false)
const scroller = ref(null)
const showDetails = ref(window.innerWidth >= 1280)
const details = ref(null)

async function open(id) {
    if (selected.value?.id === id) return
    loadingChat.value = true
    messages.value = []
    chatCalls.value = []
    details.value = null
    resetComposer()
    try {
        const [{ data: c }, { data: m }] = await Promise.all([
            http.get(`/admin/chat/conversations/${id}`),
            http.get(`/admin/chat/conversations/${id}/messages`),
        ])
        selected.value = c.data
        messages.value = m.data.items
        chatCalls.value = m.data.calls
        hasMore.value = m.data.has_more
        composer.templateOpen = !c.data.can_reply
        const url = new URL(window.location)
        url.searchParams.set('conversation', id)
        window.history.replaceState(window.history.state, '', url)
        await scrollToBottom()
        markRead()
        if (showDetails.value) loadDetails()
    } catch (e) {
        toast({ title: 'Could not open the chat', body: errorMessage(e), tone: 'danger' })
    } finally {
        loadingChat.value = false
    }
}

function closeChat() {
    selected.value = null
    const url = new URL(window.location)
    url.searchParams.delete('conversation')
    window.history.replaceState(window.history.state, '', url)
}

async function refreshChat() {
    const id = selected.value?.id
    if (!id) return
    try {
        const [{ data: c }, { data: m }] = await Promise.all([
            http.get(`/admin/chat/conversations/${id}`),
            http.get(`/admin/chat/conversations/${id}/messages`),
        ])
        if (selected.value?.id !== id) return
        const nearBottom = isNearBottom()
        const byId = new Map(messages.value.map((x) => [x.id, x]))
        for (const msg of m.data.items) byId.set(msg.id, msg)
        const before = messages.value.length
        messages.value = [...byId.values()].sort((a, b) => new Date(a.created_at) - new Date(b.created_at) || a.id - b.id)
        const callIds = new Map(chatCalls.value.map((x) => [x.id, x]))
        for (const call of m.data.calls) callIds.set(call.id, call)
        chatCalls.value = [...callIds.values()]
        const wasClosed = !selected.value.can_reply
        selected.value = c.data
        if (wasClosed && c.data.can_reply && !composer.template) composer.templateOpen = false
        if (messages.value.length > before && nearBottom) scrollToBottom()
        if (c.data.unread_count) markRead()
    } catch (e) {}
}

async function loadOlder() {
    if (!hasMore.value || loadingOlder.value || !messages.value.length) return
    loadingOlder.value = true
    const el = scroller.value
    const height = el.scrollHeight
    try {
        const { data } = await http.get(`/admin/chat/conversations/${selected.value.id}/messages`, { params: { before: messages.value[0].id } })
        messages.value = [...data.data.items, ...messages.value]
        chatCalls.value = [...data.data.calls.filter((c) => !chatCalls.value.some((x) => x.id === c.id)), ...chatCalls.value]
        hasMore.value = data.data.has_more
        await nextTick()
        el.scrollTop = el.scrollHeight - height
    } finally {
        loadingOlder.value = false
    }
}

function onChatScroll(e) {
    if (e.target.scrollTop < 120) loadOlder()
}

function isNearBottom() {
    const el = scroller.value
    return !el || el.scrollHeight - el.scrollTop - el.clientHeight < 160
}

async function scrollToBottom() {
    await nextTick()
    if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight
}

async function markRead() {
    if (!selected.value?.unread_count || document.hidden) return
    const id = selected.value.id
    selected.value.unread_count = 0
    const item = list.items.find((i) => i.id === id)
    if (item) item.unread_count = 0
    try { await http.post(`/admin/chat/conversations/${id}/read`) } catch (e) {}
}

async function setStatus(status) {
    try {
        const { data } = await http.patch(`/admin/chat/conversations/${selected.value.id}`, { status })
        selected.value = { ...selected.value, status: data.data.status }
        loadList()
    } catch (e) {
        toast({ title: 'Could not update the chat', body: errorMessage(e), tone: 'danger' })
    }
}

async function loadDetails() {
    if (!selected.value) return
    try { details.value = (await http.get(`/admin/chat/conversations/${selected.value.id}/details`)).data.data } catch (e) {}
}
watch(showDetails, (v) => v && !details.value && loadDetails())

async function toggleBlocked() {
    try {
        const { data } = await http.post(`/admin/chat/conversations/${selected.value.id}/block`)
        selected.value = { ...selected.value, contact: data.data }
        if (details.value) details.value.contact = data.data
        toast(data.message)
    } catch (e) {
        toast({ title: 'Could not update the contact', body: errorMessage(e), tone: 'danger' })
    }
}

// The timeline: messages and calls in time order, with day separators.
const timeline = computed(() => {
    const items = [
        ...messages.value.map((m) => ({ kind: 'message', at: m.created_at, key: `m${m.id}`, m })),
        ...chatCalls.value.map((c) => ({ kind: 'call', at: c.created_at, key: `c${c.id}`, c })),
    ].sort((a, b) => new Date(a.at) - new Date(b.at))
    const out = []
    let day = null
    for (const item of items) {
        const d = new Date(item.at).toDateString()
        if (d !== day) { out.push({ kind: 'day', key: `d${d}`, at: item.at }); day = d }
        out.push(item)
    }
    return out
})

function dayLabel(iso) {
    const d = new Date(iso)
    const today = new Date()
    const y = new Date(); y.setDate(today.getDate() - 1)
    if (d.toDateString() === today.toDateString()) return 'Today'
    if (d.toDateString() === y.toDateString()) return 'Yesterday'
    return date(iso)
}

const deliveryNotice = computed(() => {
    const out = messages.value.filter((m) => m.direction === 'outbound')
    if (out.some((m) => ['queued', 'sending'].includes(m.status) && Date.now() - new Date(m.created_at) > 120000)) return 'queued'
    const last = out[out.length - 1]
    if (last && last.status === 'sent' && Date.now() - new Date(last.created_at) > 600000) return 'no_receipts'
    return null
})

const windowEndsSoon = computed(() => selected.value?.window_closes_at && new Date(selected.value.window_closes_at) - Date.now() < 3 * 3600 * 1000)

// ---------------------------------------------------------------- composer
const composer = reactive({ text: '', file: null, preview: null, caption: '', sending: false, templateOpen: false, template: null, variables: [] })
const fileInput = ref(null)
const textarea = ref(null)
const selectedTemplate = computed(() => props.templates.find((t) => t.id === composer.template))
watch(() => composer.template, () => {
    const n = selectedTemplate.value?.variables ?? 0
    composer.variables = Array.from({ length: n }, (_, i) => composer.variables[i] ?? '')
})

function resetComposer() {
    Object.assign(composer, { text: '', caption: '', sending: false, template: null, variables: [] })
    clearFile()
}

function pickFile(e) {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file) return
    if (file.size > 16 * 1024 * 1024) return toast('Files can be at most 16 MB.', 'danger')
    composer.file = file
    composer.preview = file.type.startsWith('image/') ? URL.createObjectURL(file) : null
    composer.caption = composer.text
    composer.text = ''
}

function clearFile() {
    if (composer.preview) URL.revokeObjectURL(composer.preview)
    composer.file = null
    composer.preview = null
}

function onKeydown(e) {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault()
        send()
    }
}

function autosize() {
    const el = textarea.value
    if (!el) return
    el.style.height = 'auto'
    el.style.height = Math.min(el.scrollHeight, 180) + 'px'
}

function pushSent(items) {
    for (const m of [].concat(items)) if (!messages.value.some((x) => x.id === m.id)) messages.value.push(m)
    scrollToBottom()
    loadList()
}

function sendFailed(e, title = 'Message not sent') {
    const billing = e?.response?.status === 402
    toast({ title, body: errorMessage(e), tone: 'danger', timeout: billing ? 0 : 8000, action: billing && canManage.value ? { label: 'Go to Billing', href: '/admin/billing' } : null })
}

async function send() {
    if (composer.sending || !selected.value) return
    const id = selected.value.id
    if (composer.file) {
        composer.sending = true
        const form = new FormData()
        form.append('file', composer.file)
        if (composer.caption.trim()) form.append('caption', composer.caption.trim())
        try {
            const { data } = await http.post(`/admin/chat/conversations/${id}/media`, form)
            clearFile()
            composer.caption = ''
            pushSent(data.data)
        } catch (e) { sendFailed(e, 'The file could not be sent') } finally { composer.sending = false }
        return
    }
    const body = composer.text.trim()
    if (!body) return
    if (body.length > 4096) return toast('Messages can be at most 4,096 characters.', 'danger')
    composer.sending = true
    try {
        const { data } = await http.post(`/admin/chat/conversations/${id}/messages`, { body })
        composer.text = ''
        nextTick(autosize)
        pushSent(data.data)
    } catch (e) { sendFailed(e) } finally { composer.sending = false; nextTick(() => textarea.value?.focus()) }
}

async function sendTemplate() {
    if (!selectedTemplate.value || composer.sending) return
    if (composer.variables.some((v) => !String(v).trim())) return toast({ title: 'Fill in the template variables', body: `This template needs ${composer.variables.length} value(s).`, tone: 'danger' })
    composer.sending = true
    try {
        const { data } = await http.post(`/admin/chat/conversations/${selected.value.id}/template`, { template_id: composer.template, variables: composer.variables })
        composer.template = null
        composer.templateOpen = !selected.value.can_reply
        pushSent(data.data)
    } catch (e) { sendFailed(e) } finally { composer.sending = false }
}

const templatePreview = computed(() => {
    const t = selectedTemplate.value
    if (!t) return ''
    return t.body.replace(/\{\{\s*(\d+)\s*\}\}/g, (m, n) => composer.variables[n - 1] || m)
})

// ---------------------------------------------------------------- new chat
const newChat = reactive({ open: false, phone: '', name: '', country: page.props.company?.country || 'KE', number: null, error: null, busy: false })
function openNewChat() {
    Object.assign(newChat, { open: true, phone: '', name: '', error: null, number: list.number })
}
async function startNewChat() {
    newChat.busy = true
    newChat.error = null
    try {
        const { data } = await http.post('/admin/chat/conversations', { phone: newChat.phone, name: newChat.name || null, country: newChat.country, number_id: newChat.number || null })
        newChat.open = false
        list.filter = 'all'
        list.search = ''
        await loadList()
        await open(data.data.id)
        composer.templateOpen = true
    } catch (e) {
        newChat.error = errorMessage(e)
    } finally {
        newChat.busy = false
    }
}

// ---------------------------------------------------------------- old chats
const syncDialog = reactive({ open: false, number: null, busy: false })
async function syncOldChats() {
    syncDialog.busy = true
    try {
        const { data } = await http.post('/admin/chat/sync-old-chats', { number: syncDialog.number || props.syncable[0]?.id })
        const r = data.data
        toast({ title: r.title, body: r.body, tone: r.status === 'ok' ? 'success' : r.status === 'warning' ? 'warning' : 'danger', timeout: 12000 })
        syncDialog.open = false
    } catch (e) {
        toast({ title: 'Could not sync old chats', body: errorMessage(e), tone: 'danger' })
    } finally {
        syncDialog.busy = false
    }
}

// ---------------------------------------------------------------- calls
async function call() {
    if (!selected.value.calling.allowed) {
        try {
            await http.post(`/admin/chat/conversations/${selected.value.id}/call-permission`)
            toast({ title: 'Asked to call', body: 'WhatsApp shows the customer an "Allow calls" button. Once they allow it, press Call again.', tone: 'info', timeout: 8000 })
            refreshChat()
        } catch (e) { sendFailed(e, 'Could not ask the customer') }
        return
    }
    startCall(selected.value.id, selected.value.contact)
}

// ---------------------------------------------------------------- live updates
const liveConnected = ref(false)
let listTimer, offInbox, pollChat
function scheduleListRefresh() {
    clearTimeout(listTimer)
    listTimer = setTimeout(() => { loadList(); loadNumbers() }, 400)
}

onMounted(async () => {
    joinCompany(page.props.realtime, page.props.company?.id)
    offInbox = on('inbox', (e) => {
        scheduleListRefresh()
        if (e.conversation_id && e.conversation_id === selected.value?.id) refreshChat()
    })
    // Polling while websockets aren't connected; a slow safety net while they are.
    let ticks = 0
    pollChat = setInterval(() => {
        liveConnected.value = isLive()
        ticks++
        if (document.hidden || (liveConnected.value && ticks % 15)) return
        refreshChat()
        if (ticks % 2 === 0) scheduleListRefresh()
    }, 4000)
    document.addEventListener('visibilitychange', onVisible)
    await loadList()
    if (props.initial) {
        list.filter = 'all'
        open(props.initial)
    }
})
onBeforeUnmount(() => { offInbox?.(); clearInterval(pollChat); document.removeEventListener('visibilitychange', onVisible) })
function onVisible() { if (!document.hidden) { refreshChat(); scheduleListRefresh() } }

// ---------------------------------------------------------------- helpers
const statusIcon = { queued: Clock, sending: Clock, sent: Check, delivered: CheckCheck, read: CheckCheck, failed: AlertCircle }
function isImage(m) { return ['image', 'sticker'].includes(m.type) || m.mime_type?.startsWith('image/') }
function callIcon(c) { return c.status === 'missed' ? PhoneMissed : c.direction === 'inbound' ? PhoneIncoming : PhoneOutgoing }
const totalUnread = computed(() => numbers.value.reduce((s, n) => s + (n.unread_chats || 0), 0))
</script>

<template>
    <Head title="Chat" />
    <div class="flex h-full bg-white dark:bg-gray-950">
        <!-- Conversation list -->
        <section :class="['flex w-full shrink-0 flex-col border-r border-gray-200 md:w-[22rem] dark:border-gray-800', selected ? 'hidden md:flex' : 'flex']">
            <div class="space-y-3 border-b border-gray-200 p-3 dark:border-gray-800">
                <div class="flex items-center justify-between gap-2">
                    <h1 class="text-lg font-semibold">Chats</h1>
                    <div class="flex items-center gap-1">
                        <span :title="liveConnected ? 'Live: new messages appear instantly' : 'Refreshing every few seconds'" class="mr-1 text-gray-400">
                            <Wifi v-if="liveConnected" class="size-4 text-brand-600" /><WifiOff v-else class="size-4" />
                        </span>
                        <Btn v-if="syncable.length" variant="ghost" size="sm" :icon="RefreshCw" title="Sync old chats from the WhatsApp Business app" @click="syncDialog.open = true; syncDialog.number = syncable[0].id">Sync</Btn>
                        <Btn size="sm" :icon="Plus" @click="openNewChat">New chat</Btn>
                    </div>
                </div>
                <div v-if="numbers.length > 1" class="flex gap-1.5 overflow-x-auto pb-0.5">
                    <button :class="['shrink-0 rounded-full px-3 py-1 text-xs font-medium', !list.number ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-900' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300']" @click="list.number = null">
                        All numbers<span v-if="totalUnread" class="ml-1 opacity-70">{{ totalUnread }}</span>
                    </button>
                    <button v-for="n in numbers" :key="n.id" :class="['shrink-0 rounded-full px-3 py-1 text-xs font-medium', list.number === n.id ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-900' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300']" @click="list.number = n.id">
                        {{ n.label }}<span v-if="n.unread_chats" class="ml-1 rounded-full bg-brand-600 px-1.5 text-white">{{ n.unread_chats }}</span>
                    </button>
                </div>
                <div class="relative">
                    <Search class="pointer-events-none absolute top-2.5 left-3 size-4 text-gray-400" />
                    <input v-model="list.search" type="search" class="input pl-9" placeholder="Search name, number or message" />
                </div>
                <div class="flex gap-1 overflow-x-auto">
                    <button v-for="f in filters" :key="f.key" :class="['shrink-0 rounded-lg px-2.5 py-1 text-xs font-medium', list.filter === f.key ? 'bg-brand-50 text-brand-800 dark:bg-brand-900/40 dark:text-brand-300' : 'text-gray-600 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-800']" @click="list.filter = f.key">
                        {{ f.label }}<span v-if="list.counts[f.key]" class="ml-1 opacity-70">{{ fmt(list.counts[f.key]) }}</span>
                    </button>
                </div>
            </div>
            <div class="flex-1 overflow-y-auto" @scroll="onListScroll">
                <button v-for="c in list.items" :key="c.id" :class="['flex w-full items-center gap-3 border-b border-gray-100 px-3 py-3 text-left dark:border-gray-900', selected?.id === c.id ? 'bg-brand-50/70 dark:bg-brand-900/20' : 'hover:bg-gray-50 dark:hover:bg-gray-900']" @click="open(c.id)">
                    <Avatar :name="c.contact?.name" :seed="c.contact?.phone" />
                    <div class="min-w-0 flex-1">
                        <div class="flex items-baseline justify-between gap-2">
                            <p :class="['truncate text-sm', c.unread_count ? 'font-semibold' : 'font-medium']">{{ c.contact?.name }}</p>
                            <span :class="['shrink-0 text-[11px]', c.unread_count ? 'font-semibold text-brand-600' : 'text-gray-400']">{{ shortWhen(c.last_message_at) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <p class="truncate text-xs text-gray-500"><span v-if="c.last_message_outbound" class="text-gray-400">You: </span>{{ c.last_message || 'No messages yet' }}</p>
                            <span v-if="c.unread_count" class="shrink-0 rounded-full bg-brand-600 px-1.5 text-[11px] font-semibold text-white">{{ c.unread_count }}</span>
                            <Ban v-else-if="c.contact?.blocked" class="size-3.5 shrink-0 text-red-500" />
                        </div>
                        <p v-if="numbers.length > 1 && !list.number && c.number" class="mt-0.5 truncate text-[11px] text-gray-400">to {{ c.number.label }}</p>
                    </div>
                </button>
                <div v-if="list.loading" class="flex justify-center p-4"><Loader2 class="size-5 animate-spin text-gray-400" /></div>
                <div v-else-if="!list.items.length" class="px-6 py-12 text-center text-sm text-gray-500">
                    <MessageSquarePlus class="mx-auto mb-3 size-10 text-gray-300" />
                    <p class="font-medium text-gray-700 dark:text-gray-300">No conversations{{ list.filter !== 'all' ? ` (${list.filter})` : '' }}.</p>
                    <p class="mt-1">They appear here when a customer messages your number or you send a campaign.</p>
                </div>
            </div>
        </section>

        <!-- Conversation -->
        <section v-if="selected" class="flex min-w-0 flex-1 flex-col">
            <header class="flex items-center gap-3 border-b border-gray-200 px-3 py-2.5 dark:border-gray-800">
                <button class="rounded-lg p-1.5 text-gray-500 hover:bg-gray-100 md:hidden dark:hover:bg-gray-800" aria-label="Back to chats" @click="closeChat"><ArrowLeft class="size-5" /></button>
                <Avatar :name="selected.contact?.name" :seed="selected.contact?.phone" />
                <button class="min-w-0 flex-1 text-left" @click="showDetails = !showDetails">
                    <p class="truncate font-semibold">{{ selected.contact?.name }} <span v-if="selected.contact?.blocked" class="ml-1 rounded bg-red-100 px-1.5 text-xs font-medium text-red-700">Opted out</span></p>
                    <p class="truncate text-xs text-gray-500">{{ selected.contact?.phone }}<span v-if="selected.number"> · {{ selected.number.label }}</span></p>
                </button>
                <select :value="selected.status" class="input w-auto py-1.5 text-xs" aria-label="Chat status" @change="setStatus($event.target.value)">
                    <option value="open">Open</option><option value="pending">Pending</option><option value="closed">Closed</option>
                </select>
                <button v-if="selected.calling?.enabled" :disabled="!!calls.current" class="rounded-lg p-2 text-gray-600 hover:bg-gray-100 disabled:opacity-40 dark:text-gray-300 dark:hover:bg-gray-800" :title="selected.calling.allowed ? 'Call on WhatsApp' : 'Ask the customer to allow calls'" @click="call"><Phone class="size-5" /></button>
                <button :class="['rounded-lg p-2 hover:bg-gray-100 dark:hover:bg-gray-800', showDetails ? 'text-brand-600' : 'text-gray-600 dark:text-gray-300']" title="Customer details" @click="showDetails = !showDetails"><Info class="size-5" /></button>
            </header>

            <div ref="scroller" class="flex-1 overflow-y-auto bg-[#efeae2] px-3 py-4 sm:px-6 dark:bg-gray-900" @scroll="onChatScroll">
                <div v-if="loadingOlder" class="flex justify-center pb-3"><Loader2 class="size-5 animate-spin text-gray-500" /></div>
                <div v-else-if="hasMore" class="flex justify-center pb-3"><button class="rounded-full bg-white/80 px-3 py-1 text-xs text-gray-600 shadow-sm" @click="loadOlder">Load older messages</button></div>
                <template v-for="item in timeline" :key="item.key">
                    <div v-if="item.kind === 'day'" class="my-3 flex justify-center"><span class="rounded-lg bg-white/90 px-3 py-1 text-xs font-medium text-gray-600 shadow-sm dark:bg-gray-800 dark:text-gray-300">{{ dayLabel(item.at) }}</span></div>
                    <div v-else-if="item.kind === 'call'" class="my-2 flex justify-center">
                        <span :class="['inline-flex items-center gap-2 rounded-lg px-3 py-1.5 text-xs font-medium shadow-sm', item.c.status === 'missed' ? 'bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-300' : 'bg-white text-gray-700 dark:bg-gray-800 dark:text-gray-200']">
                            <component :is="callIcon(item.c)" class="size-4" /> {{ item.c.label }}
                            <span class="text-gray-400">{{ time(item.c.created_at) }}</span>
                            <span v-if="item.c.answered_by && item.c.status === 'ended'" class="text-gray-400">· {{ item.c.answered_by.name }}</span>
                        </span>
                    </div>
                    <div v-else :class="['mb-1.5 flex', item.m.direction === 'outbound' ? 'justify-end' : 'justify-start']">
                        <div :class="['max-w-[85%] rounded-xl px-2.5 py-1.5 text-sm shadow-sm sm:max-w-[70%]', item.m.direction === 'outbound' ? 'rounded-tr-sm bg-[#d9fdd3] text-gray-900 dark:bg-brand-900 dark:text-gray-100' : 'rounded-tl-sm bg-white text-gray-900 dark:bg-gray-800 dark:text-gray-100']">
                            <p v-if="item.m.template" class="mb-1 flex items-center gap-1 text-[11px] font-medium text-gray-500"><FileText class="size-3" /> Template: {{ item.m.template }}</p>
                            <template v-if="item.m.has_media">
                                <a v-if="isImage(item.m)" :href="item.m.media_url" target="_blank" class="mb-1 block"><img :src="item.m.media_url" alt="Photo" class="max-h-80 rounded-lg" loading="lazy" /></a>
                                <video v-else-if="item.m.type === 'video'" :src="item.m.media_url" controls preload="metadata" class="mb-1 max-h-80 rounded-lg" />
                                <audio v-else-if="item.m.type === 'audio'" :src="item.m.media_url" controls preload="none" class="mb-1 w-64 max-w-full" />
                                <a v-else :href="item.m.media_url + '&download=1'" class="mb-1 flex items-center gap-2 rounded-lg bg-black/5 px-3 py-2 hover:bg-black/10 dark:bg-white/10">
                                    <FileText class="size-6 text-gray-500" /><span class="min-w-0 flex-1 truncate">{{ item.m.media_filename || 'Document' }}</span><Download class="size-4 text-gray-500" />
                                </a>
                            </template>
                            <p v-else-if="['image', 'video', 'audio', 'document', 'sticker'].includes(item.m.type)" class="mb-1 flex items-center gap-1.5 text-xs text-gray-500 italic"><FileImage class="size-4" /> This file is no longer available from WhatsApp.</p>
                            <p v-if="item.m.body" class="break-words whitespace-pre-wrap">{{ item.m.body }}</p>
                            <p v-else-if="!item.m.has_media && !['image', 'video', 'audio', 'document', 'sticker'].includes(item.m.type)" class="text-xs text-gray-500 italic">Unsupported message</p>
                            <p v-if="item.m.error" class="mt-1 text-xs text-red-600">{{ item.m.error }}</p>
                            <div class="mt-0.5 flex items-center justify-end gap-1 text-[10px] text-gray-500">
                                <span v-if="item.m.sent_by" class="mr-1 truncate">{{ item.m.sent_by.label || item.m.sent_by.name || item.m.sent_by }}</span>
                                <span>{{ time(item.m.created_at) }}</span>
                                <component :is="statusIcon[item.m.status]" v-if="item.m.direction === 'outbound' && statusIcon[item.m.status]" :class="['size-3.5', item.m.status === 'read' ? 'text-sky-500' : item.m.status === 'failed' ? 'text-red-500' : '']" />
                            </div>
                        </div>
                    </div>
                </template>
                <p v-if="!loadingChat && !timeline.length" class="py-12 text-center text-sm text-gray-500">No messages in this conversation yet.</p>
                <div v-if="loadingChat" class="flex justify-center py-12"><Loader2 class="size-6 animate-spin text-gray-500" /></div>
            </div>

            <footer class="border-t border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-950">
                <div v-if="!selected.can_reply" class="mb-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:bg-amber-950/50 dark:text-amber-200">
                    <template v-if="!selected.customer_has_written">{{ selected.contact?.name }} hasn't messaged you yet, so WhatsApp needs an approved template to start.</template>
                    <template v-else>More than 24 hours since their last message, so WhatsApp needs a template to restart.</template>
                    Once they reply, you chat freely.
                    <template v-if="canManage"><br>Get customers to message you first with your <Link href="/admin/phone-numbers" class="underline">chat link &amp; QR code</Link>.</template>
                    <template v-if="selected.on_business_app"><br><strong>Tip:</strong> you can also reply from the WhatsApp Business app on your phone — it has no 24-hour limit, and the message shows here.</template>
                </div>
                <div v-else-if="windowEndsSoon" class="mb-2 rounded-lg bg-amber-50 px-3 py-1.5 text-xs text-amber-900 dark:bg-amber-950/50 dark:text-amber-200">Free replies end {{ ago(selected.window_closes_at) }} — after that, a template restarts the chat.</div>
                <div v-if="deliveryNotice === 'queued'" class="mb-2 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-800 dark:bg-red-950/50 dark:text-red-200">Messages are waiting to be sent. The background worker that delivers messages isn't running — ask your administrator to start the queue worker.</div>
                <div v-else-if="deliveryNotice === 'no_receipts'" class="mb-2 rounded-lg bg-gray-100 px-3 py-2 text-xs text-gray-700 dark:bg-gray-800 dark:text-gray-300">WhatsApp accepted your messages (✓) but hasn't reported delivery yet. Check that the number is correct and on WhatsApp. If your Meta app is still in Development mode, Meta doesn't send delivery updates.</div>

                <!-- Template composer -->
                <div v-if="composer.templateOpen" class="space-y-3 rounded-xl border border-gray-200 p-3 dark:border-gray-800">
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-semibold">Send an approved template</p>
                        <button v-if="selected.can_reply" class="text-gray-400 hover:text-gray-600" aria-label="Close templates" @click="composer.templateOpen = false"><X class="size-4" /></button>
                    </div>
                    <template v-if="templates.length">
                        <select v-model="composer.template" class="input">
                            <option :value="null">Choose an approved template…</option>
                            <option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }} ({{ t.language }})</option>
                        </select>
                        <div v-if="selectedTemplate" class="space-y-2">
                            <p class="rounded-lg bg-[#d9fdd3] px-3 py-2 text-sm whitespace-pre-wrap text-gray-900 dark:bg-brand-900 dark:text-gray-100">{{ templatePreview }}</p>
                            <div v-if="composer.variables.length" class="grid gap-2 sm:grid-cols-2">
                                <input v-for="(v, i) in composer.variables" :key="i" v-model="composer.variables[i]" class="input" :placeholder="`Value for {{${i + 1}}}`" />
                            </div>
                            <p v-if="composer.variables.length" class="hint">Use <code v-pre>{{contact.first_name}}</code> or <code v-pre>{{contact.name}}</code> to personalise.</p>
                            <div class="flex justify-end"><Btn :loading="composer.sending" :icon="Send" @click="sendTemplate">Send template</Btn></div>
                        </div>
                    </template>
                    <p v-else class="text-sm text-gray-500">No approved templates yet. <Link v-if="canManage" href="/admin/templates/create" class="link">Create one</Link></p>
                </div>

                <!-- Free text -->
                <div v-if="selected.can_reply && !composer.templateOpen">
                    <div v-if="composer.file" class="mb-2 flex items-center gap-3 rounded-xl border border-gray-200 p-2 dark:border-gray-800">
                        <img v-if="composer.preview" :src="composer.preview" alt="" class="size-14 rounded-lg object-cover" />
                        <FileText v-else class="size-10 text-gray-400" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">{{ composer.file.name }}</p>
                            <input v-model="composer.caption" class="input mt-1 py-1.5" placeholder="Add a caption (optional)" @keydown.enter.prevent="send" />
                        </div>
                        <button class="text-gray-400 hover:text-gray-600" aria-label="Remove file" @click="clearFile"><X class="size-5" /></button>
                    </div>
                    <div class="flex items-end gap-2">
                        <input ref="fileInput" type="file" class="hidden" @change="pickFile" />
                        <button class="rounded-lg p-2 text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800" title="Attach a photo, video, audio or document" @click="fileInput.click()"><Paperclip class="size-5" /></button>
                        <button class="rounded-lg p-2 text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800" title="Send a template" @click="composer.templateOpen = true"><FileText class="size-5" /></button>
                        <textarea v-if="!composer.file" ref="textarea" v-model="composer.text" rows="1" class="input max-h-44 flex-1 resize-none py-2.5" placeholder="Type a message" @keydown="onKeydown" @input="autosize" />
                        <div v-else class="flex-1" />
                        <button class="flex size-10 items-center justify-center rounded-full bg-brand-600 text-white hover:bg-brand-700 disabled:opacity-50" :disabled="composer.sending || (!composer.text.trim() && !composer.file)" aria-label="Send" @click="send">
                            <Loader2 v-if="composer.sending" class="size-5 animate-spin" /><Send v-else class="size-5" />
                        </button>
                    </div>
                    <p class="mt-1.5 hidden text-[11px] text-gray-400 sm:block">Enter to send · Shift + Enter for a new line · photos (5 MB), video, audio and documents (16 MB)</p>
                </div>
            </footer>
        </section>

        <section v-else class="hidden flex-1 flex-col items-center justify-center bg-gray-50 px-8 text-center md:flex dark:bg-gray-900">
            <MessageSquarePlus class="size-14 text-gray-300" />
            <p class="mt-4 text-lg font-semibold">Select a conversation</p>
            <p class="mt-1 max-w-md text-sm text-gray-500">Replies from customers appear here in real time. You can answer freely within 24 hours of their last message, or start a conversation with an approved template.</p>
            <Btn class="mt-5" :icon="Plus" @click="openNewChat">Message any WhatsApp number</Btn>
        </section>

        <!-- Details -->
        <aside v-if="selected && showDetails" class="fixed inset-y-0 right-0 z-30 w-80 overflow-y-auto border-l border-gray-200 bg-white xl:static dark:border-gray-800 dark:bg-gray-950">
            <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3 dark:border-gray-800">
                <p class="font-semibold">Customer details</p>
                <button class="text-gray-400 hover:text-gray-600" aria-label="Close details" @click="showDetails = false"><X class="size-5" /></button>
            </div>
            <div class="flex flex-col items-center px-4 py-5 text-center">
                <Avatar :name="selected.contact?.name" :seed="selected.contact?.phone" size="size-20 text-2xl" />
                <p class="mt-3 text-lg font-semibold">{{ selected.contact?.name }}</p>
                <p class="text-sm text-gray-500">{{ selected.contact?.phone }}</p>
                <p v-if="details?.country" class="text-sm text-gray-500">{{ details.country }}</p>
            </div>
            <div v-if="details" class="space-y-5 px-4 pb-6 text-sm">
                <dl class="space-y-2">
                    <div v-if="details.contact?.whatsapp_name" class="flex justify-between gap-3"><dt class="text-gray-500">WhatsApp name</dt><dd class="text-right">{{ details.contact.whatsapp_name }}</dd></div>
                    <div v-if="details.contact?.email" class="flex justify-between gap-3"><dt class="text-gray-500">Email</dt><dd class="truncate text-right">{{ details.contact.email }}</dd></div>
                    <div v-if="details.first_contact" class="flex justify-between gap-3"><dt class="text-gray-500">First contact</dt><dd class="text-right">{{ date(details.first_contact) }}</dd></div>
                    <div v-if="details.last_inbound" class="flex justify-between gap-3"><dt class="text-gray-500">Last message from them</dt><dd class="text-right">{{ ago(details.last_inbound) }}</dd></div>
                </dl>
                <div class="grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-lg bg-gray-50 p-2 dark:bg-gray-900"><p class="font-semibold">{{ fmt(details.received) }}</p><p class="text-[11px] text-gray-500">Received</p></div>
                    <div class="rounded-lg bg-gray-50 p-2 dark:bg-gray-900"><p class="font-semibold">{{ fmt(details.sent) }}</p><p class="text-[11px] text-gray-500">Sent</p></div>
                    <div class="rounded-lg bg-gray-50 p-2 dark:bg-gray-900"><p class="font-semibold">{{ fmt(details.calls) }}</p><p class="text-[11px] text-gray-500">Calls</p></div>
                </div>
                <p v-if="details.failed" class="text-xs text-red-600">{{ fmt(details.failed) }} message(s) failed to deliver.</p>
                <p v-if="details.campaigns" class="text-xs text-gray-500">Campaigns received: {{ fmt(details.campaigns) }}</p>
                <div v-if="details.lists.length">
                    <p class="mb-1.5 text-xs font-semibold tracking-wide text-gray-500 uppercase">Lists</p>
                    <div class="flex flex-wrap gap-1"><span v-for="l in details.lists" :key="l" class="rounded-full bg-gray-100 px-2 py-0.5 text-xs dark:bg-gray-800">{{ l }}</span></div>
                </div>
                <div v-if="details.files.length">
                    <p class="mb-1.5 text-xs font-semibold tracking-wide text-gray-500 uppercase">Shared files</p>
                    <div class="grid grid-cols-3 gap-1.5">
                        <a v-for="f in details.files" :key="f.id" :href="f.media_url || '#'" target="_blank" class="flex aspect-square items-center justify-center overflow-hidden rounded-lg bg-gray-100 dark:bg-gray-800">
                            <img v-if="f.has_media && isImage(f)" :src="f.media_url" alt="" class="size-full object-cover" loading="lazy" />
                            <FileText v-else class="size-6 text-gray-400" />
                        </a>
                    </div>
                </div>
                <div class="space-y-2 border-t border-gray-100 pt-4 dark:border-gray-800">
                    <Btn v-if="details.contact" variant="secondary" class="w-full" :href="`/admin/contacts/${details.contact.id}/edit`" :icon="Pencil">Edit contact</Btn>
                    <Btn :variant="selected.contact?.blocked ? 'secondary' : 'ghost'" class="w-full" :icon="selected.contact?.blocked ? UserCheck : Ban" @click="toggleBlocked">{{ selected.contact?.blocked ? 'Allow messages again' : 'Opt out (block)' }}</Btn>
                </div>
            </div>
            <div v-else class="flex justify-center py-8"><Loader2 class="size-5 animate-spin text-gray-400" /></div>
        </aside>
    </div>

    <!-- New chat -->
    <Modal :show="newChat.open" title="Message any WhatsApp number" description="WhatsApp lets businesses start a conversation only with an approved template. After you send it, the customer's reply opens a 24-hour window for normal chat." @close="newChat.open = false">
        <form id="new-chat" class="space-y-4" @submit.prevent="startNewChat">
            <Field v-model="newChat.country" type="select" label="Country" :options="countries" />
            <Field v-model="newChat.phone" label="WhatsApp number" required placeholder="0712 345 678 or +44 7911 123456" hint="Customers in any country: pick their country, or type the full number starting with +." :error="newChat.error" />
            <Field v-model="newChat.name" label="Name (optional)" />
            <Field v-if="numbers.length > 1" v-model="newChat.number" type="select" label="Send from" placeholder="Default number" :options="numbers.map((n) => ({ value: n.id, label: n.label }))" />
        </form>
        <template #footer>
            <Btn variant="secondary" @click="newChat.open = false">Cancel</Btn>
            <Btn type="submit" form="new-chat" :loading="newChat.busy">Continue</Btn>
        </template>
    </Modal>

    <!-- Sync old chats -->
    <Modal :show="syncDialog.open" title="Sync old chats from the WhatsApp Business app" description="Bring the chats already on the phone (up to 6 months) and its contacts into WatNexus. WhatsApp allows this within 24 hours of connecting the number; the phone owner approves sharing in the app." @close="syncDialog.open = false">
        <Field v-if="syncable.length > 1" v-model="syncDialog.number" type="select" label="Number" :options="syncable.map((n) => ({ value: n.id, label: n.label }))" />
        <template #footer>
            <Btn variant="secondary" @click="syncDialog.open = false">Cancel</Btn>
            <Btn :loading="syncDialog.busy" :icon="RefreshCw" @click="syncOldChats">Sync old chats</Btn>
        </template>
    </Modal>
</template>
