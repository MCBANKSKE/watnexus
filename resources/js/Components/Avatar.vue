<script setup>
import { computed } from 'vue'
import { initials, hue } from '../lib/format'
const props = defineProps({ name: String, seed: String, size: { type: String, default: 'size-10' } })
const style = computed(() => ({ background: `hsl(${hue(props.seed || props.name)} 55% 46%)` }))
</script>

<template>
    <span :class="['inline-flex shrink-0 items-center justify-center rounded-full text-sm font-semibold text-white', size]" :style="style">{{ initials(name) }}</span>
</template>
