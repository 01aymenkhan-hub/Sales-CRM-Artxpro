<?php

namespace App\Services;

class NormalizationService
{
    /**
     * Normalize a phone number to standard format: digits with optional leading '+'
     */
    public static function normalizePhone(?string $phone): string
    {
        if (empty($phone)) {
            return '';
        }

        $phone = trim($phone);
        $hasPlus = str_starts_with($phone, '+');
        
        // Remove all non-numeric characters
        $digits = preg_replace('/[^\d]/', '', $phone);

        return $hasPlus ? '+' . $digits : $digits;
    }

    /**
     * Return all normalized phone match variants (with and without leading '+')
     * so numeric Excel cells (15551234567) reliably match E.164 records (+15551234567)
     */
    public static function phoneMatchVariants(?string $phone): array
    {
        $norm = self::normalizePhone($phone);
        if ($norm === '') {
            return [];
        }

        $digitsOnly = ltrim($norm, '+');
        if ($digitsOnly === '') {
            return [];
        }

        return array_values(array_unique([$norm, $digitsOnly, '+' . $digitsOnly]));
    }

    /**
     * Extract normalized base domain from a website URL
     */
    public static function extractDomain(?string $url): string
    {
        if (empty($url)) {
            return '';
        }

        $url = trim($url);

        // Add scheme if missing for parse_url
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'http://' . $url;
        }

        $parsed = parse_url($url, PHP_URL_HOST);
        if (!$parsed) {
            $parsed = $url;
        }

        // Lowercase and remove www.
        $host = strtolower($parsed);
        $host = preg_replace('/^www\./', '', $host);

        return $host;
    }
}
