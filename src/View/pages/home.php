<?php
declare(strict_types=1);

use Sowi\App;
use Sowi\Service\CatalogService;
use Sowi\Service\LocationService;

function page_home(): void
{
    $services = CatalogService::services();
    $featured = array_values(array_filter($services, static fn ($s) => !empty($s['is_featured'])));
    $featured = array_slice($featured ?: $services, 0, 6);
    $reviews = App::instance()->all("SELECT * FROM reviews WHERE is_approved = 1 ORDER BY created_at DESC LIMIT 8");
    $areas = LocationService::areas();
    $cities = [];
    foreach ($areas as $a) {
        foreach (array_slice((array) $a['cities'], 0, 8) as $city) {
            $cities[] = $city;
        }
    }
    $testimonials = $reviews;
    if (count($testimonials) < 3) {
        $fallback = [
            ['author' => 'Marguerite R.', 'rating' => 5, 'body' => 'The caregiver knows the routine, the small preferences, the things that make a day feel normal. That is what care should feel like.'],
            ['author' => 'Daniel B.', 'rating' => 5, 'body' => 'One coordinator, clear updates, and someone who actually arrives when they say they will. The whole family can breathe again.'],
            ['author' => 'Priya S.', 'rating' => 5, 'body' => 'After my father came home from hospital, they made the first week feel safe instead of overwhelming.'],
        ];
        $testimonials = array_merge($testimonials, array_slice($fallback, 0, 3 - count($testimonials)));
    }
    $testimonialLoop = array_merge($testimonials, $testimonials);
    $mapPoints = LocationService::mapPoints();
    layout_head([
        'page' => 'home',
        'canonical' => '/',
        'head' => '<link rel="stylesheet" href="' . e(asset('vendor/leaflet/leaflet.css')) . '"><script src="' . e(asset('vendor/leaflet/leaflet.js')) . '" defer></script>',
    ]);
    ?>
<main id="main">
  <section class="hero hero-home hero-cover" style="background-image:url('<?= e(photo('hero-care.jpg')) ?>')">
    <div class="hero-cover-shade" aria-hidden="true"></div>
    <div class="wrap hero-cover-inner">
      <div class="hero-copy">
        <h1 class="display">Care that feels<br><em>like family.</em></h1>
        <p class="lead">Trained caregivers for the everyday moments, at home across the East Bay.</p>
        <div class="hero-cta">
          <a class="btn btn-lg" href="<?= e(url('/book')) ?>">Book care <?= ph('arrow-right') ?></a>
          <a class="btn btn-lg btn-outline btn-on-dark" href="<?= e(tel_link()) ?>"><?= ph('phone') ?> <?= e(pretty_phone()) ?></a>
        </div>
        <div class="hero-glass glass">
          <span><?= ph('shield-check', '', 'fill') ?> Licensed HCO# 014700268</span>
          <span><?= ph('clock-clockwise', '', 'fill') ?> 24/7 care desk</span>
          <span><?= ph('user-focus', '', 'fill') ?> Vetted caregivers</span>
        </div>
      </div>
      <div class="hero-cover-note glass">
        <span class="hero-card-ic"><?= ph('clock-clockwise', '', 'fill') ?></span>
        <div><b>A familiar face</b><small>Every visit, day or night</small></div>
        <span class="hero-cover-rating"><?= stars(5) ?><b>5.0</b><small>East Bay families</small></span>
      </div>
    </div>
  </section>

  <section class="marquee-band" aria-label="Communities we serve">
    <div class="marquee-track">
      <?php for ($i = 0; $i < 2; $i++): ?>
        <?php foreach ($cities as $city): ?><span><?= ph('map-pin-line') ?> <?= e($city) ?></span><?php endforeach; ?>
      <?php endfor; ?>
    </div>
  </section>

  <section class="section service-visual">
    <div class="wrap">
      <div class="section-head">
        <div><span class="eyebrow">Our care</span><h2>Support that fits the day.</h2></div>
        <a class="link-arrow" href="<?= e(url('/services')) ?>">See every service <?= ph('arrow-right') ?></a>
      </div>
      <div class="svc-grid svc-grid-visual">
        <?php foreach ($featured as $i => $s) { echo service_card($s, $i); } ?>
      </div>
    </div>
  </section>

  <section class="testimonial-band" id="testimonials">
    <div class="wrap testimonial-head">
      <div><span class="eyebrow">From East Bay families</span><h2>Words that stay with us.</h2></div>
    </div>
    <div class="testimonial-marquee" data-testimonial style="--marquee-duration:<?= max(36, count($testimonials) * 9) ?>s">
      <div class="testimonial-track">
        <?php foreach ($testimonialLoop as $r): ?>
        <figure class="testimonial-card">
          <div class="testimonial-stars"><?= stars((int) ($r['rating'] ?? 5)) ?></div>
          <blockquote><?= e((string) $r['body']) ?></blockquote>
          <figcaption>
            <span class="avatar"><?= e(initials((string) $r['author'])) ?></span>
            <span><b><?= e((string) $r['author']) ?></b><small>East Bay family</small></span>
          </figcaption>
        </figure>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section class="section process-band">
    <div class="wrap">
      <div class="section-head">
        <div><span class="eyebrow">How it works</span><h2>Thoughtful care, made simple.</h2></div>
        <p class="t-lead">Three steps from the first call to a familiar face at home.</p>
      </div>
      <div class="process-strip">
        <div class="process-card reveal"><?= ph('chat-circle-dots') ?><span class="step-n">01</span><h3>Tell us what you need</h3><p>Call or start online. We listen first.</p></div>
        <div class="process-card reveal"><?= ph('clipboard-text') ?><span class="step-n">02</span><h3>Meet your care plan</h3><p>Services, schedule and price in writing.</p></div>
        <div class="process-card reveal"><?= ph('hand-heart') ?><span class="step-n">03</span><h3>Meet your caregiver</h3><p>A matched, vetted caregiver arrives.</p></div>
      </div>
    </div>
  </section>

  <section class="section coverage coverage-visual" id="coverage">
    <div class="wrap coverage-grid">
      <div class="coverage-copy">
        <span class="eyebrow">Where we serve</span>
        <h2>Care that stays close to home.</h2>
        <form class="zip-check glass" data-zip-form>
          <label for="home-zip"><?= ph('map-pin') ?> Check your ZIP</label>
          <div class="zip-row"><input id="home-zip" name="zip" inputmode="numeric" maxlength="5" placeholder="94608" autocomplete="postal-code"><button class="btn" type="submit">Check</button></div>
          <div class="zip-result" data-zip-result aria-live="polite"></div>
        </form>
      </div>
      <div class="coverage-map-wrap">
        <div class="coverage-map" data-map aria-label="Map of SOWI service areas"></div>
        <div class="map-legend glass"><?= ph('map-pin', '', 'fill') ?> <span data-map-label>Alameda &amp; Contra Costa</span></div>
      </div>
    </div>
  </section>

  <section class="section faq-band">
    <div class="wrap faq-grid">
      <div class="faq-intro">
        <span class="eyebrow">Answers</span>
        <h2>Questions families ask.</h2>
        <p>Still unsure? Our care team is a call away.</p>
        <a class="btn btn-outline" href="<?= e(url('/faqs')) ?>">All FAQs</a>
      </div>
      <div class="faq-list">
        <?= faq_item('What types of home care do you provide?', 'Personal care, bathing and dressing, light housekeeping, meals, medication reminders, transport, companionship, dementia care, 24-hour care and hospital-to-home support.') ?>
        <?= faq_item('Can care be a few hours or around the clock?', 'Yes. Visits range from a few hours a week to continuous 24-hour care. We confirm availability during your consultation.') ?>
        <?= faq_item('Do you provide dementia and Alzheimer\'s care?', 'Yes. Memory care focuses on familiar routines, reassurance, safety and patient, person-centred support at home.') ?>
        <?= faq_item('Which communities do you serve?', 'All of Alameda and Contra Costa counties, including Emeryville, Oakland, Berkeley, Hayward, Richmond, Concord and Walnut Creek.') ?>
      </div>
    </div>
  </section>

  <section class="cta-band cta-image" style="background-image:url('<?= e(photo('care-team.jpg')) ?>')">
    <div class="wrap cta-inner">
      <div><span class="eyebrow">Ready when you are</span><h2>Let us build the right care plan together.</h2></div>
      <div class="cta-actions"><a class="btn btn-lg" href="<?= e(url('/book')) ?>">Request care <?= ph('arrow-right') ?></a><a class="btn btn-lg btn-ghost" href="<?= e(tel_link()) ?>"><?= ph('phone') ?> <?= e(pretty_phone()) ?></a></div>
    </div>
  </section>
</main>
<script>window.SOWI_MAP=<?= json_encode(['points' => $mapPoints], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<?php
    layout_foot();
}
