<?php

// Dev-only webhook receiver: logs incoming notifications (with signature
// verification) to var/webhooks-inbox.log and answers 200.
// Run: php -S 127.0.0.1:9999 bin/dev/webhook-receiver.php

require __DIR__.'/../../vendor/autoload.php';

use App\Webhooks\Signature;

$secret = getenv('GATEWAY_WEBHOOK_SECRET') ?: 'local';
$raw = file_get_contents('php://input') ?: '';
$signatureKey = null;
foreach ($_SERVER as $key => $value) {
    if (str_starts_with($key, 'HTTP_') && str_ends_with(strtolower($key), 'signature')) {
        $signatureKey = $key;
        $header = $value;
        break;
    }
}
$header = (string) ($header ?? '');

$payload = json_decode($raw, true) ?: [];
$type = $payload['type'] ?? 'unknown';
$verified = $header !== '' ? Signature::verify($header, $raw, $secret) : false;

$line = \sprintf(
    "[%s] %s %s | type=%s | signature=%s | %s\n",
    (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
    $_SERVER['REQUEST_METHOD'],
    $_SERVER['REQUEST_URI'],
    $type,
    $header !== '' ? 'present' : 'MISSING',
    $header !== '' ? (\is_bool($verified) ? ($verified ? 'VALID' : 'INVALID') : 'n/a') : 'no header',
);

file_put_contents(__DIR__.'/../../var/webhooks-inbox.log', $line, FILE_APPEND);
if (PHP_SAPI === 'cli' && defined('STDOUT')) {
    fwrite(STDOUT, $line);
}

http_response_code(200);
header('Content-Type: application/json');
echo json_encode(['received' => true, 'type' => $type]);
