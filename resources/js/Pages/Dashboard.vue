<script setup>
import { computed } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { MessageCircle, Inbox, ArrowDownLeft, ArrowUpRight, Users, AlertTriangle, CheckCircle2, Circle, CreditCard, ExternalLink } from 'lucide-vue-next'
import PageHeader from '../Components/PageHeader.vue'
import Stat from '../Components/Stat.vue'
import Card from '../Components/Card.vue'
import Btn from '../Components/Btn.vue'
import Avatar from '../Components/Avatar.vue'
import { number, shortWhen } from '../lib/format'

const props = defineProps({ stats: Object, chart: Array, recent: Array, steps: Array, paymentProblems: Number, billingUrl: String })
const page = usePage()
const done = computed(() => props.steps?.filter((s) => s.done).length ?? 0)
const max = computed(() => Math.max(1, ...props.chart.map((d) => d.in + d.out)))
const hello = computed(() => {
    const h = new Date().getHours()
    return h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : 'Good evening'
})
</script>

<template>
    <Head title="Dashboard" />
    <PageHeader :title="`${hello}, ${page.props.auth.user.name.split(' ')[0]}`" description="Here is what is happening on your WhatsApp today.">
        <Btn href="/admin/chat" :icon="MessageCircle">Open chat</Btn>
    </PageHeader>

    <div v-if="paymentProblems > 0" role="alert" class="mb-6 flex flex-wrap items-center gap-4 rounded-xl border border-red-300 bg-red-50 p-4 dark:border-red-800 dark:bg-red-950/40">
        <CreditCard class="size-6 shrink-0 text-red-600" />
        <div class="min-w-60 flex-1">
            <p class="font-semibold text-red-700 dark:text-red-300">Payment problem: Meta rejected {{ number(paymentProblems) }} {{ paymentProblems === 1 ? 'message' : 'messages' }} this week</p>
            <p class="text-sm text-red-700/80 dark:text-red-300/80">Your WhatsApp Business account has no valid payment method, so campaigns, OTPs and alerts fail (error 131042). Add or fix the card in Meta billing, then resend.</p>
        </div>
        <Btn variant="danger" size="sm" :href="billingUrl" external :icon="ExternalLink">Fix in Meta billing</Btn>
    </div>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <Stat label="Unread messages" :value="number(stats.unread)" :icon="Inbox" :hint="`${number(stats.open_chats)} open chats`" />
        <Stat label="Received today" :value="number(stats.received_today)" :icon="ArrowDownLeft" tone="blue" />
        <Stat label="Sent today" :value="number(stats.sent_today)" :icon="ArrowUpRight" />
        <Stat label="Contacts" :value="number(stats.contacts)" :icon="Users" tone="amber" :hint="stats.failed_week ? `${number(stats.failed_week)} failed sends this week` : null" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <Card title="Messages, last 14 days" class="lg:col-span-2">
            <div class="flex h-44 items-end gap-1.5">
                <div v-for="d in chart" :key="d.day" class="group relative flex flex-1 flex-col justify-end" :title="`${d.day}: ${d.in} received, ${d.out} sent`">
                    <div class="rounded-t bg-sky-400/80" :style="{ height: `${(d.in / max) * 150}px` }" />
                    <div class="bg-brand-500" :style="{ height: `${(d.out / max) * 150}px` }" />
                    <span class="mt-1 text-center text-[10px] text-gray-400">{{ new Date(d.day).getDate() }}</span>
                </div>
            </div>
            <div class="mt-3 flex gap-4 text-xs text-gray-500">
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-sky-400" /> Received</span>
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-brand-500" /> Sent</span>
            </div>
        </Card>

        <Card title="Latest chats" :padded="false">
            <template #actions><Link href="/admin/chat" class="link text-sm">All chats</Link></template>
            <Link v-for="c in recent" :key="c.id" :href="`/admin/chat?conversation=${c.id}`" class="flex items-center gap-3 px-5 py-3 hover:bg-gray-50 dark:hover:bg-gray-800/50">
                <Avatar :name="c.contact?.name" :seed="c.contact?.phone" size="size-9" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium">{{ c.contact?.name }}</p>
                    <p class="truncate text-xs text-gray-500">{{ c.last_message || 'No messages yet' }}</p>
                </div>
                <div class="text-right">
                    <p class="text-xs text-gray-400">{{ shortWhen(c.last_message_at) }}</p>
                    <span v-if="c.unread_count" class="mt-0.5 inline-block rounded-full bg-brand-600 px-1.5 text-[11px] font-semibold text-white">{{ c.unread_count }}</span>
                </div>
            </Link>
            <p v-if="!recent.length" class="px-5 py-8 text-center text-sm text-gray-500">No chats yet.</p>
        </Card>
    </div>

    <Card v-if="steps" class="mt-6" title="Getting started" :description="`${done} of ${steps.length} steps complete`">
        <div class="mb-4 h-2 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800"><div class="h-full rounded-full bg-brand-500 transition-all" :style="{ width: `${(done / steps.length) * 100}%` }" /></div>
        <ul class="divide-y divide-gray-100 dark:divide-gray-800">
            <li v-for="s in steps" :key="s.title" class="flex flex-wrap items-center justify-between gap-3 py-3">
                <div class="flex min-w-64 flex-1 items-start gap-3">
                    <CheckCircle2 v-if="s.done" class="mt-0.5 size-5 shrink-0 text-brand-600" />
                    <Circle v-else class="mt-0.5 size-5 shrink-0 text-gray-300" />
                    <div>
                        <p :class="['font-medium', s.done && 'text-gray-400 line-through']">{{ s.title }}</p>
                        <p class="text-sm text-gray-500">{{ s.description }} <a v-if="s.help && !s.done" :href="s.help" target="_blank" class="underline">How?</a></p>
                    </div>
                </div>
                <div v-if="!s.done" class="flex gap-2">
                    <a v-if="s.external" :href="s.url" :target="s.newTab ? '_blank' : null" class="inline-flex items-center rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs font-medium hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800">{{ s.action }}</a>
                    <Btn v-else variant="secondary" size="sm" :href="s.url">{{ s.action }}</Btn>
                    <Btn v-if="s.key === 'payment'" size="sm" @click="router.post('/admin/payment-method-added', {}, { preserveScroll: true })">I've added it</Btn>
                </div>
            </li>
        </ul>
    </Card>
</template>
