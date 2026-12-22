<script setup>
import { computed } from 'vue'
import Badge from './Badge.vue'

// One place that colours statuses the same way on every screen.
const props = defineProps({ status: String, label: String })
const tone = computed(() => ({
    connected: 'green', active: 'green', approved: 'green', completed: 'green', delivered: 'green', read: 'green', open: 'green', paid: 'green', success: 'green', processed: 'green', verified: 'green', ok: 'green', trialing: 'blue',
    pending: 'amber', queued: 'amber', sending: 'amber', scheduled: 'blue', draft: 'gray', processing: 'amber', paused: 'amber', in_review: 'amber', received: 'amber', warning: 'amber', ringing: 'amber',
    failed: 'red', rejected: 'red', disconnected: 'red', blocked: 'red', suspended: 'red', expired: 'red', cancelled: 'gray', closed: 'gray', inactive: 'gray', disabled: 'gray', missed: 'red', revoked: 'red',
    sent: 'blue', unsubscribed: 'gray',
}[String(props.status || '').toLowerCase()] || 'gray'))
const text = computed(() => props.label || String(props.status || '').replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase()))
</script>

<template><Badge :tone="tone">{{ text }}</Badge></template>
