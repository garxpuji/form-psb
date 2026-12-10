<?php

declare(strict_types=1);

namespace App\Support;

class SsrfHostValidator
{
    public static function isBlockedIp(string $ip): bool
    {
        $normalized = strtolower(trim($ip, " \t\n\r\0\x0B[]"));

        if ($normalized === '' || in_array($normalized, ['0.0.0.0', '::1', '::'], true)) {
            return true;
        }

        if (
            str_starts_with($normalized, '127.')
            || str_starts_with($normalized, '169.254.')
            || str_starts_with($normalized, '0.')
            || str_starts_with($normalized, 'fe80:')
            || str_starts_with($normalized, '::ffff:127.')
            || str_starts_with($normalized, '::ffff:169.254.')
        ) {
            return true;
        }

        return false;
    }

    /**
     * Validate a hostname or IP against loopback and cloud metadata targets.
     * Returns an Indonesian error message when blocked, or null when safe.
     */
    public static function validateHost(string $rawHost, string $label = 'Host', bool $checkDnsInProduction = true): ?string
    {
        $host = strtolower(trim($rawHost));
        $unbracketed = trim($host, '[]');

        if ($unbracketed === '' || in_array($unbracketed, ['localhost', '0.0.0.0', '::1', '::'], true)) {
            return "{$label} tidak boleh mengarah ke alamat loopback atau lokal server.";
        }

        if (filter_var($unbracketed, FILTER_VALIDATE_IP) !== false) {
            if (self::isBlockedIp($unbracketed)) {
                return 'Alamat IP loopback (127.0.0.0/8) atau link-local metadata (169.254.0.0/16) tidak diizinkan.';
            }

            return null;
        }

        if (preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $unbracketed) !== 1) {
            return "Masukkan domain (FQDN) atau alamat IP {$label} yang valid.";
        }

        // Resolve DNS in production to catch domains pointing at loopback or link-local metadata.
        if ($checkDnsInProduction && app()->environment('production')) {
            $records = @dns_get_record($unbracketed, DNS_A | DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $record) {
                    $resolvedIp = (string) ($record['ip'] ?? $record['ipv6'] ?? '');
                    if ($resolvedIp !== '' && self::isBlockedIp($resolvedIp)) {
                        return "Domain {$label} mengarah ke alamat IP loopback atau link-local yang diblokir.";
                    }
                }
            }
        }

        return null;
    }
}
