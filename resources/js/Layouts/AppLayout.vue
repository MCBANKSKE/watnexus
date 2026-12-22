<script setup>
import { computed, ref, watch } from 'vue'
import { Link, usePage, router } from '@inertiajs/vue3'
import { Menu, X, Moon, Sun, LogOut, ChevronDown, CheckCircle2, AlertTriangle, Info, XCircle, ExternalLink } from 'lucide-vue-next'
import { adminNav, superAdminNav } from '../lib/nav'
import { toasts, toast, dismiss } from '../lib/toast'
import { dialog, settle } from '../lib/confirm'
import Btn from '../Components/Btn.vue'
import Modal from '../Components/Modal.vue'
import CallBar from '../Components/CallBar.vue'

const props = defineProps({ bleed: Boolean }) // bleed: page fills the screen (Chat)
const page = usePage()
const open = ref(false)
const userMenu = ref(false)
const dark = ref(document.documentElement.classList.contains('dark'))

const groups = computed(() => {
    const nav = page.props.panel === 'super-admin' ? superAdminNav : adminNav
    const canManage = page.props.auth?.can_manage
    return nav.map((g) => ({ ...g, items: g.items.filter((i) => !i.admin || canManage) })).filter((g) => g.items.length)
})
const path = computed(() => page.url.split('?')[0])
const active = (item) => (item.exact ? path.value === item.href : path.value === item.href || path.value.startsWith(item.href + '/'))

function toggleDark() {
    dark.value = !dark.value
    document.documentElement.classList.toggle('dark', dark.value)
    try { localStorage.theme = dark.value ? 'dark' : 'light' } catch (e) {}
}

function logout() {
    router.post('/logout')
}

// Flash messages from the server become toasts.
watch(() => page.props.flash, (flash) => {
    for (const [tone, text] of Object.entries(flash || {})) if (text) toast(text, tone === 'error' ? 'danger' : tone)
}, { immediate: true, deep: true })

router.on('navigate', () => { open.value = false; userMenu.value = false })

const toneIcon = { success: CheckCircle2, danger: XCircle, warning: AlertTriangle, info: Info }
const toneClass = { success: 'text-brand-600', danger: 'text-red-600', warning: 'text-amber-500', info: 'text-sky-600' }
const bannerClass = { warning: 'bg-amber-400 text-amber-950', danger: 'bg-red-600 text-white', info: 'bg-teal-700 text-white' }
</script>

<template>
    <div class="flex h-full flex-col">
        <div v-for="(b, i) in page.props.banners" :key="i" :class="['flex flex-wrap items-center justify-center gap-3 px-4 py-2 text-center text-sm font-semibold', bannerClass[b.tone]]">
            <span>{{ b.text }}</span>
            <a v-if="b.link && b.external" :href="b.link" class="rounded-md bg-white/90 px-3 py-1 text-gray-900 hover:bg-white">{{ b.linkLabel }}</a>
            <Link v-else-if="b.link" :href="b.link" class="rounded-md bg-white/90 px-3 py-1 text-gray-900 hover:bg-white">{{ b.linkLabel }}</Link>
        </div>

        <div class="flex min-h-0 flex-1">
            <!-- Sidebar -->
            <div v-if="open" class="fixed inset-0 z-30 bg-gray-950/50 lg:hidden" @click="open = false" />
            <aside :class="['fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-gray-200 bg-white transition-transform lg:static lg:translate-x-0 dark:border-gray-800 dark:bg-gray-900', open ? 'translate-x-0' : '-translate-x-full']">
                <div class="flex h-16 shrink-0 items-center justify-between px-5">
                    <Link :href="page.props.panel === 'super-admin' ? '/super-admin' : '/admin'" class="flex items-center gap-2">
                        <img src="/assets/images/logo.png" alt="WatNexus" class="h-9 dark:hidden" />
                        <img src="/assets/images/logo-dark.png" alt="WatNexus" class="hidden h-9 dark:block" />
                    </Link>
                    <button class="rounded-lg p-1 text-gray-500 lg:hidden" aria-label="Close menu" @click="open = false"><X class="size-5" /></button>
                </div>
                <p v-if="page.props.panel === 'super-admin'" class="mx-5 mb-2 rounded-md bg-gray-900 px-2 py-1 text-center text-xs font-semibold tracking-wide text-white uppercase dark:bg-gray-700">Super admin</p>
                <p v-else-if="page.props.company" class="mx-5 mb-2 truncate text-xs font-medium text-gray-500">{{ page.props.company.name }}</p>
                <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-2">
                    <div v-for="(g, gi) in groups" :key="gi">
                        <p v-if="g.label" class="mb-1 px-2 text-[11px] font-semibold tracking-wider text-gray-400 uppercase">{{ g.label }}</p>
                        <template v-for="item in g.items" :key="item.href">
                            <a v-if="item.external" :href="item.href" class="group flex items-center gap-3 rounded-lg px-2 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800">
                                <component :is="item.icon" class="size-[18px] text-gray-400 group-hover:text-gray-600" />{{ item.label }}
                            </a>
                            <Link v-else :href="item.href" prefetch :class="['group flex items-center gap-3 rounded-lg px-2 py-2 text-sm font-medium', active(item) ? 'bg-brand-50 text-brand-800 dark:bg-brand-900/30 dark:text-brand-300' : 'text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800']">
                                <component :is="item.icon" :class="['size-[18px]', active(item) ? 'text-brand-600' : 'text-gray-400 group-hover:text-gray-600']" />
                                <span class="flex-1">{{ item.label }}</span>
                                <span v-if="item.badge && page.props.badges?.[item.badge]" class="rounded-full bg-brand-600 px-1.5 py-0.5 text-[11px] font-semibold text-white">{{ page.props.badges[item.badge] }}</span>
                            </Link>
                        </template>
                    </div>
                </nav>
                <div class="relative border-t border-gray-200 p-3 dark:border-gray-800">
                    <button class="flex w-full items-center gap-3 rounded-lg px-2 py-2 text-left hover:bg-gray-100 dark:hover:bg-gray-800" @click="userMenu = !userMenu">
                        <span class="flex size-8 items-center justify-center rounded-full bg-brand-600 text-sm font-semibold text-white">{{ page.props.auth?.user?.name?.[0]?.toUpperCase() }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium">{{ page.props.auth?.user?.name }}</span>
                            <span class="block truncate text-xs text-gray-500">{{ page.props.auth?.user?.email }}</span>
                        </span>
                        <ChevronDown class="size-4 text-gray-400" />
                    </button>
                    <div v-if="userMenu" class="absolute right-3 bottom-16 left-3 z-10 rounded-xl border border-gray-200 bg-white p-1 shadow-lg dark:border-gray-700 dark:bg-gray-900">
                        <Link v-if="page.props.panel === 'admin'" href="/admin/account" class="block rounded-lg px-3 py-2 text-sm hover:bg-gray-100 dark:hover:bg-gray-800">Account settings</Link>
                        <Link v-if="page.props.panel === 'admin' && page.props.auth?.can_manage" href="/admin/team" class="block rounded-lg px-3 py-2 text-sm hover:bg-gray-100 dark:hover:bg-gray-800">Team & invitations</Link>
                        <a v-if="page.props.auth?.is_super_admin && page.props.panel === 'admin'" href="/super-admin" class="block rounded-lg px-3 py-2 text-sm hover:bg-gray-100 dark:hover:bg-gray-800">Super admin</a>
                        <button class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-gray-100 dark:hover:bg-gray-800" @click="toggleDark">
                            <component :is="dark ? Sun : Moon" class="size-4" /> {{ dark ? 'Light mode' : 'Dark mode' }}
                        </button>
                        <button class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20" @click="logout"><LogOut class="size-4" /> Sign out</button>
                    </div>
                </div>
            </aside>

            <!-- Main -->
            <div class="flex min-w-0 flex-1 flex-col">
                <header class="flex h-14 shrink-0 items-center gap-3 border-b border-gray-200 bg-white px-4 lg:hidden dark:border-gray-800 dark:bg-gray-900">
                    <button class="rounded-lg p-1.5 text-gray-600 dark:text-gray-300" aria-label="Open menu" @click="open = true"><Menu class="size-5" /></button>
                    <img src="/assets/images/logo.png" alt="WatNexus" class="h-7 dark:hidden" />
                    <img src="/assets/images/logo-dark.png" alt="WatNexus" class="hidden h-7 dark:block" />
                </header>
                <main :class="['min-h-0 flex-1', props.bleed ? 'overflow-hidden' : 'overflow-y-auto']">
                    <div v-if="props.bleed" class="h-full"><slot /></div>
                    <div v-else class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8"><slot /></div>
                </main>
            </div>
        </div>

        <!-- Toasts -->
        <div class="pointer-events-none fixed inset-x-0 top-3 z-[60] flex flex-col items-center gap-2 px-4 sm:items-end">
            <TransitionGroup enter-from-class="opacity-0 -translate-y-2" leave-to-class="opacity-0" enter-active-class="transition" leave-active-class="transition">
                <div v-for="t in toasts" :key="t.id" class="pointer-events-auto flex w-full max-w-sm gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-lg dark:border-gray-700 dark:bg-gray-900">
                    <component :is="toneIcon[t.tone] || Info" :class="['mt-0.5 size-5 shrink-0', toneClass[t.tone]]" />
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold">{{ t.title }}</p>
                        <p v-if="t.body" class="mt-0.5 text-sm whitespace-pre-line text-gray-600 dark:text-gray-400">{{ t.body }}</p>
                        <Link v-if="t.action" :href="t.action.href" class="mt-2 inline-flex items-center gap-1 text-sm font-medium text-brand-700">{{ t.action.label }} <ExternalLink class="size-3.5" /></Link>
                    </div>
                    <button class="text-gray-400 hover:text-gray-600" aria-label="Dismiss" @click="dismiss(t.id)"><X class="size-4" /></button>
                </div>
            </TransitionGroup>
        </div>

        <CallBar v-if="page.props.panel === 'admin' && page.props.company" />

        <!-- Confirm dialog -->
        <Modal :show="dialog.open" :title="dialog.title" @close="settle(false)">
            <p class="text-sm whitespace-pre-line text-gray-600 dark:text-gray-400">{{ dialog.body }}</p>
            <template #footer>
                <Btn variant="secondary" @click="settle(false)">Cancel</Btn>
                <Btn :variant="dialog.danger ? 'danger' : 'primary'" @click="settle(true)">{{ dialog.confirmLabel }}</Btn>
            </template>
        </Modal>
    </div>
</template>
