<script setup>
import { ref, computed } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import { RefreshCw, BadgeCheck, Camera } from 'lucide-vue-next'
import PageHeader from '../Components/PageHeader.vue'
import Card from '../Components/Card.vue'
import Field from '../Components/Field.vue'
import Btn from '../Components/Btn.vue'
import EmptyState from '../Components/EmptyState.vue'

const props = defineProps({ numbers: Array, number: Object, profile: Object, error: Object, verticals: Array, limits: Object })
const form = useForm({ number: props.number?.id, photo: null, ...props.profile })
const photoPreview = ref(null)
function pickPhoto(e) {
    form.photo = e.target.files[0] || null
    photoPreview.value = form.photo ? URL.createObjectURL(form.photo) : null
}
const verticalLabel = computed(() => props.verticals.find((v) => v.value === form.vertical)?.label)
function save() { form.post('/admin/business-profile', { forceFormData: true, preserveScroll: true, onSuccess: () => { form.photo = null } }) }
function switchNumber(id) { router.get('/admin/business-profile', { number: id }) }
</script>

<template>
    <Head title="Business profile" />
    <PageHeader title="Business profile" description="What customers see when they tap your name in WhatsApp." />

    <div v-if="!number" class="card"><EmptyState title="No connected WhatsApp number" hint="Connect a WhatsApp number first; the business profile belongs to a phone number."><Btn href="/whatsapp/connect" external>Connect WhatsApp</Btn></EmptyState></div>

    <div v-else class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <form class="space-y-6" @submit.prevent="save">
            <Card v-if="numbers.length > 1"><Field :model-value="number.id" type="select" label="Phone number" :options="numbers" @update:model-value="switchNumber" /></Card>
            <div v-if="error" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                Couldn't load the current profile from WhatsApp: {{ error.message }} Showing the last saved copy.
                <p v-if="error.permission" class="mt-2"><strong>How to fix:</strong> the connection can send messages but isn't allowed to manage the business profile. <a href="/whatsapp/connect" class="underline">Reconnect WhatsApp</a> and approve every permission, including <em>Manage WhatsApp Business accounts</em>. With a system-user token, give that system user <em>Full control</em> of the WhatsApp account and generate a new token with <code>whatsapp_business_management</code>.</p>
            </div>
            <Card title="Profile photo" description="Square JPG or PNG, at least 192 × 192 px (640 × 640 recommended), up to 5 MB. WhatsApp shows it in a circle.">
                <label class="flex cursor-pointer items-center gap-4">
                    <img v-if="photoPreview || profile.photo_url" :src="photoPreview || profile.photo_url" alt="" class="size-20 rounded-full object-cover" referrerpolicy="no-referrer" />
                    <span v-else class="flex size-20 items-center justify-center rounded-full bg-gray-100 dark:bg-gray-800"><Camera class="size-6 text-gray-400" /></span>
                    <span class="text-sm"><span class="link">Choose a new photo</span><span class="hint block">Leave empty to keep the current photo.</span></span>
                    <input type="file" accept="image/jpeg,image/png" class="hidden" @change="pickPhoto" />
                </label>
                <p v-if="form.errors.photo" class="error">{{ form.errors.photo }}</p>
            </Card>
            <Card title="About the business">
                <div class="space-y-5">
                    <Field v-model="form.about" label="About (status line)" :maxlength="limits.about" placeholder="Fresh groceries delivered across Nairobi 🥬" :hint="`Short line under your name. Max ${limits.about} characters.`" :error="form.errors.about" />
                    <Field v-model="form.vertical" type="select" label="Category" placeholder="Choose a category" :options="verticals" />
                    <Field v-model="form.description" type="textarea" :rows="4" label="Description" :maxlength="limits.description" :hint="`What you do, opening hours, delivery areas… Max ${limits.description} characters.`" :error="form.errors.description" />
                </div>
            </Card>
            <Card title="Contact information">
                <div class="grid gap-5 sm:grid-cols-2">
                    <Field v-model="form.address" label="Address" :maxlength="limits.address" placeholder="Moi Avenue, Nairobi" :error="form.errors.address" />
                    <Field v-model="form.email" type="email" label="Email" :error="form.errors.email" />
                    <Field v-model="form.website_1" type="url" label="Website" placeholder="https://example.com" :error="form.errors.website_1" />
                    <Field v-model="form.website_2" type="url" label="Second website (optional)" :error="form.errors.website_2" />
                </div>
            </Card>
            <div class="flex justify-end gap-2">
                <Btn variant="secondary" :icon="RefreshCw" @click="router.reload()">Reload from WhatsApp</Btn>
                <Btn type="submit" :loading="form.processing">Save to WhatsApp</Btn>
            </div>
        </form>

        <aside class="lg:sticky lg:top-6 lg:self-start">
            <p class="label">How customers see you</p>
            <div class="overflow-hidden rounded-3xl border border-gray-200 bg-gray-50 dark:border-gray-800 dark:bg-gray-900">
                <div class="flex flex-col items-center bg-white px-4 py-6 text-center dark:bg-gray-950">
                    <img v-if="photoPreview || profile.photo_url" :src="photoPreview || profile.photo_url" alt="" class="size-24 rounded-full object-cover" referrerpolicy="no-referrer" />
                    <div v-else class="flex size-24 items-center justify-center rounded-full bg-brand-600 text-3xl font-semibold text-white">{{ (number.display_name || 'W').charAt(0).toUpperCase() }}</div>
                    <p class="mt-3 flex items-center gap-1 font-semibold">{{ number.display_name || 'Your business' }} <BadgeCheck class="size-4 text-brand-600" /></p>
                    <p class="text-sm text-gray-500">{{ number.phone_number }}</p>
                    <p class="text-xs text-gray-400">Business account</p>
                </div>
                <div class="space-y-2 p-4 text-sm">
                    <p v-if="form.about" class="font-medium">{{ form.about }}</p>
                    <p v-if="form.description" class="whitespace-pre-wrap text-gray-700 dark:text-gray-300">{{ form.description }}</p>
                    <p v-if="verticalLabel">🏷️ {{ verticalLabel }}</p>
                    <p v-if="form.address">📍 {{ form.address }}</p>
                    <p v-if="form.email">✉️ {{ form.email }}</p>
                    <p v-for="s in [form.website_1, form.website_2].filter(Boolean)" :key="s" class="truncate text-sky-600">🔗 {{ s }}</p>
                    <p v-if="![form.about, form.description, form.vertical, form.address, form.email, form.website_1, form.website_2].some(Boolean)" class="text-gray-500">Add details — they appear here as you type.</p>
                </div>
            </div>
            <p class="mt-3 text-xs text-gray-500">The display name (<strong>{{ number.display_name || '—' }}</strong>) is reviewed by Meta and can only be changed in WhatsApp Manager.</p>
        </aside>
    </div>
</template>
