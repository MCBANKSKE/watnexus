<script setup>
import { Head, router } from '@inertiajs/vue3'
import { CheckCircle2, AlertTriangle, XCircle, RefreshCw, Globe, Trash2 } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import Card from '../../Components/Card.vue'
import Btn from '../../Components/Btn.vue'
import { dateTime } from '../../lib/format'

const props = defineProps({ online: Boolean, sections: Array, failedCount: Number, warningCount: Number, failedJobs: Array, pendingJobs: Number, realtime: String, queue: String })
const icon = { ok: CheckCircle2, warning: AlertTriangle, failed: XCircle }
const color = { ok: 'text-brand-600', warning: 'text-amber-500', failed: 'text-red-600' }
const run = (online) => router.get('/super-admin/health', online ? { online: 1 } : {}, { preserveScroll: true })
const retry = (uuid) => router.post(`/super-admin/health/retry${uuid ? `/${uuid}` : ''}`, {}, { preserveScroll: true })
const forget = (uuid) => router.delete(`/super-admin/health/jobs/${uuid}`, { preserveScroll: true })
</script>

<template>
    <Head title="System health" />
    <PageHeader title="System health" description="The same checks as “php artisan watnexus:check”. Use them when messages are not arriving or sending.">
        <Btn variant="secondary" :icon="RefreshCw" @click="run(online)">Run again</Btn>
        <Btn v-if="!online" :icon="Globe" @click="run(true)">Include live Meta checks</Btn>
    </PageHeader>

    <div :class="['mb-6 rounded-xl border p-4 text-sm', failedCount ? 'border-red-300 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950/40 dark:text-red-200' : warningCount ? 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200' : 'border-brand-300 bg-brand-50 text-brand-800 dark:border-brand-800 dark:bg-brand-950/40 dark:text-brand-200']">
        <strong>{{ failedCount ? `${failedCount} problem(s) need fixing` : warningCount ? `${warningCount} warning(s)` : 'Everything looks good' }}</strong>
        · Queue: {{ queue }}<template v-if="pendingJobs !== null"> ({{ pendingJobs }} waiting)</template> · Real-time: {{ realtime }}
        <template v-if="!online"> · Live Meta checks were skipped.</template>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <Card v-for="s in sections" :key="s.title" :title="s.title" :padded="false">
            <ul>
                <li v-for="(r, i) in s.items" :key="i" class="flex gap-3 border-t border-gray-100 px-5 py-3 first:border-0 dark:border-gray-800">
                    <component :is="icon[r.status]" :class="['mt-0.5 size-5 shrink-0', color[r.status]]" />
                    <div class="min-w-0 text-sm"><p>{{ r.label }}</p><p v-if="r.fix" class="mt-1 text-xs text-gray-500">{{ r.fix }}</p></div>
                </li>
            </ul>
        </Card>
    </div>

    <Card :title="`Failed queue jobs (${failedJobs.length})`" class="mt-6" :padded="false">
        <template #actions><Btn v-if="failedJobs.length" size="sm" variant="secondary" :icon="RefreshCw" @click="retry()">Retry all</Btn></template>
        <p v-if="!failedJobs.length" class="p-5 text-sm text-gray-500">No failed jobs.</p>
        <div v-else class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr><th class="th">Job</th><th class="th">Failed</th><th class="th">Error</th><th class="th" /></tr></thead>
                <tbody>
                    <tr v-for="j in failedJobs" :key="j.uuid" class="border-t border-gray-100 dark:border-gray-800">
                        <td class="td"><p class="font-medium">{{ j.job }}</p><p class="text-xs text-gray-500">{{ j.queue }}</p></td>
                        <td class="td whitespace-nowrap">{{ dateTime(j.failed_at) }}</td>
                        <td class="td max-w-md text-xs text-gray-600 dark:text-gray-400">{{ j.error }}</td>
                        <td class="td whitespace-nowrap text-right"><Btn size="sm" variant="ghost" @click="retry(j.uuid)">Retry</Btn><Btn size="sm" variant="ghost" :icon="Trash2" class="text-red-600" @click="forget(j.uuid)" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </Card>
</template>
