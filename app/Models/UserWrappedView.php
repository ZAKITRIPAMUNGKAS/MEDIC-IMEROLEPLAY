<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserWrappedView extends Model
{
    use HasFactory;

    /**
     * Edition prefix stored in session_id so releasing a new Wrapped edition
     * cleanly resets the one-time auto-display for all users without requiring
     * a manual database truncate or schema migration.
     */
    public const EDITION_KEY = 'wrapped_v2:';

    protected $fillable = [
        'user_id',
        'year',
        'viewed_at',
        'session_id',
    ];

    protected $casts = [
        'viewed_at' => 'datetime',
    ];

    /**
     * Get the user that owns the wrapped view.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Check if user has viewed the current Wrapped edition for a specific year
     */
    public static function hasViewed($userId, $year = null): bool
    {
        $year = (int) ($year ?? now()->year);

        return self::where('user_id', $userId)
            ->where('year', $year)
            ->where('session_id', 'like', self::EDITION_KEY . '%')
            ->exists();
    }

    /**
     * Record a wrapped view for the current edition (idempotent per user & year)
     */
    public static function recordView($userId, $year = null, $sessionId = null)
    {
        $year = (int) ($year ?? now()->year);
        $rawSessionId = (string) ($sessionId ?? session()->getId());
        $taggedSessionId = str_starts_with($rawSessionId, self::EDITION_KEY)
            ? $rawSessionId
            : self::EDITION_KEY . $rawSessionId;

        $existing = self::where('user_id', $userId)
            ->where('year', $year)
            ->where('session_id', 'like', self::EDITION_KEY . '%')
            ->first();

        if ($existing) {
            $existing->update([
                'viewed_at' => now(),
                'session_id' => $taggedSessionId,
            ]);
            return $existing;
        }

        return self::create([
            'user_id' => $userId,
            'year' => $year,
            'viewed_at' => now(),
            'session_id' => $taggedSessionId,
        ]);
    }
}
