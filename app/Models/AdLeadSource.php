<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AdLeadSource extends Model
{
    use HasFactory;

    public const PROVIDERS = [
        'meta_ads' => 'Meta Lead Ads (Facebook & Instagram)',
        'google_ads' => 'Google Ads Lead Form',
        'generic_webhook' => 'Website / External Webhook',
    ];

    protected $fillable = [
        'provider',
        'display_name',
        'is_active',
        'auto_distribute_mode',
        'webhook_secret',
        'verify_token',
        'access_token',
        'config',
        'leads_received_count',
        'last_received_at',
    ];

    protected $hidden = [
        'webhook_secret',
        'access_token',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'webhook_secret' => 'encrypted',
        'access_token' => 'encrypted',
        'config' => 'array',
        'leads_received_count' => 'integer',
        'last_received_at' => 'datetime',
    ];
}
