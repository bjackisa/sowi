<?php
declare(strict_types=1);

use Sowi\App;
use Sowi\Service\AddressService;
use Sowi\Service\BookingService;
use Sowi\Service\DocumentService;
use Sowi\Service\InvoiceService;

function page_booking(string $ref): void
{
    $b = BookingService::byRef($ref);
    if (!$b) {
        page_404();
        return;
    }
    $customer = current_customer();
    if (!$customer || $customer['user']['id'] !== $b['user_id']) {
        layout_head(['page' => 'booking', 'title' => 'Booking ' . $ref, 'minimal' => true]);
        ?><main id="main" class="pay-page"><div class="pay-shell"><a class="brand pay-brand" href="<?= e(url('/')) ?>"><?= brand_logo() ?></a>
        <div class="signin-gate"><h1>Sign in to view this booking.</h1><a class="btn" href="<?= e(url('/login?next=/booking/' . $ref)) ?>">Sign in</a></div></div></main><?php
        layout_foot();
        return;
    }
    $history = BookingService::history((string) $b['id']);
    $invoices = array_values(array_filter(InvoiceService::forUser((string) $b['user_id']), static fn ($i) => $i['booking_id'] === $b['id']));
    $docs = array_values(array_filter(DocumentService::forUser((string) $b['user_id']), static fn ($d) => ($d['ref'] ?? '') !== '' ));
    $caregiver = !empty($b['assigned_caregiver_id']) ? App::instance()->one('SELECT * FROM caregivers WHERE id = ?', [$b['assigned_caregiver_id']]) : null;
    $recipient = !empty($b['care_recipient_id']) ? AddressService::recipient((string) $b['care_recipient_id']) : null;
    $paid = (string) ($_GET['paid'] ?? '') === '1';
    $steps = ['requested' => 'Requested', 'scheduled' => 'Scheduled', 'in_progress' => 'In progress', 'completed' => 'Completed'];
    $order = array_keys($steps);
    $currentIdx = array_search($b['status'], $order, true);
    layout_head(['page' => 'booking', 'title' => 'Booking ' . $b['ref'], 'canonical' => '/booking/' . $b['ref']]);
    ?>
<main id="main" class="account-page">
  <section class="section">
    <div class="wrap account-wrap">
      <a class="back-link" href="<?= e(url('/account')) ?>"><?= ph('arrow-left') ?> My account</a>
      <?php if ($paid): ?><div class="notice success"><?= ph('check-circle', '', 'fill') ?> Payment received. Your care is being scheduled.</div><?php endif; ?>
      <div class="booking-head">
        <div>
          <span class="eyebrow">Booking <?= e($b['ref']) ?></span>
          <h1 class="t-h1"><?= e($b['service_name']) ?></h1>
          <span class="status-badge status-<?= e($b['status']) ?>"><?= e($b['status_label']) ?></span>
        </div>
        <div class="booking-head-actions">
          <?php if (!in_array($b['status'], ['completed', 'cancelled'], true)): ?><button class="btn btn-outline" data-cancel-booking="<?= e($b['ref']) ?>">Cancel booking</button><?php endif; ?>
        </div>
      </div>

      <?php if ($b['status'] !== 'cancelled'): ?>
      <div class="timeline">
        <?php foreach ($steps as $k => $label): $idx = array_search($k, $order, true); ?>
        <div class="tl-step <?= $currentIdx !== false && $idx <= $currentIdx ? 'is-done' : '' ?> <?= $b['status'] === $k ? 'is-current' : '' ?>">
          <span class="tl-dot"><?= $currentIdx !== false && $idx < $currentIdx ? ph('check') : ($idx + 1) ?></span><span><?= e($label) ?></span>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div class="booking-grid">
        <div class="booking-main">
          <div class="panel">
            <h3>Care details</h3>
            <dl class="detail-list">
              <div><dt>Schedule</dt><dd><?= e(freq_label((string) $b['frequency'])) ?> · <?= (int) $b['hours_per_visit'] ?> hours per visit · <?= (int) $b['visits_per_week'] ?> visits/week</dd></div>
              <div><dt>Starts</dt><dd><?= $b['start_date'] ? e(date('l, j F Y', strtotime((string) $b['start_date']))) : 'To be confirmed' ?><?= $b['start_time'] ? ' at ' . e(date('g:i A', strtotime((string) $b['start_time']))) : '' ?></dd></div>
              <div><dt>Address</dt><dd><?= e(trim(($b['address_line1'] ?? '') . ' ' . ($b['address_line2'] ?? ''))) ?>, <?= e($b['city']) ?>, <?= e($b['state']) ?> <?= e($b['zip']) ?></dd></div>
              <?php if ($recipient): ?><div><dt>Care recipient</dt><dd><?= e($recipient['full_name']) ?><?= $recipient['relationship'] ? ' (' . e($recipient['relationship']) . ')' : '' ?></dd></div><?php endif; ?>
              <?php if ($caregiver): ?><div><dt>Caregiver</dt><dd><?= e($caregiver['full_name']) ?> · <?= e($caregiver['role']) ?></dd></div><?php endif; ?>
              <?php if (!empty($b['care_notes'])): ?><div><dt>Notes</dt><dd><?= e($b['care_notes']) ?></dd></div><?php endif; ?>
            </dl>
          </div>

          <div class="panel">
            <h3>Care timeline</h3>
            <ul class="history-list">
              <?php foreach ($history as $h): ?>
              <li><span class="hist-dot"></span><div><b><?= e(ucfirst(str_replace('_', ' ', (string) $h['status']))) ?></b><?php if (!empty($h['note'])): ?><span><?= e($h['note']) ?></span><?php endif; ?><small><?= e(date('M j, Y g:i A', strtotime((string) $h['created_at']))) ?></small></div></li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>

        <aside class="booking-aside">
          <?php foreach ($invoices as $inv): ?>
          <div class="panel invoice-panel">
            <div class="ip-head"><span class="eyebrow">Invoice <?= e($inv['ref']) ?></span><span class="status-badge status-<?= e($inv['status']) ?>"><?= e(ucfirst($inv['status'])) ?></span></div>
            <div class="ip-total"><?= e(money($inv['total_cents'])) ?></div>
            <div class="ip-rows">
              <div><span>Paid</span><span><?= e(money($inv['amount_paid_cents'])) ?></span></div>
              <div><span>Balance</span><span><?= e(money($inv['balance_cents'])) ?></span></div>
            </div>
            <?php if ($inv['balance_cents'] > 0): ?><a class="btn btn-block" href="<?= e(url('/pay/' . $inv['ref'])) ?>">Pay <?= e(money(InvoiceService::dueNow($inv))) ?></a>
            <?php else: ?><a class="btn btn-outline btn-block" href="<?= e(url('/document/invoice-' . preg_replace('/[^A-Za-z0-9]+/', '', $inv['ref']))) ?>" target="_blank">View receipt</a><?php endif; ?>
          </div>
          <?php endforeach; ?>
          <div class="panel help-panel">
            <h3>Need to change something?</h3>
            <a class="btn btn-outline btn-block" href="<?= e(tel_link()) ?>"><?= ph('phone') ?> <?= e(pretty_phone()) ?></a>
            <a class="link-arrow center" href="<?= e(wa_link('Hi SOWI, I have a question about booking ' . $b['ref'] . '.')) ?>"><?= ph('whatsapp-logo') ?> WhatsApp the care team</a>
          </div>
        </aside>
      </div>
    </div>
  </section>
</main>
<?php
    layout_foot();
}
