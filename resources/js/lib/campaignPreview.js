// Campaign previews show customer details for an example customer,
// so "Hi {{contact.first_name}}" reads as "Hi Jane".
export const EXAMPLE_CUSTOMER = 'Jane Wanjiku'
const EXAMPLE = { '{{contact.name}}': 'Jane Wanjiku', '{{contact.first_name}}': 'Jane', '{{contact.phone}}': '+254712345678', '{{contact.email}}': 'jane@example.com' }

export function previewText(body, variables = []) {
    const fill = (v) => Object.entries(EXAMPLE).reduce((s, [k, x]) => s.split(k).join(x), v || '')
    return (body || '').replace(/\{\{\s*(\d+)\s*\}\}/g, (m, n) => fill(variables[n - 1]) || m)
}
