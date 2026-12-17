<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;

/**
 * Double-entry ledger. Every settled invoice posts balanced entries so the
 * back office can show cash, processor fees, sales tax owed and revenue.
 * Jackisa commission lives in Jackisa Office, not in this ledger. Amounts are
 * integer cents.
 */
final class LedgerService
{
    public const ACCOUNTS = [
        'cash'                     => 'Cash at bank',
        'processor_fees'           => 'Card processing fees',
        'sales_tax_payable'        => 'Sales tax payable',
        'care_revenue'             => 'Care service revenue',
        'commission_expense'       => 'Jackisa commission expense',
        'jackisa_commission_payable' => 'Jackisa commission payable',
        'refunds'                  => 'Refunds',
    ];

    /**
     * Post the entries for one succeeded payment.
     *
     * @return array<int,array{account:string,debit:int,credit:int,memo:string}>
     */
    public static function recordSale(array $invoice, array $payment, int $commissionCents = 0): array
    {
        $gross = (int) $payment['amount_cents'];
        $fee = (int) $payment['fee_cents'];
        $net = $gross - $fee;
        $tax = (int) $invoice['tax_cents'];
        $revenue = (int) $invoice['subtotal_cents'];
        if ($revenue < 0) {
            $revenue = 0;
        }
        $entries = [
            ['account' => 'cash', 'debit' => $net, 'credit' => 0, 'memo' => 'Card settlement ' . $invoice['ref']],
            ['account' => 'processor_fees', 'debit' => $fee, 'credit' => 0, 'memo' => 'Processing fee ' . $invoice['ref']],
            ['account' => 'sales_tax_payable', 'debit' => 0, 'credit' => $tax, 'memo' => 'Sales tax ' . $invoice['ref']],
            ['account' => 'care_revenue', 'debit' => 0, 'credit' => $revenue, 'memo' => 'Care revenue ' . $invoice['ref']],
        ];
        if ($commissionCents > 0) {
            $entries[] = ['account' => 'commission_expense', 'debit' => $commissionCents, 'credit' => 0, 'memo' => 'Jackisa commission ' . $invoice['ref']];
            $entries[] = ['account' => 'jackisa_commission_payable', 'debit' => 0, 'credit' => $commissionCents, 'memo' => 'Commission payable ' . $invoice['ref']];
        }
        self::post($entries, 'payment', (string) $payment['id']);
        return $entries;
    }

    public static function recordManualPayment(array $invoice, int $amountCents, string $memo): void
    {
        $tax = (int) $invoice['tax_cents'];
        $revenue = max(0, (int) $invoice['subtotal_cents']);
        self::post([
            ['account' => 'cash', 'debit' => $amountCents, 'credit' => 0, 'memo' => $memo],
            ['account' => 'sales_tax_payable', 'debit' => 0, 'credit' => $tax, 'memo' => $memo],
            ['account' => 'care_revenue', 'debit' => 0, 'credit' => $revenue, 'memo' => $memo],
        ], 'invoice', (string) $invoice['id']);
    }

    public static function recordRefund(array $invoice, int $amountCents, string $memo): void
    {
        self::post([
            ['account' => 'refunds', 'debit' => $amountCents, 'credit' => 0, 'memo' => $memo],
            ['account' => 'cash', 'debit' => 0, 'credit' => $amountCents, 'memo' => $memo],
        ], 'invoice', (string) $invoice['id']);
    }

    /** @param array<int,array{account:string,debit:int,credit:int,memo:string}> $entries */
    public static function post(array $entries, string $refType, string $refId): void
    {
        $app = App::instance();
        $app->transaction(static function () use ($app, $entries, $refType, $refId): void {
            foreach ($entries as $entry) {
                $app->run(
                    'INSERT INTO ledger_entries (entry_date, account, debit_cents, credit_cents, ref_type, ref_id, memo) VALUES (CURDATE(),?,?,?,?,?,?)',
                    [$entry['account'], (int) $entry['debit'], (int) $entry['credit'], $refType, $refId, $entry['memo'] ?? null]
                );
            }
        });
    }

    /** @return array<int,array{account:string,label:string,debit:int,credit:int,balance:int}> */
    public static function trialBalance(?string $from = null, ?string $to = null): array
    {
        $sql = 'SELECT account, COALESCE(SUM(debit_cents),0) AS debit, COALESCE(SUM(credit_cents),0) AS credit
                FROM ledger_entries WHERE 1=1';
        $params = [];
        if ($from) {
            $sql .= ' AND entry_date >= ?';
            $params[] = $from;
        }
        if ($to) {
            $sql .= ' AND entry_date <= ?';
            $params[] = $to;
        }
        $sql .= ' GROUP BY account ORDER BY account';
        $rows = [];
        foreach (App::instance()->all($sql, $params) as $r) {
            $debit = (int) $r['debit'];
            $credit = (int) $r['credit'];
            $rows[] = [
                'account' => $r['account'],
                'label' => self::ACCOUNTS[$r['account']] ?? $r['account'],
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $debit - $credit,
            ];
        }
        return $rows;
    }

    /** @return array<string,int> */
    public static function totals(?string $from = null, ?string $to = null): array
    {
        $totals = ['revenue' => 0, 'tax' => 0, 'fees' => 0, 'commission' => 0, 'cash' => 0];
        foreach (self::trialBalance($from, $to) as $row) {
            switch ($row['account']) {
                case 'care_revenue': $totals['revenue'] += $row['credit'] - $row['debit']; break;
                case 'sales_tax_payable': $totals['tax'] += $row['credit'] - $row['debit']; break;
                case 'processor_fees': $totals['fees'] += $row['debit'] - $row['credit']; break;
                case 'jackisa_commission_payable': $totals['commission'] += $row['credit'] - $row['debit']; break;
                case 'cash': $totals['cash'] += $row['debit'] - $row['credit']; break;
            }
        }
        return $totals;
    }
}
