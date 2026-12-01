<?php

namespace App\Services\WhatsApp\Authentication;

use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Models\WhatsAppAccount;
use Illuminate\Support\Facades\DB;

/**
 * Connect (or update) a WhatsApp Business Account for a company.
 */
class ConnectWhatsAppService
{
    /**
     * Store a connected WhatsApp Business Account.
     */
    public function handle(
        Company $company,
        string $businessAccountId,
        string $accessToken,
        ?string $name = null,
        ?string $tokenExpiresAt = null,
        array $metadata = [],
        string $connectionMethod = WhatsAppAccount::METHOD_MANUAL,
    ): WhatsAppAccount {
        return DB::transaction(function () use (
            $company,
            $businessAccountId,
            $accessToken,
            $name,
            $tokenExpiresAt,
            $metadata,
            $connectionMethod
        ): WhatsAppAccount {
            return WhatsAppAccount::withoutGlobalScope(CompanyScope::class)->updateOrCreate(
                [
                    'company_id' => $company->id,
                    'business_account_id' => $businessAccountId,
                ],
                [
                    'name' => $name,
                    'status' => 'connected',
                    'connection_method' => $connectionMethod,
                    'access_token' => $accessToken,
                    'token_expires_at' => $tokenExpiresAt,
                    'metadata' => $metadata,
                ]
            );
        });
    }

    /**
     * Mark an account (and its numbers) as disconnected.
     */
    public function disconnect(WhatsAppAccount $account): bool
    {
        $account->update([
            'status' => 'disconnected',
        ]);

        $account->phoneNumbers()->update([
            'status' => 'disconnected',
            'is_default' => false,
        ]);

        return true;
    }
}
