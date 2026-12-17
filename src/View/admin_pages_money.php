<?php
declare(strict_types=1);

use Sowi\App;
use Sowi\Service\DocumentService;
use Sowi\Service\EventService;
use Sowi\Service\InvoiceService;
use Sowi\Service\LedgerService;
use Sowi\Service\ReportService;
use Sowi\Service\ResourceRegistry;
use Sowi\Service\SettlementService;
use Sowi\Service\Settings;
use Sowi\Service\StripeGateway;

function admin_page_invoices(array $staff): void
{
    $invoices = InvoiceService::all(500);
    $paid = (string) ($_GET['paid'] ?? '');
    admin_head('Invoices', '/admin/invoices', $staff, count($invoices) . ' invoices');
    if ($paid !== '') {
        echo '<div class="notice success">' . ph('check-circle', '', 'fill') . ' Payment recorded for ' . e($paid) . '.</div>';
    }
    ?>
<div class="panel">
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Invoice</th><th>Client</th><th>Total</th><th>Paid</th><th>Balance</th><th>Status</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($invoices as $i): ?>
      <tr>
        <td><b><?= e($i['ref']) ?></b><small class="cell-sub"><?= e(date('M j, Y', strtotime((string) $i['created_at']))) ?></small></td>
        <td><?= e((string) (App::instance()->value('SELECT full_name FROM users WHERE id = ?', [$i['user_id']]) ?? '')) ?></td>
        <td><?= e(money($i['total_cents'])) ?></td>
        <td><?= e(money($i['amount_paid_cents'])) ?></td>
        <td><?= e(money($i['balance_cents'])) ?></td>
        <td><?= admin_status((string) $i['status']) ?></td>
        <td class="row-actions">
          <a class="btn btn-sm btn-outline" href="<?= e(url('/document/invoice-' . preg_replace('/[^A-Za-z0-9]+/', '', (string) $i['ref']))) ?>" target="_blank">PDF</a>
          <?php if ($i['balance_cents'] > 0): ?>
          <details class="row-details"><summary class="btn btn-sm">Record payment</summary>
            <form method="post" class="form compact pop-form">
              <input type="hidden" name="action" value="invoice_payment"><input type="hidden" name="ref" value="<?= e($i['ref']) ?>">
              <div class="field"><label>Amount</label><input name="amount" value="<?= e(number_format($i['balance_cents'] / 100, 2, '.', '')) ?>"></div>
              <div class="field"><label>Method</label><select name="method"><option value="cash">Cash</option><option value="check">Cheque</option><option value="bank">Bank transfer</option></select></div>
              <div class="field"><label>Note</label><input name="note"></div>
              <button class="btn btn-sm">Record payment</button>
            </form>
          </details>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php
    admin_foot();
}

function admin_page_payments(array $staff): void
{
    $payments = App::instance()->all('SELECT * FROM payments ORDER BY created_at DESC LIMIT 500');
    admin_head('Payments', '/admin/payments', $staff, count($payments) . ' payments');
    ?>
<div class="panel">
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Reference</th><th>Invoice</th><th>Provider</th><th>Amount</th><th>Fee</th><th>Net</th><th>Status</th><th>Paid</th></tr></thead>
    <tbody>
      <?php foreach ($payments as $p): ?>
      <tr>
        <td><b><?= e($p['merchant_ref']) ?></b><small class="cell-sub"><?= e($p['provider_id']) ?></small></td>
        <td><?= e((string) (App::instance()->value('SELECT ref FROM invoices WHERE id = ?', [$p['invoice_id']]) ?? '')) ?></td>
        <td><?= e(ucfirst((string) $p['provider'])) ?><?= $p['method_label'] ? '<small class="cell-sub">' . e($p['method_label']) . '</small>' : '' ?></td>
        <td><?= e(money($p['amount_cents'])) ?></td>
        <td><?= e(money($p['fee_cents'])) ?></td>
        <td><?= e(money($p['net_cents'])) ?></td>
        <td><?= admin_status((string) $p['status']) ?></td>
        <td><?= $p['paid_at'] ? e(date('M j, Y', strtotime((string) $p['paid_at']))) : '' ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php
    admin_foot();
}

function admin_page_settlements(array $staff): void
{
    $from = (string) ($_GET['from'] ?? date('Y-m-01'));
    $to = (string) ($_GET['to'] ?? date('Y-m-d'));
    $summary = SettlementService::summary($from, $to);
    $ledger = LedgerService::trialBalance($from, $to);
    $rows = App::instance()->all('SELECT * FROM settlements ORDER BY created_at DESC LIMIT 200');
    $queue = App::instance()->all("SELECT status, COUNT(*) AS n FROM settlement_queue GROUP BY status");
    admin_head('Commission', '/admin/settlements', $staff, 'Jackisa commission at ' . number_format($summary['bps'] / 100, 2) . '%');
    ?>
<form class="filter-bar" method="get">
  <input type="date" name="from" value="<?= e($from) ?>" class="input-sm"><span class="muted">to</span><input type="date" name="to" value="<?= e($to) ?>" class="input-sm"><button class="btn btn-sm">Apply</button>
</form>
<div class="kpi-grid">
  <?= admin_kpi('Gross collected', money($summary['gross']), 'currency-dollar', 'tone-red') ?>
  <?= admin_kpi('Jackisa commission', money($summary['commission']), 'chart-line-up', 'tone-purple') ?>
  <?= admin_kpi('Merchant net', money($summary['merchant_net']), 'wallet') ?>
  <?= admin_kpi('Processing fees', money($summary['fees']), 'credit-card', 'tone-amber') ?>
</div>
<div class="admin-grid-2">
  <div class="panel">
    <div class="panel-head"><h2>Ledger</h2><span class="muted"><?= e($from) ?> to <?= e($to) ?></span></div>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Account</th><th>Debit</th><th>Credit</th><th>Balance</th></tr></thead><tbody>
      <?php foreach ($ledger as $l): ?>
      <tr><td><?= e($l['label']) ?></td><td><?= e(money($l['debit'])) ?></td><td><?= e(money($l['credit'])) ?></td><td><?= e(money($l['balance'])) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php $q = array_column($queue, 'n', 'status'); ?>
    <p class="muted small">Settlement queue: <?= (int) ($q['pending'] ?? 0) ?> pending, <?= (int) ($q['failed'] ?? 0) ?> failed, <?= (int) ($q['sent'] ?? 0) ?> sent.</p>
  </div>
  <div class="panel">
    <div class="panel-head"><h2>Recent settlements</h2></div>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Invoice</th><th>Gross</th><th>Commission</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($rows as $r): ?>
      <tr><td><?= e((string) (App::instance()->value('SELECT ref FROM invoices WHERE id = ?', [$r['invoice_id']]) ?? '')) ?></td><td><?= e(money($r['gross_cents'])) ?></td><td><?= e(money($r['commission_cents'])) ?></td><td><?= admin_status((string) $r['status']) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
  </div>
</div>
<?php
    admin_foot();
}

function admin_page_documents(array $staff): void
{
    $docs = App::instance()->all('SELECT * FROM documents ORDER BY created_at DESC LIMIT 300');
    admin_head('Documents', '/admin/documents', $staff, count($docs) . ' documents');
    ?>
<div class="panel">
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Document</th><th>Type</th><th>Client</th><th>Size</th><th>Status</th><th>Created</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($docs as $d): $user = App::instance()->one('SELECT full_name, email, phone FROM users WHERE id = ?', [$d['user_id']]); ?>
      <tr>
        <td><b><?= e($d['ref']) ?></b><small class="cell-sub"><?= e($d['filename']) ?></small></td>
        <td><?= e(ucfirst(str_replace('_', ' ', (string) $d['type']))) ?></td>
        <td><?= e((string) ($user['full_name'] ?? '')) ?></td>
        <td><?= $d['bytes'] ? e(number_format($d['bytes'] / 1024, 0) . ' KB') : '' ?></td>
        <td><?= admin_status((string) $d['status']) ?></td>
        <td><?= e(date('M j, Y', strtotime((string) $d['created_at']))) ?></td>
        <td class="row-actions">
          <a class="btn btn-sm btn-outline" href="<?= e(url('/document/' . $d['ref'])) ?>" target="_blank">Open</a>
          <details class="row-details"><summary class="btn btn-sm">Send</summary>
            <form method="post" class="form compact pop-form">
              <input type="hidden" name="action" value="document_send"><input type="hidden" name="ref" value="<?= e($d['ref']) ?>">
              <div class="field"><label>Channel</label><select name="channel"><option value="email">Email</option><option value="whatsapp">WhatsApp</option></select></div>
              <div class="field"><label>To</label><input name="to" value="<?= e((string) ($user['email'] ?? '')) ?>"></div>
              <button class="btn btn-sm">Send</button>
            </form>
          </details>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php
    admin_foot();
}

function admin_page_messages(array $staff): void
{
    $messages = App::instance()->all('SELECT * FROM contact_messages ORDER BY created_at DESC LIMIT 300');
    admin_head('Messages', '/admin/messages', $staff, count($messages) . ' messages');
    ?>
<div class="panel">
  <?php if (!$messages): ?><?= admin_empty('chat-circle-dots', 'No messages yet.') ?><?php else: ?>
  <div class="message-list">
    <?php foreach ($messages as $m): ?>
    <article class="message-card">
      <header><div><b><?= e($m['name']) ?></b><span><?= e($m['email']) ?><?= $m['phone'] ? ' · ' . e(pretty_phone($m['phone'])) : '' ?></span></div><div class="msg-meta"><?= admin_status((string) $m['status']) ?><small><?= e(date('M j, g:i A', strtotime((string) $m['created_at']))) ?></small></div></header>
      <?php if ($m['service']): ?><span class="mini-chip"><?= e($m['service']) ?></span><?php endif; ?>
      <p><?= nl2br(e($m['message'])) ?></p>
      <div class="msg-actions">
        <a class="btn btn-sm btn-outline" href="mailto:<?= e($m['email']) ?>"><?= ph('envelope-simple') ?> Reply</a>
        <?php if ($m['status'] !== 'handled'): ?>
        <form method="post" class="inline-form"><input type="hidden" name="action" value="message_status"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="status" value="handled"><button class="btn btn-sm">Mark handled</button></form>
        <?php endif; ?>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<?php
    admin_foot();
}

function admin_page_tax(array $staff): void
{
    $from = (string) ($_GET['from'] ?? date('Y-01-01'));
    $to = (string) ($_GET['to'] ?? date('Y-m-d'));
    $r = ReportService::taxReport($from, $to);
    admin_head('Tax report', '/admin/tax', $staff, $from . ' to ' . $to);
    ?>
<form class="filter-bar" method="get"><input type="date" name="from" value="<?= e($from) ?>" class="input-sm"><span class="muted">to</span><input type="date" name="to" value="<?= e($to) ?>" class="input-sm"><button class="btn btn-sm">Apply</button></form>
<div class="kpi-grid">
  <?= admin_kpi('Sales tax collected', money($r['tax_collected_cents']), 'percent', 'tone-amber') ?>
  <?= admin_kpi('Taxable sales', money($r['taxable_sales_cents']), 'receipt') ?>
  <?= admin_kpi('Invoices', (string) count($r['invoices']), 'files') ?>
</div>
<div class="panel">
  <p class="muted"><?= e($r['exempt_note']) ?></p>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Invoice</th><th>Client</th><th>County</th><th>Subtotal</th><th>Tax</th><th>Total</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($r['invoices'] as $i): ?>
    <tr><td><?= e($i['ref']) ?></td><td><?= e((string) $i['client']) ?></td><td><?= e((string) $i['county']) ?></td><td><?= e(money($i['subtotal_cents'])) ?></td><td><?= e(money($i['tax_cents'])) ?></td><td><?= e(money($i['total_cents'])) ?></td><td><?= admin_status((string) $i['status']) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
</div>
<div class="panel">
  <h3>Rates</h3>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Code</th><th>Name</th><th>County</th><th>Rate</th><th>Applies to</th><th>Exempt</th></tr></thead><tbody>
    <?php foreach ($r['rates'] as $t): ?>
    <tr><td><?= e($t['code']) ?></td><td><?= e($t['name']) ?></td><td><?= e((string) $t['county']) ?></td><td><?= number_format($t['rate_bps'] / 100, 2) ?>%</td><td><?= e($t['applies_to']) ?></td><td><?= (int) $t['is_exempt'] === 1 ? 'Yes' : 'No' ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
</div>
<?php
    admin_foot();
}

function admin_page_settings(array $staff): void
{
    $saved = (string) ($_GET['saved'] ?? '') === '1';
    admin_head('Settings', '/admin/settings', $staff, 'Business, pricing and payments');
    if ($saved) {
        echo '<div class="notice success">' . ph('check-circle', '', 'fill') . ' Settings saved.</div>';
    }
    $get = static fn (string $k) => (string) Settings::get($k, '');
    $bool = static fn (string $k, bool $d = false) => (bool) Settings::get($k, $d);
    ?>
<form method="post" class="settings-form">
  <input type="hidden" name="action" value="settings_save">
  <div class="admin-grid-2">
    <div class="panel">
      <h3>Business</h3>
      <div class="field"><label>Name</label><input name="settings[business.name]" value="<?= e($get('business.name')) ?>"></div>
      <div class="field-row"><div class="field"><label>Phone</label><input name="settings[business.phone]" value="<?= e($get('business.phone')) ?>"></div><div class="field"><label>Email</label><input name="settings[business.email]" value="<?= e($get('business.email')) ?>"></div></div>
      <div class="field"><label>Address</label><input name="settings[business.address]" value="<?= e($get('business.address')) ?>"></div>
      <div class="field-row"><div class="field"><label>City</label><input name="settings[business.city]" value="<?= e($get('business.city')) ?>"></div><div class="field"><label>ZIP</label><input name="settings[business.zip]" value="<?= e($get('business.zip')) ?>"></div></div>
      <div class="field"><label>Hours</label><input name="settings[business.hours]" value="<?= e($get('business.hours')) ?>"></div>
      <div class="field"><label>License</label><input name="settings[business.license]" value="<?= e($get('business.license')) ?>"></div>
      <div class="field-row"><div class="field"><label>Support WhatsApp</label><input name="settings[business.support_whatsapp]" value="<?= e($get('business.support_whatsapp')) ?>"></div><div class="field"><label>Admin alerts WhatsApp</label><input name="settings[business.admin_alert_whatsapp]" value="<?= e($get('business.admin_alert_whatsapp')) ?>"></div></div>
      <div class="field"><label>Admin alerts email</label><input name="settings[business.admin_alert_email]" value="<?= e($get('business.admin_alert_email')) ?>"></div>
      <div class="field-row"><div class="field"><label>Instagram URL</label><input name="settings[business.instagram]" value="<?= e($get('business.instagram')) ?>"></div><div class="field"><label>Map URL</label><input name="settings[business.map_url]" value="<?= e($get('business.map_url')) ?>"></div></div>
    </div>
    <div class="panel">
      <h3>Pricing</h3>
      <div class="field-row"><div class="field"><label>Minimum hours</label><input name="settings[pricing.min_hours]" type="number" step="1" value="<?= e($get('pricing.min_hours')) ?>"></div><div class="field"><label>Deposit %</label><input name="settings[pricing.deposit_percent]" type="number" value="<?= e($get('pricing.deposit_percent')) ?>"></div></div>
      <div class="field-row"><div class="field"><label>After-hours multiplier</label><input name="settings[pricing.after_hours_multiplier]" type="number" step="0.01" value="<?= e($get('pricing.after_hours_multiplier')) ?>"></div><div class="field"><label>Weekend multiplier</label><input name="settings[pricing.weekend_multiplier]" type="number" step="0.01" value="<?= e($get('pricing.weekend_multiplier')) ?>"></div></div>
      <div class="field-row"><div class="field"><label>Cancellation hours</label><input name="settings[pricing.cancellation_hours]" type="number" value="<?= e($get('pricing.cancellation_hours')) ?>"></div><div class="field"><label>Commission bps</label><input name="settings[commission.bps]" type="number" value="<?= e($get('commission.bps')) ?>"></div></div>
      <div class="field-row"><div class="field"><label>Lead time hours</label><input name="settings[booking.lead_time_hours]" type="number" value="<?= e($get('booking.lead_time_hours')) ?>"></div><div class="field"><label>Max horizon days</label><input name="settings[booking.max_horizon_days]" type="number" value="<?= e($get('booking.max_horizon_days')) ?>"></div></div>
      <h3 class="mt">Notifications</h3>
      <input type="hidden" name="settings[notifications.email]" value="0">
      <label class="check-line"><input type="checkbox" name="settings[notifications.email]" value="1" <?= $bool('notifications.email', true) ? 'checked' : '' ?>> Email enabled</label>
      <input type="hidden" name="settings[notifications.whatsapp]" value="0">
      <label class="check-line"><input type="checkbox" name="settings[notifications.whatsapp]" value="1" <?= $bool('notifications.whatsapp', true) ? 'checked' : '' ?>> WhatsApp enabled</label>
    </div>
  </div>
  <div class="panel">
    <h3>Stripe</h3>
    <div class="admin-grid-2">
      <div>
        <div class="field"><label>Mode</label><select name="settings[stripe.mode]"><option value="test" <?= StripeGateway::mode() === 'test' ? 'selected' : '' ?>>Test</option><option value="live" <?= StripeGateway::mode() === 'live' ? 'selected' : '' ?>>Live</option></select></div>
        <input type="hidden" name="settings[stripe.demo_simulate]" value="0">
        <label class="check-line"><input type="checkbox" name="settings[stripe.demo_simulate]" value="1" <?= StripeGateway::demo() ? 'checked' : '' ?>> Demo checkout (no Stripe call)</label>
        <div class="field"><label>Publishable key</label><input name="settings[stripe.publishable_key]" value="<?= e($get('stripe.publishable_key') ?: StripeGateway::publishableKey()) ?>" autocomplete="off"></div>
      </div>
      <div>
        <div class="field"><label>Secret key</label><input name="settings[stripe.secret_key]" type="password" value="<?= ($get('stripe.secret_key') ?: StripeGateway::secretKey()) !== '' ? '********' : '' ?>" autocomplete="new-password"></div>
        <div class="field"><label>Webhook secret</label><input name="settings[stripe.webhook_secret]" type="password" value="<?= ($get('stripe.webhook_secret') ?: StripeGateway::webhookSecret()) !== '' ? '********' : '' ?>" autocomplete="new-password"></div>
        <p class="muted small">Demo checkout needs no key. Hosted Stripe checkout, in test or live mode, needs your own secret key.</p>
      </div>
    </div>
  </div>
  <div class="settings-actions"><button class="btn btn-lg">Save settings</button></div>
</form>
<?php
    admin_foot();
}

function admin_page_integrations(array $staff): void
{
    $keys = App::instance()->all('SELECT * FROM api_keys ORDER BY created_at DESC');
    $hooks = App::instance()->all('SELECT * FROM webhook_endpoints ORDER BY created_at DESC');
    $events = App::instance()->all('SELECT * FROM integration_events ORDER BY id DESC LIMIT 40');
    foreach ($events as &$ev) {
        $ev['payload'] = json_decode((string) $ev['payload'], true);
    }
    unset($ev);
    admin_head('API & webhooks', '/admin/integrations', $staff, 'Jackisa integrations');
    ?>
<div class="admin-grid-2">
  <div class="panel">
    <div class="panel-head"><h2>API keys</h2><a class="link-arrow" href="<?= e(url('/api/docs/')) ?>" target="_blank" rel="noopener">API reference <?= ph('arrow-up-right') ?></a></div>
    <?php if (!$keys): ?><?= admin_empty('key', 'No API keys yet.') ?><?php else: ?>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Key</th><th>Name</th><th>Scopes</th><th>Last used</th></tr></thead><tbody>
      <?php foreach ($keys as $k): ?>
      <tr><td><code><?= e($k['key_id']) ?></code></td><td><?= e($k['name']) ?></td><td><small><?= e((string) $k['scopes']) ?></small></td><td><?= $k['last_used_at'] ? e(date('M j', strtotime((string) $k['last_used_at']))) : 'Never' ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
    <h3 class="mt">Issue a key</h3>
    <form method="post" class="form compact">
      <input type="hidden" name="action" value="api_key_create">
      <div class="field"><label>Name</label><input name="name" placeholder="Jackisa office" required></div>
      <div class="field"><label>Scopes</label><input name="scopes" value="bookings:read,clients:read,reports:read"></div>
      <button class="btn btn-sm">Create key</button>
    </form>
  </div>
  <div class="panel">
    <div class="panel-head"><h2>Webhooks</h2></div>
    <?php if (!$hooks): ?><?= admin_empty('plugs', 'No webhooks yet.') ?><?php else: ?>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Name</th><th>URL</th><th>Events</th></tr></thead><tbody>
      <?php foreach ($hooks as $h): ?>
      <tr><td><?= e($h['name']) ?></td><td><small><?= e($h['url']) ?></small></td><td><small><?= e((string) $h['events']) ?></small></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
    <h3 class="mt">Add a webhook</h3>
    <form method="post" class="form compact">
      <input type="hidden" name="action" value="webhook_create">
      <div class="field"><label>Name</label><input name="name" placeholder="Jackisa office"></div>
      <div class="field"><label>URL</label><input name="url" placeholder="https://lic.jackisa.com/api/v1/webhooks/sowi" required></div>
      <div class="field"><label>Events</label><input name="events" value="*"></div>
      <button class="btn btn-sm">Add webhook</button>
    </form>
  </div>
</div>
<div class="panel">
  <div class="panel-head"><h2>Integration events</h2><span class="muted">Latest 40</span></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Event</th><th>Subject</th><th>When</th><th>Payload</th></tr></thead><tbody>
    <?php foreach ($events as $e): $payload = is_array($e['payload']) ? json_encode($e['payload'], JSON_UNESCAPED_SLASHES) : (string) $e['payload']; ?>
    <tr><td><code><?= e($e['event']) ?></code></td><td><?= e((string) $e['entity_type']) ?><?= $e['entity_id'] ? ' · ' . e(mb_substr((string) $e['entity_id'], 0, 8)) : '' ?></td><td><?= e(date('M j, g:i A', strtotime((string) $e['created_at']))) ?></td><td><small class="mono-clip"><?= e(mb_substr($payload, 0, 120)) ?></small></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
</div>
<?php
    admin_foot();
}

function admin_page_resources(array $staff): void
{
    $all = ResourceRegistry::all();
    $groups = [];
    foreach ($all as $r) {
        $groups[$r['group'] ?? 'Other'][] = $r;
    }
    admin_head('Data', '/admin/resources', $staff, count($all) . ' tables');
    ?>
<div class="resource-grid">
  <?php foreach ($groups as $group => $items): ?>
  <div class="panel">
    <h3><?= e($group) ?></h3>
    <div class="resource-links">
      <?php foreach ($items as $r): ?><a href="<?= e(url('/admin/resources/' . $r['name'])) ?>"><?= ph('table') ?> <span><?= e($r['label']) ?></span><small><?= e($r['name']) ?></small></a><?php endforeach; ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php
    admin_foot();
}

function admin_page_resource(array $staff, string $name): void
{
    if (!ResourceRegistry::exists($name)) {
        admin_head('Data', '/admin/resources', $staff);
        echo '<div class="panel">' . admin_empty('database', 'Unknown table.') . '</div>';
        admin_foot();
        return;
    }
    $schema = ResourceRegistry::schema($name);
    $list = ResourceRegistry::list($name, ['per_page' => 50]);
    $writable = array_values(array_filter($schema['fields'], static fn ($f) => $f['writable'] && !$f['primary']));
    admin_head($schema['label'] ?? $name, '/admin/resources', $staff, $name . ' · ' . $list['total'] . ' rows');
    ?>
<div class="panel">
  <div class="panel-head"><h2><?= e($schema['label'] ?? $name) ?></h2><a class="link-arrow" href="<?= e(url('/admin/resources')) ?>">All tables <?= ph('arrow-right') ?></a></div>
  <?php if (!$list['items']): ?><?= admin_empty('table', 'No rows.') ?><?php else: ?>
  <div class="table-wrap"><table class="data-table"><thead><tr>
    <?php foreach (array_slice($schema['fields'], 0, 8) as $f): ?><th><?= e($f['name']) ?></th><?php endforeach; ?><th></th>
  </tr></thead><tbody>
    <?php foreach ($list['items'] as $row): ?>
    <tr>
      <?php foreach (array_slice($schema['fields'], 0, 8) as $f): ?><td><small><?= e(mb_substr((string) ($row[$f['name']] ?? ''), 0, 60)) ?></small></td><?php endforeach; ?>
      <td>
        <?php if ($writable): ?>
        <details class="row-details"><summary class="btn btn-sm">Edit</summary>
          <form method="post" class="form compact pop-form">
            <input type="hidden" name="action" value="resource_update"><input type="hidden" name="name" value="<?= e($name) ?>">
            <input type="hidden" name="id" value="<?= e((string) ($row[$schema['primary_key'][0] ?? 'id'] ?? '')) ?>">
            <?php foreach ($writable as $f): ?>
            <div class="field"><label><?= e($f['name']) ?></label>
              <?php if ($f['type'] === 'bool'): ?>
              <input type="hidden" name="fields[<?= e($f['name']) ?>]" value="0"><input type="checkbox" name="fields[<?= e($f['name']) ?>]" value="1" <?= (int) ($row[$f['name']] ?? 0) === 1 ? 'checked' : '' ?>>
              <?php else: ?>
              <input name="fields[<?= e($f['name']) ?>]" value="<?= e((string) ($row[$f['name']] ?? '')) ?>">
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <button class="btn btn-sm">Save row</button>
          </form>
        </details>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div>
<div class="panel">
  <h3>Schema</h3>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Column</th><th>Type</th><th>Nullable</th><th>Writable</th></tr></thead><tbody>
    <?php foreach ($schema['fields'] as $f): ?>
    <tr><td><code><?= e($f['name']) ?></code></td><td><?= e($f['db_type']) ?></td><td><?= $f['nullable'] ? 'Yes' : 'No' ?></td><td><?= $f['writable'] ? 'Yes' : 'No' ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
</div>
<?php
    admin_foot();
}

function admin_page_secret(array $staff, string $title, array $values): void
{
    admin_head($title, '/admin/integrations', $staff, 'Copy this now. It is shown once.');
    echo '<div class="panel"><div class="notice warn">' . ph('warning') . ' Store these values now. They will not be shown again.</div>';
    echo '<dl class="detail-list">';
    foreach ($values as $k => $v) {
        echo '<div><dt>' . e($k) . '</dt><dd><code>' . e($v) . '</code></dd></div>';
    }
    echo '</dl><a class="btn" href="' . e(url('/admin/integrations')) . '">Done</a></div>';
    admin_foot();
}
