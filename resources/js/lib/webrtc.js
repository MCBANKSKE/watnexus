// Audio for WhatsApp calls: the browser talks WebRTC directly to Meta.
// Meta does not use trickle ICE, so we wait for all candidates before
// handing the SDP to the server.

let pc = null
let localStream = null
let remoteAudio = null

function audioElement() {
    if (!remoteAudio) {
        remoteAudio = new Audio()
        remoteAudio.autoplay = true
    }
    return remoteAudio
}

async function setup() {
    close()
    if (!navigator.mediaDevices?.getUserMedia) throw new Error('This browser cannot make calls. Use Chrome, Edge, Firefox or Safari over HTTPS.')
    try {
        localStream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } })
    } catch (e) {
        throw new Error('Allow microphone access in your browser to take calls.')
    }
    pc = new RTCPeerConnection({ iceServers: [{ urls: 'stun:stun.l.google.com:19302' }] })
    localStream.getTracks().forEach((t) => pc.addTrack(t, localStream))
    pc.ontrack = (e) => { audioElement().srcObject = e.streams[0]; audioElement().play().catch(() => {}) }
    return pc
}

function gathered(timeout = 2500) {
    return new Promise((resolve) => {
        if (pc.iceGatheringState === 'complete') return resolve()
        const done = () => { pc?.removeEventListener('icegatheringstatechange', check); resolve() }
        const check = () => pc?.iceGatheringState === 'complete' && done()
        pc.addEventListener('icegatheringstatechange', check)
        setTimeout(done, timeout)
    })
}

/** Customer called: build our answer to Meta's offer. */
export async function answer(offerSdp) {
    await setup()
    await pc.setRemoteDescription({ type: 'offer', sdp: offerSdp })
    await pc.setLocalDescription(await pc.createAnswer())
    await gathered()
    return pc.localDescription.sdp
}

/** We call: make an offer for Meta. */
export async function offer() {
    await setup()
    await pc.setLocalDescription(await pc.createOffer({ offerToReceiveAudio: true }))
    await gathered()
    return pc.localDescription.sdp
}

/** Meta's answer to our offer. */
export async function connect(answerSdp) {
    if (pc && pc.signalingState === 'have-local-offer') await pc.setRemoteDescription({ type: 'answer', sdp: answerSdp })
}

export function mute(on) {
    localStream?.getAudioTracks().forEach((t) => { t.enabled = !on })
}

export function close() {
    localStream?.getTracks().forEach((t) => t.stop())
    localStream = null
    pc?.close()
    pc = null
    if (remoteAudio) remoteAudio.srcObject = null
}

// A soft two-tone ring, made in the browser (no sound file).
let ringTimer = null
let ctx = null
export function ring(on) {
    clearInterval(ringTimer)
    ringTimer = null
    if (!on) return
    const beep = () => {
        try {
            ctx = ctx || new (window.AudioContext || window.webkitAudioContext)()
            for (const [i, f] of [[0, 880], [0.25, 660]]) {
                const o = ctx.createOscillator()
                const g = ctx.createGain()
                o.frequency.value = f
                g.gain.setValueAtTime(0.0001, ctx.currentTime + i)
                g.gain.exponentialRampToValueAtTime(0.15, ctx.currentTime + i + 0.02)
                g.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + i + 0.22)
                o.connect(g).connect(ctx.destination)
                o.start(ctx.currentTime + i)
                o.stop(ctx.currentTime + i + 0.25)
            }
        } catch (e) {}
    }
    beep()
    ringTimer = setInterval(beep, 2000)
}
