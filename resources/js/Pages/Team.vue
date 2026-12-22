<script setup>
import { ref, reactive } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import { Mail, UserPlus, ArrowUpCircle, MoreHorizontal } from 'lucide-vue-next'
import PageHeader from '../Components/PageHeader.vue'
import Card from '../Components/Card.vue'
import Btn from '../Components/Btn.vue'
import Modal from '../Components/Modal.vue'
import Field from '../Components/Field.vue'
import Avatar from '../Components/Avatar.vue'
import StatusBadge from '../Components/StatusBadge.vue'
import { confirm } from '../lib/confirm'
import { number, ago, date } from '../lib/format'

const props = defineProps({ members: Array, seats: Object, invitations: Array, inviteDays: Number })
const roles = [
    { value: 'member', label: 'Agent — chats with customers in the inbox' },
    { value: 'admin', label: 'Admin — also manages team, billing, WhatsApp, templates and campaigns' },
]
const opts = { preserveScroll: true }
const inviting = ref(false)
const adding = ref(false)
const invite = useForm({ email: '', name: '', role: 'member' })
const add = useForm({ name: '', email: '', password: '', role: 'member' })
const menu = ref(null)

function setRole(m, role) { router.patch(`/admin/team/${m.id}`, { role }, opts) }
async function setActive(m, active) {
    if (active || (await confirm({ title: `Turn off ${m.name}'s access?`, body: `${m.name} won't be able to log in. Their past messages stay, and you can turn access back on any time.`, confirmLabel: 'Turn off', danger: true })))
        router.patch(`/admin/team/${m.id}`, { active }, opts)
}
async function remove(m) {
    if (await confirm({ title: `Remove ${m.name}?`, body: 'They lose access to your company. Messages they sent stay in your chats with their name, and their seat is freed.', confirmLabel: 'Remove', danger: true }))
        router.delete(`/admin/team/${m.id}`, opts)
}
</script>

<template>
    <Head title="Team" />
    <PageHeader title="Team" description="Invite teammates to answer chats with you. Every message shows who sent it.">
        <Btn variant="secondary" :icon="UserPlus" @click="adding = true">Create login</Btn>
        <Btn :icon="Mail" @click="inviting = true">Invite by email</Btn>
    </PageHeader>

    <Card class="mb-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="font-semibold">{{ seats.members }} {{ seats.members === 1 ? 'member' : 'members' }}<span v-if="seats.pending"> · {{ seats.pending }} pending {{ seats.pending === 1 ? 'invitation' : 'invitations' }}</span><span v-if="seats.limit !== null"> · your plan includes {{ seats.limit }}</span></p>
                <p class="mt-0.5 text-sm text-gray-500"><strong>Admins</strong> manage everything. <strong>Agents</strong> chat with customers and see conversations and contacts.</p>
            </div>
            <Btn v-if="seats.left === 0" href="/admin/billing" variant="secondary" :icon="ArrowUpCircle">Upgrade for more seats</Btn>
        </div>
    </Card>

    <div class="card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr><th class="th">Member</th><th class="th">Role</th><th class="th">Access</th><th class="th hidden md:table-cell">Messages (30 days)</th><th class="th hidden lg:table-cell">Last message</th><th class="th hidden lg:table-cell">Joined</th><th class="th"></th></tr></thead>
            <tbody>
                <tr v-for="m in members" :key="m.id" class="border-t border-gray-100 dark:border-gray-800">
                    <td class="td"><div class="flex items-center gap-3"><Avatar :name="m.name" size="size-9" /><div><p class="font-medium">{{ m.name }}<span v-if="m.me" class="text-gray-400"> (you)</span></p><p class="text-xs text-gray-500">{{ m.email }}</p></div></div></td>
                    <td class="td">
                        <select :value="m.role" class="input w-auto py-1.5 text-xs" :disabled="m.me" aria-label="Role" @change="setRole(m, $event.target.value)"><option value="member">Agent</option><option value="admin">Admin</option></select>
                    </td>
                    <td class="td"><StatusBadge :status="m.active ? 'active' : 'inactive'" :label="m.active ? 'Active' : 'Turned off'" /></td>
                    <td class="td hidden md:table-cell">{{ number(m.replies) }}</td>
                    <td class="td hidden text-gray-500 lg:table-cell">{{ m.last_reply_at ? ago(m.last_reply_at) : 'Never' }}</td>
                    <td class="td hidden text-gray-500 lg:table-cell">{{ date(m.joined_at) }}</td>
                    <td class="td text-right">
                        <div v-if="!m.me" class="relative inline-block">
                            <button class="rounded-lg p-1.5 text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800" :aria-label="`Actions for ${m.name}`" @click="menu = menu === m.id ? null : m.id"><MoreHorizontal class="size-4" /></button>
                            <div v-if="menu === m.id" class="absolute right-0 z-10 mt-1 w-44 rounded-lg border border-gray-200 bg-white py-1 text-left shadow-lg dark:border-gray-700 dark:bg-gray-900" @click="menu = null">
                                <button v-if="m.active" class="block w-full px-3 py-1.5 text-left hover:bg-gray-50 dark:hover:bg-gray-800" @click="setActive(m, false)">Turn off access</button>
                                <button v-else class="block w-full px-3 py-1.5 text-left hover:bg-gray-50 dark:hover:bg-gray-800" @click="setActive(m, true)">Turn on access</button>
                                <button class="block w-full px-3 py-1.5 text-left text-red-600 hover:bg-gray-50 dark:hover:bg-gray-800" @click="remove(m)">Remove from team</button>
                            </div>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <Card v-if="invitations.length" title="Invitations" class="mt-6">
        <div class="divide-y divide-gray-100 dark:divide-gray-800">
            <div v-for="i in invitations" :key="i.id" class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                <div>
                    <p class="font-medium">{{ i.name ? `${i.name} · ` : '' }}{{ i.email }}</p>
                    <p class="text-xs text-gray-500">{{ i.role }} · invited {{ ago(i.invited) }}<span v-if="i.inviter"> by {{ i.inviter }}</span> · <span v-if="i.pending">expires {{ date(i.expires_at) }}</span><span v-else class="text-red-600">expired</span></p>
                </div>
                <div class="flex gap-2">
                    <Btn size="sm" variant="secondary" @click="router.post(`/admin/team/invitations/${i.id}/resend`, {}, opts)">Resend</Btn>
                    <Btn size="sm" variant="ghost" class="text-red-600" @click="router.delete(`/admin/team/invitations/${i.id}`, opts)">Cancel</Btn>
                </div>
            </div>
        </div>
    </Card>

    <Modal :show="inviting" title="Invite by email" :description="`We email them a link to join. They pick their own password; the link works for ${inviteDays} days.`" @close="inviting = false">
        <form id="invite-form" class="space-y-4" @submit.prevent="invite.post('/admin/team/invitations', { ...opts, onSuccess: () => { inviting = false; invite.reset() } })">
            <Field v-model="invite.email" type="email" label="Email" required :error="invite.errors.email" />
            <Field v-model="invite.name" label="Name (optional)" />
            <Field v-model="invite.role" type="select" label="Role" :options="roles" />
        </form>
        <template #footer><Btn variant="secondary" @click="inviting = false">Cancel</Btn><Btn type="submit" form="invite-form" :loading="invite.processing">Send invitation</Btn></template>
    </Modal>

    <Modal :show="adding" title="Create login" description="Create an account and share the email and password with them yourself. They can change the password under Account settings." @close="adding = false">
        <form id="add-form" class="space-y-4" @submit.prevent="add.post('/admin/team/members', { ...opts, onSuccess: () => { adding = false; add.reset() } })">
            <Field v-model="add.name" label="Name" required :error="add.errors.name" />
            <Field v-model="add.email" type="email" label="Email" required :error="add.errors.email" />
            <Field v-model="add.password" type="password" label="Password" required autocomplete="new-password" :error="add.errors.password" />
            <Field v-model="add.role" type="select" label="Role" :options="roles" />
        </form>
        <template #footer><Btn variant="secondary" @click="adding = false">Cancel</Btn><Btn type="submit" form="add-form" :loading="add.processing">Create login</Btn></template>
    </Modal>
</template>
