<script setup>
defineProps({ title: String, description: String, padded: { type: Boolean, default: true } })
</script>

<template>
    <section class="card">
        <header v-if="title || $slots.actions" class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-gray-800">
            <div>
                <h2 class="text-base font-semibold text-gray-900 dark:text-white">{{ title }}</h2>
                <p v-if="description" class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">{{ description }}</p>
            </div>
            <div class="flex flex-wrap gap-2"><slot name="actions" /></div>
        </header>
        <div :class="padded ? 'p-5' : ''"><slot /></div>
        <footer v-if="$slots.footer" class="flex flex-wrap justify-end gap-2 border-t border-gray-100 px-5 py-3 dark:border-gray-800"><slot name="footer" /></footer>
    </section>
</template>
