#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Issue an API key for another Jackisa system.
 *   php bin/make-api-key.php "<name>" "<scope,scope,...>"
 * Scopes: "*" (everything) or "<resource>:read" / "<resource>:write".
 * The secret is shown once, store it in the calling system.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';

$app = Sowi\App::boot();
$name = $argv[1] ?? '';
$scopes = array_values(array_filter(array_map('trim', explode(',', $argv[2] ?? ''))));
if ($name === '' || !$scopes) {
    fwrite(STDERR, "Usage: php bin/make-api-key.php \"<name>\" \"<scope,scope>\"\n");
    exit(1);
}
$keyId = 'sw_' . bin2hex(random_bytes(8));
$secret = 'ss_' . bin2hex(random_bytes(24));
$app->run('INSERT INTO api_keys (id, key_id, name, secret_hash, scopes) VALUES (?,?,?,?,?)',
    [Sowi\Support\Ids::uuid(), $keyId, $name, password_hash($secret, PASSWORD_DEFAULT), json_encode($scopes)]);
echo "API key created for '$name'\n  X-Api-Key:    $keyId\n  X-Api-Secret: $secret\n  Scopes:       " . implode(', ', $scopes) . "\n";
