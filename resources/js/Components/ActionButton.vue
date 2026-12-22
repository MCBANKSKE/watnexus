<script setup>
// A Super Admin row action: optional confirm text and input fields, POSTed to the resource.
import { ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import Btn from './Btn.vue'
import Modal from './Modal.vue'
import Field from './Field.vue'

const props = defineProps({ action: Object, url: String, size: { type: String, default: 'md' } })
const open = ref(false)
const form = useForm(Object.fromEntries((props.action.fields || []).map((f) => [f.key, f.value ?? null])))
function run() {
    if (props.action.confirm || props.action.fields?.length) open.value = true
    else submit()
}
function submit() { form.post(props.url, { preserveScroll: true, onSuccess: () => (open.value = false) }) }
</script>

<template>
    <Btn :size="size" :variant="action.danger ? 'ghost' : 'secondary'" :class="action.danger ? 'text-red-600' : ''" :loading="form.processing && !open" @click="run">{{ action.label }}</Btn>
    <Modal :show="open" :title="action.label" :description="action.confirm" @close="open = false">
        <form v-if="action.fields?.length" :id="`act-${action.key}`" class="space-y-4" @submit.prevent="submit">
            <Field v-for="f in action.fields" :key="f.key" v-model="form[f.key]" :type="f.type || 'text'" :label="f.label" :options="f.options" :required="f.required" :hint="f.hint" :placeholder="f.type === 'select' ? 'Choose…' : undefined" :error="form.errors[f.key]" />
        </form>
        <template #footer>
            <Btn variant="secondary" @click="open = false">Cancel</Btn>
            <Btn v-if="action.fields?.length" type="submit" :form="`act-${action.key}`" :variant="action.danger ? 'danger' : 'primary'" :loading="form.processing">{{ action.label }}</Btn>
            <Btn v-else :variant="action.danger ? 'danger' : 'primary'" :loading="form.processing" @click="submit">{{ action.label }}</Btn>
        </template>
    </Modal>
</template>
