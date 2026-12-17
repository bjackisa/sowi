<?php
declare(strict_types=1);

use Sowi\Service\CatalogService;
use Sowi\Service\PricingService;

function page_book(): void
{
    $services = CatalogService::services();
    $options = CatalogService::options();
    $preselect = (string) ($_GET['service'] ?? '');
    $selected = null;
    foreach ($services as $s) {
        if ($s['slug'] === $preselect || $s['code'] === $preselect) {
            $selected = $s;
        }
    }
    $selected = $selected ?? ($services[0] ?? null);
    layout_head(['page' => 'book', 'title' => 'Book care', 'canonical' => '/book', 'description' => 'Build a care plan and book trusted in-home care across the East Bay.']);
    $bookData = [
        'services' => array_map(static fn ($s) => [
            'code' => $s['code'], 'name' => $s['name'], 'slug' => $s['slug'], 'unit' => $s['unit'],
            'rate_cents' => $s['base_rate_cents'], 'min_hours' => $s['min_hours'], 'max_hours' => $s['max_hours'],
            'requires_assessment' => ($s['unit'] === 'package' && $s['base_rate_cents'] === 0),
        ], $services),
        'options' => $options,
        'leadHours' => (int) setting('booking.lead_time_hours', 24),
        'frequencies' => PricingService::FREQUENCIES,
    ];
    ?>
<main id="main" class="book-page">
  <section class="page-hero page-hero-sm">
    <div class="wrap page-hero-inner">
      <span class="eyebrow">Book care</span>
      <h1 class="display">Build your care plan.</h1>
      <p class="lead">Choose the care, the schedule and the address. See the price before you book.</p>
    </div>
  </section>

  <section class="section book-section">
    <div class="wrap book-grid">
      <form class="book-form" data-book-form novalidate>
        <input type="hidden" name="county" data-county value="Alameda">
        <input type="hidden" name="city" data-city value="">

        <div class="form-section">
          <div class="fs-head"><span class="fs-n">01</span><div><h2>Care</h2><p>What kind of support is needed?</p></div></div>
          <div class="field">
            <label for="service">Care service</label>
            <select id="service" name="service_code" data-service required>
              <?php foreach ($services as $s): ?>
              <option value="<?= e($s['code']) ?>" <?= $selected && $s['code'] === $selected['code'] ? 'selected' : '' ?>>
                <?= e($s['name']) ?> (<?= $s['unit'] === 'hour' ? money_short($s['base_rate_cents']) . '/hr' : ($s['base_rate_cents'] ? money($s['base_rate_cents']) : 'complimentary') ?>)
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field-grid">
            <div class="field"><label for="r-name">Care recipient</label><input id="r-name" name="recipient[full_name]" placeholder="Who is the care for?" autocomplete="off"></div>
            <div class="field"><label for="r-rel">Relationship to you</label><input id="r-rel" name="recipient[relationship]" placeholder="Mother, father, self"></div>
            <div class="field"><label for="r-dob">Date of birth</label><input id="r-dob" name="recipient[dob]" type="date"></div>
            <div class="field"><label for="r-phone">Recipient phone</label><input id="r-phone" name="recipient[phone]" type="tel" placeholder="Optional"></div>
          </div>
          <div class="field"><label for="r-mobility">Mobility and daily needs</label><textarea id="r-mobility" name="recipient[mobility_notes]" rows="2" placeholder="Walking, transfers, bathroom support, equipment in the home"></textarea></div>
          <div class="field"><label for="r-conditions">Conditions and allergies</label><textarea id="r-conditions" name="recipient[conditions_summary]" rows="2" placeholder="Dementia, Parkinson's, diabetes, allergies"></textarea></div>
          <div class="field-grid">
            <div class="field"><label for="r-phys">Physician</label><input id="r-phys" name="recipient[physician_name]" placeholder="Optional"></div>
            <div class="field"><label for="r-physph">Physician phone</label><input id="r-physph" name="recipient[physician_phone]" type="tel" placeholder="Optional"></div>
          </div>
        </div>

        <div class="form-section">
          <div class="fs-head"><span class="fs-n">02</span><div><h2>Schedule</h2><p>How often and when?</p></div></div>
          <div class="field-grid">
            <div class="field"><label for="frequency">Frequency</label>
              <select id="frequency" name="frequency" data-frequency>
                <?php foreach (PricingService::FREQUENCIES as $k => $label): ?><option value="<?= e($k) ?>" <?= $k === 'weekly' ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="field"><label for="hours">Hours per visit</label><input id="hours" name="hours_per_visit" type="number" min="1" max="24" step="0.5" value="4" data-hours></div>
            <div class="field" data-visits-field><label for="visits">Visits per week</label><input id="visits" name="visits_per_week" type="number" min="1" max="7" value="5" data-visits></div>
            <div class="field"><label for="start_date">Start date</label><input id="start_date" name="start_date" type="date" data-date></div>
            <div class="field"><label for="start_time">Preferred start time</label><input id="start_time" name="start_time" type="time" value="09:00" data-time></div>
          </div>
          <div class="field"><label>Days of care</label>
            <div class="day-picker" data-days>
              <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $i => $d): ?>
              <label><input type="checkbox" name="days[]" value="<?= $i + 1 ?>" <?= $i < 5 ? 'checked' : '' ?>><span><?= $d ?></span></label>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div class="form-section">
          <div class="fs-head"><span class="fs-n">03</span><div><h2>Care address</h2><p>Where the care will be delivered.</p></div></div>
          <div class="field"><label for="line1">Street address</label><input id="line1" name="address_line1" autocomplete="address-line1" required></div>
          <div class="field"><label for="line2">Apartment, suite, unit</label><input id="line2" name="address_line2" autocomplete="address-line2"></div>
          <div class="field-grid">
            <div class="field"><label for="zip">ZIP code</label><input id="zip" name="zip" inputmode="numeric" maxlength="5" autocomplete="postal-code" required data-zip><span class="field-hint" data-zip-hint></span></div>
            <div class="field"><label for="city">City</label><input id="city" name="city_display" readonly data-city-display placeholder="From ZIP"></div>
            <div class="field"><label for="county">County</label><input id="county" name="county_display" readonly data-county-display placeholder="From ZIP"></div>
          </div>
          <div class="field"><label for="access">Parking, gate or access notes</label><input id="access" name="access_notes" placeholder="Optional"></div>
        </div>

        <div class="form-section">
          <div class="fs-head"><span class="fs-n">04</span><div><h2>Add-ons</h2><p>Optional extras for the home.</p></div></div>
          <div class="option-grid">
            <?php foreach ($options as $o): ?>
            <label class="option-card">
              <input type="checkbox" name="options[]" value="<?= e($o['code']) ?>" data-option>
              <span class="option-body"><b><?= e($o['name']) ?></b><small><?= e($o['description']) ?></small></span>
              <span class="option-price"><?= e(money($o['price_cents'])) ?><?= $o['unit'] === 'hour' ? '<small>/hr</small>' : '' ?></span>
            </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="form-section">
          <div class="fs-head"><span class="fs-n">05</span><div><h2>Your details</h2><p>Where we send confirmation and invoices.</p></div></div>
          <div class="field-grid">
            <div class="field"><label for="c-name">Full name</label><input id="c-name" name="contact[name]" autocomplete="name" required></div>
            <div class="field"><label for="c-email">Email</label><input id="c-email" name="contact[email]" type="email" autocomplete="email" required></div>
            <div class="field"><label for="c-phone">Phone</label><input id="c-phone" name="contact[phone]" type="tel" autocomplete="tel" placeholder="(510) 555-0134" required></div>
          </div>
          <div class="field"><label for="notes">Anything else we should know?</label><textarea id="notes" name="care_notes" rows="3" placeholder="Optional"></textarea></div>
        </div>

        <div class="form-error" data-form-error hidden></div>
      </form>

      <aside class="book-summary">
        <div class="summary-card" data-summary>
          <div class="summary-loading">Building your estimate…</div>
        </div>
        <div class="summary-note"><?= ph('lock') ?> Secure card payment. Deposit due today, balance billed after care begins.</div>
      </aside>
    </div>
  </section>
</main>
<script>window.SOWI_BOOK=<?= json_encode($bookData, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<?php
    layout_foot();
}
