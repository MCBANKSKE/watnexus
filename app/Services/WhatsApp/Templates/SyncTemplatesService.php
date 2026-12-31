<?php

namespace App\Services\WhatsApp\Templates;

use App\Models\MessageTemplate;
use App\Models\Scopes\CompanyScope;
use App\Models\WhatsAppAccount;
use App\Services\WhatsApp\Concerns\InteractsWithWhatsAppApi;

/**
 * Pull all templates from Meta and upsert them into our database.
 */
class SyncTemplatesService
{
    use InteractsWithWhatsAppApi;

    /**
     * Fetch and persist every template under the account's WABA.
     *
     * @return array<int, MessageTemplate>
     */
    public function handle(WhatsAppAccount $account): array
    {
        $saved = [];

        foreach ($this->fetchTemplates($account) as $template) {
            $components = $template['components'] ?? [];
            $byType = collect($components)->keyBy(fn ($c) => strtoupper($c['type'] ?? ''));

            $header = $byType->get('HEADER');

            $model = MessageTemplate::withoutGlobalScope(CompanyScope::class)->firstOrNew([
                'company_id' => $account->company_id,
                'name' => $template['name'],
                'language' => $template['language'] ?? 'en',
            ]);

            $model->fill([
                'category' => $this->normalizeCategory($template['category'] ?? 'utility'),
                'body' => $byType->get('BODY')['text'] ?? '',
                'header' => $header ? array_filter([
                    'type' => strtolower($header['format'] ?? 'text'),
                    'text' => $header['text'] ?? null,
                ]) : null,
                'footer' => $byType->get('FOOTER')['text'] ?? null,
                'buttons' => $byType->get('BUTTONS')['buttons'] ?? null,
                'components' => $components,
                'rejection_reason' => ($template['rejected_reason'] ?? 'NONE') !== 'NONE'
                    ? $template['rejected_reason']
                    : null,
                'synced_at' => now(),
            ]);

            // Remember this account's copy; a company with numbers on two
            // business accounts can have the template on one and not the other.
            $model->recordAccount(
                $account->id,
                isset($template['id']) ? (string) $template['id'] : null,
                $this->normalizeStatus($template['status'] ?? 'pending'),
            );

            $model->save();
            $saved[] = $model;
        }

        return $saved;
    }

    /**
     * Retrieve the full (paginated) template list from Meta.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function fetchTemplates(WhatsAppAccount $account): array
    {
        $url = $this->apiBaseUrl().'/'.$account->business_account_id.'/message_templates';
        $query = [
            'fields' => 'id,name,status,category,language,components,rejected_reason',
            'limit' => 100,
        ];
        $templates = [];

        for ($page = 0; $page < 50 && $url; $page++) {
            $response = $this->authenticatedHttp($account->access_token)->get($url, $query);
            $this->ensureSuccessful($response, 'Unable to retrieve WhatsApp templates');

            $templates = array_merge($templates, $response->json('data', []));

            // The "next" link already contains every query parameter.
            $url = $response->json('paging.next');
            $query = [];
        }

        return $templates;
    }

    protected function normalizeCategory(string $category): string
    {
        $category = strtolower($category);

        return in_array($category, ['authentication', 'utility', 'marketing'], true) ? $category : 'utility';
    }

    /**
     * Map Meta's status to our template status enum.
     */
    protected function normalizeStatus(string $status): string
    {
        return match (strtolower($status)) {
            'approved' => 'approved',
            'rejected' => 'rejected',
            'paused' => 'paused',
            'disabled', 'deleted', 'archived', 'limit_exceeded' => 'disabled',
            default => 'pending',
        };
    }
}
