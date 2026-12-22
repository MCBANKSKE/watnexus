<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { Loader2 } from 'lucide-vue-next'

const props = defineProps({
    variant: { type: String, default: 'primary' }, // primary | secondary | danger | ghost | success
    size: { type: String, default: 'md' }, // sm | md
    href: String,
    external: Boolean,
    blank: Boolean,
    method: String,
    type: { type: String, default: 'button' },
    loading: Boolean,
    disabled: Boolean,
    icon: [Object, Function],
})

const classes = computed(() => [
    'inline-flex items-center justify-center gap-1.5 rounded-lg font-medium whitespace-nowrap transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500/40 disabled:cursor-not-allowed disabled:opacity-60',
    props.size === 'sm' ? 'px-2.5 py-1.5 text-xs' : 'px-3.5 py-2 text-sm',
    {
        primary: 'bg-brand-600 text-white shadow-sm hover:bg-brand-700',
        success: 'bg-brand-600 text-white shadow-sm hover:bg-brand-700',
        secondary: 'border border-gray-300 bg-white text-gray-800 shadow-sm hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100 dark:hover:bg-gray-800',
        danger: 'bg-red-600 text-white shadow-sm hover:bg-red-700',
        ghost: 'text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800',
    }[props.variant],
])
</script>

<template>
    <a v-if="href && (external || blank)" :href="href" :class="classes" :target="blank ? '_blank' : undefined" :rel="blank ? 'noopener' : undefined">
        <component :is="icon" v-if="icon" class="size-4" /><slot />
    </a>
    <Link v-else-if="href" :href="href" :method="method" :as="method && method !== 'get' ? 'button' : 'a'" :class="classes">
        <component :is="icon" v-if="icon" class="size-4" /><slot />
    </Link>
    <button v-else :type="type" :class="classes" :disabled="disabled || loading">
        <Loader2 v-if="loading" class="size-4 animate-spin" />
        <component :is="icon" v-else-if="icon" class="size-4" />
        <slot />
    </button>
</template>
