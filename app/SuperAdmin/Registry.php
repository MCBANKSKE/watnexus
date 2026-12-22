<?php

namespace App\SuperAdmin;

class Registry
{
    public const RESOURCES = [
        'companies' => Resources\Companies::class,
        'users' => Resources\Users::class,
        'plans' => Resources\Plans::class,
        'payments' => Resources\Payments::class,
        'whatsapp-accounts' => Resources\WhatsAppAccounts::class,
        'phone-numbers' => Resources\PhoneNumbers::class,
        'templates' => Resources\Templates::class,
        'campaigns' => Resources\Campaigns::class,
        'messages' => Resources\Messages::class,
        'api-keys' => Resources\ApiKeys::class,
        'api-logs' => Resources\ApiLogs::class,
        'webhook-events' => Resources\WebhookEvents::class,
        'otp' => Resources\Otp::class,
    ];

    public static function resolve(string $slug): Resource
    {
        $class = self::RESOURCES[$slug] ?? abort(404);
        $resource = app($class);
        $resource->slug = $slug;

        return $resource;
    }
}
