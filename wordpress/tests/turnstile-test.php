<?php
// Run with php -n: fake cURL transport, no network and no mail.
if (extension_loaded('curl')) {
    throw new RuntimeException('Run with php -n, without the cURL extension.');
}
foreach (['CURLOPT_POST', 'CURLOPT_POSTFIELDS', 'CURLOPT_RETURNTRANSFER', 'CURLOPT_CONNECTTIMEOUT', 'CURLOPT_TIMEOUT', 'CURLOPT_SSL_VERIFYPEER', 'CURLOPT_SSL_VERIFYHOST', 'CURLOPT_FOLLOWLOCATION', 'CURLINFO_HTTP_CODE'] as $i => $name) {
    define($name, $i + 1);
}
function curl_init($url) { return new stdClass(); }
function curl_setopt_array($curl, $options) { $GLOBALS['options'] = $options; return true; }
function curl_exec($curl) { return $GLOBALS['body']; }
function curl_getinfo($curl, $key) { return $GLOBALS['http']; }
function curl_close($curl) {}
require dirname(__DIR__) . '/ats-site/api/turnstile.php';
function check($expected, $actual, $label) {
    if ($expected !== $actual) throw new RuntimeException($label . ': ' . var_export($actual, true));
    echo "OK: $label\n";
}
$config = ['enabled' => true, 'site' => 'public', 'secret' => 'private', 'hosts' => ['example.com']];
$http = 200;
$body = json_encode(['success' => true, 'hostname' => 'example.com', 'action' => 'lead']);
check(200, ats_turnstile_verify(array_replace($config, ['enabled' => false]), null), 'disabled');
check(503, ats_turnstile_verify(array_replace($config, ['secret' => '']), 'token'), 'partial config');
foreach ([null, '', ['token'], str_repeat('a', 2049)] as $token) {
    check(422, ats_turnstile_verify($config, $token), 'invalid input');
}
check(200, ats_turnstile_verify($config, 'token'), 'valid token');
check(true, $options[CURLOPT_SSL_VERIFYPEER], 'TLS verification');
check(false, $options[CURLOPT_FOLLOWLOCATION], 'no redirects');
foreach ([['success' => false, 'error-codes' => ['timeout-or-duplicate']], ['success' => true, 'hostname' => 'evil.example', 'action' => 'lead'], ['success' => true, 'hostname' => 'example.com', 'action' => 'other'], ['success' => 'true']] as $result) {
    $body = json_encode($result);
    check(422, ats_turnstile_verify($config, 'token'), 'rejected response');
}
foreach ([false, '<html>error</html>', '{}', '{"success":false,"error-codes":["internal-error"]}', '{"success":false,"error-codes":["invalid-input-secret"]}'] as $response) {
    $body = $response;
    check(503, ats_turnstile_verify($config, 'token'), 'service failure');
}
$http = 500;
check(503, ats_turnstile_verify($config, 'token'), 'HTTP failure');
