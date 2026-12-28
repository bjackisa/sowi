<?php
declare(strict_types=1);

use Sowi\Service\AddressService;
use Sowi\Service\CatalogService;
use Sowi\Service\LocationService;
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
    $customer = current_customer();
    $user = $customer['user'] ?? null;
    $zipParam = preg_replace('/\D/', '', (string) ($_GET['zip'] ?? '')) ?? '';
    $area = $zipParam !== '' ? LocationService::zip($zipParam) : null;
    if ($area && !$area['served']) {
        $area = null;
    }
    $startAtCare = (string) ($_GET['start'] ?? '') === 'care';
    $defaultAddress = $user ? AddressService::defaultAddress((string) $user['id']) : null;
    $savedRecipients = $user ? AddressService::recipients((string) $user['id']) : [];
    layout_head(['page' => 'book', 'title' => 'Book care', 'canonical' => '/book', 'description' => 'Check your ZIP, choose the care and build a schedule across the East Bay.']);
    $bookData = [
        'services' => array_map(static fn ($s) => [
            'code' => $s['code'], 'name' => $s['name'], 'slug' => $s['slug'], 'unit' => $s['unit'],
            'rate_cents' => $s['base_rate_cents'], 'min_hours' => $s['min_hours'], 'max_hours' => $s['max_hours'],
            'image' => service_image($s['image']), 'tagline' => $s['tagline'], 'icon' => $s['icon'],
            'requires_assessment' => ($s['unit'] === 'package' && $s['base_rate_cents'] === 0),
        ], $services),
        'options' => $options,
        'leadHours' => (int) setting('booking.lead_time_hours', 24),
        'frequencies' => PricingService::FREQUENCIES,
        'area' => $area ? [
            'zip' => (string) $area['zip'], 'city' => (string) $area['city'],
            'county' => (string) $area['county'], 'state' => (string) ($area['state'] ?? 'CA'), 'served' => true,
        ] : null,
        'startAtCare' => $startAtCare,
        'contact' => [
            'name' => (string) ($user['full_name'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'phone' => (string) ($user['phone'] ?? ''),
        ],
        'address' => $defaultAddress ? [
            'line1' => (string) $defaultAddress['line1'], 'line2' => (string) ($defaultAddress['line2'] ?? ''),
            'city' => (string) $defaultAddress['city'], 'county' => (string) ($defaultAddress['county'] ?? ''),
            'zip' => (string) $defaultAddress['zip'], 'access_notes' => (string) ($defaultAddress['access_notes'] ?? ''),
        ] : null,
        'recipients' => array_map(static fn ($r) => [
            'id' => $r['id'], 'full_name' => $r['full_name'], 'relationship' => (string) ($r['relationship'] ?? ''),
            'dob' => (string) ($r['dob'] ?? ''), 'phone' => (string) ($r['phone'] ?? ''),
            'mobility_notes' => (string) ($r['mobility_notes'] ?? ''), 'conditions_summary' => (string) ($r['conditions_summary'] ?? ''),
        ], $savedRecipients),
    ];
    ?>
<main id="main" class="book-page">
  <section class="book-hero">
    <div class="wrap book-hero-grid">
      <div class="book-hero-copy">
        <span class="eyebrow">Book care</span>
        <h1 class="display">Care, in five<br><em>calm steps.</em></h1>
        <p class="lead">Check your ZIP, choose the care, set the schedule.</p>
      </div>
      <figure class="book-hero-figure">
        <img src="<?= e(photo('care-team.jpg')) ?>" alt="A care coordinator listening to a family at home">
        <figcaption class="glass"><?= ph('shield-check', '', 'fill') ?> Licensed in California</figcaption>
      </figure>
    </div>
  </section>

  <section class="section book-section">
    <div class="wrap booking-layout" data-booking>
      <section class="booking-main">
        <ol class="book-steps" data-book-steps>
          <li class="is-current" data-step-label="1"><span>1</span>Location</li>
          <li data-step-label="2"><span>2</span>Care</li>
          <li data-step-label="3"><span>3</span>Schedule</li>
          <li data-step-label="4"><span>4</span>Details</li>
          <li data-step-label="5"><span>5</span>Review</li>
        </ol>

        <form class="book-form" data-book-form novalidate>
          <input type="hidden" name="zip" data-zip value="<?= e($area['zip'] ?? '') ?>">
          <input type="hidden" name="county" data-county value="<?= e($area['county'] ?? '') ?>">
          <input type="hidden" name="city" data-city value="<?= e($area['city'] ?? '') ?>">
          <input type="hidden" name="state" value="CA">
          <input type="hidden" name="recipient[relationship]" data-relationship value="Self">

          <fieldset class="book-step" data-step="1">
            <legend>Where is care needed?</legend>
            <p class="step-sub">We confirm coverage before you choose care.</p>
            <div class="zip-verify">
              <div class="field"><label for="zip">ZIP code</label><input id="zip" name="zip_input" inputmode="numeric" maxlength="5" autocomplete="postal-code" placeholder="94608" data-zip-input value="<?= e($area['zip'] ?? '') ?>"></div>
              <button class="btn btn-lg" type="button" data-zip-check><?= ph('map-pin') ?> Check ZIP</button>
            </div>
            <div class="area-result" data-area-result <?= $area ? '' : 'hidden' ?>>
              <span class="area-pulse"></span>
              <div><b data-area-city><?= e($area['city'] ?? '') ?></b><span data-area-county><?= e(($area['county'] ?? '') . ' County') ?></span></div>
              <button class="link-arrow" type="button" data-area-change>Change</button>
            </div>
            <div class="area-no" data-area-no hidden>
              <?= ph('map-pin-line') ?>
              <div><b>Outside our service area</b><span>We serve Alameda and Contra Costa counties.</span></div>
              <a class="btn btn-sm btn-outline" href="<?= e(tel_link()) ?>">Call us</a>
            </div>
            <div class="book-nav"><span></span><button class="btn btn-lg" type="button" data-next <?= $area ? '' : 'disabled' ?>>Continue <?= ph('arrow-right') ?></button></div>
          </fieldset>

          <fieldset class="book-step" data-step="2" hidden>
            <legend>Who is the care for?</legend>
            <div class="who-grid">
              <label class="who-opt"><input type="radio" name="recipient_for" value="self" checked><span class="who-body"><?= ph('user-circle') ?><b>Myself</b></span></label>
              <label class="who-opt"><input type="radio" name="recipient_for" value="parent"><span class="who-body"><?= ph('users-three') ?><b>Parent</b></span></label>
              <label class="who-opt"><input type="radio" name="recipient_for" value="spouse"><span class="who-body"><?= ph('heart') ?><b>Spouse or partner</b></span></label>
              <label class="who-opt"><input type="radio" name="recipient_for" value="relative"><span class="who-body"><?= ph('users-four') ?><b>Relative</b></span></label>
              <label class="who-opt"><input type="radio" name="recipient_for" value="friend"><span class="who-body"><?= ph('handshake') ?><b>Friend</b></span></label>
              <label class="who-opt"><input type="radio" name="recipient_for" value="other"><span class="who-body"><?= ph('dots-three-circle') ?><b>Other</b></span></label>
            </div>
            <div class="field" data-recipient-name hidden><label for="recipient-name">Their full name</label><input id="recipient-name" name="recipient[full_name]" autocomplete="off"></div>
            <div class="field" data-relationship-other hidden><label for="relationship-other">Relationship</label><input id="relationship-other" name="recipient[relationship_other]" placeholder="Aunt, neighbour, friend"></div>
            <div class="field">
              <label for="service">Care service</label>
              <select id="service" name="service_code" data-service required>
                <option value="" disabled <?= $selected ? '' : 'selected' ?>>Choose care</option>
                <?php foreach ($services as $s): ?>
                <option value="<?= e($s['code']) ?>" <?= $selected && $s['code'] === $selected['code'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="service-preview" data-service-preview></div>
            <div class="field-grid">
              <div class="field"><label for="r-dob">Date of birth</label><input id="r-dob" name="recipient[dob]" type="date"></div>
              <div class="field"><label for="r-phone">Recipient phone</label><input id="r-phone" name="recipient[phone]" type="tel" placeholder="Optional"></div>
            </div>
            <div class="field"><label for="r-mobility">Mobility and daily needs</label><textarea id="r-mobility" name="recipient[mobility_notes]" rows="2" placeholder="Walking, transfers, bathroom support, equipment in the home"></textarea></div>
            <div class="field"><label for="r-conditions">Conditions and allergies</label><textarea id="r-conditions" name="recipient[conditions_summary]" rows="2" placeholder="Dementia, Parkinson's, diabetes, allergies"></textarea></div>
            <div class="book-nav"><button class="btn btn-ghost" type="button" data-prev><?= ph('arrow-left') ?> Back</button><button class="btn btn-lg" type="button" data-next>Continue <?= ph('arrow-right') ?></button></div>
          </fieldset>

          <fieldset class="book-step" data-step="3" hidden>
            <legend>When should care begin?</legend>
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
            <div class="field"><label>Add-ons</label>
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
            <div class="book-nav"><button class="btn btn-ghost" type="button" data-prev><?= ph('arrow-left') ?> Back</button><button class="btn btn-lg" type="button" data-next>Continue <?= ph('arrow-right') ?></button></div>
          </fieldset>

          <fieldset class="book-step" data-step="4" hidden>
            <legend>Where and who we contact</legend>
            <div class="area-summary glass"><?= ph('map-pin') ?><span data-area-summary></span></div>
            <div class="field"><label for="line1">Street address</label><input id="line1" name="address_line1" autocomplete="address-line1" value="<?= e($defaultAddress['line1'] ?? '') ?>" required></div>
            <div class="field"><label for="line2">Apartment, suite, unit</label><input id="line2" name="address_line2" autocomplete="address-line2" value="<?= e($defaultAddress['line2'] ?? '') ?>"></div>
            <div class="field-grid">
              <div class="field"><label for="city">City</label><input id="city" data-city-display readonly placeholder="From ZIP" value="<?= e($area['city'] ?? '') ?>"></div>
              <div class="field"><label for="county">County</label><input id="county" data-county-display readonly placeholder="From ZIP" value="<?= e(($area['county'] ?? '') ? ($area['county'] . ' County') : '') ?>"></div>
            </div>
            <div class="field"><label for="access">Parking, gate or access notes</label><input id="access" name="access_notes" placeholder="Optional" value="<?= e($defaultAddress['access_notes'] ?? '') ?>"></div>
            <div class="field-grid">
              <div class="field"><label for="c-name">Your full name</label><input id="c-name" name="contact[name]" autocomplete="name" value="<?= e($user['full_name'] ?? '') ?>" required></div>
              <div class="field"><label for="c-email">Email</label><input id="c-email" name="contact[email]" type="email" autocomplete="email" value="<?= e($user['email'] ?? '') ?>" required></div>
              <div class="field"><label for="c-phone">Phone</label><input id="c-phone" name="contact[phone]" type="tel" autocomplete="tel" placeholder="+1 510 555 0134 or +256 742 459 007" value="<?= e($user['phone'] ?? '') ?>" required></div>
            </div>
            <div class="field"><label for="notes">Anything else we should know?</label><textarea id="notes" name="care_notes" rows="3" placeholder="Optional"></textarea></div>
            <div class="book-nav"><button class="btn btn-ghost" type="button" data-prev><?= ph('arrow-left') ?> Back</button><button class="btn btn-lg" type="button" data-next>Review <?= ph('arrow-right') ?></button></div>
          </fieldset>

          <fieldset class="book-step" data-step="5" hidden>
            <legend>Review and confirm</legend>
            <div class="review-grid" data-review></div>
            <div class="form-error" data-form-error hidden></div>
            <div class="book-nav"><button class="btn btn-ghost" type="button" data-prev><?= ph('arrow-left') ?> Back</button><button class="btn btn-lg" type="submit" data-book-submit><?= ph('calendar-check') ?> Confirm booking</button></div>
          </fieldset>
        </form>
      </section>

      <aside class="booking-aside">
        <div class="summary-card glass" data-summary><div class="summary-loading">Building your estimate...</div></div>
        <div class="aside-card">
          <h3>How it works</h3>
          <ol class="mini-steps">
            <li><span>1</span><div><b>Check your ZIP</b><small>We confirm coverage first.</small></div></li>
            <li><span>2</span><div><b>Choose the care</b><small>Tell us who it is for.</small></div></li>
            <li><span>3</span><div><b>Confirm the plan</b><small>A coordinator calls you.</small></div></li>
          </ol>
        </div>
        <a class="aside-card aside-help" href="<?= e(tel_link()) ?>"><?= ph('phone') ?><span><b>Talk to a coordinator</b><small><?= e(pretty_phone()) ?></small></span><?= ph('arrow-right') ?></a>
      </aside>
    </div>
  </section>
</main>
<script>window.SOWI_BOOK=<?= json_encode($bookData, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<?php
    layout_foot();
}
