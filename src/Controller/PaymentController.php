<?php
declare(strict_types=1);

namespace Sowi\Controller;

use Sowi\App;
use Sowi\Http\Request;
use Sowi\Http\Response;
use Sowi\Service\BookingService;
use Sowi\Service\InvoiceService;
use Sowi\Service\PaymentService;
use Sowi\Service\StripeGateway;

final class PaymentController
{
    public static function begin(Request $r): void
    {
        $invoice = InvoiceService::byRef($r->string('invoice_ref'));
        if (!$invoice) {
            Response::error('404', 'Invoice not found', 404);
        }
        $due = self::dueNow($invoice);
        $res = PaymentService::begin($invoice, $due, $r->string('email') ?: null);
        Response::ok($res + ['due_now_cents' => $due, 'invoice' => $invoice]);
    }

    public static function demo(Request $r): void
    {
        if (!StripeGateway::demo()) {
            Response::error('403', 'Demo payments are disabled.', 403);
        }
        $invoice = InvoiceService::byRef($r->string('invoice_ref'));
        if (!$invoice) {
            Response::error('404', 'Invoice not found', 404);
        }
        $due = self::dueNow($invoice);
        if ($due <= 0) {
            Response::error('409', 'Nothing is due on this invoice.', 409);
        }
        $payment = PaymentService::simulate($invoice, $due, $r->string('label') ?: 'Demo card ending 4242');
        Response::ok([
            'payment' => $payment,
            'invoice' => InvoiceService::get((string) $invoice['id']),
            'booking' => $invoice['booking_id'] ? BookingService::get((string) $invoice['booking_id']) : null,
        ]);
    }

    public static function status(Request $r): void
    {
        $invoice = InvoiceService::byRef($r->string('invoice_ref'));
        if (!$invoice) {
            Response::error('404', 'Invoice not found', 404);
        }
        if ($r->string('session_id') !== '') {
            PaymentService::confirmStripeSession($r->string('session_id'));
        }
        Response::ok(['invoice' => InvoiceService::byRef((string) $invoice['ref'])]);
    }

    public static function stripeWebhook(Request $r): void
    {
        $payload = $r->raw();
        $sig = $r->header('stripe-signature');
        if (!StripeGateway::verifyWebhook($payload, $sig)) {
            Response::error('400', 'Invalid signature', 400);
        }
        $event = json_decode($payload, true) ?: [];
        $type = (string) ($event['type'] ?? '');
        if (in_array($type, ['checkout.session.completed', 'payment_intent.succeeded'], true)) {
            $obj = $event['data']['object'] ?? [];
            if (isset($obj['id']) && str_starts_with((string) $obj['id'], 'cs_')) {
                PaymentService::confirmStripeSession((string) $obj['id']);
            } else {
                $ref = (string) ($obj['metadata']['invoice_ref'] ?? '');
                if ($ref !== '') {
                    $invoice = InvoiceService::byRef($ref);
                    if ($invoice && $obj['status'] === 'succeeded') {
                        PaymentService::confirmStripeSession((string) ($obj['id'] ?? ''));
                    }
                }
            }
        }
        Response::ok(['received' => true]);
    }

    private static function dueNow(array $invoice): int
    {
        return InvoiceService::dueNow($invoice);
    }
}
