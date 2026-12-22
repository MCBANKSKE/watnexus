import { realtime } from './realtime'

// One company channel for the whole app; pages subscribe to what they need.
const handlers = { inbox: new Set(), call: new Set() }
let joined = null

export function joinCompany(config, companyId) {
    if (!companyId || joined === companyId) return !!joined
    const echo = realtime(config)
    if (!echo) return false
    echo.private(`company.${companyId}`)
        .listen('.inbox', (e) => handlers.inbox.forEach((fn) => fn(e)))
        .listen('.call', (e) => handlers.call.forEach((fn) => fn(e)))
    joined = companyId
    return true
}

export function on(kind, fn) {
    handlers[kind].add(fn)
    return () => handlers[kind].delete(fn)
}

export function emit(kind, payload) {
    handlers[kind].forEach((fn) => fn(payload))
}
