<?php
declare(strict_types=1);

use Sowi\Service\AddressService;
use Sowi\Service\BookingService;
use Sowi\Service\DocumentService;
use Sowi\Service\InvoiceService;

function page_login(): void
{
    $customer = current_customer();
    if ($customer) {
        header('Location: ' . url('/account'));
        exit;
    }
    $next = (string) ($_GET['next'] ?? '/account');
    layout_head(['page' => 'login', 'title' => 'Sign in', 'minimal' => true]);
    ?>
<main id="main" class="auth-page">
  <div class="auth-bg" style="background-image:url('<?= e(photo('care-team.jpg')) ?>')"></div>
  <div class="auth-shell">
    <a class="brand auth-brand" href="<?= e(url('/')) ?>"><?= brand_logo() ?></a>
    <div class="auth-card glass">
      <div class="auth-card-head">
        <span class="eyebrow">Welcome</span>
        <h1>Sign in</h1>
      </div>
      <div class="auth-tabs" data-auth-tabs>
        <button class="is-on" type="button" data-auth-tab="email"><?= ph('envelope-simple') ?> Email</button>
        <button type="button" data-auth-tab="whatsapp"><?= ph('whatsapp-logo') ?> WhatsApp</button>
      </div>
      <form class="form auth-form" data-login-form data-next="<?= e($next) ?>">
        <input type="hidden" name="channel" value="email">
        <div class="field" data-step-identifier>
          <label for="login-identifier" data-identifier-label>Email address</label>
          <input id="login-identifier" name="identifier" type="email" autocomplete="email" inputmode="email" required>
        </div>
        <div class="field" data-step-name hidden>
          <label for="login-name">Your full name</label>
          <input id="login-name" name="full_name" autocomplete="name" placeholder="First and last name">
        </div>
        <div class="field" data-step-code hidden>
          <label for="login-code">6-digit code</label>
          <input id="login-code" name="code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" class="otp-input">
          <span class="field-hint" data-code-hint></span>
        </div>
        <button class="btn btn-lg btn-block" type="submit" data-login-submit><?= ph('paper-plane-tilt') ?> Email me a code</button>
        <p class="form-status" data-form-status aria-live="polite"></p>
        <button class="auth-back" type="button" data-auth-back hidden><?= ph('arrow-left') ?> Use a different method</button>
      </form>
      <div class="auth-alt">
        <a href="<?= e(url('/')) ?>"><?= ph('arrow-left') ?> Home</a>
        <a href="<?= e(url('/admin/')) ?>">Staff sign in</a>
      </div>
    </div>
    <div class="auth-note glass">
      <?= ph('shield-check', '', 'fill') ?>
      <span>Your code is private. Never share it.</span>
    </div>
  </div>
</main>
<?php
    layout_foot();
}

function page_account(): void
{
    $customer = current_customer();
    if (!$customer || $customer['kind'] !== 'session') {
        header('Location: ' . url('/login?next=/account'));
        exit;
    }
    $user = $customer['user'];
    $bookings = BookingService::forUser((string) $user['id']);
    $invoices = InvoiceService::forUser((string) $user['id']);
    $docs = DocumentService::forUser((string) $user['id']);
    $recipients = AddressService::recipients((string) $user['id']);
    $upcoming = array_values(array_filter($bookings, static fn ($b) => !in_array($b['status'], ['completed', 'cancelled'], true)));
    $balance = array_sum(array_map(static fn ($i) => (int) $i['balance_cents'], $invoices));
    layout_head(['page' => 'account', 'title' => 'My account', 'canonical' => '/account']);
    ?>
<main id="main" class="account-page">
  <section class="section">
    <div class="wrap account-wrap">
      <div class="account-head">
        <div class="ah-left"><span class="avatar lg"><?= e(initials($user['full_name'])) ?></span><div><span class="eyebrow">My account</span><h1><?= e($user['full_name']) ?></h1><span class="ah-meta"><?= e($user['email']) ?><?= $user['phone'] ? ' · ' . e(pretty_phone($user['phone'])) : '' ?></span></div></div>
        <div class="ah-actions"><a class="btn" href="<?= e(url('/book')) ?>">Book care</a><button class="btn btn-outline" data-logout>Sign out</button></div>
      </div>

      <div class="acct-stats">
        <div class="acct-stat"><span class="as-ic"><?= ph('calendar-check') ?></span><div><b><?= count($upcoming) ?></b><span>Upcoming visits</span></div></div>
        <div class="acct-stat"><span class="as-ic"><?= ph('receipt') ?></span><div><b><?= e(money($balance)) ?></b><span>Balance</span></div></div>
        <div class="acct-stat"><span class="as-ic"><?= ph('file-text') ?></span><div><b><?= count($docs) ?></b><span>Documents</span></div></div>
        <div class="acct-stat"><span class="as-ic"><?= ph('users-three') ?></span><div><b><?= count($recipients) ?></b><span>Care recipients</span></div></div>
      </div>

      <div class="acct-grid">
        <div class="acct-main">
          <div class="panel">
            <div class="panel-head"><h2>Upcoming care</h2><a class="link-arrow" href="<?= e(url('/book')) ?>">Book more <?= ph('arrow-right') ?></a></div>
            <?php if (!$upcoming): ?>
              <div class="empty-state"><?= ph('calendar-plus') ?><p>No upcoming care yet.</p><a class="btn" href="<?= e(url('/book')) ?>">Book care</a></div>
            <?php else: ?>
            <div class="booking-list">
              <?php foreach ($upcoming as $b): ?>
              <a class="booking-row" href="<?= e(url('/booking/' . $b['ref'])) ?>">
                <img src="<?= e(service_image($b['service_image'] ?? '')) ?>" alt="">
                <div class="br-body"><b><?= e($b['service_name']) ?></b><span><?= e(freq_label((string) $b['frequency'])) ?> · <?= $b['start_date'] ? e(date('M j, Y', strtotime((string) $b['start_date']))) : 'Date to confirm' ?><?= $b['start_time'] ? ' · ' . e(date('g:i A', strtotime((string) $b['start_time']))) : '' ?></span></div>
                <span class="status-badge status-<?= e($b['status']) ?>"><?= e($b['status_label']) ?></span>
                <?= ph('caret-right') ?>
              </a>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>

          <div class="panel">
            <div class="panel-head"><h2>Invoices</h2></div>
            <?php if (!$invoices): ?><div class="empty-state"><?= ph('receipt') ?><p>No invoices yet.</p></div><?php else: ?>
            <div class="table-wrap"><table class="data-table"><thead><tr><th>Invoice</th><th>Date</th><th>Total</th><th>Balance</th><th></th></tr></thead><tbody>
              <?php foreach ($invoices as $inv): ?>
              <tr><td><b><?= e($inv['ref']) ?></b></td><td><?= e(date('M j, Y', strtotime((string) $inv['created_at']))) ?></td><td><?= e(money($inv['total_cents'])) ?></td><td><?= e(money($inv['balance_cents'])) ?></td>
              <td class="row-actions"><?php if ($inv['balance_cents'] > 0): ?><a class="btn btn-sm" href="<?= e(url('/pay/' . $inv['ref'])) ?>">Pay</a><?php else: ?><span class="pill-ok">Paid</span><?php endif; ?></td></tr>
              <?php endforeach; ?>
            </tbody></table></div>
            <?php endif; ?>
          </div>

          <div class="panel">
            <div class="panel-head"><h2>Documents</h2></div>
            <?php if (!$docs): ?><div class="empty-state"><?= ph('file-text') ?><p>Your invoices, receipts and care plans appear here.</p></div><?php else: ?>
            <div class="doc-list">
              <?php foreach ($docs as $d): ?>
              <a class="doc-row" href="<?= e(url('/document/' . $d['ref'])) ?>" target="_blank"><?= ph('file-pdf') ?><span><b><?= e(ucfirst(str_replace('_', ' ', (string) $d['type']))) ?></b><small><?= e(date('M j, Y', strtotime((string) $d['created_at']))) ?></small></span><?= ph('download-simple') ?></a>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
        </div>

        <aside class="acct-aside">
          <div class="panel">
            <h3>Care recipients</h3>
            <?php if (!$recipients): ?><p class="muted">Add a care recipient when you book.</p><?php else: ?>
            <ul class="recipient-list">
              <?php foreach ($recipients as $r): ?>
              <li><span class="avatar"><?= e(initials($r['full_name'])) ?></span><div><b><?= e($r['full_name']) ?></b><small><?= e((string) ($r['relationship'] ?: 'Care recipient')) ?></small></div></li>
              <?php endforeach; ?>
            </ul>
            <?php endif; ?>
          </div>
          <div class="panel">
            <h3>Profile</h3>
            <form class="form" data-profile-form>
              <div class="field"><label for="p-name">Full name</label><input id="p-name" name="full_name" value="<?= e($user['full_name']) ?>"></div>
              <div class="field"><label for="p-phone">Phone</label><input id="p-phone" name="phone" value="<?= e($user['phone'] ? pretty_phone($user['phone']) : '') ?>" type="tel"></div>
              <label class="check-line"><input type="checkbox" name="marketing_opt_in" <?= (int) $user['marketing_opt_in'] === 1 ? 'checked' : '' ?>> Care tips and updates</label>
              <button class="btn btn-block" type="submit">Save profile</button>
              <p class="form-status" data-form-status aria-live="polite"></p>
            </form>
          </div>
          <div class="panel help-panel">
            <h3>Talk to us</h3>
            <a class="btn btn-outline btn-block" href="<?= e(tel_link()) ?>"><?= ph('phone') ?> <?= e(pretty_phone()) ?></a>
            <a class="link-arrow center" href="<?= e(wa_link()) ?>"><?= ph('whatsapp-logo') ?> WhatsApp</a>
          </div>
        </aside>
      </div>
    </div>
  </section>
</main>
<?php
    layout_foot();
}
