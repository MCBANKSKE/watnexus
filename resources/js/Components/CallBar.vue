<script setup>
// Rings on every page when a customer calls, and shows the call in progress.
import { onMounted, onBeforeUnmount, ref, computed } from 'vue'
import { usePage, Link } from '@inertiajs/vue3'
import { Phone, PhoneOff, Mic, MicOff, PhoneIncoming, Loader2 } from 'lucide-vue-next'
import { calls, update, sync, accept, decline, hangUp, toggleMute, setMe } from '../lib/calls'
import { joinCompany, on } from '../lib/live'
import { isLive } from '../lib/realtime'
import { http } from '../lib/http'
import { duration } from '../lib/format'
import Avatar from './Avatar.vue'

const page = usePage()
const now = ref(Date.now())
let tick, poll, off

onMounted(() => {
    setMe(page.props.auth?.user?.id)
    joinCompany(page.props.realtime, page.props.company?.id)
    off = on('call', update)
    tick = setInterval(() => (now.value = Date.now()), 1000)
    // Whenever websockets aren't connected (shared hosting, network blip), check for ringing calls every few seconds.
    const check = () => !document.hidden && !isLive() && http.get('/admin/calls/active').then(({ data }) => sync(data.data)).catch(() => {})
    check()
    poll = setInterval(check, 3000)
})
onBeforeUnmount(() => { clearInterval(tick); clearInterval(poll); off?.() })

const talk = computed(() => (calls.current?.connectedAt ? duration((now.value - calls.current.connectedAt) / 1000) : null))
</script>

<template>
    <Teleport to="body">
        <!-- Incoming -->
        <div v-if="calls.ringing.length && !calls.current" class="fixed right-4 bottom-4 z-[70] w-[22rem] max-w-[calc(100vw-2rem)] space-y-3">
            <div v-for="c in calls.ringing" :key="c.id" class="rounded-2xl border border-brand-200 bg-white p-4 shadow-2xl ring-4 ring-brand-500/10 dark:border-brand-800 dark:bg-gray-900">
                <div class="flex items-center gap-3">
                    <div class="relative">
                        <Avatar :name="c.contact?.name" :seed="c.contact?.phone" size="size-12" />
                        <span class="absolute -right-1 -bottom-1 flex size-6 animate-pulse items-center justify-center rounded-full bg-brand-600 text-white"><PhoneIncoming class="size-3.5" /></span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-medium text-brand-700 dark:text-brand-400">Incoming WhatsApp call</p>
                        <p class="truncate font-semibold">{{ c.contact?.name }}</p>
                        <p class="truncate text-xs text-gray-500">{{ c.contact?.phone }}<span v-if="c.number"> · to {{ c.number }}</span></p>
                    </div>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-2">
                    <button class="flex items-center justify-center gap-2 rounded-xl bg-red-600 py-2.5 text-sm font-semibold text-white hover:bg-red-700" @click="decline(c)"><PhoneOff class="size-4" /> Decline</button>
                    <button class="flex items-center justify-center gap-2 rounded-xl bg-brand-600 py-2.5 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-60" :disabled="calls.busy" @click="accept(c)"><Phone class="size-4" /> Answer</button>
                </div>
            </div>
        </div>

        <!-- In a call -->
        <div v-if="calls.current" class="fixed right-4 bottom-4 z-[70] w-[22rem] max-w-[calc(100vw-2rem)] rounded-2xl bg-gray-900 p-4 text-white shadow-2xl">
            <div class="flex items-center gap-3">
                <Avatar :name="calls.current.contact?.name" :seed="calls.current.contact?.phone" size="size-12" />
                <div class="min-w-0 flex-1">
                    <p class="truncate font-semibold">{{ calls.current.contact?.name }}</p>
                    <p class="flex items-center gap-1.5 text-sm text-gray-300">
                        <Loader2 v-if="calls.current.status === 'connecting'" class="size-3.5 animate-spin" />
                        <template v-if="calls.current.status === 'connecting'">Connecting…</template>
                        <template v-else-if="calls.current.status === 'ringing'">Ringing…</template>
                        <template v-else-if="talk"><span class="size-2 rounded-full bg-brand-400" /> {{ talk }}</template>
                        <template v-else>{{ calls.current.label }}</template>
                    </p>
                    <Link v-if="calls.current.conversation_id" :href="`/admin/chat?conversation=${calls.current.conversation_id}`" class="text-xs text-brand-300 hover:underline">Open chat</Link>
                </div>
            </div>
            <div class="mt-4 flex justify-center gap-4">
                <button :class="['flex size-12 items-center justify-center rounded-full', calls.muted ? 'bg-white text-gray-900' : 'bg-white/10 hover:bg-white/20']" :aria-label="calls.muted ? 'Unmute' : 'Mute'" @click="toggleMute">
                    <component :is="calls.muted ? MicOff : Mic" class="size-5" />
                </button>
                <button class="flex size-12 items-center justify-center rounded-full bg-red-600 hover:bg-red-700" aria-label="Hang up" @click="hangUp"><PhoneOff class="size-5" /></button>
            </div>
        </div>
    </Teleport>
</template>
