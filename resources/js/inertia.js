import { createApp, h } from 'vue'
import { createInertiaApp, router } from '@inertiajs/vue3'
import AppLayout from './Layouts/AppLayout.vue'

createInertiaApp({
    title: (title) => (title ? `${title} · WatNexus` : 'WatNexus'),
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.vue')
        const load = pages[`./Pages/${name}.vue`]
        if (!load) throw new Error(`Unknown page: ${name}`)
        return load().then((module) => {
            const page = module.default
            if (page.layout === undefined) page.layout = AppLayout
            return page
        })
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el)
    },
    progress: { color: '#2DB447', delay: 150 },
})

// A session that expired (419) reloads the page so the user can sign in again.
router.on('invalid', (event) => {
    if (event.detail.response?.status === 419) {
        event.preventDefault()
        window.location.reload()
    }
})
