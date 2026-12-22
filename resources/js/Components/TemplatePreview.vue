<script setup>
// WhatsApp-style bubble preview of a template.
import { ExternalLink, Phone, Reply } from 'lucide-vue-next'
defineProps({ header: String, body: String, footer: String, buttons: { type: Array, default: () => [] }, samples: { type: Array, default: () => [] } })
function fill(text, samples) {
    return (text || '').replace(/\{\{\s*(\d+)\s*\}\}/g, (m, n) => samples.find((s) => String(s.key) === n)?.value || m)
}
</script>

<template>
    <div class="rounded-2xl bg-[#efeae2] p-4 dark:bg-gray-900">
        <div class="max-w-xs rounded-xl rounded-tl-sm bg-white p-2.5 text-sm text-gray-900 shadow-sm dark:bg-gray-800 dark:text-gray-100">
            <p v-if="header" class="mb-1 font-semibold">{{ fill(header, samples) }}</p>
            <p class="whitespace-pre-wrap">{{ fill(body, samples) || 'Your message text…' }}</p>
            <p v-if="footer" class="mt-1 text-xs text-gray-500">{{ footer }}</p>
            <p class="mt-0.5 text-right text-[10px] text-gray-400">12:00</p>
        </div>
        <div v-if="buttons.length" class="mt-1 max-w-xs space-y-1">
            <div v-for="(b, i) in buttons" :key="i" class="flex items-center justify-center gap-1.5 rounded-xl bg-white py-2 text-sm font-medium text-sky-600 shadow-sm dark:bg-gray-800">
                <ExternalLink v-if="b.type === 'URL'" class="size-4" /><Phone v-else-if="b.type === 'PHONE_NUMBER'" class="size-4" /><Reply v-else class="size-4" />
                {{ b.text || 'Button' }}
            </div>
        </div>
    </div>
</template>
