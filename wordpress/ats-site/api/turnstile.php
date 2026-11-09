<?php
declare(strict_types=1);

function ats_lead_config(): array
{
    $path = dirname(__DIR__, 5) . DIRECTORY_SEPARATOR . 'atsru-lead-config.php';
    $config = is_file($path) ? require $path : [];
    return is_array($config) ? $config : [];
}

function ats_turnstile_config(array $config): array
{
    $site = trim((string) (getenv('ATS_TURNSTILE_SITE_KEY') ?: ($config['turnstile_site_key'] ?? '')));
    $secret = trim((string) (getenv('ATS_TURNSTILE_SECRET_KEY') ?: ($config['turnstile_secret_key'] ?? '')));
    $hosts = strtolower((string) (getenv('ATS_TURNSTILE_HOSTNAMES') ?: ($config['turnstile_hostnames'] ?? '')));
    return [
        'enabled' => $site !== '' || $secret !== '' || trim($hosts) !== '',
        'site' => $site,
        'secret' => $secret,
        'hosts' => array_values(array_filter(array_map('trim', explode(',', $hosts)))),
    ];
}

// Return HTTP status; never log secrets, tokens or contact details.
function ats_turnstile_verify(array $config, $token): int
{
    if (!$config['enabled']) {
        return 200;
    }
    if ($config['site'] === '' || $config['secret'] === '' || $config['hosts'] === [] || !function_exists('curl_init')) {
        error_log('ATS Turnstile configuration or PHP cURL is missing.');
        return 503;
    }
    if (!is_string($token) || trim($token) === '' || strlen($token) > 2048) {
        return 422;
    }
    $curl = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    if ($curl === false) {
        return 503;
    }
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['secret' => $config['secret'], 'response' => $token]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    $result = is_string($body) ? json_decode($body, true) : null;
    if ($status !== 200 || !is_array($result) || !isset($result['success'])) {
        return 503;
    }
    if ($result['success'] !== true) {
        $codes = $result['error-codes'] ?? [];
        return is_array($codes) && array_intersect($codes, ['internal-error', 'invalid-input-secret', 'missing-input-secret']) ? 503 : 422;
    }
    if (($result['action'] ?? '') !== 'lead' || !in_array(strtolower((string) ($result['hostname'] ?? '')), $config['hosts'], true)) {
        return 422;
    }
    return 200;
}
