export function initials(name) {
    const parts = String(name || '').replace(/^\+/, '').trim().split(/\s+/).filter(Boolean)
    if (!parts.length || /^\d/.test(parts[0])) return '#'
    return (parts[0][0] + (parts[1]?.[0] || '')).toUpperCase()
}

export function hue(seed) {
    let h = 0
    for (const c of String(seed || '')) h = (h * 31 + c.charCodeAt(0)) >>> 0
    return h % 360
}

export function number(n) {
    return new Intl.NumberFormat().format(n ?? 0)
}

export function dateTime(iso) {
    if (!iso) return ''
    return new Date(iso).toLocaleString(undefined, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
}

export function date(iso) {
    if (!iso) return ''
    return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })
}

export function time(iso) {
    if (!iso) return ''
    return new Date(iso).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })
}

// "14:05", "Yesterday", "Mon" or "3 Dec" for chat lists.
export function shortWhen(iso) {
    if (!iso) return ''
    const d = new Date(iso)
    const now = new Date()
    const days = Math.floor((new Date(now.toDateString()) - new Date(d.toDateString())) / 86400000)
    if (days === 0) return time(iso)
    if (days === 1) return 'Yesterday'
    if (days < 7) return d.toLocaleDateString(undefined, { weekday: 'short' })
    return d.toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
}

export function ago(iso) {
    if (!iso) return ''
    const s = Math.round((Date.now() - new Date(iso)) / 1000)
    const units = [[31536000, 'year'], [2592000, 'month'], [86400, 'day'], [3600, 'hour'], [60, 'minute']]
    for (const [sec, unit] of units) if (Math.abs(s) >= sec) return new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' }).format(-Math.round(s / sec), unit)
    return 'just now'
}

export function duration(seconds) {
    const s = Math.max(0, Math.round(seconds || 0))
    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`
}

export function bytes(n) {
    if (!n) return ''
    const u = ['B', 'KB', 'MB', 'GB']
    let i = 0
    while (n >= 1024 && i < u.length - 1) { n /= 1024; i++ }
    return `${n.toFixed(i ? 1 : 0)} ${u[i]}`
}
