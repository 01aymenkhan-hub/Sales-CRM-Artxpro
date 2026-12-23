<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CallingBoardColumn extends Model
{
    use HasFactory;

    public const SYSTEM_NEW_LEADS = 'new_leads';
    public const SYSTEM_INTERESTED = 'interested';
    public const SYSTEM_NOT_INTERESTED = 'not_interested';
    public const SYSTEM_CALL_FAILED = 'call_failed';
    public const SYSTEM_VM = 'vm';
    public const SYSTEM_EMAIL = 'email';
    public const SYSTEM_SEND_PROPOSAL = 'send_proposal';
    public const SYSTEM_BOOK_MEETING = 'book_meeting';

    public const DEFAULT_COLUMNS = [
        ['name' => 'New Leads', 'slug' => 'new-leads', 'system_key' => self::SYSTEM_NEW_LEADS, 'color' => 'slate', 'sort_order' => 1],
        ['name' => 'Interested', 'slug' => 'interested', 'system_key' => self::SYSTEM_INTERESTED, 'color' => 'teal', 'sort_order' => 2],
        ['name' => 'Not Interested', 'slug' => 'not-interested', 'system_key' => self::SYSTEM_NOT_INTERESTED, 'color' => 'rose', 'sort_order' => 3],
        ['name' => 'Call Failed', 'slug' => 'call-failed', 'system_key' => self::SYSTEM_CALL_FAILED, 'color' => 'amber', 'sort_order' => 4],
        ['name' => 'VM', 'slug' => 'vm', 'system_key' => self::SYSTEM_VM, 'color' => 'purple', 'sort_order' => 5],
        ['name' => 'Email', 'slug' => 'email', 'system_key' => self::SYSTEM_EMAIL, 'color' => 'sky', 'sort_order' => 6],
        ['name' => 'Send Proposal', 'slug' => 'send-proposal', 'system_key' => self::SYSTEM_SEND_PROPOSAL, 'color' => 'indigo', 'sort_order' => 7],
        ['name' => 'Book Meeting', 'slug' => 'book-meeting', 'system_key' => self::SYSTEM_BOOK_MEETING, 'color' => 'emerald', 'sort_order' => 8],
    ];

    public const COLOR_OPTIONS = ['slate', 'blue', 'teal', 'emerald', 'amber', 'rose', 'purple', 'indigo', 'sky'];

    protected $fillable = [
        'name',
        'slug',
        'system_key',
        'color',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'calling_column_id');
    }

    public function isNewLeads(): bool
    {
        return $this->system_key === self::SYSTEM_NEW_LEADS;
    }

    public function isInterested(): bool
    {
        return $this->system_key === self::SYSTEM_INTERESTED;
    }

    public function isNotInterested(): bool
    {
        return $this->system_key === self::SYSTEM_NOT_INTERESTED;
    }

    public function isBookMeeting(): bool
    {
        return $this->system_key === self::SYSTEM_BOOK_MEETING;
    }

    /**
     * Return all ordered columns, ensuring default columns exist if table is empty.
     */
    public static function ordered(): Collection
    {
        $cols = self::orderBy('sort_order')->orderBy('id')->get();
        if ($cols->isEmpty()) {
            foreach (self::DEFAULT_COLUMNS as $def) {
                self::firstOrCreate(['system_key' => $def['system_key']], $def);
            }
            $cols = self::orderBy('sort_order')->orderBy('id')->get();
        }
        return $cols;
    }

    public static function findBySystemKey(string $key): ?self
    {
        return self::where('system_key', $key)->first();
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'column';
        $slug = $base;
        $suffix = 2;
        while (self::where('slug', $slug)->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $suffix++;
        }
        return $slug;
    }
}
