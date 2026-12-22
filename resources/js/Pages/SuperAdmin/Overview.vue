<script setup>
import { computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { Building2, Phone, Send, AlertTriangle, CheckCheck, KeyRound, Megaphone, ServerCrash } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import Stat from '../../Components/Stat.vue'
import Card from '../../Components/Card.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import { number, ago } from '../../lib/format'

const props = defineProps({ stats: Object, chart: Array, latest: Array })
const s = props.stats
const max = computed(() => Math.max(1, ...props.chart.map((d) => d.inbound + d.outbound)))
</script>

<template>
    <Head title="Platform overview" />
    <PageHeader title="Platform overview" description="WatNexus across every company." />
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <Stat label="Companies" :value="number(s.companies)" :icon="Building2" :hint="`${number(s.active_companies)} active · ${number(s.new_week)} new this week`" />
        <Stat label="Connected numbers" :value="number(s.numbers)" :icon="Phone" :tone="s.red_numbers ? 'red' : 'blue'" :hint="s.red_numbers ? `${s.red_numbers} with RED quality` : 'All numbers healthy'" />
        <Stat label="Sent (24h)" :value="number(s.sent_24h)" :icon="Send" :hint="s.failed_24h ? `${number(s.failed_24h)} failed` : 'No failures'" />
        <Stat label="Delivery rate (7d)" :value="s.delivery_rate === null ? '—' : `${s.delivery_rate}%`" :icon="CheckCheck" :tone="s.delivery_rate !== null && s.delivery_rate < 85 ? 'amber' : 'brand'" :hint="`${number(s.delivered_week)} of ${number(s.attempted_week)} delivered`" />
        <Stat label="OTPs (24h)" :value="number(s.otp_24h)" :icon="KeyRound" tone="blue" :hint="s.otp_verified_pct === null ? null : `${s.otp_verified_pct}% verified`" />
        <Stat label="Campaigns sending" :value="number(s.running)" :icon="Megaphone" tone="amber" :hint="`${number(s.scheduled)} scheduled`" />
        <Stat label="Failed messages (24h)" :value="number(s.failed_24h)" :icon="AlertTriangle" :tone="s.failed_24h ? 'red' : 'brand'" />
        <Link href="/super-admin/health" class="block"><Stat label="Failed queue jobs" :value="number(s.failed_jobs)" :icon="ServerCrash" :tone="s.failed_jobs ? 'red' : 'brand'" hint="Open system health" /></Link>
    </div>
    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <Card title="Messages, last 14 days" class="lg:col-span-2">
            <div class="flex h-44 items-end gap-1.5">
                <div v-for="d in chart" :key="d.day" class="flex flex-1 flex-col justify-end" :title="`${d.day}: ${d.inbound} received, ${d.outbound} sent`">
                    <div class="rounded-t bg-sky-400/80" :style="{ height: `${(d.inbound / max) * 150}px` }" />
                    <div class="bg-brand-500" :style="{ height: `${(d.outbound / max) * 150}px` }" />
                    <span class="mt-1 text-center text-[10px] text-gray-400">{{ new Date(d.day).getDate() }}</span>
                </div>
            </div>
            <div class="mt-3 flex gap-4 text-xs text-gray-500">
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-sky-400" /> Received</span>
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-brand-500" /> Sent</span>
            </div>
        </Card>
        <Card title="Newest companies" :padded="false">
            <template #actions><Link href="/super-admin/companies" class="link text-sm">All</Link></template>
            <Link v-for="c in latest" :key="c.id" :href="`/super-admin/companies/${c.id}`" class="flex items-center gap-3 border-t border-gray-100 px-5 py-3 first:border-0 hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-800/50">
                <div class="min-w-0 flex-1"><p class="truncate text-sm font-medium">{{ c.name }}</p><p class="truncate text-xs text-gray-500">{{ c.email }} · {{ ago(c.created_at) }}</p></div>
                <StatusBadge :status="c.status" />
            </Link>
        </Card>
    </div>
</template>
