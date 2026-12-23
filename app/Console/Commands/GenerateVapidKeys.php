<?php

namespace App\Console\Commands;

use Base64Url\Base64Url;
use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class GenerateVapidKeys extends Command
{
    protected $signature = 'notifications:generate-vapid-keys {--write : Append missing VAPID keys to .env without touching existing credentials}';

    protected $description = 'Generate an ECDSA P-256 VAPID keypair for Browser Web Push notifications';

    public function handle(): int
    {
        $keys = $this->generateKeysSafely();
        $publicKey = $keys['publicKey'];
        $privateKey = $keys['privateKey'];

        $this->info('Generated VAPID keypair for Browser Push Notifications:');
        $this->line('VAPID_PUBLIC_KEY=' . $publicKey);
        $this->line('VAPID_PRIVATE_KEY=(generated; keep secret)');

        if ($this->option('write')) {
            $envPath = base_path('.env');
            if (!file_exists($envPath)) {
                $this->error('.env file not found.');
                return self::FAILURE;
            }

            $content = file_get_contents($envPath);
            $subject = 'mailto:admin@crm.test';

            if (preg_match('/^VAPID_PUBLIC_KEY=.+$/m', $content) && preg_match('/^VAPID_PRIVATE_KEY=.+$/m', $content)) {
                $this->warn('VAPID keys are already configured in .env; nothing overwritten.');
                return self::SUCCESS;
            }

            $block = "\n# Browser Web Push Notifications (VAPID)\n"
                . "VAPID_SUBJECT=\"{$subject}\"\n"
                . "VAPID_PUBLIC_KEY=\"{$publicKey}\"\n"
                . "VAPID_PRIVATE_KEY=\"{$privateKey}\"\n";

            if (preg_match('/^VAPID_PUBLIC_KEY=/m', $content)) {
                $content = preg_replace('/^VAPID_PUBLIC_KEY=.*$/m', "VAPID_PUBLIC_KEY=\"{$publicKey}\"", $content);
                $content = preg_replace('/^VAPID_PRIVATE_KEY=.*$/m', "VAPID_PRIVATE_KEY=\"{$privateKey}\"", $content);
            } else {
                $content = rtrim($content) . "\n" . $block;
            }

            file_put_contents($envPath, $content);
            $this->info('Appended VAPID keys to .env safely without modifying any existing credentials.');
        }

        return self::SUCCESS;
    }

    /**
     * Generate an RFC 8292 P-256 ECDSA VAPID keypair with automatic Windows XAMPP openssl.cnf fallback.
     */
    protected function generateKeysSafely(): array
    {
        try {
            return VAPID::createVapidKeys();
        } catch (\Throwable $e) {
            $configPath = null;
            foreach ([
                getenv('OPENSSL_CONF') ?: '',
                dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'openssl.cnf',
                'C:\\xampp\\php\\extras\\ssl\\openssl.cnf',
                'C:\\xampp\\apache\\conf\\openssl.cnf',
            ] as $candidate) {
                if ($candidate && is_file($candidate)) {
                    $configPath = $candidate;
                    break;
                }
            }

            $options = [
                'curve_name' => 'prime256v1',
                'private_key_type' => OPENSSL_KEYTYPE_EC,
            ];
            if ($configPath) {
                $options['config'] = $configPath;
            }

            $res = openssl_pkey_new($options);
            if (!$res) {
                throw $e;
            }

            $details = openssl_pkey_get_details($res);
            $x = str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT);
            $y = str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
            $d = str_pad($details['ec']['d'], 32, "\0", STR_PAD_LEFT);

            return [
                'publicKey' => Base64Url::encode("\x04" . $x . $y),
                'privateKey' => Base64Url::encode($d),
            ];
        }
    }
}
