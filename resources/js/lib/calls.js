import { reactive } from 'vue'
import { http, errorMessage } from './http'
import { toast } from './toast'
import * as rtc from './webrtc'

// Calls this browser sees: ringing ones (anyone can answer) and the one
// this agent is on.
export const calls = reactive({ ringing: [], current: null, muted: false, busy: false, me: null })

const FINISHED = ['ended', 'missed', 'rejected', 'failed']

export function setMe(userId) { calls.me = userId }

/** A call changed (websocket event or poll). */
export function update(call) {
    const ringingIndex = calls.ringing.findIndex((c) => c.id === call.id)

    if (call.direction === 'inbound' && call.status === 'ringing' && !call.answered_by) {
        if (ringingIndex < 0) calls.ringing.push(call)
        else calls.ringing[ringingIndex] = call
    } else if (ringingIndex >= 0) {
        calls.ringing.splice(ringingIndex, 1)
        if (call.answered_by && call.answered_by.id !== calls.me && calls.current?.id !== call.id) toast({ title: `${call.answered_by.name} answered the call`, tone: 'info', timeout: 3000 })
    }

    if (calls.current?.id === call.id) {
        const wasRinging = calls.current.status === 'ringing'
        calls.current = { ...calls.current, ...call }
        if (call.status === 'answered' && wasRinging) calls.current.connectedAt = Date.now()
        if (FINISHED.includes(call.status)) finish(call)
    }

    rtc.ring(calls.ringing.length > 0 && !calls.current)
}

/** Replace the ringing list from a poll. */
export function sync(list) {
    const ids = new Set(list.map((c) => c.id))
    calls.ringing.filter((c) => !ids.has(c.id)).forEach((c) => update({ ...c, status: 'missed' }))
    list.forEach(update)
    if (calls.current && !ids.has(calls.current.id) && calls.current.status !== 'connecting') update({ ...calls.current, status: 'ended' })
}

export async function accept(call) {
    if (calls.current) return toast('Finish your current call first.', 'warning')
    calls.busy = true
    calls.current = { ...call, status: 'connecting' }
    rtc.ring(false)
    try {
        const { data: offer } = await http.get(`/admin/calls/${call.id}/offer`)
        const sdp = await rtc.answer(offer.data.sdp)
        const { data } = await http.post(`/admin/calls/${call.id}/accept`, { sdp })
        calls.current = { ...data.data, connectedAt: Date.now() }
        calls.ringing = calls.ringing.filter((c) => c.id !== call.id)
    } catch (e) {
        rtc.close()
        calls.current = null
        toast({ title: 'Could not answer the call', body: errorMessage(e), tone: 'danger' })
    } finally {
        calls.busy = false
        rtc.ring(calls.ringing.length > 0 && !calls.current)
    }
}

export async function decline(call) {
    calls.ringing = calls.ringing.filter((c) => c.id !== call.id)
    rtc.ring(calls.ringing.length > 0 && !calls.current)
    try { await http.post(`/admin/calls/${call.id}/reject`) } catch (e) {}
}

export async function hangUp() {
    const call = calls.current
    if (!call) return
    finish(call)
    if (call.id) try { await http.post(`/admin/calls/${call.id}/hang-up`) } catch (e) {}
}

/** Call a customer from a chat. */
export async function start(conversationId, contact) {
    if (calls.current) return toast('Finish your current call first.', 'warning')
    calls.busy = true
    calls.current = { id: null, direction: 'outbound', status: 'connecting', contact, label: 'Calling…' }
    try {
        const sdp = await rtc.offer()
        const { data } = await http.post(`/admin/calls/start/${conversationId}`, { sdp })
        calls.current = { ...data.data }
        waitForAnswer(data.data.id)
    } catch (e) {
        rtc.close()
        calls.current = null
        toast({ title: 'Could not start the call', body: errorMessage(e), tone: 'danger' })
    } finally {
        calls.busy = false
    }
}

// Meta's SDP answer comes in by webhook; fetch it as soon as it's there.
async function waitForAnswer(id) {
    for (let i = 0; i < 90 && calls.current?.id === id; i++) {
        try {
            const { data } = await http.get(`/admin/calls/${id}/answer`)
            if (data.data.sdp) {
                await rtc.connect(data.data.sdp)
                update(data.data.call)
                return
            }
            if (FINISHED.includes(data.data.status)) return update(data.data.call)
        } catch (e) {}
        await new Promise((r) => setTimeout(r, 1000))
    }
}

export function toggleMute() {
    calls.muted = !calls.muted
    rtc.mute(calls.muted)
}

function finish(call) {
    rtc.close()
    if (calls.current?.id === call.id || !call.id) {
        const was = calls.current
        calls.current = null
        calls.muted = false
        if (was && was.status !== 'connecting') toast({ title: FINISHED.includes(call.status) ? call.label : 'Call ended', tone: 'info', timeout: 3000 })
    }
}
