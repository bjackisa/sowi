<?php
declare(strict_types=1);

use Sowi\Service\BookingService;
use Sowi\Service\DocumentService;
use Sowi\Service\InvoiceService;
use Sowi\Service\StripeGateway;

function page_pay(string $ref): void
{
    $invoice = InvoiceService::byRef($ref);
    if (!$invoice) {
        page_404();
        return;
    }
    DocumentService::ensureInvoice($invoice);
    $booking = $invoice['booking_id'] ? BookingService::get((string) $invoice['booking_id']) : null;
    if ($booking && (string) $booking['status'] === 'assessment') {
        header('Location: ' . url('/booking/' . $booking['ref']));
        exit;
    }
    $due = InvoiceService::dueNow($invoice);
    $demo = StripeGateway::demo();
    $mode = StripeGateway::mode();
    layout_head(['page' => 'pay', 'title' => 'Pay invoice ' . $invoice['ref'], 'canonical' => '/pay/' . $invoice['ref'], 'minimal' => true]);
    ?>
<main id="main" class="pay-page">
  <div class="pay-shell">
    <a class="brand pay-brand" href="<?= e(url('/')) ?>"><?= brand_logo() ?></a>
    <div class="pay-grid">
      <section class="pay-summary">
        <span class="eyebrow">Invoice <?= e($invoice['ref']) ?></span>
        <h1 class="pay-amount"><?= e(money($due > 0 ? $due : $invoice['total_cents'])) ?></h1>
        <p class="pay-due"><?= $due > 0 && $due < $invoice['total_cents'] ? 'Deposit due today' : ($invoice['balance_cents'] === 0 ? 'Invoice paid in full' : 'Amount due') ?></p>
        <?php if ($booking): ?>
        <div class="pay-booking">
          <div class="pb-ic"><?= ph('hand-heart', '', 'fill') ?></div>
          <div><b><?= e($booking['service_name']) ?></b><span><?= e(freq_label((string) $booking['frequency'])) ?> · <?= (int) $booking['hours_per_visit'] ?> h per visit · <?= (int) $booking['visits_per_week'] ?> visits/week</span>
          <span><?= $booking['start_date'] ? e(date('l, j F Y', strtotime((string) $booking['start_date']))) : '' ?><?= $booking['start_time'] ? ' at ' . e(date('g:i A', strtotime((string) $booking['start_time']))) : '' ?></span></div>
        </div>
        <?php endif; ?>
        <div class="pay-lines">
          <?php foreach ($invoice['line_items'] as $line): ?>
          <div class="pay-line"><span><?= e($line['label']) ?></span><span><?= e(money($line['amount_cents'])) ?></span></div>
          <?php endforeach; ?>
          <div class="pay-line"><span>Subtotal</span><span><?= e(money($invoice['subtotal_cents'])) ?></span></div>
          <div class="pay-line"><span>Sales tax<?= (int) $invoice['tax_cents'] === 0 ? ' (services exempt)' : '' ?></span><span><?= e(money($invoice['tax_cents'])) ?></span></div>
          <div class="pay-line pay-total"><span>Invoice total</span><span><?= e(money($invoice['total_cents'])) ?></span></div>
          <?php if ((int) $invoice['amount_paid_cents'] > 0): ?><div class="pay-line"><span>Already paid</span><span>-<?= e(money($invoice['amount_paid_cents'])) ?></span></div><?php endif; ?>
        </div>
        <div class="pay-foot">
          <a class="link-arrow" href="<?= e(url('/document/invoice-' . preg_replace('/[^A-Za-z0-9]+/', '', $invoice['ref']))) ?>" target="_blank"><?= ph('file-pdf') ?> View invoice PDF</a>
        </div>
      </section>

      <section class="pay-card-wrap">
        <div class="pay-card">
          <div class="pay-card-head">
            <h2><?= $invoice['balance_cents'] === 0 ? 'Paid in full' : 'Pay securely' ?></h2>
            <?php if ($mode === 'test'): ?><span class="mode-pill">Test mode</span><?php endif; ?>
          </div>
          <?php if ($invoice['balance_cents'] === 0): ?>
            <div class="pay-done"><?= ph('check-circle', '', 'fill') ?><p>This invoice is paid. Thank you.</p>
              <?php if ($booking): ?><a class="btn btn-block" href="<?= e(url('/booking/' . $booking['ref'])) ?>">View booking</a><?php endif; ?>
            </div>
          <?php elseif ($demo): ?>
            <form class="demo-card" data-demo-form>
              <div class="field"><label for="card-name">Name on card</label><input id="card-name" name="card_name" value="<?= e($booking['contact_name'] ?? '') ?>" autocomplete="cc-name"></div>
              <div class="field"><label for="card-num">Card number</label><input id="card-num" name="card_number" inputmode="numeric" value="4242 4242 4242 4242" autocomplete="cc-number"></div>
              <div class="field-row">
                <div class="field"><label for="card-exp">Expiry</label><input id="card-exp" name="exp" value="12 / 29" autocomplete="cc-exp"></div>
                <div class="field"><label for="card-cvc">CVC</label><input id="card-cvc" name="cvc" value="123" inputmode="numeric" autocomplete="cc-csc"></div>
              </div>
              <button class="btn btn-lg btn-block" type="submit">Pay <?= e(money($due)) ?></button>
              <p class="form-status" data-form-status aria-live="polite"></p>
              <p class="demo-note"><?= ph('info') ?> Demo checkout. No real card is charged.</p>
            </form>
          <?php else: ?>
            <p class="pay-copy">Pay by card. You will be taken to Stripe to complete the payment securely.</p>
            <button class="btn btn-lg btn-block" data-stripe-pay>Pay <?= e(money($due)) ?> <?= ph('arrow-right') ?></button>
            <p class="form-status" data-form-status aria-live="polite"></p>
            <div class="pay-trust"><?= ph('lock') ?> Secured by Stripe · <?= ph('shield-check') ?> Encrypted</div>
          <?php endif; ?>
        </div>
        <a class="pay-back" href="<?= $booking ? e(url('/booking/' . $booking['ref'])) : e(url('/')) ?>"><?= ph('arrow-left') ?> <?= $booking ? 'Back to booking' : 'Back to home' ?></a>
      </section>
    </div>
  </div>
</main>
<script>window.SOWI_PAY=<?= json_encode([
    'invoiceRef' => $invoice['ref'],
    'mode' => $mode,
    'demo' => $demo,
    'dueCents' => $due,
    'publishableKey' => StripeGateway::publishableKey(),
    'bookingRef' => $booking['ref'] ?? null,
], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<?php
    layout_foot();
}
