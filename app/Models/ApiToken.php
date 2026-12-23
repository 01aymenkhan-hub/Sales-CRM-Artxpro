<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ApiToken extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'token',
        'abilities',
        'last_used_at',
        'expires_at',
    ];

    protected $hidden = [
        'token',
    ];

    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Issue a new personal access token for API clients.
     *
     * @return array{token_model: self, plain_text_token: string}
     */
    public static function issueFor(
        User $user,
        string $name = 'Sales CRM App',
        ?\DateTimeInterface $expiresAt = null,
        array $abilities = ['*']
    ): array {
        $plainSecret = Str::random(48);

        $record = static::create([
            'user_id' => $user->id,
            'name' => mb_substr(trim($name) ?: 'Sales CRM App', 0, 120),
            'token' => hash('sha256', $plainSecret),
            'abilities' => $abilities,
            'expires_at' => $expiresAt,
        ]);

        return [
            'token_model' => $record,
            'plain_text_token' => $record->id . '|' . $plainSecret,
        ];
    }

    /**
     * Resolve and validate a Bearer token string without exposing timing side-channels.
     */
    public static function findValidToken(?string $plainTextToken): ?self
    {
        $raw = trim((string) $plainTextToken);
        if ($raw === '') {
            return null;
        }

        $record = null;
        if (str_contains($raw, '|')) {
            [$idPart, $secretPart] = explode('|', $raw, 2);
            if (!ctype_digit($idPart) || $secretPart === '') {
                return null;
            }
            $candidate = static::with('user.role')->find((int) $idPart);
            if (!$candidate) {
                return null;
            }
            $expectedHash = hash('sha256', $secretPart);
            if (!hash_equals((string) $candidate->token, $expectedHash)) {
                return null;
            }
            $record = $candidate;
        } else {
            $record = static::with('user.role')
                ->where('token', hash('sha256', $raw))
                ->first();
        }

        if (!$record) {
            return null;
        }

        if ($record->expires_at !== null && $record->expires_at->isPast()) {
            return null;
        }

        return $record;
    }
}
