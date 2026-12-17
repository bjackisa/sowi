<?php
declare(strict_types=1);

/*
 * Global view helpers (templates, money, URLs, icons).
 */

use Sowi\App;

function config(string $key, mixed $default = null): mixed
{
    return App::instance()->config($key, $default);
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return rtrim((string) config('app.base_path', ''), '/') . '/' . ltrim($path, '/');
}

function absolute_url(string $path = ''): string
{
    if (preg_match('#^https?://#', $path)) {
        return $path;
    }
    return rtrim((string) config('app.base_url', ''), '/') . url($path);
}

function asset(string $path): string
{
    $file = App::root() . '/public_html/assets/' . ltrim($path, '/');
    return url('assets/' . ltrim($path, '/')) . '?v=' . (is_file($file) ? filemtime($file) : '1');
}

function brand_logo_url(): string
{
    return asset('img/brand/logo-full.png');
}

function brand_mark_url(): string
{
    return asset('img/brand/logo-270.png');
}

function photo(string $name): string
{
    return asset('img/photos/' . $name);
}

function service_image(?string $path): string
{
    $path = trim((string) $path);
    return $path !== '' ? asset('img/' . ltrim($path, '/')) : asset('img/services/personal-care.png');
}

function setting(string $key, mixed $default = null): mixed
{
    return \Sowi\Service\Settings::get($key, $default);
}

function money(mixed $cents): string
{
    return '$' . number_format(((int) $cents) / 100, 2);
}

function money_short(mixed $cents): string
{
    $dollars = ((int) $cents) / 100;
    return '$' . number_format($dollars, $dollars == floor($dollars) ? 0 : 2);
}

function wa_number(?string $e164 = null): string
{
    return \Sowi\Service\PhoneService::wa($e164 ?? (string) setting('business.support_whatsapp', ''));
}

function wa_link(string $text = '', ?string $e164 = null): string
{
    return 'https://wa.me/' . wa_number($e164) . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

function tel_link(?string $e164 = null): string
{
    return 'tel:' . ($e164 ?? (string) setting('business.phone', ''));
}

function pretty_phone(?string $e164 = null): string
{
    return \Sowi\Service\PhoneService::pretty($e164 ?? (string) setting('business.phone', ''));
}

function current_page(): string
{
    return basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'), '.php');
}

function json_attr(mixed $data): string
{
    return e((string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

function ph(string $name, string $class = '', string $weight = ''): string
{
    $w = $weight === '' ? 'ph' : 'ph-' . $weight;
    return '<i class="' . $w . ' ph-' . e($name) . ($class !== '' ? ' ' . e($class) : '') . '" aria-hidden="true"></i>';
}

function stars(int $rating, string $class = ''): string
{
    $out = '<span class="stars ' . e($class) . '" aria-label="' . $rating . ' out of 5">';
    for ($i = 1; $i <= 5; $i++) {
        $out .= ph('star', $i <= $rating ? 'is-on' : '', $i <= $rating ? 'fill' : '');
    }
    return $out . '</span>';
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    return strtoupper(implode('', array_map(static fn ($w) => mb_substr($w, 0, 1), array_slice($parts, 0, 2))));
}

function weekday_name(int $day): string
{
    return ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][$day] ?? '';
}

function freq_label(string $freq): string
{
    return \Sowi\Service\PricingService::FREQUENCIES[$freq] ?? ucfirst(str_replace('_', ' ', $freq));
}

function csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}
