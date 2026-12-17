<?php
declare(strict_types=1);

use Sowi\App;
use Sowi\Service\CatalogService;
use Sowi\Service\LocationService;

function page_home(): void
{
    $services = CatalogService::services();
    $reviews = App::instance()->all("SELECT * FROM reviews WHERE is_approved = 1 ORDER BY created_at DESC LIMIT 4");
    $areas = LocationService::areas();
    layout_head(['page' => 'home', 'canonical' => '/']);
    ?>
<main id="main">
  <section class="hero">
    <div class="wrap hero-grid">
      <div class="hero-copy">
        <span class="eyebrow">Alameda &amp; Contra Costa counties</span>
        <h1 class="display">Compassionate care.<br><em>In your home.</em></h1>
        <p class="lead">Dependable, personalized in-home care across the East Bay, delivered by a trained care team dedicated to your loved one.</p>
        <div class="hero-cta">
          <a class="btn btn-lg" href="<?= e(url('/book')) ?>">Book care <?= ph('arrow-right') ?></a>
          <a class="btn btn-lg btn-outline" href="<?= e(tel_link()) ?>"><?= ph('phone') ?> <?= e(pretty_phone()) ?></a>
        </div>
        <?= trust_row() ?>
      </div>
      <figure class="hero-figure">
        <img src="<?= e(photo('hero-care.jpg')) ?>" alt="A caregiver in conversation with a senior client at home" fetchpriority="high">
        <div class="hero-card">
          <span class="hero-card-ic"><?= ph('clock-clockwise', '', 'fill') ?></span>
          <div><b>24/7 care desk</b><small>Real people, day or night</small></div>
        </div>
        <div class="hero-rating">
          <?= stars(5) ?>
          <span>5.0 from East Bay families</span>
        </div>
      </figure>
    </div>
  </section>

  <section class="stat-band">
    <div class="wrap stat-row">
      <div><b>12+</b><span>Years of care</span></div>
      <div><b>2</b><span>East Bay counties</span></div>
      <div><b>24/7</b><span>Care desk</span></div>
      <div><b>100%</b><span>Vetted caregivers</span></div>
    </div>
  </section>

  <section class="section">
    <div class="wrap">
      <div class="section-head">
        <div>
          <span class="eyebrow">Our care</span>
          <h2>Support built around the person, not a rota.</h2>
        </div>
        <a class="link-arrow" href="<?= e(url('/services')) ?>">All services <?= ph('arrow-right') ?></a>
      </div>
      <div class="svc-grid">
        <?php foreach ($services as $i => $s) { echo service_card($s, $i); } ?>
      </div>
    </div>
  </section>

  <section class="section about-split">
    <div class="wrap about-grid">
      <figure class="about-figure reveal">
        <img src="<?= e(photo('companionship.jpg')) ?>" alt="A caregiver sharing time with a client">
        <div class="about-tag"><b>Caregiver owned</b><span>Leadership with real caregiving experience</span></div>
      </figure>
      <div class="about-copy">
        <span class="eyebrow">About SOWI</span>
        <h2>Dignity, comfort and independence, at home.</h2>
        <p>Nothing compares to the comfort, dignity and peace of mind of staying in your own home. Our certified, compassionate caregivers provide non-medical care designed around your family's routines, preferences and goals.</p>
        <ul class="check-list">
          <li><?= ph('check-circle', '', 'fill') ?> Personalized care plans</li>
          <li><?= ph('check-circle', '', 'fill') ?> Vetted, trained caregivers</li>
          <li><?= ph('check-circle', '', 'fill') ?> 24/7 on-call support</li>
          <li><?= ph('check-circle', '', 'fill') ?> Flexible schedules</li>
        </ul>
        <div class="about-actions">
          <a class="btn" href="<?= e(url('/about')) ?>">More about us</a>
          <a class="link-arrow" href="<?= e(url('/how-it-works')) ?>">How it works <?= ph('arrow-right') ?></a>
        </div>
      </div>
    </div>
  </section>

  <section class="section process-band">
    <div class="wrap">
      <div class="section-head">
        <div><span class="eyebrow">How it works</span><h2>Thoughtful care, made simple.</h2></div>
        <p class="t-lead">From the first conversation to dependable care at home.</p>
      </div>
      <div class="step-grid">
        <?= step_card(1, 'Start here', 'Start a conversation', 'Call or message our care team and tell us what support your loved one needs.') ?>
        <?= step_card(2, 'Understand', 'Complimentary assessment', 'We learn about routines, preferences, safety concerns and the schedule that works for your family.') ?>
        <?= step_card(3, 'Personalize', 'Create your care plan', 'A flexible plan around the right services, visit times and level of support.') ?>
        <?= step_card(4, 'Begin care', 'Meet your caregiver', 'We match your family with a dependable caregiver and stay available as needs change.') ?>
      </div>
    </div>
  </section>

  <section class="section coverage">
    <div class="wrap coverage-grid">
      <div class="coverage-copy">
        <span class="eyebrow">Where we serve</span>
        <h2>Care that stays close to home.</h2>
        <p>Dependable in-home care for seniors and families throughout Alameda and Contra Costa counties, from a local team that knows the communities we serve.</p>
        <a class="btn" href="<?= e(url('/service-areas')) ?>">Check your ZIP <?= ph('map-pin') ?></a>
      </div>
      <div class="county-cards">
        <?php foreach ($areas as $a): ?>
        <div class="county-card reveal">
          <div class="county-head"><span class="eyebrow"><?= $a['is_primary'] ? 'Primary coverage' : 'Extended coverage' ?></span><h3><?= e($a['county']) ?> County</h3></div>
          <div class="city-chips">
            <?php foreach (array_slice((array) $a['cities'], 0, 12) as $city): ?><span><?= e($city) ?></span><?php endforeach; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section class="section why-band">
    <div class="wrap">
      <div class="section-head">
        <div><span class="eyebrow">Why families choose us</span><h2>More than care. Built around comfort.</h2></div>
      </div>
      <div class="why-grid">
        <div class="why-card reveal"><?= ph('clipboard-text') ?><h3>Personalized care plans</h3><p>Every plan is shaped around the client's routines, preferences, goals and changing needs.</p></div>
        <div class="why-card reveal"><?= ph('shield-check') ?><h3>Trained, trusted caregivers</h3><p>Compassionate caregivers provide dependable assistance with patience, professionalism and respect.</p></div>
        <div class="why-card reveal"><?= ph('map-pin-line') ?><h3>Local East Bay support</h3><p>Locally focused care tailored to families throughout Alameda and Contra Costa counties.</p></div>
        <div class="why-card reveal"><?= ph('calendar-heart') ?><h3>Flexible care that fits</h3><p>Support ranges from scheduled visits to complete 24-hour care, based on each family's routine.</p></div>
      </div>
    </div>
  </section>

  <section class="section reviews-band">
    <div class="wrap">
      <div class="section-head">
        <div><span class="eyebrow">Client testimonials</span><h2>Trusted by families, praised for care.</h2></div>
        <div class="review-score"><b>5.0</b><?= stars(5) ?><span>Verified Google reviews</span></div>
      </div>
      <?= review_cards($reviews) ?>
    </div>
  </section>

  <section class="section faq-band">
    <div class="wrap faq-grid">
      <div class="faq-intro">
        <span class="eyebrow">Answers</span>
        <h2>Questions families ask.</h2>
        <p>Clear answers to the things families most often want to know. Still unsure? Our care team is a call away.</p>
        <a class="btn btn-outline" href="<?= e(url('/faqs')) ?>">All FAQs</a>
      </div>
      <div class="faq-list">
        <?= faq_item('What types of home care do you provide?', 'Personal care, bathing and dressing, light housekeeping, meal preparation, medication reminders, transportation, companionship, 24-hour care, dementia and Alzheimer\'s care and hospital-to-home support.', 0) ?>
        <?= faq_item('Can care be scheduled for a few hours or around the clock?', 'Yes. Care can be arranged from scheduled visits and companionship to continuous 24-hour home care. Availability is confirmed during your consultation.') ?>
        <?= faq_item('Do you provide dementia and Alzheimer\'s care at home?', 'Yes. Specialized in-home support focuses on familiar routines, reassurance, safety and person-centred assistance.') ?>
        <?= faq_item('Which communities do you serve?', 'Home care is available throughout Alameda and Contra Costa counties, including Emeryville, Oakland, Berkeley, Hayward, Richmond, Concord and Walnut Creek.') ?>
        <?= faq_item('How quickly can care begin?', 'Start times depend on the type of care, schedule, location and caregiver availability. Contact the care team to confirm availability and next steps.') ?>
      </div>
    </div>
  </section>

  <?= cta_band() ?>
</main>
<?php
    layout_foot();
}
