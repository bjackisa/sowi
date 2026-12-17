<?php
declare(strict_types=1);

namespace Sowi\Controller;

use Sowi\App;
use Sowi\Http\Request;
use Sowi\Http\Response;
use Sowi\Service\EventService;
use Sowi\Service\NotificationService;
use Sowi\Service\PhoneService;
use Sowi\Support\RateLimiter;

final class ContactController
{
    public static function contact(Request $r): void
    {
        if (!RateLimiter::hit('contact:' . $r->ip(), 6, 3600)) {
            Response::error('429', 'Too many messages. Please try again later.', 429);
        }
        $errors = [];
        if ($r->string('name') === '') {
            $errors['name'] = 'Enter your name.';
        }
        if (!filter_var($r->string('email'), FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if ($r->string('message') === '') {
            $errors['message'] = 'Tell us how we can help.';
        }
        if ($errors) {
            Response::invalid($errors);
        }
        $message = [
            'name' => $r->string('name'),
            'email' => strtolower($r->string('email')),
            'phone' => PhoneService::e164($r->string('phone')),
            'service' => $r->string('service'),
            'message' => $r->string('message', ''),
        ];
        App::instance()->run(
            'INSERT INTO contact_messages (name, email, phone, service, message) VALUES (?,?,?,?,?)',
            [$message['name'], $message['email'], $message['phone'], $message['service'], $message['message']]
        );
        NotificationService::contactReceived($message);
        EventService::emit('contact.received', 'contact_message', (string) App::instance()->pdo()->lastInsertId(), $message);
        Response::created(['ok' => true]);
    }

    public static function newsletter(Request $r): void
    {
        $email = strtolower(trim($r->string('email')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::invalid(['email' => 'Enter a valid email address.']);
        }
        App::instance()->run('INSERT INTO newsletter_subscribers (email) VALUES (?) ON DUPLICATE KEY UPDATE created_at = created_at', [$email]);
        Response::created(['ok' => true]);
    }
}
