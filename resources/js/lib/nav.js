import {
    LayoutDashboard, MessagesSquare, Users, ListChecks, Megaphone, FileText, History, Phone, Smartphone, Building2,
    Link2, UserPlus, CreditCard, KeyRound, UserCircle, PhoneCall, Activity, ShieldCheck, Webhook, Receipt, Package,
    MessageSquare, ScrollText, Gauge,
} from 'lucide-vue-next'

// Sidebar of the company dashboard. `admin: true` items are hidden from agents.
export const adminNav = [
    { items: [
        { label: 'Dashboard', href: '/admin', icon: LayoutDashboard, exact: true },
        { label: 'Chat', href: '/admin/chat', icon: MessagesSquare, badge: 'chat' },
        { label: 'Calls', href: '/admin/calls', icon: PhoneCall },
    ] },
    { label: 'Customers', items: [
        { label: 'Contacts', href: '/admin/contacts', icon: Users },
        { label: 'Contact lists', href: '/admin/contact-lists', icon: ListChecks },
    ] },
    { label: 'Messaging', items: [
        { label: 'Bulk campaigns', href: '/admin/campaigns', icon: Megaphone, admin: true },
        { label: 'Message templates', href: '/admin/templates', icon: FileText, admin: true },
        { label: 'Conversation history', href: '/admin/conversations', icon: History },
    ] },
    { label: 'WhatsApp', items: [
        { label: 'Phone numbers', href: '/admin/phone-numbers', icon: Phone, admin: true },
        { label: 'Business profile', href: '/admin/business-profile', icon: Building2, admin: true },
        { label: 'WhatsApp accounts', href: '/admin/whatsapp-accounts', icon: Smartphone, admin: true },
        { label: 'Connect WhatsApp', href: '/whatsapp/connect', icon: Link2, admin: true, external: true },
    ] },
    { label: 'Settings', items: [
        { label: 'Team', href: '/admin/team', icon: UserPlus, admin: true },
        { label: 'Plan & billing', href: '/admin/billing', icon: CreditCard, admin: true },
        { label: 'API keys', href: '/admin/api-keys', icon: KeyRound, admin: true },
        { label: 'Account settings', href: '/admin/account', icon: UserCircle },
    ] },
]

export const superAdminNav = [
    { items: [
        { label: 'Overview', href: '/super-admin', icon: Gauge, exact: true },
        { label: 'System health', href: '/super-admin/health', icon: Activity },
    ] },
    { label: 'Customers', items: [
        { label: 'Companies', href: '/super-admin/companies', icon: Building2 },
        { label: 'Users', href: '/super-admin/users', icon: Users },
    ] },
    { label: 'Billing', items: [
        { label: 'Plans', href: '/super-admin/plans', icon: Package },
        { label: 'Payments', href: '/super-admin/payments', icon: Receipt },
    ] },
    { label: 'WhatsApp', items: [
        { label: 'WhatsApp accounts', href: '/super-admin/whatsapp-accounts', icon: Smartphone },
        { label: 'Phone numbers', href: '/super-admin/phone-numbers', icon: Phone },
        { label: 'Templates', href: '/super-admin/templates', icon: FileText },
        { label: 'Campaigns', href: '/super-admin/campaigns', icon: Megaphone },
        { label: 'Messages', href: '/super-admin/messages', icon: MessageSquare },
    ] },
    { label: 'Developers', items: [
        { label: 'API keys', href: '/super-admin/api-keys', icon: KeyRound },
        { label: 'API request logs', href: '/super-admin/api-logs', icon: ScrollText },
        { label: 'Webhook events', href: '/super-admin/webhook-events', icon: Webhook },
        { label: 'OTP verifications', href: '/super-admin/otp', icon: ShieldCheck },
    ] },
]
