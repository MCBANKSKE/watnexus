import axios from 'axios'

// JSON calls from the app pages (session cookie + CSRF token).
export const http = axios.create({
    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
    withCredentials: true,
})

http.interceptors.request.use((config) => {
    const token = document.querySelector('meta[name="csrf-token"]')?.content
    if (token) config.headers['X-CSRF-TOKEN'] = token
    return config
})

// The message to show for a failed call.
export function errorMessage(error, fallback = 'Something went wrong. Please try again.') {
    const data = error?.response?.data
    if (data?.errors) return Object.values(data.errors).flat()[0]
    return data?.message || error?.message || fallback
}
