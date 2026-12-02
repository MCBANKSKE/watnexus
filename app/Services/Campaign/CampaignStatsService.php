<?php

namespace App\Services\Campaign;

use App\Models\Campaign;
use App\Models\Message;
use App\Models\Scopes\CompanyScope;
use Illuminate\Support\Facades\DB;

/**
 * Keep campaign counters and per-recipient (campaign_contact) rows in
 * sync with the status of the messages a campaign produced.
 */
class CampaignStatsService
{
    /**
     * Reflect a message's current status onto its campaign(s).
     */
    public function syncForMessage(Message $message): void
    {
        $campaignIds = DB::table('campaign_message')
            ->where('message_id', $message->id)
            ->pluck('campaign_id');

        if ($campaignIds->isEmpty()) {
            return;
        }

        $pivotStatus = $message->status === 'sending' ? 'queued' : $message->status;
        $timestampColumn = match ($pivotStatus) {
            'sent' => 'sent_at',
            'delivered' => 'delivered_at',
            'read' => 'read_at',
            'failed' => 'failed_at',
            default => null,
        };

        $update = [
            'status' => $pivotStatus,
            'message_id' => $message->id,
            'error_message' => $message->error_message,
            'updated_at' => now(),
        ];

        if ($timestampColumn) {
            $update[$timestampColumn] = now();
        }

        DB::table('campaign_contact')
            ->whereIn('campaign_id', $campaignIds)
            ->where('contact_id', $message->contact_id)
            ->update($update);

        Campaign::withoutGlobalScope(CompanyScope::class)
            ->whereKey($campaignIds)
            ->get()
            ->each(fn (Campaign $campaign) => $this->recount($campaign));
    }

    /**
     * Recalculate the campaign's counters from its messages.
     */
    public function recount(Campaign $campaign): Campaign
    {
        $counts = DB::table('campaign_message')
            ->join('messages', 'messages.id', '=', 'campaign_message.message_id')
            ->where('campaign_message.campaign_id', $campaign->id)
            ->groupBy('messages.status')
            ->selectRaw('messages.status as status, count(*) as total')
            ->pluck('total', 'status');

        $get = fn (string ...$statuses) => (int) collect($statuses)->sum(fn ($s) => $counts[$s] ?? 0);

        $campaign->updateQuietly([
            'queued_count' => $get('queued', 'sending'),
            'sent_count' => $get('sent', 'delivered', 'read'),
            'delivered_count' => $get('delivered', 'read'),
            'read_count' => $get('read'),
            'failed_count' => $get('failed'),
        ]);

        return $campaign;
    }
}
