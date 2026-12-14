<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Requests\Api\V1\StoreCampaignRequest;
use App\Models\Campaign;
use App\Models\ContactList;
use App\Services\Campaign\SendCampaignService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Campaigns in the mobile app. Like the web dashboard, only company admins
 * see and run campaigns (enforced by the `mobile.admin` middleware).
 */
class CampaignController extends MobileController
{
    public function index(Request $request)
    {
        $page = Campaign::query()
            ->with(['messageTemplate:id,name', 'whatsappPhoneNumber', 'contactLists:id,name'])
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->latest()
            ->paginate(25, ['*'], 'page', $this->page($request));

        return $this->paginated($page, fn ($c) => static::campaign($c));
    }

    public function show(Campaign $campaign)
    {
        $campaign->load(['messageTemplate', 'whatsappPhoneNumber', 'contactLists:id,name']);

        return ApiResponse::data(array_merge(static::campaign($campaign), [
            'template_body' => $campaign->messageTemplate?->bodyText(),
        ]));
    }

    public function recipients(Request $request, Campaign $campaign)
    {
        $page = $campaign->contacts()
            ->withPivot(['status', 'sent_at', 'delivered_at', 'read_at', 'failed_at', 'error_message'])
            ->orderBy('contacts.id')
            ->paginate(50, ['*'], 'page', $this->page($request));

        return $this->paginated($page, fn ($contact) => array_merge(static::contact($contact), [
            'delivery' => $contact->pivot->status,
            'error' => $contact->pivot->error_message,
        ]));
    }

    /**
     * Lists to send a new campaign to.
     */
    public function lists()
    {
        return ApiResponse::data(
            ContactList::query()->withCount('contacts')->orderBy('name')->get()
                ->map(fn (ContactList $l) => ['id' => $l->id, 'name' => $l->name, 'contacts' => (int) $l->contacts_count])
                ->values()
        );
    }

    /**
     * Create a campaign (draft) and optionally send it right away.
     */
    public function store(StoreCampaignRequest $request, SendCampaignService $sender)
    {
        $data = $request->validated();

        if (empty($data['contact_ids']) && empty($data['contact_list_ids'])) {
            return ApiResponse::error('Choose at least one contact list.', 422, ['contact_list_ids' => ['Choose at least one contact list.']]);
        }

        $campaign = DB::transaction(function () use ($request, $data) {
            $campaign = Campaign::query()->create([
                'company_id' => $this->company($request)->id,
                'created_by' => $request->user()->id,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'message_template_id' => $data['message_template_id'],
                'whatsapp_phone_number_id' => $data['phone_number_id'] ?? null,
                'template_variables' => $data['template_variables'] ?? null,
                'status' => ! empty($data['scheduled_at']) ? 'scheduled' : 'draft',
                'scheduled_at' => $data['scheduled_at'] ?? null,
            ]);

            $campaign->contacts()->attach($data['contact_ids'] ?? []);
            $campaign->contactLists()->attach($data['contact_list_ids'] ?? []);

            return $campaign;
        });

        if ($request->boolean('send_now') && empty($data['scheduled_at'])) {
            return $this->send($campaign, $sender);
        }

        return ApiResponse::data(static::campaign($campaign->load('messageTemplate', 'whatsappPhoneNumber', 'contactLists')), 'Campaign saved as a draft.', 201);
    }

    public function send(Campaign $campaign, SendCampaignService $sender)
    {
        return $this->attempt(
            fn () => static::campaign($sender->handle($campaign)->fresh()->load('messageTemplate', 'whatsappPhoneNumber', 'contactLists')),
            'Campaign is sending.',
            202
        );
    }
}
