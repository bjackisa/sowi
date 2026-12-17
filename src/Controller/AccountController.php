<?php
declare(strict_types=1);

namespace Sowi\Controller;

use Sowi\Http\Request;
use Sowi\Http\Response;
use Sowi\Middleware\Auth;
use Sowi\Service\AddressService;
use Sowi\Service\BookingService;
use Sowi\Service\DocumentService;
use Sowi\Service\InvoiceService;
use Sowi\Service\UserService;

final class AccountController
{
    public static function profile(Request $r): void
    {
        $c = Auth::requireCustomer($r);
        Response::ok([
            'user' => UserService::public($c['user']),
            'recipients' => AddressService::recipients($c['user']['id']),
            'addresses' => AddressService::addresses($c['user']['id']),
        ]);
    }

    public static function updateProfile(Request $r): void
    {
        $c = Auth::requireCustomer($r);
        $data = [];
        if ($r->has('full_name')) {
            $data['full_name'] = $r->string('full_name');
        }
        if ($r->has('phone')) {
            $data['phone'] = \Sowi\Service\PhoneService::e164($r->string('phone'));
        }
        if ($r->has('marketing_opt_in')) {
            $data['marketing_opt_in'] = $r->bool('marketing_opt_in');
        }
        UserService::updateProfile((string) $c['user']['id'], $data);
        Response::ok(['user' => UserService::public(UserService::find((string) $c['user']['id']) ?? [])]);
    }

    public static function bookings(Request $r): void
    {
        $c = Auth::requireCustomer($r);
        Response::ok(['items' => BookingService::forUser((string) $c['user']['id'])]);
    }

    public static function invoices(Request $r): void
    {
        $c = Auth::requireCustomer($r);
        Response::ok(['items' => InvoiceService::forUser((string) $c['user']['id'])]);
    }

    public static function documents(Request $r): void
    {
        $c = Auth::requireCustomer($r);
        Response::ok(['items' => DocumentService::forUser((string) $c['user']['id'])]);
    }

    public static function recipients(Request $r): void
    {
        $c = Auth::requireCustomer($r);
        Response::ok(['items' => AddressService::recipients((string) $c['user']['id'])]);
    }

    public static function createRecipient(Request $r): void
    {
        $c = Auth::requireCustomer($r);
        if ($r->string('full_name') === '') {
            Response::invalid(['full_name' => 'Enter the care recipient name.']);
        }
        $id = AddressService::createRecipient((string) $c['user']['id'], $r->body());
        Response::created(['recipient' => AddressService::recipient($id)]);
    }
}
