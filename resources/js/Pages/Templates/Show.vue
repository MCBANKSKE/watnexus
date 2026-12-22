<script setup>
import { Head, router } from '@inertiajs/vue3'
import { Send, Pencil, Trash2 } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import Card from '../../Components/Card.vue'
import Btn from '../../Components/Btn.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import TemplatePreview from '../../Components/TemplatePreview.vue'
import { confirm } from '../../lib/confirm'
import { dateTime } from '../../lib/format'

const props = defineProps({ template: Object })
async function submit() {
    if (await confirm({ title: 'Submit to Meta for review?', body: 'Meta usually reviews templates within minutes. You can send it once it is approved.', confirmLabel: 'Submit' }))
        router.post(`/admin/templates/${props.template.id}/submit`, {}, { preserveScroll: true })
}
async function destroy() {
    if (await confirm({ title: 'Delete this template?', body: 'It is also deleted from your WhatsApp Business Account.', confirmLabel: 'Delete', danger: true })) router.delete(`/admin/templates/${props.template.id}`)
}
</script>

<template>
    <Head :title="template.name" />
    <PageHeader :title="template.name" back="/admin/templates">
        <Btn variant="ghost" :icon="Trash2" class="text-red-600" @click="destroy">Delete</Btn>
        <Btn v-if="template.editable" variant="secondary" :icon="Pencil" :href="`/admin/templates/${template.id}/edit`">Edit</Btn>
        <Btn v-if="template.editable" :icon="Send" @click="submit">Submit to Meta</Btn>
    </PageHeader>
    <div class="grid gap-6 lg:grid-cols-[1fr_22rem]">
        <Card>
            <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">Meta status</dt><dd class="mt-1"><StatusBadge :status="template.status" /></dd></div>
                <div><dt class="text-gray-500">Category</dt><dd class="mt-1 capitalize">{{ template.category }}</dd></div>
                <div><dt class="text-gray-500">Language</dt><dd class="mt-1">{{ template.language }}</dd></div>
                <div><dt class="text-gray-500">Meta template ID</dt><dd class="mt-1 font-mono text-xs">{{ template.whatsapp_template_id || '—' }}</dd></div>
                <div><dt class="text-gray-500">Created</dt><dd class="mt-1">{{ dateTime(template.created_at) }}</dd></div>
                <div><dt class="text-gray-500">Last synced</dt><dd class="mt-1">{{ template.synced_at ? dateTime(template.synced_at) : '—' }}</dd></div>
                <div v-if="template.rejection_reason" class="sm:col-span-2"><dt class="text-gray-500">Why Meta rejected it</dt><dd class="mt-1 rounded-lg bg-red-50 p-3 text-red-800 dark:bg-red-950/50 dark:text-red-200">{{ template.rejection_reason }}</dd></div>
            </dl>
            <p v-if="template.status === 'draft'" class="mt-6 rounded-lg bg-sky-50 p-3 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-200">This is a draft. Submit it to Meta; once approved you can use it in chats and campaigns.</p>
            <p v-else-if="template.status === 'pending'" class="mt-6 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">Meta is reviewing this template. Press “Sync from Meta” on the templates page to refresh its status.</p>
        </Card>
        <div><p class="label">Preview</p><TemplatePreview :header="template.header" :body="template.body" :footer="template.footer" :buttons="template.buttons" :samples="template.variables" /></div>
    </div>
</template>
