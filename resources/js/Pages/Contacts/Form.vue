<script setup>
import { Head, useForm, router } from '@inertiajs/vue3'
import { Trash2 } from 'lucide-vue-next'
import PageHeader from '../../Components/PageHeader.vue'
import Card from '../../Components/Card.vue'
import Field from '../../Components/Field.vue'
import Btn from '../../Components/Btn.vue'
import { confirm } from '../../lib/confirm'

const props = defineProps({ contact: Object, lists: Array, countries: Array, defaultCountry: String })
const form = useForm({
    name: props.contact?.name ?? '',
    country: props.contact?.country_iso ?? props.defaultCountry ?? 'KE',
    phone: props.contact?.phone ?? '',
    email: props.contact?.email ?? '',
    status: props.contact?.status ?? 'active',
    lists: props.contact?.lists?.map((l) => l.id) ?? [],
})

function submit() {
    props.contact ? form.put(`/admin/contacts/${props.contact.id}`) : form.post('/admin/contacts')
}
async function destroy() {
    if (await confirm({ title: 'Delete this contact?', body: 'Their chats stay in the inbox.', confirmLabel: 'Delete', danger: true })) router.delete(`/admin/contacts/${props.contact.id}`)
}
function toggleList(id) {
    form.lists = form.lists.includes(id) ? form.lists.filter((x) => x !== id) : [...form.lists, id]
}
</script>

<template>
    <Head :title="contact ? 'Edit contact' : 'New contact'" />
    <PageHeader :title="contact ? (contact.name || contact.phone) : 'New contact'" back="/admin/contacts">
        <Btn v-if="contact" variant="ghost" :icon="Trash2" class="text-red-600" @click="destroy">Delete</Btn>
    </PageHeader>
    <form class="max-w-3xl" @submit.prevent="submit">
        <Card>
            <div class="grid gap-5 sm:grid-cols-2">
                <Field v-model="form.name" label="Name" :error="form.errors.name" />
                <Field v-model="form.email" type="email" label="Email" :error="form.errors.email" />
                <Field v-model="form.country" type="select" label="Country" :options="countries" hint="Customers can be in any country." />
                <Field v-model="form.phone" type="tel" label="WhatsApp number" required placeholder="712 345 678 or +44 7911 123456" :error="form.errors.phone" />
                <Field v-model="form.status" type="select" label="Status" :options="[{ value: 'active', label: 'Active (can receive campaigns)' }, { value: 'blocked', label: 'Blocked / opted out' }, { value: 'archived', label: 'Archived' }]" />
                <div v-if="contact?.whatsapp_name"><p class="label">WhatsApp profile name</p><p class="py-2 text-sm text-gray-600 dark:text-gray-400">{{ contact.whatsapp_name }}</p></div>
            </div>
            <div v-if="lists.length" class="mt-5">
                <p class="label">Lists</p>
                <div class="flex flex-wrap gap-2">
                    <button v-for="l in lists" :key="l.id" type="button" :class="['rounded-full border px-3 py-1 text-sm', form.lists.includes(l.id) ? 'border-brand-600 bg-brand-50 text-brand-800 dark:bg-brand-900/40 dark:text-brand-300' : 'border-gray-300 text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800']" @click="toggleList(l.id)">{{ l.name }}</button>
                </div>
            </div>
            <template #footer>
                <Btn variant="secondary" href="/admin/contacts">Cancel</Btn>
                <Btn type="submit" :loading="form.processing">{{ contact ? 'Save' : 'Add contact' }}</Btn>
            </template>
        </Card>
    </form>
</template>
