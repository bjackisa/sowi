#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Create a back-office user.
 *   php bin/make-staff.php <username> "<Full Name>" <owner|admin|manager|coordinator|caregiver> [password] [email]
 * A strong password is generated and printed when none is given.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';

$app = Sowi\App::boot();
$username = $argv[1] ?? null;
$name = $argv[2] ?? null;
$role = $argv[3] ?? 'coordinator';
$password = $argv[4] ?? null;
$email = $argv[5] ?? null;
if (!$username || !$name || !in_array($role, ['owner', 'admin', 'manager', 'coordinator', 'caregiver'], true)) {
    fwrite(STDERR, "Usage: php bin/make-staff.php <username> \"<Full Name>\" <owner|admin|manager|coordinator|caregiver> [password] [email]\n");
    exit(1);
}
$password = $password ?: rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'Zk'), '=');
$app->run('INSERT INTO staff_users (id, username, full_name, email, password_hash, role) VALUES (?,?,?,?,?,?)',
    [Sowi\Support\Ids::uuid(), strtolower($username), $name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
echo "Created staff user '$username' ($role).\nPassword: $password\nSign in at /admin\n";
