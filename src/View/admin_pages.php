<?php
declare(strict_types=1);

use Sowi\App;
use Sowi\Service\AddressService;
use Sowi\Service\BookingService;
use Sowi\Service\CatalogService;
use Sowi\Service\DocumentService;
use Sowi\Service\InvoiceService;
use Sowi\Service\LedgerService;
use Sowi\Service\PaymentService;
use Sowi\Service\ReportService;
use Sowi\Service\ResourceRegistry;
use Sowi\Service\SettlementService;
use Sowi\Service\Settings;
use Sowi\Support\Ids;

require_once __DIR__ . '/admin_pages_money.php';

function admin_handle_post(string $action, array $staff): void
{
    $need = static function (string $scope) use ($staff): void {
        if (!admin_can($staff, $scope)) {
            http_response_code(403);
            admin_head('Not permitted', '', $staff);
            echo '<div class="panel">' . admin_empty('lock', 'You do not have access to this action.') . '</div>';
            admin_foot();
            exit;
        }
    };
    switch ($action) {
        case 'booking_status':
            $need('bookings:write');
            $b = BookingService::byRef((string) ($_POST['ref'] ?? ''));
            if ($b) {
                BookingService::updateStatus((string) $b['id'], (string) ($_POST['status'] ?? ''), trim((string) ($_POST['note'] ?? '')) ?: null, 'staff', (string) $staff['id']);
            }
            admin_redirect('/bookings/' . (string) ($_POST['ref'] ?? ''));
        case 'booking_assign':
            $need('bookings:write');
            $b = BookingService::byRef((string) ($_POST['ref'] ?? ''));
            if ($b) {
                BookingService::assignCaregiver((string) $b['id'], (string) ($_POST['caregiver_id'] ?? '') ?: null);
            }
            admin_redirect('/bookings/' . (string) ($_POST['ref'] ?? ''));
        case 'booking_schedule':
            $need('bookings:write');
            $b = BookingService::byRef((string) ($_POST['ref'] ?? ''));
            if ($b) {
                App::instance()->run('UPDATE bookings SET start_date = ?, start_time = ?, care_notes = ? WHERE id = ?', [
                    ($_POST['start_date'] ?? '') ?: null, ($_POST['start_time'] ?? '') ?: null, trim((string) ($_POST['care_notes'] ?? '')) ?: null, $b['id'],
                ]);
                App::instance()->run('INSERT INTO booking_history (booking_id, status, note, actor_type) VALUES (?,?,?,?)', [$b['id'], $b['status'], 'Schedule updated', 'staff']);
            }
            admin_redirect('/bookings/' . (string) ($_POST['ref'] ?? ''));
        case 'booking_careplan':
            $need('documents:write');
            $b = BookingService::byRef((string) ($_POST['ref'] ?? ''));
            if ($b) {
                $doc = DocumentService::carePlan($b);
                admin_redirect('/documents?created=' . urlencode((string) $doc['ref']));
            }
            admin_redirect('/bookings');
        case 'invoice_payment':
            $need('payments:write');
            $inv = InvoiceService::byRef((string) ($_POST['ref'] ?? ''));
            if ($inv) {
                $amount = (int) round(((float) ($_POST['amount'] ?? 0)) * 100);
                PaymentService::markManual($inv, (string) ($_POST['method'] ?? 'cash'), $amount > 0 ? $amount : null, trim((string) ($_POST['note'] ?? '')) ?: null);
            }
            admin_redirect('/invoices?paid=' . urlencode((string) ($_POST['ref'] ?? '')));
        case 'document_send':
            $need('documents:write');
            $doc = DocumentService::byRef((string) ($_POST['ref'] ?? ''));
            if ($doc) {
                DocumentService::send($doc, (string) ($_POST['channel'] ?? 'email'), (string) ($_POST['to'] ?? ''));
            }
            admin_redirect('/documents?sent=' . urlencode((string) ($_POST['ref'] ?? '')));
        case 'message_status':
            $need('clients:read');
            App::instance()->run('UPDATE contact_messages SET status = ? WHERE id = ?', [(string) ($_POST['status'] ?? 'handled'), (int) ($_POST['id'] ?? 0)]);
            admin_redirect('/messages');
        case 'caregiver_save':
            $need('caregivers:write');
            $id = (string) ($_POST['id'] ?? '');
            $certs = array_values(array_filter(array_map('trim', explode(',', (string) ($_POST['certifications'] ?? '')))));
            $langs = array_values(array_filter(array_map('trim', explode(',', (string) ($_POST['languages'] ?? '')))));
            $vals = [
                trim((string) ($_POST['full_name'] ?? '')),
                trim((string) ($_POST['email'] ?? '')) ?: null,
                \Sowi\Service\PhoneService::e164((string) ($_POST['phone'] ?? '')),
                trim((string) ($_POST['role'] ?? 'Caregiver')),
                in_array($_POST['status'] ?? '', ['active', 'inactive', 'on_leave'], true) ? $_POST['status'] : 'active',
                (float) ($_POST['rating'] ?? 5) ?: null,
                trim((string) ($_POST['bio'] ?? '')) ?: null,
                json_encode($certs),
                json_encode($langs),
            ];
            if ($vals[0] === '') {
                admin_redirect('/caregivers?error=name');
            }
            if ($id !== '') {
                App::instance()->run('UPDATE caregivers SET full_name=?, email=?, phone=?, role=?, status=?, rating=?, bio=?, certifications=?, languages=? WHERE id=?', [...$vals, $id]);
            } else {
                App::instance()->run('INSERT INTO caregivers (id, full_name, email, phone, role, status, rating, bio, certifications, languages) VALUES (?,?,?,?,?,?,?,?,?,?)', [Ids::uuid(), ...$vals]);
            }
            admin_redirect('/caregivers?saved=1');
        case 'service_update':
            $need('services:write');
            App::instance()->run('UPDATE services SET base_rate_cents=?, min_hours=?, max_hours=?, is_active=?, is_featured=? WHERE id=?', [
                (int) round(((float) ($_POST['base_rate'] ?? 0)) * 100),
                (float) ($_POST['min_hours'] ?? 1),
                (float) ($_POST['max_hours'] ?? 12),
                isset($_POST['is_active']) ? 1 : 0,
                isset($_POST['is_featured']) ? 1 : 0,
                (string) ($_POST['id'] ?? ''),
            ]);
            admin_redirect('/services?saved=1');
        case 'settings_save':
            $need('settings:write');
            foreach ((array) ($_POST['settings'] ?? []) as $key => $value) {
                if (in_array($key, sowi_setting_keys(), true)) {
                    if (in_array($key, ['stripe.secret_key', 'stripe.webhook_secret'], true) && $value === '********') {
                        continue;
                    }
                    Settings::set($key, is_string($value) ? trim($value) : $value);
                }
            }
            admin_redirect('/settings?saved=1');
        case 'api_key_create':
            $need('settings:write');
            $keyId = 'sw_' . bin2hex(random_bytes(8));
            $secret = 'ss_' . bin2hex(random_bytes(24));
            $scopes = array_values(array_filter(array_map('trim', explode(',', (string) ($_POST['scopes'] ?? '*:read')))));
            App::instance()->run('INSERT INTO api_keys (id, key_id, name, secret_hash, scopes) VALUES (?,?,?,?,?)', [Ids::uuid(), $keyId, (string) ($_POST['name'] ?? 'API key'), password_hash($secret, PASSWORD_DEFAULT), json_encode($scopes)]);
            admin_page_secret($staff, 'API key created', ['X-Api-Key' => $keyId, 'X-Api-Secret' => $secret, 'Scopes' => implode(', ', $scopes)]);
            exit;
        case 'webhook_create':
            $need('settings:write');
            $url = (string) ($_POST['url'] ?? '');
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                admin_redirect('/integrations?error=url');
            }
            $secret = 'whsec_' . bin2hex(random_bytes(16));
            App::instance()->run('INSERT INTO webhook_endpoints (id, name, url, secret, events) VALUES (?,?,?,?,?)', [Ids::uuid(), (string) ($_POST['name'] ?? 'Webhook'), $url, $secret, json_encode(array_values(array_filter(array_map('trim', explode(',', (string) ($_POST['events'] ?? '*'))))))]);
            admin_page_secret($staff, 'Webhook created', ['Signing secret' => $secret, 'Endpoint' => $url]);
            exit;
        case 'resource_update':
            $need('reports:read');
            $name = (string) ($_POST['name'] ?? '');
            if (ResourceRegistry::exists($name)) {
                $fields = (array) ($_POST['fields'] ?? []);
                ResourceRegistry::update($name, (string) ($_POST['id'] ?? ''), $fields);
            }
            admin_redirect('/resources/' . urlencode($name));
        default:
            admin_redirect('/');
    }
}

function sowi_setting_keys(): array
{
    return [
        'business.name', 'business.phone', 'business.email', 'business.address', 'business.city', 'business.zip',
        'business.hours', 'business.license', 'business.support_whatsapp', 'business.admin_alert_whatsapp',
        'business.admin_alert_email', 'business.instagram', 'business.map_url',
        'pricing.min_hours', 'pricing.deposit_percent', 'pricing.after_hours_multiplier', 'pricing.weekend_multiplier',
        'pricing.cancellation_hours', 'commission.bps', 'notifications.email', 'notifications.whatsapp',
        'booking.lead_time_hours', 'booking.max_horizon_days', 'stripe.mode', 'stripe.demo_simulate',
        'stripe.publishable_key', 'stripe.secret_key', 'stripe.webhook_secret',
    ];
}

function admin_kpi(string $label, string $value, string $icon, string $tone = ''): string
{
    return '<div class="kpi ' . e($tone) . '"><span class="kpi-ic">' . ph($icon) . '</span><div><b>' . e($value) . '</b><span>' . e($label) . '</span></div></div>';
}

function admin_page_dashboard(array $staff): void
{
    $d = ReportService::dashboard();
    $max = max(1, ...array_map(static fn ($s) => (int) $s['revenue_cents'], $d['series']));
    admin_head('Dashboard', '/admin', $staff, 'Overview for ' . date('F j, Y'));
    ?>
<div class="kpi-grid">
  <?= admin_kpi('Revenue this month', money($d['revenue_cents']), 'currency-dollar', 'tone-red') ?>
  <?= admin_kpi('Jackisa commission', money($d['commission_cents']), 'chart-line-up', 'tone-purple') ?>
  <?= admin_kpi('Open bookings', (string) $d['bookings_open'], 'calendar-check') ?>
  <?= admin_kpi('Outstanding invoices', money($d['invoices_outstanding']), 'receipt', 'tone-amber') ?>
</div>

<div class="admin-grid-2">
  <div class="panel">
    <div class="panel-head"><h2>Revenue, last six months</h2><span class="muted"><?= e(money($d['revenue_cents'])) ?> this month</span></div>
    <div class="bar-chart">
      <?php foreach ($d['series'] as $s): $h = (int) round(((int) $s['revenue_cents'] / $max) * 100); ?>
      <div class="bar-col"><span class="bar-val"><?= e(money_short((int) $s['revenue_cents'])) ?></span><div class="bar" style="height:<?= max(2, $h) ?>%"></div><span class="bar-label"><?= e($s['label']) ?></span></div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="panel">
    <div class="panel-head"><h2>Care mix</h2><span class="muted">All bookings</span></div>
    <?php $mixMax = max(1, ...array_map(static fn ($m) => (int) $m['count'], $d['service_mix'] ?: [['count' => 1]])); ?>
    <div class="mix-list">
      <?php foreach ($d['service_mix'] as $m): ?>
      <div class="mix-row"><span><?= e($m['label']) ?></span><div class="mix-bar"><i style="width:<?= (int) round(((int) $m['count'] / $mixMax) * 100) ?>%"></i></div><b><?= (int) $m['count'] ?></b></div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="admin-grid-2">
  <div class="panel">
    <div class="panel-head"><h2>Upcoming care</h2><a class="link-arrow" href="<?= e(url('/admin/bookings')) ?>">All bookings <?= ph('arrow-right') ?></a></div>
    <?php if (!$d['upcoming']): ?><?= admin_empty('calendar', 'No scheduled visits yet.') ?><?php else: ?>
    <div class="admin-list">
      <?php foreach ($d['upcoming'] as $b): ?>
      <a class="admin-list-row" href="<?= e(url('/admin/bookings/' . $b['ref'])) ?>">
        <span class="al-date"><b><?= e(date('j', strtotime((string) $b['start_date']))) ?></b><small><?= e(date('M', strtotime((string) $b['start_date']))) ?></small></span>
        <div><b><?= e($b['contact_name'] ?? '') ?></b><span><?= e($b['service_name']) ?> · <?= e($b['city'] ?? '') ?></span></div>
        <?= admin_status((string) $b['status']) ?>
      </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
  <div class="panel">
    <div class="panel-head"><h2>Newest requests</h2></div>
    <div class="admin-list">
      <?php foreach ($d['recent_bookings'] as $b): ?>
      <a class="admin-list-row" href="<?= e(url('/admin/bookings/' . $b['ref'])) ?>">
        <span class="avatar"><?= e(initials((string) ($b['contact_name'] ?? 'S'))) ?></span>
        <div><b><?= e($b['contact_name'] ?? '') ?></b><span><?= e($b['service_name']) ?> · <?= e(date('M j', strtotime((string) $b['created_at']))) ?></span></div>
        <span class="al-amount"><?= e(money($b['total_cents'])) ?></span>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php
    admin_foot();
}

function admin_page_bookings(array $staff): void
{
    $status = (string) ($_GET['status'] ?? '');
    $bookings = BookingService::all($status ?: null);
    admin_head('Bookings', '/admin/bookings', $staff, count($bookings) . ' shown');
    ?>
<div class="filter-bar">
  <?php foreach (['' => 'All', 'requested' => 'Requested', 'assessment' => 'Assessment', 'scheduled' => 'Scheduled', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $k => $label): ?>
  <a class="chip <?= $status === $k ? 'is-on' : '' ?>" href="<?= e(url('/admin/bookings' . ($k ? '?status=' . $k : ''))) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>
<div class="panel">
  <?php if (!$bookings): ?><?= admin_empty('calendar', 'No bookings in this view.') ?><?php else: ?>
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Ref</th><th>Client</th><th>Care</th><th>Starts</th><th>County</th><th>Total</th><th>Status</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($bookings as $b): ?>
      <tr>
        <td><b><?= e($b['ref']) ?></b><small class="cell-sub"><?= e(date('M j', strtotime((string) $b['created_at']))) ?></small></td>
        <td><?= e($b['contact_name'] ?? '') ?><small class="cell-sub"><?= e($b['contact_email'] ?? '') ?></small></td>
        <td><?= e($b['service_name']) ?><small class="cell-sub"><?= e(freq_label((string) $b['frequency'])) ?> · <?= (int) $b['hours_per_visit'] ?>h</small></td>
        <td><?= $b['start_date'] ? e(date('M j, Y', strtotime((string) $b['start_date']))) : 'To confirm' ?></td>
        <td><?= e($b['county'] ?? '') ?></td>
        <td><?= e(money($b['total_cents'])) ?></td>
        <td><?= admin_status((string) $b['status']) ?></td>
        <td class="row-actions"><a class="btn btn-sm btn-outline" href="<?= e(url('/admin/bookings/' . $b['ref'])) ?>">Open</a></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php
    admin_foot();
}

function admin_page_booking(array $staff, string $ref): void
{
    $b = BookingService::byRef($ref);
    if (!$b) {
        admin_head('Booking', '/admin/bookings', $staff);
        echo '<div class="panel">' . admin_empty('compass', 'Booking not found.') . '</div>';
        admin_foot();
        return;
    }
    $history = BookingService::history((string) $b['id']);
    $invoices = array_values(array_filter(InvoiceService::forUser((string) $b['user_id']), static fn ($i) => $i['booking_id'] === $b['id']));
    $caregivers = App::instance()->all("SELECT * FROM caregivers WHERE status = 'active' ORDER BY full_name");
    $recipient = !empty($b['care_recipient_id']) ? AddressService::recipient((string) $b['care_recipient_id']) : null;
    admin_head('Booking ' . $b['ref'], '/admin/bookings', $staff, (string) $b['service_name']);
    ?>
<div class="booking-admin-head">
  <div><span class="eyebrow"><?= e($b['ref']) ?></span><h2><?= e($b['contact_name'] ?? '') ?></h2><span class="muted"><?= e($b['contact_email'] ?? '') ?><?= $b['contact_phone'] ? ' · ' . e(pretty_phone($b['contact_phone'])) : '' ?></span></div>
  <div class="bah-actions"><?= admin_status((string) $b['status']) ?><a class="btn btn-sm btn-outline" href="<?= e(url('/booking/' . $b['ref'])) ?>" target="_blank">Client view</a></div>
</div>

<div class="admin-grid-2">
  <div class="panel">
    <h3>Care plan</h3>
    <dl class="detail-list">
      <div><dt>Service</dt><dd><?= e($b['service_name']) ?></dd></div>
      <div><dt>Schedule</dt><dd><?= e(freq_label((string) $b['frequency'])) ?> · <?= (int) $b['hours_per_visit'] ?> h/visit · <?= (int) $b['visits_per_week'] ?> visits/week</dd></div>
      <div><dt>Starts</dt><dd><?= $b['start_date'] ? e(date('l, j F Y', strtotime((string) $b['start_date']))) : 'To confirm' ?><?= $b['start_time'] ? ' at ' . e(date('g:i A', strtotime((string) $b['start_time']))) : '' ?></dd></div>
      <div><dt>Address</dt><dd><?= e(trim(($b['address_line1'] ?? '') . ' ' . ($b['address_line2'] ?? ''))) ?>, <?= e($b['city']) ?>, <?= e($b['state']) ?> <?= e($b['zip']) ?></dd></div>
      <div><dt>Recipient</dt><dd><?= e($recipient['full_name'] ?? 'Not recorded') ?><?= $recipient && $recipient['relationship'] ? ' (' . e($recipient['relationship']) . ')' : '' ?></dd></div>
      <?php if ($recipient): ?>
      <div><dt>Mobility</dt><dd><?= e((string) ($recipient['mobility_notes'] ?: 'None noted')) ?></dd></div>
      <div><dt>Conditions</dt><dd><?= e((string) ($recipient['conditions_summary'] ?: 'None noted')) ?></dd></div>
      <div><dt>Physician</dt><dd><?= e(trim(($recipient['physician_name'] ?? '') . ' ' . ($recipient['physician_phone'] ?? ''))) ?: 'None' ?></dd></div>
      <?php endif; ?>
      <div><dt>Notes</dt><dd><?= e((string) ($b['care_notes'] ?: 'None')) ?></dd></div>
    </dl>
    <form method="post" class="inline-form">
      <input type="hidden" name="action" value="booking_careplan"><input type="hidden" name="ref" value="<?= e($b['ref']) ?>">
      <button class="btn btn-sm btn-outline"><?= ph('file-pdf') ?> Generate care plan</button>
    </form>
  </div>

  <div class="panel">
    <h3>Update</h3>
    <form method="post" class="form compact">
      <input type="hidden" name="action" value="booking_status"><input type="hidden" name="ref" value="<?= e($b['ref']) ?>">
      <div class="field"><label>Status</label><select name="status"><?php foreach (BookingService::STATUSES as $s): ?><option value="<?= e($s) ?>" <?= $s === $b['status'] ? 'selected' : '' ?>><?= e(ucfirst(str_replace('_', ' ', $s))) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Note for client</label><input name="note" placeholder="Optional"></div>
      <button class="btn btn-sm">Save status</button>
    </form>
    <hr class="hr">
    <form method="post" class="form compact">
      <input type="hidden" name="action" value="booking_assign"><input type="hidden" name="ref" value="<?= e($b['ref']) ?>">
      <div class="field"><label>Caregiver</label><select name="caregiver_id"><option value="">Unassigned</option><?php foreach ($caregivers as $c): ?><option value="<?= e($c['id']) ?>" <?= $c['id'] === $b['assigned_caregiver_id'] ? 'selected' : '' ?>><?= e($c['full_name']) ?></option><?php endforeach; ?></select></div>
      <button class="btn btn-sm">Assign</button>
    </form>
    <hr class="hr">
    <form method="post" class="form compact">
      <input type="hidden" name="action" value="booking_schedule"><input type="hidden" name="ref" value="<?= e($b['ref']) ?>">
      <div class="field-row"><div class="field"><label>Start date</label><input type="date" name="start_date" value="<?= e((string) $b['start_date']) ?>"></div><div class="field"><label>Time</label><input type="time" name="start_time" value="<?= e(substr((string) $b['start_time'], 0, 5)) ?>"></div></div>
      <div class="field"><label>Care notes</label><textarea name="care_notes" rows="2"><?= e((string) $b['care_notes']) ?></textarea></div>
      <button class="btn btn-sm">Save schedule</button>
    </form>
  </div>
</div>

<div class="admin-grid-2">
  <div class="panel">
    <h3>Invoices</h3>
    <?php if (!$invoices): ?><?= admin_empty('receipt', 'No invoices yet.') ?><?php else: ?>
    <?php foreach ($invoices as $inv): ?>
    <div class="invoice-admin-row">
      <div><b><?= e($inv['ref']) ?></b><span><?= e(money($inv['total_cents'])) ?> · balance <?= e(money($inv['balance_cents'])) ?></span></div>
      <?= admin_status((string) $inv['status']) ?>
      <a class="btn btn-sm btn-outline" href="<?= e(url('/pay/' . $inv['ref'])) ?>" target="_blank">Pay page</a>
      <?php if ($inv['balance_cents'] > 0): ?>
      <form method="post" class="inline-form">
        <input type="hidden" name="action" value="invoice_payment"><input type="hidden" name="ref" value="<?= e($inv['ref']) ?>">
        <input name="amount" placeholder="Amount" value="<?= e(number_format($inv['balance_cents'] / 100, 2, '.', '')) ?>" class="input-sm">
        <select name="method"><option value="cash">Cash</option><option value="check">Cheque</option><option value="bank">Bank</option></select>
        <button class="btn btn-sm">Record</button>
      </form>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
  <div class="panel">
    <h3>History</h3>
    <ul class="history-list">
      <?php foreach ($history as $h): ?>
      <li><span class="hist-dot"></span><div><b><?= e(ucfirst(str_replace('_', ' ', (string) $h['status']))) ?></b><?php if ($h['note']): ?><span><?= e($h['note']) ?></span><?php endif; ?><small><?= e(date('M j, Y g:i A', strtotime((string) $h['created_at']))) ?></small></div></li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>
<?php
    admin_foot();
}

function admin_page_clients(array $staff): void
{
    $clients = App::instance()->all(
        "SELECT u.*, (SELECT COUNT(*) FROM bookings b WHERE b.user_id=u.id) AS bookings,
            (SELECT COALESCE(SUM(amount_cents),0) FROM payments p WHERE p.user_id=u.id AND p.status='succeeded') AS paid_cents
         FROM users u ORDER BY u.created_at DESC LIMIT 300"
    );
    admin_head('Clients', '/admin/clients', $staff, count($clients) . ' clients');
    ?>
<div class="panel">
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Bookings</th><th>Paid</th><th>Joined</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($clients as $c): ?>
      <tr>
        <td><span class="cell-name"><span class="avatar sm"><?= e(initials((string) $c['full_name'])) ?></span><?= e($c['full_name']) ?></span></td>
        <td><?= e($c['email']) ?></td>
        <td><?= $c['phone'] ? e(pretty_phone($c['phone'])) : '' ?></td>
        <td><?= (int) $c['bookings'] ?></td>
        <td><?= e(money((int) $c['paid_cents'])) ?></td>
        <td><?= e(date('M j, Y', strtotime((string) $c['created_at']))) ?></td>
        <td class="row-actions"><a class="btn btn-sm btn-outline" href="<?= e(url('/admin/clients/' . $c['id'])) ?>">Open</a></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php
    admin_foot();
}

function admin_page_client(array $staff, string $id): void
{
    $user = App::instance()->one('SELECT * FROM users WHERE id = ?', [$id]);
    if (!$user) {
        admin_head('Client', '/admin/clients', $staff);
        echo '<div class="panel">' . admin_empty('users-three', 'Client not found.') . '</div>';
        admin_foot();
        return;
    }
    $bookings = BookingService::forUser($id);
    $invoices = InvoiceService::forUser($id);
    $recipients = AddressService::recipients($id);
    admin_head($user['full_name'], '/admin/clients', $staff, (string) $user['email']);
    ?>
<div class="admin-grid-2">
  <div class="panel">
    <h3>Profile</h3>
    <dl class="detail-list">
      <div><dt>Name</dt><dd><?= e($user['full_name']) ?></dd></div>
      <div><dt>Email</dt><dd><?= e($user['email']) ?></dd></div>
      <div><dt>Phone</dt><dd><?= $user['phone'] ? e(pretty_phone($user['phone'])) : '' ?></dd></div>
      <div><dt>Joined</dt><dd><?= e(date('M j, Y', strtotime((string) $user['created_at']))) ?></dd></div>
      <div><dt>Marketing</dt><dd><?= (int) $user['marketing_opt_in'] === 1 ? 'Opted in' : 'Not opted in' ?></dd></div>
    </dl>
  </div>
  <div class="panel">
    <h3>Care recipients</h3>
    <?php if (!$recipients): ?><?= admin_empty('user-focus', 'No recipients recorded.') ?><?php else: ?>
    <ul class="recipient-list">
      <?php foreach ($recipients as $r): ?>
      <li><span class="avatar"><?= e(initials((string) $r['full_name'])) ?></span><div><b><?= e($r['full_name']) ?></b><small><?= e((string) ($r['relationship'] ?: 'Care recipient')) ?><?= $r['dob'] ? ' · born ' . e(date('M j, Y', strtotime((string) $r['dob']))) : '' ?></small></div></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
</div>
<div class="panel">
  <div class="panel-head"><h2>Bookings</h2></div>
  <?php if (!$bookings): ?><?= admin_empty('calendar', 'No bookings yet.') ?><?php else: ?>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Ref</th><th>Care</th><th>Starts</th><th>Total</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($bookings as $b): ?>
    <tr><td><?= e($b['ref']) ?></td><td><?= e($b['service_name']) ?></td><td><?= $b['start_date'] ? e(date('M j, Y', strtotime((string) $b['start_date']))) : '' ?></td><td><?= e(money($b['total_cents'])) ?></td><td><?= admin_status((string) $b['status']) ?></td><td><a class="btn btn-sm btn-outline" href="<?= e(url('/admin/bookings/' . $b['ref'])) ?>">Open</a></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div>
<div class="panel">
  <div class="panel-head"><h2>Invoices</h2></div>
  <?php if (!$invoices): ?><?= admin_empty('receipt', 'No invoices.') ?><?php else: ?>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Ref</th><th>Total</th><th>Paid</th><th>Balance</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($invoices as $i): ?>
    <tr><td><?= e($i['ref']) ?></td><td><?= e(money($i['total_cents'])) ?></td><td><?= e(money($i['amount_paid_cents'])) ?></td><td><?= e(money($i['balance_cents'])) ?></td><td><?= admin_status((string) $i['status']) ?></td><td><a class="btn btn-sm btn-outline" href="<?= e(url('/pay/' . $i['ref'])) ?>" target="_blank">Pay page</a></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div>
<?php
    admin_foot();
}

function admin_page_caregivers(array $staff): void
{
    $caregivers = App::instance()->all('SELECT * FROM caregivers ORDER BY status, full_name');
    admin_head('Caregivers', '/admin/caregivers', $staff, count($caregivers) . ' on the team');
    ?>
<div class="admin-grid-2">
  <div class="panel">
    <div class="panel-head"><h2>Team</h2></div>
    <?php if (!$caregivers): ?><?= admin_empty('user-focus', 'Add your first caregiver.') ?><?php else: ?>
    <div class="caregiver-list">
      <?php foreach ($caregivers as $c): $certs = json_decode((string) $c['certifications'], true) ?: []; ?>
      <div class="caregiver-row">
        <span class="avatar lg"><?= e(initials((string) $c['full_name'])) ?></span>
        <div class="cr-body"><b><?= e($c['full_name']) ?></b><span><?= e($c['role']) ?> · <?= e((string) ($c['phone'] ? pretty_phone($c['phone']) : 'No phone')) ?></span>
          <div class="chip-row"><?php foreach ($certs as $cert): ?><span class="mini-chip"><?= e($cert) ?></span><?php endforeach; ?></div>
        </div>
        <div class="cr-side"><?= admin_status((string) $c['status']) ?><span class="rating-mini"><?= ph('star', '', 'fill') ?> <?= number_format((float) $c['rating'], 1) ?></span></div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
  <div class="panel">
    <h3>Add caregiver</h3>
    <form method="post" class="form compact">
      <input type="hidden" name="action" value="caregiver_save">
      <div class="field"><label>Full name</label><input name="full_name" required></div>
      <div class="field-row"><div class="field"><label>Email</label><input name="email" type="email"></div><div class="field"><label>Phone</label><input name="phone" type="tel"></div></div>
      <div class="field-row"><div class="field"><label>Role</label><input name="role" value="Caregiver"></div><div class="field"><label>Status</label><select name="status"><option value="active">Active</option><option value="on_leave">On leave</option><option value="inactive">Inactive</option></select></div></div>
      <div class="field"><label>Certifications (comma separated)</label><input name="certifications" placeholder="HCA, CPR, Dementia care"></div>
      <div class="field"><label>Languages</label><input name="languages" placeholder="English, Spanish"></div>
      <div class="field"><label>Short bio</label><textarea name="bio" rows="2"></textarea></div>
      <button class="btn">Add caregiver</button>
    </form>
  </div>
</div>
<?php
    admin_foot();
}

function admin_page_services(array $staff): void
{
    $services = CatalogService::services();
    admin_head('Services', '/admin/services', $staff, count($services) . ' services');
    ?>
<div class="panel">
  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>Service</th><th>Rate, hours and flags</th></tr></thead>
    <tbody>
      <?php foreach ($services as $s): ?>
      <tr>
        <td><b><?= e($s['name']) ?></b><small class="cell-sub"><?= e($s['code']) ?></small></td>
        <td>
          <form method="post" class="row-form">
            <input type="hidden" name="action" value="service_update"><input type="hidden" name="id" value="<?= e($s['id']) ?>">
            <label class="input-prefix">$<input name="base_rate" value="<?= e(number_format($s['base_rate_cents'] / 100, 2, '.', '')) ?>" class="input-sm" inputmode="decimal"></label>
            <input name="min_hours" value="<?= e((string) $s['min_hours']) ?>" class="input-sm" type="number" step="0.5">
            <input name="max_hours" value="<?= e((string) $s['max_hours']) ?>" class="input-sm" type="number" step="0.5">
            <label class="check-line"><input type="checkbox" name="is_active" <?= $s['is_active'] ? 'checked' : '' ?>> Active</label>
            <label class="check-line"><input type="checkbox" name="is_featured" <?= $s['is_featured'] ? 'checked' : '' ?>> Featured</label>
            <button class="btn btn-sm">Save</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php
    admin_foot();
}
