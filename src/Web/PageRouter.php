<?php
declare(strict_types=1);

namespace Sowi\Web;

/** Server-rendered page router for the public site. */
final class PageRouter
{
    public static function dispatch(string $path): void
    {
        $path = '/' . trim($path, '/');
        $dir = dirname(__DIR__) . '/View/pages/';
        foreach (['home', 'services', 'areas', 'info', 'contact', 'book', 'pay', 'booking', 'account', 'document', 'error'] as $file) {
            require_once $dir . $file . '.php';
        }

        if ($path === '/') {
            page_home();
            return;
        }
        $simple = [
            '/services' => 'page_services',
            '/service-areas' => 'page_areas',
            '/how-it-works' => 'page_how',
            '/about' => 'page_about',
            '/faqs' => 'page_faqs',
            '/contact' => 'page_contact',
            '/book' => 'page_book',
            '/login' => 'page_login',
            '/account' => 'page_account',
        ];
        if (isset($simple[$path])) {
            ($simple[$path])();
            return;
        }
        if (preg_match('#^/services/([a-z0-9-]+)$#', $path, $m)) {
            page_service($m[1]);
            return;
        }
        if (preg_match('#^/pay/([A-Za-z0-9-]+)$#', $path, $m)) {
            page_pay($m[1]);
            return;
        }
        if (preg_match('#^/booking/([A-Za-z0-9-]+)$#', $path, $m)) {
            page_booking($m[1]);
            return;
        }
        if (preg_match('#^/document/([A-Za-z0-9_-]+)$#', $path, $m)) {
            page_document($m[1]);
            return;
        }
        if ($path === '/sitemap.xml') {
            page_sitemap();
            return;
        }
        page_404();
    }
}
