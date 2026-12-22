<script setup>
import { watch, onBeforeUnmount } from 'vue'
import { X } from 'lucide-vue-next'

const props = defineProps({ show: Boolean, title: String, description: String, width: { type: String, default: 'max-w-lg' } })
const emit = defineEmits(['close'])

function onKey(e) { if (e.key === 'Escape' && props.show) emit('close') }
watch(() => props.show, (open) => {
    document.body.style.overflow = open ? 'hidden' : ''
    open ? window.addEventListener('keydown', onKey) : window.removeEventListener('keydown', onKey)
})
onBeforeUnmount(() => { document.body.style.overflow = ''; window.removeEventListener('keydown', onKey) })
</script>

<template>
    <Teleport to="body">
        <Transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition duration-150" leave-active-class="transition duration-100">
            <div v-if="show" class="fixed inset-0 z-50 flex items-end justify-center bg-gray-950/50 p-0 sm:items-center sm:p-4" @mousedown.self="emit('close')">
                <div :class="['flex max-h-[92vh] w-full flex-col rounded-t-2xl bg-white shadow-xl sm:rounded-2xl dark:bg-gray-900', width]" role="dialog" aria-modal="true">
                    <header class="flex items-start justify-between gap-4 px-5 pt-5">
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ title }}</h2>
                            <p v-if="description" class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ description }}</p>
                        </div>
                        <button class="rounded-lg p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-gray-800" aria-label="Close" @click="emit('close')"><X class="size-5" /></button>
                    </header>
                    <div class="overflow-y-auto px-5 py-4"><slot /></div>
                    <footer v-if="$slots.footer" class="flex flex-wrap justify-end gap-2 border-t border-gray-100 px-5 py-3 dark:border-gray-800"><slot name="footer" /></footer>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
