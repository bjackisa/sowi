<?php
declare(strict_types=1);

use Sowi\Service\CatalogService;

function page_services(): void
{
    $categories = CatalogService::categories();
    $services = CatalogService::services();
    layout_head(['page' => 'services', 'title' => 'Care services', 'canonical' => '/services', 'description' => 'Personal care, companion care, dementia care, 24-hour care and hospital-to-home support across Alameda and Contra Costa counties.']);
    ?>
<main id="main">
  <section class="services-hero">
    <div class="wrap services-hero-grid">
      <div>
        <span class="eyebrow">Our care services</span>
        <h1 class="display">Compassionate support,<br><em>tailored to your needs.</em></h1>
        <p class="lead">A full range of professional in-home care, designed to promote safety, independence and peace of mind.</p>
      </div>
      <figure class="services-hero-figure">
        <img src="<?= e(photo('personal-care-services.png')) ?>" alt="A caregiver helping a client at home">
        <figcaption class="glass"><?= ph('hand-heart', '', 'fill') ?> Care that fits the person</figcaption>
      </figure>
    </div>
  </section>

  <section class="section">
    <div class="wrap">
      <div class="cat-chips">
        <a class="chip is-on" href="#all">All care</a>
        <?php foreach ($categories as $c): ?><a class="chip" href="#<?= e($c['code']) ?>"><?= ph((string) $c['icon']) ?> <?= e($c['name']) ?></a><?php endforeach; ?>
      </div>
      <div class="svc-grid svc-grid-lg" id="all">
        <?php foreach ($services as $i => $s) { echo service_card($s, $i); } ?>
      </div>
    </div>
  </section>

  <section class="pricing-band">
    <div class="wrap pricing-inner">
      <div><span class="eyebrow">Transparent pricing</span><h2>Clear hourly rates. No hidden fees.</h2></div>
      <div class="pricing-points">
        <div><?= ph('currency-dollar') ?><span><b>From $30/hr</b><small>Rate depends on the care and schedule</small></span></div>
        <div><?= ph('calendar-check') ?><span><b>25% deposit</b><small>Balance billed after care begins</small></span></div>
        <div><?= ph('receipt') ?><span><b>Itemized invoices</b><small>Sales tax shown where it applies</small></span></div>
      </div>
    </div>
  </section>

  <?= cta_band() ?>
</main>
<?php
    layout_foot();
}

function page_service(string $slug): void
{
    $s = CatalogService::service($slug);
    if (!$s) {
        page_404();
        return;
    }
    $options = CatalogService::options();
    $all = CatalogService::services();
    $related = array_values(array_filter($all, static fn ($x) => $x['code'] !== $s['code']));
    $related = array_slice($related, 0, 3);
    layout_head([
        'page' => 'service',
        'title' => $s['name'],
        'description' => (string) $s['tagline'],
        'image' => 'assets/img/' . $s['image'],
        'canonical' => '/services/' . $s['slug'],
    ]);
    $rate = $s['unit'] === 'hour' ? money_short($s['base_rate_cents']) . ' / hour' : ($s['base_rate_cents'] > 0 ? money($s['base_rate_cents']) . ' / visit' : 'Complimentary');
    ?>
<main id="main">
  <section class="svc-hero">
    <div class="wrap svc-hero-grid">
      <div class="svc-hero-copy">
        <a class="back-link" href="<?= e(url('/services')) ?>"><?= ph('arrow-left') ?> All services</a>
        <span class="eyebrow"><?= e((string) ($s['category_name'] ?? 'Care')) ?></span>
        <h1 class="display"><?= e($s['name']) ?></h1>
        <p class="lead"><?= e($s['tagline']) ?></p>
        <div class="svc-hero-actions">
          <a class="btn btn-lg" href="<?= e(url('/book?service=' . $s['slug'])) ?>">Book this care <?= ph('arrow-right') ?></a>
          <a class="btn btn-lg btn-outline" href="<?= e(tel_link()) ?>"><?= ph('phone') ?> Call us</a>
        </div>
        <div class="svc-rate-row">
          <div><span class="t-label">Rate</span><b><?= e($rate) ?></b></div>
          <div><span class="t-label">Minimum</span><b><?= $s['unit'] === 'hour' ? (int) $s['min_hours'] . ' hours' : '1 visit' ?></b></div>
          <div><span class="t-label">Availability</span><b>7 days</b></div>
        </div>
      </div>
      <figure class="svc-hero-figure"><img src="<?= e(service_image($s['image'])) ?>" alt="<?= e($s['name']) ?>"></figure>
    </div>
  </section>

  <section class="section">
    <div class="wrap svc-detail-grid">
      <div class="svc-detail">
        <h2>What this care includes</h2>
        <p class="svc-desc"><?= e($s['description']) ?></p>
        <ul class="svc-highlights">
          <?php foreach ($s['highlights'] as $h): ?><li><?= ph('check-circle', '', 'fill') ?> <?= e($h) ?></li><?php endforeach; ?>
        </ul>
        <div class="svc-note">
          <?= ph('info') ?>
          <p>Non-medical care. Caregivers do not replace licensed nurses, therapists or emergency responders.</p>
        </div>
      </div>
      <aside class="svc-aside">
        <div class="quote-card">
          <span class="eyebrow">Estimate your care</span>
          <h3><?= e($s['name']) ?></h3>
          <div class="quote-rate"><b><?= e($rate) ?></b><span><?= $s['unit'] === 'hour' ? 'Billed hourly' : 'Per visit' ?></span></div>
          <ul class="quote-list">
            <li><?= ph('check') ?> Personalized care plan</li>
            <li><?= ph('check') ?> Vetted, trained caregiver</li>
            <li><?= ph('check') ?> Care coordinator support</li>
            <li><?= ph('check') ?> Secure card payment</li>
          </ul>
          <a class="btn btn-block" href="<?= e(url('/book?service=' . $s['slug'])) ?>">Start a care plan</a>
          <a class="link-arrow center" href="<?= e(wa_link('Hi SOWI, I would like to ask about ' . $s['name'] . '.')) ?>"><?= ph('whatsapp-logo') ?> Ask a question</a>
        </div>
      </aside>
    </div>
  </section>

  <section class="section section-sm related-band">
    <div class="wrap">
      <div class="section-head"><div><span class="eyebrow">Also consider</span><h2>Care that works together.</h2></div></div>
      <div class="svc-grid"><?php foreach ($related as $i => $r) { echo service_card($r, $i); } ?></div>
    </div>
  </section>

  <?= cta_band() ?>
</main>
<?php
    layout_foot();
}
