<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Sowi\Support\Ids;

/**
 * Jackisa commission (2.5% of care revenue before card fees) and the hand-off to the hub.
 *
 * The local `settlements` row is authoritative for SOWI's books; the hub
 * accrual mirrors it for the platform's reporting. The hub merchant is a
 * US Stripe merchant, so payouts settle through Stripe rather than JPesa;
 * the accrual still snapshots the rate and records the commission.
 */
final class SettlementService
{
    public static function bps(): int
    {
        return (int) Settings::get('commission.bps', 250);
    }

    /** @return array{net_base:int,commission:int,merchant_net:int,bps:int} */
    public static function compute(array $invoice, array $payment): array
    {
        $netBase = max(0, (int) $payment['amount_cents'] - (int) $invoice['tax_cents']);
        $bps = self::bps();
        $commission = (int) round($netBase * $bps / 10000);
        return ['net_base' => $netBase, 'commission' => $commission, 'merchant_net' => max(0, $netBase - (int) $payment['fee_cents'] - $commission), 'bps' => $bps];
    }

    public static function intent(array $invoice): void
    {
        if (!HubClient::settlementEnabled()) {
            return;
        }
        $payload = self::intentPayload($invoice);
        $res = HubClient::settlement('intent', $payload);
        if (!$res['ok']) {
            self::queue((string) $invoice['id'], null, 'intent', $payload, (string) ($res['error'] ?? 'hub request failed'));
        }
    }

    public static function accrue(array $invoice, array $payment, ?array $computed = null): array
    {
        $app = App::instance();
        $computed = $computed ?? self::compute($invoice, $payment);
        $existing = $app->one('SELECT * FROM settlements WHERE invoice_id = ?', [$invoice['id']]);
        if ($existing) {
            return $existing;
        }
        $id = Ids::uuid();
        $app->run(
            'INSERT INTO settlements (id, invoice_id, payment_id, gross_cents, tax_cents, processor_fee_cents, net_base_cents, commission_bps, commission_cents, merchant_net_cents, currency, status)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [$id, $invoice['id'], $payment['id'], (int) $payment['amount_cents'], (int) $invoice['tax_cents'],
             (int) $payment['fee_cents'], $computed['net_base'], $computed['bps'], $computed['commission'],
             $computed['merchant_net'], 'USD', 'accrued']
        );
        $settlement = $app->one('SELECT * FROM settlements WHERE id = ?', [$id]);
        if (HubClient::settlementEnabled()) {
            $payload = self::accruePayload($invoice, $payment);
            $res = HubClient::settlement('accrue', $payload);
            if ($res['ok']) {
                $ref = $res['data']['settlement']['settlement_ref'] ?? $res['data']['settlement']['id'] ?? null;
                $app->run("UPDATE settlements SET status = 'hub_synced', hub_ref = ?, hub_response = ? WHERE id = ?",
                    [$ref, json_encode($res['data'], JSON_UNESCAPED_SLASHES), $id]);
                $settlement = $app->one('SELECT * FROM settlements WHERE id = ?', [$id]);
            } else {
                self::queue((string) $invoice['id'], (string) $payment['id'], 'accrue', $payload, (string) ($res['error'] ?? 'hub request failed'));
            }
        }
        return $settlement ?? [];
    }

    public static function syncPending(): array
    {
        $app = App::instance();
        if (!HubClient::settlementEnabled()) {
            return ['skipped' => 'hub settlement disabled'];
        }
        $rows = $app->all("SELECT * FROM settlement_queue WHERE status IN ('pending','failed') AND attempts < 20 ORDER BY updated_at ASC LIMIT 100");
        $summary = ['checked' => count($rows), 'sent' => 0, 'failed' => 0];
        foreach ($rows as $row) {
            $payload = json_decode((string) $row['payload'], true);
            if (!is_array($payload)) {
                $app->run("UPDATE settlement_queue SET status='failed', attempts=attempts+1, last_error='invalid payload' WHERE id=?", [$row['id']]);
                $summary['failed']++;
                continue;
            }
            $res = HubClient::settlement((string) $row['event'], $payload);
            if ($res['ok']) {
                $app->run("UPDATE settlement_queue SET status='sent', attempts=attempts+1, last_error=NULL WHERE id=?", [$row['id']]);
                if ($row['event'] === 'accrue') {
                    $ref = $res['data']['settlement']['settlement_ref'] ?? null;
                    $app->run("UPDATE settlements SET status='hub_synced', hub_ref=COALESCE(?, hub_ref), hub_response=? WHERE invoice_id=?", [$ref, json_encode($res['data'], JSON_UNESCAPED_SLASHES), $row['invoice_id']]);
                }
                $summary['sent']++;
            } else {
                $app->run("UPDATE settlement_queue SET status='failed', attempts=attempts+1, last_error=? WHERE id=?", [mb_substr((string) ($res['error'] ?? 'hub request failed'), 0, 500), $row['id']]);
                $summary['failed']++;
            }
        }
        return $summary;
    }

    /** @return array<string,mixed> */
    public static function summary(?string $from = null, ?string $to = null): array
    {
        $sql = 'SELECT COUNT(*) AS count, COALESCE(SUM(gross_cents),0) AS gross, COALESCE(SUM(tax_cents),0) AS tax,
                       COALESCE(SUM(processor_fee_cents),0) AS fees, COALESCE(SUM(net_base_cents),0) AS net_base,
                       COALESCE(SUM(commission_cents),0) AS commission, COALESCE(SUM(merchant_net_cents),0) AS merchant_net
                FROM settlements WHERE 1=1';
        $params = [];
        if ($from) {
            $sql .= ' AND DATE(created_at) >= ?';
            $params[] = $from;
        }
        if ($to) {
            $sql .= ' AND DATE(created_at) <= ?';
            $params[] = $to;
        }
        $row = App::instance()->one($sql, $params) ?? [];
        foreach ($row as $k => $v) {
            if ($k !== 'count') {
                $row[$k] = (int) $v;
            } else {
                $row[$k] = (int) $v;
            }
        }
        $row['bps'] = self::bps();
        return $row;
    }

    private static function intentPayload(array $invoice): array
    {
        return [
            'order_ref' => (string) $invoice['ref'],
            'gross_amount' => round((int) $invoice['total_cents'] / 100, 2),
            'currency' => 'USD',
            'tax_total' => round((int) $invoice['tax_cents'] / 100, 2),
            'delivery_net' => 0,
            'other_costs_net' => 0,
            'metadata' => ['invoice_id' => $invoice['id'], 'booking_id' => $invoice['booking_id'] ?? null],
        ];
    }

    private static function accruePayload(array $invoice, array $payment): array
    {
        $collected = max(0, (int) $payment['amount_cents'] - (int) $payment['fee_cents']);
        return [
            'order_ref' => (string) $invoice['ref'],
            'tx' => (string) ($payment['provider_id'] ?: $payment['merchant_ref']),
            'jpesa_tid' => '',
            'provider' => $payment['provider'] === 'stripe' ? 'stripe' : (string) $payment['provider'],
            'gross_amount' => round((int) $payment['amount_cents'] / 100, 2),
            'collected_amount' => round($collected / 100, 2),
            'tax_total' => round((int) $invoice['tax_cents'] / 100, 2),
            'delivery_net' => 0,
            'other_costs_net' => 0,
            'mm_fee' => 0,
            'metadata' => [
                'invoice_id' => $invoice['id'],
                'payment_id' => $payment['id'],
                'processor' => $payment['provider'],
                'processor_fee_cents' => (int) $payment['fee_cents'],
            ],
        ];
    }

    private static function queue(string $invoiceId, ?string $paymentId, string $event, array $payload, string $error): void
    {
        App::instance()->run(
            "INSERT INTO settlement_queue (invoice_id, payment_id, event, payload, status, attempts, last_error)
             VALUES (?,?,?,?, 'pending', 0, ?)
             ON DUPLICATE KEY UPDATE payload = IF(status='sent', payload, VALUES(payload)),
               payment_id = IF(status='sent', payment_id, VALUES(payment_id)),
               status = IF(status='sent', status, 'pending'),
               last_error = IF(status='sent', last_error, VALUES(last_error)), updated_at = NOW()",
            [$invoiceId, $paymentId, $event, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), mb_substr($error, 0, 500)]
        );
    }
}
