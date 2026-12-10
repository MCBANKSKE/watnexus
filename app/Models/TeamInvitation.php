<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An emailed invitation to join a company's team. Deliberately not
 * company-scoped: the accept page is opened by people who aren't signed in.
 */
class TeamInvitation extends Model
{
    protected $fillable = [
        'company_id', 'email', 'name', 'role', 'token_hash', 'invited_by',
        'expires_at', 'accepted_at', 'accepted_user_id',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public static function findByToken(?string $token): ?self
    {
        return $token ? static::query()->where('token_hash', hash('sha256', $token))->first() : null;
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('accepted_at')->where('expires_at', '>', now());
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isFuture();
    }
}
