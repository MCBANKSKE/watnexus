<script setup>
// Label + control + hint + error. Pass `type="select"` with options, `type="textarea"`,
// `type="toggle"`, `type="checkbox"`, or any input type.
import { computed, useId } from 'vue'

const props = defineProps({
    label: String,
    hint: String,
    error: String,
    type: { type: String, default: 'text' },
    options: { type: Array, default: () => [] }, // [{ value, label }] or strings
    placeholder: String,
    required: Boolean,
    disabled: Boolean,
    rows: { type: Number, default: 4 },
    multiple: Boolean,
    autocomplete: String,
    min: [String, Number],
    max: [String, Number],
    step: [String, Number],
    maxlength: [String, Number],
})
const model = defineModel()
const id = useId()
const opts = computed(() => props.options.map((o) => (typeof o === 'object' ? o : { value: o, label: o })))
</script>

<template>
    <div>
        <template v-if="type === 'toggle'">
            <label :for="id" class="flex cursor-pointer items-start justify-between gap-4">
                <span>
                    <span class="block text-sm font-medium text-gray-800 dark:text-gray-200">{{ label }}</span>
                    <span v-if="hint" class="hint block">{{ hint }}</span>
                </span>
                <span class="relative mt-0.5 inline-flex shrink-0">
                    <input :id="id" v-model="model" type="checkbox" class="peer sr-only" :disabled="disabled" />
                    <span class="h-6 w-11 rounded-full bg-gray-300 transition peer-checked:bg-brand-600 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500/40 dark:bg-gray-700" />
                    <span class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white shadow transition peer-checked:translate-x-5" />
                </span>
            </label>
        </template>
        <template v-else-if="type === 'checkbox'">
            <label :for="id" class="flex cursor-pointer items-start gap-2.5">
                <input :id="id" v-model="model" type="checkbox" class="mt-0.5 size-4 rounded border-gray-300 text-brand-600 accent-brand-600" :disabled="disabled" />
                <span>
                    <span class="block text-sm text-gray-800 dark:text-gray-200">{{ label }}</span>
                    <span v-if="hint" class="hint block">{{ hint }}</span>
                </span>
            </label>
        </template>
        <template v-else>
            <label v-if="label" :for="id" class="label">{{ label }}<span v-if="required" class="text-red-500"> *</span></label>
            <select v-if="type === 'select'" :id="id" v-model="model" class="input" :disabled="disabled" :multiple="multiple" :required="required">
                <option v-if="placeholder !== undefined && !multiple" :value="null">{{ placeholder }}</option>
                <option v-for="o in opts" :key="o.value" :value="o.value" :disabled="o.disabled">{{ o.label }}</option>
            </select>
            <textarea v-else-if="type === 'textarea'" :id="id" v-model="model" class="input" :rows="rows" :placeholder="placeholder" :disabled="disabled" :required="required" :maxlength="maxlength" />
            <input v-else :id="id" v-model="model" class="input" :type="type" :placeholder="placeholder" :disabled="disabled" :required="required" :autocomplete="autocomplete" :min="min" :max="max" :step="step" :maxlength="maxlength" />
            <p v-if="hint && !error" class="hint">{{ hint }}</p>
        </template>
        <p v-if="error" class="error">{{ error }}</p>
    </div>
</template>
