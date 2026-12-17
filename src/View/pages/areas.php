<?php
declare(strict_types=1);

use Sowi\Service\LocationService;

function page_areas(): void
{
    $areas = LocationService::areas();
    layout_head(['page' => 'areas', 'title' => 'Service areas', 'canonical' => '/service-areas', 'description' => 'In-home care across Alameda and Contra Costa counties, including Emeryville, Oakland, Berkeley, Hayward, Richmond, Concord and Walnut Creek.']);
    ?>
<main id="main">
  <section class="page-hero">
    <div class="wrap page-hero-inner">
      <span class="eyebrow">Where we serve</span>
      <h1 class="display">Trusted care,<br><em>close to your home.</em></h1>
      <p class="lead">Professional in-home care across the East Bay, so reliable support is always within reach.</p>
      <form class="zip-check" data-zip-form>
        <label for="zip"><?= ph('map-pin') ?> Check your ZIP code</label>
        <div class="zip-row"><input id="zip" name="zip" inputmode="numeric" maxlength="5" placeholder="94608" autocomplete="postal-code"><button class="btn" type="submit">Check</button></div>
        <div class="zip-result" data-zip-result aria-live="polite"></div>
      </form>
    </div>
  </section>

  <section class="section">
    <div class="wrap">
      <div class="county-grid">
        <?php foreach ($areas as $a): ?>
        <article class="county-panel reveal">
          <header>
            <span class="eyebrow"><?= $a['is_primary'] ? 'Primary coverage' : 'Extended coverage' ?></span>
            <h2><?= e($a['county']) ?> County</h2>
            <p>Personalized home care across the communities of <?= e($a['county']) ?> County.</p>
          </header>
          <div class="city-grid">
            <?php foreach ((array) $a['cities'] as $city): ?><span><?= ph('map-pin-line') ?> <?= e($city) ?></span><?php endforeach; ?>
          </div>
          <a class="btn btn-outline" href="<?= e(url('/book')) ?>">Book in <?= e($a['county']) ?></a>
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
