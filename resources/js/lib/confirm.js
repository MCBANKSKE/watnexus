import { reactive } from 'vue'

export const dialog = reactive({ open: false, title: '', body: '', confirmLabel: 'Confirm', danger: false, resolve: null })

// await confirm({ title, body, confirmLabel, danger }) → true when confirmed
export function confirm(options) {
    return new Promise((resolve) => {
        Object.assign(dialog, { title: 'Are you sure?', body: '', confirmLabel: 'Confirm', danger: false }, options, { open: true, resolve })
    })
}

export function settle(value) {
    dialog.open = false
    dialog.resolve?.(value)
    dialog.resolve = null
}
