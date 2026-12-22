<script setup>
import { Head, useForm } from '@inertiajs/vue3'
import PageHeader from '../Components/PageHeader.vue'
import Card from '../Components/Card.vue'
import Field from '../Components/Field.vue'
import Btn from '../Components/Btn.vue'
import { number } from '../lib/format'

const props = defineProps({ user: Object, company: String, otherMembers: Number, counts: Object })
const profile = useForm({ name: props.user.name })
const password = useForm({ current_password: '', password: '', password_confirmation: '' })
const del = useForm({ password: '', confirmation: '' })
const opts = { preserveScroll: true }
</script>

<template>
    <Head title="Account settings" />
    <PageHeader title="Account settings" :description="user.email" />
    <div class="max-w-3xl space-y-6">
        <Card title="Profile">
            <form id="profile" @submit.prevent="profile.put('/admin/account/profile', opts)">
                <Field v-model="profile.name" label="Name" required :error="profile.errors.name" />
                <p class="hint mt-3">Email: {{ user.email }}</p>
            </form>
            <template #footer><Btn type="submit" form="profile" :loading="profile.processing">Save</Btn></template>
        </Card>

        <Card title="Password">
            <form id="password" class="grid gap-4 sm:grid-cols-3" @submit.prevent="password.put('/admin/account/password', { ...opts, onSuccess: () => password.reset() })">
                <Field v-model="password.current_password" type="password" label="Current password" required autocomplete="current-password" :error="password.errors.current_password" />
                <Field v-model="password.password" type="password" label="New password" required autocomplete="new-password" :error="password.errors.password" />
                <Field v-model="password.password_confirmation" type="password" label="Confirm new password" required autocomplete="new-password" />
            </form>
            <template #footer><Btn type="submit" form="password" :loading="password.processing">Change password</Btn></template>
        </Card>

        <Card title="Delete account" class="border-red-200 dark:border-red-900">
            <div class="space-y-3 text-sm text-gray-700 dark:text-gray-300">
                <p>This cannot be undone. Your WhatsApp Business Account and numbers at Meta are <strong>not</strong> deleted.</p>
                <p v-if="otherMembers">{{ company }} has {{ otherMembers }} other {{ otherMembers === 1 ? 'member' : 'members' }}, so only your login is deleted; the company and its data stay with them.</p>
                <div v-else-if="company">
                    <p>You are the only member of <strong>{{ company }}</strong>, so the company and all its data are deleted too:</p>
                    <ul class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <li v-for="(n, label) in counts" :key="label" class="rounded-lg bg-gray-50 p-2 text-center dark:bg-gray-800"><strong class="block">{{ number(n) }}</strong><span class="text-xs text-gray-500">{{ label }}</span></li>
                    </ul>
                </div>
            </div>
            <form id="delete" class="mt-5 grid gap-4 sm:grid-cols-2" @submit.prevent="del.delete('/admin/account', opts)">
                <Field v-model="del.password" type="password" label="Your password" required autocomplete="current-password" :error="del.errors.password" />
                <Field v-model="del.confirmation" label="Type DELETE to confirm" required :error="del.errors.confirmation" />
            </form>
            <template #footer><Btn type="submit" form="delete" variant="danger" :loading="del.processing" :disabled="del.confirmation !== 'DELETE'">Delete everything</Btn></template>
        </Card>
    </div>
</template>
