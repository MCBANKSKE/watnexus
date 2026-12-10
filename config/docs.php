<?php

/*
| Documentation pages shown at /docs. Order here is the order in the
| sidebar and in the previous/next links. "file" is relative to the
| project root.
*/
return [
    'Getting started' => [
        'introduction' => ['title' => 'Introduction', 'description' => 'What WatNexus does and the key ideas.', 'file' => 'resources/docs/introduction.md'],
        'getting-started' => ['title' => 'Create your account', 'description' => 'Register, set up your company and find your way around.', 'file' => 'resources/docs/getting-started.md'],
        'whatsapp-costs' => ['title' => 'WhatsApp costs & billing', 'description' => 'Who pays Meta, what is free and how to add a payment method.', 'file' => 'resources/docs/whatsapp-costs.md', 'keywords' => 'price pricing payment card billing 131042 meta fees'],
        'plans-and-payments' => ['title' => 'Plans & M-Pesa payments', 'description' => 'Free trial, plan prices and paying with M-Pesa or Paybill.', 'file' => 'resources/docs/plans-and-payments.md', 'keywords' => 'mpesa m-pesa paybill subscription trial plan invoice account number renew upgrade'],
    ],
    'WhatsApp setup' => [
        'connect-whatsapp' => ['title' => 'Connect WhatsApp', 'description' => 'Link a new number or your WhatsApp Business app.', 'file' => 'resources/docs/connect-whatsapp.md', 'keywords' => 'facebook qr embedded signup coexistence'],
        'phone-numbers' => ['title' => 'Phone numbers', 'description' => 'Add, verify and manage sender numbers.', 'file' => 'resources/docs/phone-numbers.md', 'keywords' => 'verify pin register default quality limit'],
        'templates' => ['title' => 'Message templates', 'description' => 'Create templates and get them approved by Meta.', 'file' => 'resources/docs/templates.md', 'keywords' => 'approval variables authentication marketing utility'],
    ],
    'Messaging' => [
        'contacts' => ['title' => 'Contacts & lists', 'description' => 'Import customers and organise them into lists.', 'file' => 'resources/docs/contacts.md', 'keywords' => 'csv import opt out blocked'],
        'campaigns' => ['title' => 'Bulk campaigns', 'description' => 'Send personalised messages to thousands of customers.', 'file' => 'resources/docs/campaigns.md', 'keywords' => 'bulk broadcast schedule variables'],
        'team' => ['title' => 'Team members', 'description' => 'Invite staff, set roles and see who replied.', 'file' => 'resources/docs/team.md', 'keywords' => 'users invite agent admin staff roles seats permissions who replied sender'],
        'inbox' => ['title' => 'Inbox & replies', 'description' => 'Chat with customers who reply.', 'file' => 'resources/docs/inbox.md', 'keywords' => 'chat conversations reply 24 hour'],
    ],
    'Developers' => [
        'api-keys' => ['title' => 'API keys', 'description' => 'Authenticate your systems.', 'file' => 'resources/docs/api-keys.md', 'keywords' => 'permissions ip rotate'],
        'otp' => ['title' => 'OTP verification', 'description' => 'Send and verify one-time passcodes.', 'file' => 'resources/docs/otp.md', 'keywords' => 'login code 2fa authentication'],
        'sending-messages' => ['title' => 'Sending messages', 'description' => 'Notifications, text and media from your app.', 'file' => 'resources/docs/sending-messages.md', 'keywords' => 'template text media notification'],
        'webhooks' => ['title' => 'Webhooks', 'description' => 'Receive delivery updates and replies.', 'file' => 'resources/docs/webhooks.md', 'keywords' => 'signature events delivered read'],
        'api-reference' => ['title' => 'API reference', 'description' => 'Every endpoint, field and error.', 'file' => 'docs/api-documentation.md', 'keywords' => 'endpoints errors limits'],
    ],
    'Help' => [
        'troubleshooting' => ['title' => 'Troubleshooting & FAQ', 'description' => 'Fix common problems.', 'file' => 'resources/docs/troubleshooting.md', 'keywords' => 'error failed not delivered'],
        'self-hosting' => ['title' => 'Platform setup (self-hosting)', 'description' => 'Run WatNexus and configure your Meta app.', 'file' => 'docs/whatsapp-cloud-setup.md', 'keywords' => 'install env meta app queue scheduler'],
    ],
];
