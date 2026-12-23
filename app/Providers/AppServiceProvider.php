<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Ensure OpenSSL EC key generation (for Web Push VAPID/ECDH) works seamlessly on Windows XAMPP
        if (PHP_OS_FAMILY === 'Windows' && empty(getenv('OPENSSL_CONF'))) {
            foreach ([
                dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'openssl.cnf',
                'C:\\xampp\\php\\extras\\ssl\\openssl.cnf',
                'C:\\xampp\\apache\\conf\\openssl.cnf',
            ] as $candidate) {
                if (is_file($candidate)) {
                    putenv('OPENSSL_CONF=' . $candidate);
                    $_ENV['OPENSSL_CONF'] = $candidate;
                    break;
                }
            }
        }

        // Automatically enforce HTTPS URL generation when served behind an ngrok HTTPS tunnel or HTTPS APP_URL
        $appUrl = (string) config('app.url', '');
        $forwardedProto = strtolower((string) request()->header('X-Forwarded-Proto', ''));

        if (str_starts_with($appUrl, 'https://') || $forwardedProto === 'https') {
            URL::forceScheme('https');
        }
    }
}
