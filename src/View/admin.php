<?php
declare(strict_types=1);

/** Back-office chrome. */

function admin_scopes(array $staff): array
{
    return \Sowi\Middleware\Auth::ROLE_SCOPES[$staff['role']] ?? [];
}

function admin_can(array $staff, string $scope): bool
{
    $scopes = admin_scopes($staff);
    if (in_array('*', $scopes, true)) {
        return true;
    }
    if (in_array($scope, $scopes, true)) {
        return true;
    }
    [$resource] = explode(':', $scope);
    return in_array($resource . ':*', $scopes, true) || in_array('*:read', $scopes, true) && str_ends_with($scope, ':read');
}

function admin_nav(array $staff): array
{
    return [
        'Care' => [
            ['/admin', 'Dashboard', 'squares-four', 'reports:read'],
            ['/admin/bookings', 'Bookings', 'calendar-check', 'bookings:read'],
            ['/admin/clients', 'Clients', 'users-three', 'clients:read'],
            ['/admin/caregivers', 'Caregivers', 'user-focus', 'caregivers:read'],
            ['/admin/services', 'Services', 'hand-heart', 'services:read'],
        ],
        'Money' => [
            ['/admin/invoices', 'Invoices', 'receipt', 'invoices:read'],
            ['/admin/payments', 'Payments', 'credit-card', 'payments:read'],
            ['/admin/settlements', 'Commission', 'chart-line-up', 'reports:read'],
            ['/admin/tax', 'Tax report', 'percent', 'reports:read'],
        ],
        'System' => [
            ['/admin/documents', 'Documents', 'file-text', 'documents:write'],
            ['/admin/messages', 'Messages', 'chat-circle-dots', 'clients:read'],
            ['/admin/settings', 'Settings', 'gear-six', 'settings:read'],
            ['/admin/integrations', 'API &amp; webhooks', 'plugs-connected', 'settings:read'],
            ['/admin/resources', 'Data', 'database', 'reports:read'],
        ],
    ];
}

function admin_head(string $title, string $active, array $staff, string $subtitle = ''): void
{
    $nav = admin_nav($staff);
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, minimum-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<title><?= e($title) ?> · SOWI Admin</title>
<meta name="robots" content="noindex">
<link rel="icon" href="<?= e(asset('img/brand/favicon.png')) ?>" type="image/png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600&family=Manrope:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
<link href="<?= e(asset('vendor/phosphor/regular.css')) ?>" rel="stylesheet">
<link href="<?= e(asset('vendor/phosphor/fill.css')) ?>" rel="stylesheet">
<link href="<?= e(asset('css/sowi.css')) ?>" rel="stylesheet">
<script>window.SOWI_ADMIN=<?= json_encode(['base' => url('/admin'), 'api' => url('api/v1'), 'role' => $staff['role']], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
</head>
<body class="admin-body">
<div class="admin-shell">
  <aside class="admin-side" data-admin-side>
    <a class="admin-brand" href="<?= e(url('/admin')) ?>"><?= brand_logo() ?></a>
    <nav class="admin-nav">
      <?php foreach ($nav as $group => $items): ?>
      <span class="nav-group"><?= e($group) ?></span>
      <?php foreach ($items as [$href, $label, $icon, $scope]): if (!admin_can($staff, $scope)) continue; ?>
      <a class="<?= $active === $href ? 'is-active' : '' ?>" href="<?= e(url($href)) ?>"><?= ph($icon) ?><span><?= $label ?></span></a>
      <?php endforeach; endforeach; ?>
    </nav>
    <div class="admin-side-foot">
      <a href="<?= e(url('/')) ?>" target="_blank"><?= ph('arrow-square-out') ?> View site</a>
      <form method="post" action="<?= e(url('/admin/logout')) ?>"><input type="hidden" name="action" value="logout"><button type="submit"><?= ph('sign-out') ?> Sign out</button></form>
    </div>
  </aside>
  <div class="admin-main">
    <header class="admin-top">
      <button class="icon-btn admin-burger" type="button" data-admin-burger aria-label="Menu"><?= ph('list') ?></button>
      <div class="admin-title"><h1><?= e($title) ?></h1><?php if ($subtitle): ?><span><?= e($subtitle) ?></span><?php endif; ?></div>
      <div class="admin-top-actions">
        <span class="admin-mode <?= \Sowi\Service\StripeGateway::mode() === 'test' ? 'is-test' : '' ?>"><?= \Sowi\Service\StripeGateway::mode() === 'test' ? 'Test mode' : 'Live' ?></span>
        <a class="admin-user" href="<?= e(url('/admin/settings')) ?>"><span class="avatar"><?= e(initials((string) $staff['full_name'])) ?></span><span><b><?= e($staff['full_name']) ?></b><small><?= e(ucfirst((string) $staff['role'])) ?></small></span></a>
      </div>
    </header>
    <div class="admin-content"><?php
}

function admin_foot(): void
{
    ?></div></div></div>
<script src="<?= e(asset('js/sowi.js')) ?>" defer></script>
</body></html><?php
}

function admin_login_page(string $error = ''): void
{
    ?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, minimum-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover"><title>Sign in · SOWI Admin</title><meta name="robots" content="noindex">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="<?= e(asset('vendor/phosphor/regular.css')) ?>" rel="stylesheet">
<link href="<?= e(asset('css/sowi.css')) ?>" rel="stylesheet"></head>
<body class="admin-login-body">
<div class="admin-login">
  <a class="admin-login-brand" href="<?= e(url('/')) ?>"><?= brand_logo() ?></a>
  <div class="admin-login-card">
    <span class="eyebrow">Back office</span>
    <h1>Sign in</h1>
    <?php if ($error !== ''): ?><div class="notice error"><?= ph('warning-circle') ?> <?= e($error) ?></div><?php endif; ?>
    <form method="post" action="<?= e(url('/admin/login')) ?>" class="form">
      <input type="hidden" name="action" value="login">
      <div class="field"><label for="username">Username</label><input id="username" name="username" autocomplete="username" required autofocus></div>
      <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
      <button class="btn btn-lg btn-block" type="submit">Sign in</button>
    </form>
    <a class="admin-login-back" href="<?= e(url('/')) ?>"><?= ph('arrow-left') ?> Back to site</a>
  </div>
</div>
</body></html><?php
}

function admin_status(string $status): string
{
    return '<span class="status-badge status-' . e($status) . '">' . e(ucfirst(str_replace('_', ' ', $status))) . '</span>';
}

function admin_empty(string $icon, string $text): string
{
    return '<div class="empty-state">' . ph($icon) . '<p>' . e($text) . '</p></div>';
}
