<?php
declare(strict_types=1);

use Sowi\Service\Settings;

function service_card(array $s, int $i = 0): string
{
    $price = $s['unit'] === 'hour'
        ? money_short($s['base_rate_cents']) . '<small>/hr</small>'
        : ($s['base_rate_cents'] > 0 ? money_short($s['base_rate_cents']) : 'Complimentary');
    return '<a class="svc-card svc-card-visual reveal" data-cat="' . e((string) ($s['category_code'] ?? '')) . '" style="--i:' . $i . '" href="' . e(url('/services/' . $s['slug'])) . '">'
        . '<span class="svc-media"><img src="' . e(service_image((string) ($s['image'] ?? ''))) . '" alt="" loading="lazy">'
        . '<span class="svc-ic glass">' . ph((string) $s['icon']) . '</span>'
        . '<span class="svc-cat">' . e((string) ($s['category_name'] ?? '')) . '</span></span>'
        . '<span class="svc-body"><b>' . e($s['name']) . '</b><span class="svc-tag">' . e((string) $s['tagline']) . '</span></span>'
        . '<span class="svc-foot"><span class="svc-price">' . $price . '</span>' . ph('arrow-up-right') . '</span>'
        . '</a>';
}

function price_summary(array $q, bool $compact = false): string
{
    $rows = '';
    foreach ($q['line_items'] as $line) {
        $rows .= '<div class="ps-line"><span>' . e($line['label']) . '</span><span>' . e(money($line['amount_cents'])) . '</span></div>';
    }
    $taxLabel = 'Sales tax' . ((int) $q['tax_cents'] === 0 ? ' <span class="ps-note">services exempt</span>' : ' (' . number_format($q['tax_rate_bps'] / 100, 2) . '%)');
    $out = '<div class="price-summary">';
    $out .= $rows;
    $out .= '<div class="ps-line ps-sub"><span>Subtotal</span><span>' . e(money($q['subtotal_cents'])) . '</span></div>';
    $out .= '<div class="ps-line"><span>' . $taxLabel . '</span><span>' . e(money($q['tax_cents'])) . '</span></div>';
    $out .= '<div class="ps-line ps-total"><span>Total</span><span>' . e(money($q['total_cents'])) . '</span></div>';
    if (!$compact && ($q['due_now_cents'] ?? 0) > 0) {
        $out .= '<div class="ps-line ps-due"><span>Due today' . ($q['deposit_percent'] < 100 ? ' (deposit)' : '') . '</span><span>' . e(money($q['due_now_cents'])) . '</span></div>';
    }
    return $out . '</div>';
}

function review_cards(array $reviews): string
{
    $out = '<div class="review-grid">';
    foreach ($reviews as $r) {
        $out .= '<figure class="review-card reveal"><div class="review-head">' . stars((int) $r['rating']) . '</div>'
            . '<blockquote>' . e($r['body']) . '</blockquote>'
            . '<figcaption><span class="avatar">' . e(initials((string) $r['author'])) . '</span><span><b>' . e($r['author']) . '</b><small>Verified client</small></span></figcaption></figure>';
    }
    return $out . '</div>';
}

function cta_band(): string
{
    return '<section class="cta-band"><div class="wrap cta-inner">'
        . '<div><span class="eyebrow">Ready when you are</span><h2>Let us build the right care plan together.</h2></div>'
        . '<div class="cta-actions"><a class="btn btn-lg" href="' . e(url('/book')) . '">Request care</a>'
        . '<a class="btn btn-lg btn-ghost" href="' . e(tel_link()) . '">' . ph('phone') . ' ' . e(pretty_phone()) . '</a></div>'
        . '</div></section>';
}

function trust_row(): string
{
    return '<ul class="trust-row">'
        . '<li>' . ph('shield-check') . '<span><b>Licensed</b> HCO# 014700268</span></li>'
        . '<li>' . ph('user-focus') . '<span><b>Vetted</b> caregivers</span></li>'
        . '<li>' . ph('clock-clockwise') . '<span><b>24/7</b> care desk</span></li>'
        . '<li>' . ph('map-pin') . '<span><b>Local</b> East Bay team</span></li>'
        . '</ul>';
}

function faq_item(string $q, string $a, int $i = 0): string
{
    return '<details class="faq-item"><summary>' . e($q) . ph('plus') . '</summary><div class="faq-body">' . $a . '</div></details>';
}

function step_card(int $n, string $kicker, string $title, string $body): string
{
    return '<div class="step-card reveal"><span class="step-n">' . str_pad((string) $n, 2, '0', STR_PAD_LEFT) . '</span>'
        . '<span class="step-kicker">' . e($kicker) . '</span><h3>' . e($title) . '</h3><p>' . e($body) . '</p></div>';
}
