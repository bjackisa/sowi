<?php
declare(strict_types=1);

use Sowi\App;
use Sowi\Http\Request;
use Sowi\Middleware\Auth;
use Sowi\Service\CatalogService;
use Sowi\Service\Settings;

/** Page bootstrap shared by every server-rendered page. */
function page_boot(): void
{
    App::boot();
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
        session_start();
    }
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: SAMEORIGIN');
    try {
        $path = substr((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), 0, 190);
        if (!preg_match('#^/(assets|api|admin)#', $path)) {
            App::instance()->run('INSERT INTO page_views (path, referrer, user_agent, ip_hash) VALUES (?,?,?,?)', [
                $path,
                substr((string) ($_SERVER['HTTP_REFERER'] ?? ''), 0, 255),
                substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . date('Y-m-d')),
            ]);
        }
    } catch (\Throwable $e) {
        if (App::instance()->debug()) {
            App::instance()->log('warn', 'page view failed', ['error' => $e->getMessage()]);
        }
    }
}

function current_customer(): ?array
{
    static $c = false;
    if ($c === false) {
        $c = Auth::customer(Request::fromGlobals(), true);
    }
    return $c ?: null;
}

function brand_logo(bool $text = true): string
{
    if ($text) {
        return '<img src="' . e(brand_logo_url()) . '" alt="SOWI Home Care" class="logo-img" width="196" height="54">';
    }
    return '<img src="' . e(brand_mark_url()) . '" alt="" class="logo-mark" width="42" height="42">';
}

function nav_active(string $needle): string
{
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    return str_starts_with($path, $needle) ? 'is-active' : '';
}

/**
 * @param array{title?:string,description?:string,page?:string,body_class?:string,image?:string,minimal?:bool,canonical?:string,jsonld?:list<array>} $o
 */
function layout_head(array $o = []): void
{
    $title = isset($o['title']) ? $o['title'] . ' | SOWI Home Care' : 'SOWI Home Care | Compassionate in-home care in the East Bay';
    $desc = $o['description'] ?? 'Compassionate, personalized in-home care across Alameda and Contra Costa counties. Personal care, companion care, dementia care, 24-hour care and hospital-to-home support.';
    $page = $o['page'] ?? 'page';
    $customer = current_customer();
    $user = $customer['user'] ?? null;
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, minimum-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<meta name="theme-color" content="#b20000">
<?php $seoImage = trim((string) ($o['image'] ?? 'assets/img/photos/hero-care.jpg')); ?>
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:image" content="<?= e(absolute_url($seoImage)) ?>">
<meta property="og:type" content="website">
<meta name="twitter:card" content="summary_large_image">
<?php if (!empty($o['canonical'])): ?><link rel="canonical" href="<?= e(absolute_url($o['canonical'])) ?>"><?php endif; ?>
<link rel="icon" href="<?= e(asset('img/brand/favicon.png')) ?>" type="image/png">
<link rel="apple-touch-icon" href="<?= e(asset('img/brand/logo-180.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,400;0,9..144,500;0,9..144,600;1,9..144,400&family=Manrope:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
<link href="<?= e(asset('vendor/phosphor/regular.css')) ?>" rel="stylesheet">
<link href="<?= e(asset('vendor/phosphor/fill.css')) ?>" rel="stylesheet">
<link href="<?= e(asset('css/sowi.css')) ?>" rel="stylesheet">
<script>window.SOWI=<?= json_encode([
    'base' => rtrim((string) config('app.base_path', ''), '/'),
    'api' => url('api/v1'),
    'signedIn' => $customer !== null && $customer['kind'] === 'session',
    'user' => $user ? ['full_name' => $user['full_name'], 'email' => $user['email'], 'phone' => $user['phone']] : null,
    'page' => $page,
], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<?= $o['head'] ?? '' ?>
</head>
<body class="page-<?= e($page) ?> <?= e($o['body_class'] ?? '') ?>">
<a class="skip-link" href="#main">Skip to content</a>
<?php if (empty($o['minimal'])) { site_header($user); } ?>
<?php
}

function site_header(?array $user): void
{
    ?><header class="site-head" data-head>
  <div class="wrap head-row">
    <button class="icon-btn burger" type="button" data-menu-open aria-label="Open menu"><?= ph('list') ?></button>
    <a class="brand" href="<?= e(url('/')) ?>" aria-label="SOWI Home Care home"><?= brand_logo() ?></a>
    <nav class="main-nav" aria-label="Main">
      <a class="<?= nav_active('/services') ?>" href="<?= e(url('/services')) ?>">Services</a>
      <a class="<?= nav_active('/service-areas') ?>" href="<?= e(url('/service-areas')) ?>">Service areas</a>
      <a class="<?= nav_active('/how-it-works') ?>" href="<?= e(url('/how-it-works')) ?>">How it works</a>
      <a class="<?= nav_active('/about') ?>" href="<?= e(url('/about')) ?>">About</a>
      <a class="<?= nav_active('/faqs') ?>" href="<?= e(url('/faqs')) ?>">FAQs</a>
    </nav>
    <div class="head-actions">
      <a class="head-call" href="<?= e(tel_link()) ?>"><?= ph('phone') ?><span><?= e(pretty_phone()) ?></span></a>
      <a class="btn btn-sm" href="<?= e(url('/book')) ?>">Book care</a>
      <a class="icon-btn account" href="<?= e(url($user ? '/account' : '/login')) ?>" aria-label="<?= $user ? 'My account' : 'Sign in' ?>"><?php if ($user): ?><span class="avatar"><?= e(initials($user['full_name'])) ?></span><?php else: ?><?= ph('user-circle') ?><?php endif; ?></a>
    </div>
  </div>
</header>

<div class="menu-sheet" data-menu aria-hidden="true">
  <div class="menu-top">
    <a class="brand" href="<?= e(url('/')) ?>"><?= brand_logo() ?></a>
    <button class="icon-btn" type="button" data-menu-close aria-label="Close menu"><?= ph('x') ?></button>
  </div>
  <nav class="menu-links" aria-label="Mobile">
    <a href="<?= e(url('/services')) ?>"><?= ph('hand-heart') ?> Care services <?= ph('caret-right') ?></a>
    <a href="<?= e(url('/service-areas')) ?>"><?= ph('map-pin') ?> Service areas <?= ph('caret-right') ?></a>
    <a href="<?= e(url('/how-it-works')) ?>"><?= ph('path') ?> How it works <?= ph('caret-right') ?></a>
    <a href="<?= e(url('/about')) ?>"><?= ph('users-three') ?> About us <?= ph('caret-right') ?></a>
    <a href="<?= e(url('/faqs')) ?>"><?= ph('question') ?> FAQs <?= ph('caret-right') ?></a>
    <a href="<?= e(url('/contact')) ?>"><?= ph('envelope-simple') ?> Contact <?= ph('caret-right') ?></a>
    <a href="<?= e(url($user ? '/account' : '/login')) ?>"><?= ph('user-circle') ?> <?= $user ? 'My account' : 'Sign in' ?> <?= ph('caret-right') ?></a>
  </nav>
  <div class="menu-contact">
    <a class="btn" href="<?= e(url('/book')) ?>">Book care</a>
    <a href="<?= e(tel_link()) ?>"><?= ph('phone') ?> <?= e(pretty_phone()) ?></a>
    <a href="<?= e(wa_link()) ?>"><?= ph('whatsapp-logo') ?> WhatsApp us</a>
    <span><?= e((string) Settings::get('business.address', '')) ?><br><?= e((string) Settings::get('business.city', '')) ?>, CA <?= e((string) Settings::get('business.zip', '')) ?></span>
  </div>
</div><?php
}

function site_footer(): void
{
    $services = array_slice(CatalogService::services(), 0, 6);
    ?><footer class="site-foot">
  <div class="wrap foot-top">
    <div class="foot-brand">
      <?= brand_logo() ?>
      <p><?= e((string) Settings::get('business.tagline', 'Compassionate care. In your home.')) ?></p>
      <div class="foot-badges">
        <span><?= ph('shield-check') ?> Licensed HCO# 014700268</span>
        <span><?= ph('map-pin') ?> Alameda &amp; Contra Costa</span>
      </div>
      <div class="foot-social">
        <a href="<?= e(wa_link()) ?>" aria-label="WhatsApp"><?= ph('whatsapp-logo') ?></a>
        <a href="<?= e((string) Settings::get('business.instagram', '#')) ?>" aria-label="Instagram"><?= ph('instagram-logo') ?></a>
        <a href="<?= e(tel_link()) ?>" aria-label="Call"><?= ph('phone') ?></a>
      </div>
    </div>
    <div class="foot-col">
      <h4>Care</h4>
      <?php foreach ($services as $s): ?><a href="<?= e(url('/services/' . $s['slug'])) ?>"><?= e($s['name']) ?></a><?php endforeach; ?>
      <a href="<?= e(url('/services')) ?>">All services</a>
    </div>
    <div class="foot-col">
      <h4>Company</h4>
      <a href="<?= e(url('/about')) ?>">About us</a>
      <a href="<?= e(url('/how-it-works')) ?>">How it works</a>
      <a href="<?= e(url('/service-areas')) ?>">Service areas</a>
      <a href="<?= e(url('/faqs')) ?>">FAQs</a>
      <a href="<?= e(url('/contact')) ?>">Contact</a>
    </div>
    <div class="foot-col foot-contact">
      <h4>Get in touch</h4>
      <a href="<?= e(tel_link()) ?>"><?= ph('phone') ?> <?= e(pretty_phone()) ?></a>
      <a href="mailto:<?= e((string) Settings::get('business.email', '')) ?>"><?= ph('envelope-simple') ?> <?= e((string) Settings::get('business.email', '')) ?></a>
      <span><?= ph('map-pin') ?> <?= e((string) Settings::get('business.address', '')) ?><br><?= e((string) Settings::get('business.city', '')) ?>, CA <?= e((string) Settings::get('business.zip', '')) ?></span>
      <span><?= ph('clock') ?> <?= e((string) Settings::get('business.hours', '')) ?></span>
    </div>
  </div>
  <div class="wrap foot-bottom">
    <span>&copy; <?= date('Y') ?> a <a href="https://office.jackisa.com">Jackisa Office</a> product, Licensed to SOWI Home Care LLC. All Rights Reserved.</span>
  </div>
</footer>
<div class="mobile-dock">
  <a href="<?= e(url('/')) ?>" class="<?= nav_active('/') === 'is-active' && (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) === '/' ? 'is-active' : '' ?>"><?= ph('house-line') ?><span>Home</span></a>
  <a href="<?= e(url('/services')) ?>" class="<?= nav_active('/services') ?>"><?= ph('hand-heart') ?><span>Care</span></a>
  <a class="dock-cta" href="<?= e(url('/book')) ?>"><?= ph('calendar-check') ?><span>Book</span></a>
  <a href="<?= e(url('/service-areas')) ?>" class="<?= nav_active('/service-areas') ?>"><?= ph('map-pin') ?><span>Areas</span></a>
  <a href="<?= e(url('/account')) ?>" class="<?= nav_active('/account') ?>"><?= ph('user-circle') ?><span>Account</span></a>
</div><?php
}

function layout_foot(): void
{
    site_footer();
    ?><script src="<?= e(asset('js/sowi.js')) ?>" defer></script>
</body>
</html><?php
}

function flash_region(): string
{
    return '<div class="toast-region" data-toast-region aria-live="polite"></div>';
}
