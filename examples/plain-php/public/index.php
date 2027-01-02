<?php

declare(strict_types=1);

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    $autoload = dirname(__DIR__, 3) . '/vendor/autoload.php';
}
require $autoload;

use GateDock\Docking\MetadataBuilder;
use GateDock\Docking\MetadataServer;
use GateDock\Exception\AssertionException;
use GateDock\GateDock;

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$gd = GateDock::fromEnv();

$metadata = MetadataBuilder::create('PHP SDK Demo')
    ->version('0.1.0')
    ->defaultUIMode('server-rendered')
    ->packages(['php' => PHP_VERSION, 'gatedock/sdk' => \GateDock\Sdk::VERSION])
    ->page([
        'category' => 'Identity',
        'label' => 'SDK Demo',
        'path' => '/',
        'order' => 10,
        'icon' => 'shield-check',
    ])
    ->permission('/Routes/{app-id}')
    ->permission('/Routes/{app-id}/api/whoami')
    ->role('user', 'Demo User', [
        '/Routes/{app-id}',
        '/Routes/{app-id}/api/whoami',
    ]);

if ($path === '/.well-known/gatedock/metadata.json') {
    (new MetadataServer($metadata, $gd->verifier()))->serve();
    return;
}

try {
    $principal = $gd->principal();
} catch (AssertionException) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo '{"error":"unauthorized"}';
    return;
}

if ($path === '/api/whoami') {
    header('Content-Type: application/json');
    echo json_encode($principal?->claims() ?? [], JSON_UNESCAPED_SLASHES);
    return;
}

$embedded = (($_SERVER['HTTP_X_GATEDOCK_EMBEDDED'] ?? '') === '1');
header('Content-Type: text/html; charset=utf-8');
if (!$embedded) {
    echo '<!DOCTYPE html><html><head><title>PHP SDK Demo</title></head><body>';
}
echo '<h1>PHP SDK Demo</h1>';
echo '<p>Signed in as <strong>' . htmlspecialchars($principal?->displayName() ?? '', ENT_QUOTES) . '</strong>';
echo ' (' . htmlspecialchars($principal?->username() ?? '', ENT_QUOTES) . ')</p>';
$principalId = $principal?->id() ?? '';
echo '<p>Principal id (`sub`): ' . htmlspecialchars($principalId !== '' ? $principalId : '(omitted)', ENT_QUOTES) . '</p>';
echo '<p>Caller type (`gd_caller_type`): ' . htmlspecialchars($principal?->callerType() ?? '', ENT_QUOTES) . '</p>';
echo '<p>Request id (`jti`): ' . htmlspecialchars($principal?->requestId() ?? '', ENT_QUOTES) . '</p>';
echo '<p><a href="api/whoami">whoami JSON</a> (raw assertion claims)</p>';
if (!$embedded) {
    echo '</body></html>';
}
