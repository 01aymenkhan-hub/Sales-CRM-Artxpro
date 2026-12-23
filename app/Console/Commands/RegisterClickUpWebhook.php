<?php

namespace App\Console\Commands;

use App\Models\ClickUpConnection;
use App\Services\ClickUpService;
use Illuminate\Console\Command;

class RegisterClickUpWebhook extends Command
{
    protected $signature = 'clickup:register-webhook {--endpoint= : Override public HTTPS webhook endpoint URL}';

    protected $description = 'Automatically register the ClickUp HMAC-SHA256 webhook for the connected ClickUp Workspace';

    public function handle(ClickUpService $clickUpService): int
    {
        $connection = ClickUpConnection::current();
        if (!$connection || !$connection->isConnected()) {
            $this->error('ClickUp is not connected. Authorize ClickUp via OAuth first.');
            return self::FAILURE;
        }

        $endpoint = (string) ($this->option('endpoint') ?: $clickUpService->resolveWebhookEndpointUrl());
        if (!$clickUpService->isPublicHttpsUrl($endpoint)) {
            $this->error("Webhook endpoint must be a public HTTPS URL (resolved: {$endpoint}).");
            return self::FAILURE;
        }

        $this->info("Registering ClickUp webhook for workspace {$connection->workspace_name} ({$connection->workspace_id}) -> {$endpoint}");

        $result = $clickUpService->registerWebhook($connection, $endpoint);
        if (!$result['success']) {
            $this->error($result['message']);
            return self::FAILURE;
        }

        $connection->refresh();
        $this->info("Webhook registered successfully! ID: {$connection->webhook_id} | Secret stored encrypted: " . ($connection->hasRegisteredWebhook() ? 'YES' : 'NO'));

        return self::SUCCESS;
    }
}
