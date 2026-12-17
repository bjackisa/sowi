<?php
declare(strict_types=1);

use Sowi\Service\LocationService;

function page_areas(): void
{
    $areas = LocationService::areas();
    $countyImages = ['personal-care-services.png', 'companion-care-services.png', 'dementia-care-services.png'];
    layout_head(['page' => 'areas', 'title' => 'Service areas', 'canonical' => '/service-areas', 'description' => 'In-home care across Alameda and Contra Costa counties, including Emeryville, Oakland, Berkeley, Hayward, Richmond, Concord and Walnut Creek.']);
    ?>
<main id="main">
  <section class="areas-hero">
    <div class="wrap areas-hero-grid">
      <div class="areas-hero-copy">
        <span class="eyebrow">Where we serve</span>
        <h1 class="display">Trusted care,<br><em>close to home.</em></h1>
        <p class="lead">Alameda and Contra Costa counties, from a local team that knows the East Bay.</p>
        <form class="zip-check glass" data-zip-form>
          <label for="zip"><?= ph('map-pin') ?> Check your ZIP code</label>
          <div class="zip-row"><input id="zip" name="zip" inputmode="numeric" maxlength="5" placeholder="94608" autocomplete="postal-code"><button class="btn" type="submit">Check</button></div>
          <div class="zip-result" data-zip-result aria-live="polite"></div>
        </form>
      </div>
      <figure class="areas-hero-figure">
        <img src="<?= e(photo('age-cymru-1.jpg')) ?>" alt="A caregiver and client sharing a quiet moment at home">
        <figcaption class="glass"><?= ph('shield-check', '', 'fill') ?> Alameda &amp; Contra Costa</figcaption>
      </figure>
    </div>
  </section>

  <section class="section">
    <div class="wrap">
      <div class="county-grid">
        <?php foreach ($areas as $i => $a): ?>
        <article class="county-panel county-panel-visual reveal" style="--i:<?= $i ?>">
          <figure><img src="<?= e(photo($countyImages[$i] ?? 'care-team.jpg')) ?>" alt="" loading="lazy"></figure>
          <div class="county-panel-body">
            <header>
              <span class="eyebrow"><?= $a['is_primary'] ? 'Primary coverage' : 'Extended coverage' ?></span>
              <h2><?= e($a['county']) ?> County</h2>
            </header>
            <div class="city-chips">
              <?php foreach (array_slice((array) $a['cities'], 0, 14) as $city): ?><span><?= e($city) ?></span><?php endforeach; ?>
            </div>
            <a class="btn btn-outline" href="<?= e(url('/book')) ?>">Book in <?= e($a['county']) ?> <?= ph('arrow-right') ?></a>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section class="section coverage-note">
    <div class="wrap coverage-note-inner">
      <div><?= ph('map-trifold') ?><h2>Not sure if we cover your area?</h2><p>Enter your ZIP above or call our care team. We will confirm availability and travel for your address.</p></div>
      <a class="btn btn-lg" href="<?= e(tel_link()) ?>"><?= ph('phone') ?> <?= e(pretty_phone()) ?></a>
    </div>
  </section>

  <?= cta_band() ?>
</main>
<?php
    layout_foot();
}
