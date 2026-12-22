import { reactive } from 'vue'

export const toasts = reactive([])
let seq = 0

// toast('Saved') or toast({ title, body, tone: 'success'|'danger'|'warning'|'info', timeout, action: { label, href } })
export function toast(input, tone = 'success') {
    const t = typeof input === 'string' ? { title: input, tone } : { tone, ...input }
    const id = ++seq
    toasts.push({ id, ...t })
    const timeout = t.timeout ?? (t.tone === 'danger' ? 8000 : 4500)
    if (timeout) setTimeout(() => dismiss(id), timeout)
    return id
}

export function dismiss(id) {
    const i = toasts.findIndex((t) => t.id === id)
    if (i >= 0) toasts.splice(i, 1)
}
