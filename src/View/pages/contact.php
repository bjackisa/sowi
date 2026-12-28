<?php
declare(strict_types=1);

use Sowi\Service\CatalogService;

function page_contact(): void
{
    $services = CatalogService::services();
    layout_head(['page' => 'contact', 'title' => 'Contact us', 'canonical' => '/contact', 'description' => 'Talk with the SOWI Home Care team. Call, message or request care across Alameda and Contra Costa counties.']);
    ?>
<main id="main">
  <section class="page-hero">
    <div class="wrap page-hero-inner">
      <span class="eyebrow">Get in touch</span>
      <h1 class="display">We are here to help,<br><em>whenever you are ready.</em></h1>
      <p class="lead">Questions or ready to explore care? Our team will guide you with no pressure or obligation.</p>
    </div>
  </section>

  <section class="section">
    <div class="wrap contact-grid">
      <div class="contact-info">
        <div class="info-card"><span class="info-ic"><?= ph('phone') ?></span><div><span class="t-label">Call us directly</span><a href="<?= e(tel_link()) ?>"><?= e(pretty_phone()) ?></a><small>Answered 24 hours</small></div></div>
        <div class="info-card"><span class="info-ic"><?= ph('envelope-simple') ?></span><div><span class="t-label">Email</span><a href="mailto:<?= e((string) setting('business.email', '')) ?>"><?= e((string) setting('business.email', '')) ?></a><small>Replies within one business day</small></div></div>
        <div class="info-card"><span class="info-ic"><?= ph('map-pin') ?></span><div><span class="t-label">Office</span><a href="<?= e((string) setting('business.map_url', '#')) ?>" target="_blank" rel="noopener"><?= e((string) setting('business.address', '')) ?></a><small><?= e((string) setting('business.city', '')) ?>, CA <?= e((string) setting('business.zip', '')) ?></small></div></div>
        <div class="info-card"><span class="info-ic"><?= ph('clock') ?></span><div><span class="t-label">Office hours</span><b>Mon to Fri, 9:00 AM to 5:00 PM</b><small>Calls available 24 hours</small></div></div>
        <div class="info-card"><span class="info-ic"><?= ph('shield-check') ?></span><div><span class="t-label">Licensed</span><b>California HCO# 014700268</b><small>Alameda &amp; Contra Costa counties</small></div></div>
        <a class="btn btn-outline btn-block" href="<?= e(wa_link('Hi SOWI, I would like to talk about care.')) ?>"><?= ph('whatsapp-logo') ?> Message us on WhatsApp</a>
      </div>

      <div class="contact-form-card">
        <h2>Send us a message</h2>
        <form data-contact-form class="form">
          <div class="field"><label for="c-name">Full name</label><input id="c-name" name="name" required autocomplete="name"></div>
          <div class="field-row">
            <div class="field"><label for="c-email">Email</label><input id="c-email" name="email" type="email" required autocomplete="email"></div>
            <div class="field"><label for="c-phone">Phone</label><input id="c-phone" name="phone" type="tel" autocomplete="tel" placeholder="+1 510 555 0134 or +256 742 459 007"></div>
          </div>
          <div class="field"><label for="c-service">Care needed</label>
            <select id="c-service" name="service">
              <option value="">Select a care option</option>
              <?php foreach ($services as $s): ?><option value="<?= e($s['name']) ?>"><?= e($s['name']) ?></option><?php endforeach; ?>
              <option value="Senior placement">Senior placement</option>
            </select>
          </div>
          <div class="field"><label for="c-message">Message</label><textarea id="c-message" name="message" rows="5" required placeholder="Tell us a little about the care you are looking for."></textarea></div>
          <button class="btn btn-lg btn-block" type="submit">Send message</button>
          <p class="form-status" data-form-status aria-live="polite"></p>
        </form>
      </div>
    </div>
  </section>
</main>
<?php
    layout_foot();
}
