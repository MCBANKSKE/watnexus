<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    use \App\Models\Concerns\BelongsToCompany, HasFactory;

    protected $fillable = [
        'company_id',
        'created_by',
        'name',
        'description',
        'message_template_id',
        'whatsapp_phone_number_id',
        'template_variables',
        'status',
        'scheduled_at',
        'started_at',
        'completed_at',
        'total_recipients',
        'queued_count',
        'sent_count',
        'delivered_count',
        'read_count',
        'failed_count',
        'settings',
        'metadata',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'settings' => 'array',
        'template_variables' => 'array',
        'metadata' => 'array',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function messageTemplate()
    {
        return $this->belongsTo(MessageTemplate::class);
    }

    public function whatsappPhoneNumber()
    {
        return $this->belongsTo(WhatsAppPhoneNumber::class);
    }

    public function contacts()
    {
        return $this->belongsToMany(Contact::class)
            ->withPivot([
                'status',
                'message_id',
                'queued_at',
                'sent_at',
                'delivered_at',
                'read_at',
                'failed_at',
                'error_message',
            ])
            ->withTimestamps();
    }

    public function contactLists()
    {
        return $this->belongsToMany(ContactList::class)
            ->withTimestamps();
    }

    /**
     * Messages sent as part of this campaign.
     */
    public function messages()
    {
        return $this->belongsToMany(Message::class)
            ->withTimestamps();
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isRunning(): bool
    {
        return $this->status === 'running';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isScheduled(): bool
    {
        return $this->status === 'scheduled';
    }

    /**
     * Draft or scheduled campaigns can still be edited and sent.
     */
    public function canBeSent(): bool
    {
        return in_array($this->status, ['draft', 'scheduled'], true);
    }

    public function isPaused(): bool
    {
        return $this->status === 'paused';
    }
}
