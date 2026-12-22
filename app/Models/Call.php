<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A WhatsApp voice call between a customer and the business, answered or
 * placed from the browser (WhatsApp Business Calling API + WebRTC).
 */
class Call extends Model
{
    use \App\Models\Concerns\BelongsToCompany;

    public const LIVE = ['ringing', 'answered'];

    protected $fillable = [
        'company_id', 'whatsapp_phone_number_id', 'contact_id', 'conversation_id', 'wa_call_id', 'direction', 'status',
        'offer_sdp', 'answer_sdp', 'answered_by', 'started_by', 'answered_at', 'ended_at', 'duration', 'error', 'metadata',
    ];

    protected $hidden = ['offer_sdp', 'answer_sdp'];

    protected $casts = [
        'answered_at' => 'datetime',
        'ended_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function contact()
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    public function whatsappPhoneNumber()
    {
        return $this->belongsTo(WhatsAppPhoneNumber::class);
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function answeredBy()
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    public function startedBy()
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function isLive(): bool
    {
        return in_array($this->status, self::LIVE, true);
    }

    /** "Missed call", "Outgoing call · 3:05" … */
    public function label(): string
    {
        $time = $this->duration ? ' · '.gmdate($this->duration >= 3600 ? 'G:i:s' : 'i:s', $this->duration) : '';

        return match ($this->status) {
            'missed' => 'Missed voice call',
            'rejected' => $this->direction === 'inbound' ? 'Declined voice call' : 'Call not answered',
            'failed' => 'Call failed',
            'ringing' => $this->direction === 'inbound' ? 'Incoming voice call…' : 'Calling…',
            'answered' => 'Call in progress',
            default => ($this->direction === 'inbound' ? 'Incoming' : 'Outgoing').' voice call'.$time,
        };
    }

    /** What browsers get (no SDP). */
    public function summary(): array
    {
        $this->loadMissing(['contact', 'whatsappPhoneNumber', 'answeredBy:id,name', 'startedBy:id,name']);
        $contact = $this->contact;

        return [
            'id' => $this->id,
            'direction' => $this->direction,
            'status' => $this->status,
            'label' => $this->label(),
            'conversation_id' => $this->conversation_id,
            'contact' => $contact ? [
                'id' => $contact->id,
                'name' => $contact->name ?: ($contact->whatsapp_name ?: '+'.$contact->phone),
                'phone' => '+'.$contact->phone,
            ] : null,
            'number' => $this->whatsappPhoneNumber?->display_name ?: $this->whatsappPhoneNumber?->phone_number,
            'answered_by' => $this->answeredBy?->only('id', 'name'),
            'started_by' => $this->startedBy?->only('id', 'name'),
            'duration' => $this->duration,
            'error' => $this->error,
            'created_at' => $this->created_at?->toIso8601String(),
            'answered_at' => $this->answered_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
        ];
    }
}
