import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

let echo = null

// Connect to Reverb when the server has it (VPS). Returns null on hosts
// without websockets; pages then refresh by polling instead.
export function realtime(config) {
    if (echo || !config?.key) return echo
    window.Pusher = Pusher
    echo = new Echo({
        broadcaster: 'reverb',
        key: config.key,
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: config.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/broadcasting/auth',
        auth: { headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content } },
    })
    return echo
}

export function isLive() {
    return echo?.connector?.pusher?.connection?.state === 'connected'
}
