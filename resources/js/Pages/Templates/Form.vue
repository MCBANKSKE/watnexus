<script setup>
import { computed, watch } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import { Plus, X } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import Card from '../../Components/Card.vue'
import Field from '../../Components/Field.vue'
import Btn from '../../Components/Btn.vue'
import TemplatePreview from '../../Components/TemplatePreview.vue'

const props = defineProps({ template: Object, languages: Array })
const form = useForm({
    name: props.template?.name ?? '',
    category: props.template?.category ?? 'marketing',
    language: props.template?.language ?? 'en',
    header: props.template?.header ?? '',
    body: props.template?.body ?? '',
    footer: props.template?.footer ?? '',
    variables: props.template?.variables ?? [],
    buttons: props.template?.buttons ?? [],
})
const isAuth = computed(() => form.category === 'authentication')
// Keep one sample row per {{n}} used in the text.
const placeholders = computed(() => [...new Set([...`${form.header} ${form.body}`.matchAll(/\{\{\s*(\d+)\s*\}\}/g)].map((m) => m[1]))].sort((a, b) => a - b))
watch(placeholders, (keys) => {
    form.variables = keys.map((k) => form.variables.find((v) => String(v.key) === k) ?? { key: k, value: '' })
}, { immediate: true })

function submit() {
    props.template ? form.put(`/admin/templates/${props.template.id}`) : form.post('/admin/templates')
}
const cancel = computed(() => (props.template ? `/admin/templates/${props.template.id}` : '/admin/templates'))
</script>

<template>
    <Head :title="template ? 'Edit template' : 'New template'" />
    <PageHeader :title="template ? `Edit ${template.name}` : 'New message template'" description="Saved as a draft; submit it to Meta when it's ready." :back="cancel" />
    <form class="grid gap-6 lg:grid-cols-[1fr_22rem]" @submit.prevent="submit">
        <div class="space-y-6">
            <Card title="Template">
                <div class="grid gap-5 sm:grid-cols-3">
                    <Field v-model="form.name" label="Name" required hint="Lowercase letters, numbers and underscores, e.g. order_update." :error="form.errors.name" />
                    <Field v-model="form.category" type="select" label="Category" :options="[{ value: 'marketing', label: 'Marketing (promotions, offers)' }, { value: 'utility', label: 'Utility (order / account updates)' }, { value: 'authentication', label: 'Authentication (OTP codes)' }]" :error="form.errors.category" />
                    <Field v-model="form.language" type="select" label="Language" :options="languages" :error="form.errors.language" />
                </div>
            </Card>
            <Card v-if="isAuth" title="Authentication template">
                <p class="text-sm text-gray-600 dark:text-gray-400">Meta generates the text: “&lt;code&gt; is your verification code. For your security, do not share this code.” with a “Copy code” button. Use this template for the OTP API.</p>
            </Card>
            <template v-else>
                <Card title="Content" description="Use {{1}}, {{2}}, … for values filled in when sending.">
                    <div class="space-y-5">
                        <Field v-model="form.header" label="Header (optional)" :maxlength="60" :error="form.errors.header" />
                        <Field v-model="form.body" type="textarea" :rows="5" label="Message text" required :maxlength="1024" placeholder="Hi {{1}}, your order {{2}} has shipped!" :error="form.errors.body" />
                        <Field v-model="form.footer" label="Footer (optional)" :maxlength="60" :error="form.errors.footer" />
                    </div>
                </Card>
                <Card v-if="form.variables.length" title="Sample values" description="Meta needs an example for each {{n}} to review the template.">
                    <div class="space-y-3">
                        <div v-for="(v, i) in form.variables" :key="v.key" class="flex items-center gap-3">
                            <span class="w-14 shrink-0 font-mono text-sm text-gray-500" v-text="`{{${v.key}}}`" />
                            <input v-model="v.value" class="input" :placeholder="`Example for {{${v.key}}}`" required />
                            <p v-if="form.errors[`variables.${i}.value`]" class="error">{{ form.errors[`variables.${i}.value`] }}</p>
                        </div>
                    </div>
                </Card>
                <Card title="Buttons (optional)">
                    <div class="space-y-3">
                        <div v-for="(b, i) in form.buttons" :key="i" class="grid items-start gap-2 rounded-lg border border-gray-200 p-3 sm:grid-cols-[10rem_1fr_1fr_auto] dark:border-gray-800">
                            <select v-model="b.type" class="input"><option value="QUICK_REPLY">Quick reply</option><option value="URL">Website</option><option value="PHONE_NUMBER">Call</option></select>
                            <div><input v-model="b.text" class="input" placeholder="Button text" maxlength="25" required /><p v-if="form.errors[`buttons.${i}.text`]" class="error">{{ form.errors[`buttons.${i}.text`] }}</p></div>
                            <div>
                                <input v-if="b.type === 'URL'" v-model="b.url" type="url" class="input" placeholder="https://…" required />
                                <input v-else-if="b.type === 'PHONE_NUMBER'" v-model="b.phone_number" type="tel" class="input" placeholder="+254712345678" required />
                                <p v-if="form.errors[`buttons.${i}.url`] || form.errors[`buttons.${i}.phone_number`]" class="error">{{ form.errors[`buttons.${i}.url`] || form.errors[`buttons.${i}.phone_number`] }}</p>
                            </div>
                            <button type="button" class="rounded-lg p-2 text-gray-400 hover:text-red-600" aria-label="Remove button" @click="form.buttons.splice(i, 1)"><X class="size-4" /></button>
                        </div>
                        <Btn v-if="form.buttons.length < 10" type="button" variant="secondary" size="sm" :icon="Plus" @click="form.buttons.push({ type: 'QUICK_REPLY', text: '' })">Add button</Btn>
                    </div>
                </Card>
            </template>
            <div class="flex justify-end gap-2">
                <Btn variant="secondary" :href="cancel">Cancel</Btn>
                <Btn type="submit" :loading="form.processing">Save draft</Btn>
            </div>
        </div>
        <div class="lg:sticky lg:top-6 lg:self-start">
            <p class="label">Preview</p>
            <TemplatePreview :header="isAuth ? '' : form.header" :body="isAuth ? '123456 is your verification code. For your security, do not share this code.' : form.body" :footer="isAuth ? '' : form.footer" :buttons="isAuth ? [{ type: 'URL', text: 'Copy code' }] : form.buttons" :samples="form.variables" />
        </div>
    </form>
</template>
