<?php
declare(strict_types=1);

use Sowi\Service\CatalogService;

function page_404(): void
{
    http_response_code(404);
    layout_head(['page' => '404', 'title' => 'Page not found']);
    ?>
<main id="main"><section class="section error-section"><div class="wrap error-inner">
  <span class="eyebrow">404</span>
  <h1 class="display">This page could not be found.</h1>
  <p class="lead">The link may have moved. Let us get you back to care.</p>
  <div class="error-actions"><a class="btn btn-lg" href="<?= e(url('/')) ?>">Back to home</a><a class="btn btn-lg btn-outline" href="<?= e(url('/services')) ?>">Our services</a></div>
</div></section></main>
<?php
    layout_foot();
}

function page_sitemap(): void
{
    header('Content-Type: application/xml; charset=utf-8');
    $urls = ['/', '/services', '/service-areas', '/how-it-works', '/about', '/faqs', '/contact', '/book'];
    foreach (CatalogService::services() as $s) {
        $urls[] = '/services/' . $s['slug'];
    }
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($urls as $u) {
        echo '  <url><loc>' . e(absolute_url($u)) . '</loc><changefreq>weekly</changefreq></url>' . "\n";
    }
    echo '</urlset>';
    exit;
}
