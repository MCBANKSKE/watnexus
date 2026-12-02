<?php

namespace App\Services\Account;

use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Services\WhatsApp\Concerns\InteractsWithWhatsAppApi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Permanently delete a user account and, when they are the last member
 * of their company, the company and every record that belongs to it.
 *
 * This is what /data-deletion promises, so it removes data explicitly
 * table by table instead of relying on database cascades (some tables,
 * e.g. webhook events and API logs, only null their company reference).
 */
class AccountDeletionService
{
    use InteractsWithWhatsAppApi;

    /**
     * @return array{companies_deleted: array<int, string>, companies_left: array<int, string>}
     */
    public function delete(User $user): array
    {
        $deleted = [];
        $left = [];

        foreach ($user->companies()->get() as $company) {
            $otherMembers = DB::table('company_user')
                ->where('company_id', $company->id)
                ->where('user_id', '!=', $user->id)
                ->exists();

            if ($otherMembers) {
                // Colleagues keep using the company; only this user leaves.
                $user->companies()->detach($company->id);
                $left[] = $company->name;

                continue;
            }

            $this->disconnectFromMeta($company);
            $this->deleteCompany($company);
            $deleted[] = $company->name;
        }

        DB::transaction(function () use ($user) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->roles()->detach();
            $user->permissions()->detach();
            $user->tokens()->delete();
            $user->delete();
        });

        Log::info('Account deleted', ['user' => $user->id, 'companies_deleted' => count($deleted)]);

        return ['companies_deleted' => $deleted, 'companies_left' => $left];
    }

    /**
     * Remove a company and all of its data.
     */
    public function deleteCompany(Company $company): void
    {
        $id = $company->id;
        $logo = $company->logo;

        DB::transaction(function () use ($id) {
            $ids = fn (string $table) => DB::table($table)->where('company_id', $id)->select('id');

            DB::table('message_statuses')->whereIn('message_id', $ids('messages'))->delete();
            DB::table('campaign_message')->whereIn('campaign_id', $ids('campaigns'))->delete();
            DB::table('campaign_contact')->whereIn('campaign_id', $ids('campaigns'))->delete();
            DB::table('campaign_contact_list')->whereIn('campaign_id', $ids('campaigns'))->delete();
            DB::table('contact_list_contact')->whereIn('contact_list_id', $ids('contact_lists'))->delete();

            foreach ([
                'otp_verifications',
                'usage_records',
                'api_request_logs',
                'webhook_events',
                'messages',
                'conversations',
                'campaigns',
                'contact_lists',
                'contacts',
                'message_templates',
                'api_keys',
                'whatsapp_phone_numbers',
                'whatsapp_accounts',
                'company_subscriptions',
                'company_user',
            ] as $table) {
                DB::table($table)->where('company_id', $id)->delete();
            }

            DB::table('companies')->where('id', $id)->delete();
        });

        if ($logo) {
            Storage::disk('public')->delete($logo);
        }
    }

    /**
     * Stop Meta sending this company's webhooks to us. Best effort: the
     * business keeps its WhatsApp Business Account and numbers at Meta.
     */
    protected function disconnectFromMeta(Company $company): void
    {
        WhatsAppAccount::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $company->id)
            ->get()
            ->each(function (WhatsAppAccount $account) {
                try {
                    if ($account->access_token && $account->business_account_id) {
                        $this->authenticatedHttp($account->access_token)
                            ->delete($this->apiBaseUrl().'/'.$account->business_account_id.'/subscribed_apps');
                    }
                } catch (Throwable $e) {
                    Log::warning('Could not unsubscribe WABA during account deletion', [
                        'account' => $account->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            });
    }
}
