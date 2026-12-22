<script setup>
import { Head, useForm } from '@inertiajs/vue3'
import PageHeader from '../../Components/PageHeader.vue'
import Card from '../../Components/Card.vue'
import Field from '../../Components/Field.vue'
import Btn from '../../Components/Btn.vue'

const props = defineProps({ resource: Object, id: [Number, String], fields: Array })
const base = `/super-admin/${props.resource.slug}`
const form = useForm(Object.fromEntries(props.fields.filter((f) => f.key).map((f) => [f.key, f.value ?? (f.type === 'multiselect' ? [] : f.type === 'toggle' ? false : '')])))
const back = props.id ? (props.resource.hasDetail ? `${base}/${props.id}` : base) : base
function submit() { props.id ? form.put(`${base}/${props.id}`) : form.post(base) }
function toggle(key, value) { form[key] = form[key].includes(value) ? form[key].filter((v) => v !== value) : [...form[key], value] }
</script>

<template>
    <Head :title="id ? `Edit ${resource.singular.toLowerCase()}` : `New ${resource.singular.toLowerCase()}`" />
    <PageHeader :title="id ? `Edit ${resource.singular.toLowerCase()}` : `New ${resource.singular.toLowerCase()}`" :back="back" />
    <form class="max-w-4xl" @submit.prevent="submit">
        <Card>
            <div class="grid gap-5 sm:grid-cols-2">
                <template v-for="(f, i) in fields" :key="f.key || i">
                    <p v-if="f.section" class="col-span-full border-t border-gray-100 pt-4 text-sm font-semibold dark:border-gray-800">{{ f.section }}</p>
                    <div v-else-if="f.type === 'multiselect'" class="col-span-full">
                        <p class="label">{{ f.label }}</p>
                        <div class="flex max-h-48 flex-wrap gap-2 overflow-y-auto">
                            <button v-for="o in f.options" :key="o.value" type="button" :class="['rounded-full border px-3 py-1 text-sm', form[f.key].map(String).includes(String(o.value)) ? 'border-brand-600 bg-brand-50 text-brand-800 dark:bg-brand-900/40 dark:text-brand-300' : 'border-gray-300 text-gray-600 dark:border-gray-700 dark:text-gray-300']" @click="toggle(f.key, form[f.key].map(String).includes(String(o.value)) ? form[f.key].find((v) => String(v) === String(o.value)) : o.value)">{{ o.label }}</button>
                        </div>
                        <p v-if="f.hint" class="hint">{{ f.hint }}</p>
                    </div>
                    <div v-else :class="f.wide ? 'col-span-full' : ''">
                        <Field v-model="form[f.key]" :type="f.type || 'text'" :label="f.label" :options="f.options" :required="f.required" :hint="f.hint" :placeholder="f.placeholder" :error="form.errors[f.key]" />
                    </div>
                </template>
            </div>
            <template #footer>
                <Btn variant="secondary" :href="back">Cancel</Btn>
                <Btn type="submit" :loading="form.processing">{{ id ? 'Save' : 'Create' }}</Btn>
            </template>
        </Card>
    </form>
</template>
