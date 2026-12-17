<?php
declare(strict_types=1);

/** SOWI Home Care, /api/v1 route table. */

use Sowi\Controller\AccountController as Acc;
use Sowi\Controller\Admin\AdminController as Adm;
use Sowi\Controller\AuthController as AuthCtl;
use Sowi\Controller\BookingController as Book;
use Sowi\Controller\CatalogController as Cat;
use Sowi\Controller\ContactController as Contact;
use Sowi\Controller\MetaController as Meta;
use Sowi\Controller\PaymentController as Pay;
use Sowi\Http\Request;
use Sowi\Http\Router;

return static function (Router $r): void {
    $r->group('', 'Platform', function (Router $r): void {
        $r->get('/health', [Meta::class, 'health'], ['summary' => 'Service and database health']);
        $r->get('/config', [Meta::class, 'config'], ['summary' => 'Business, pricing, Stripe and service-area configuration']);
        $r->get('/openapi.json', fn (Request $q) => Meta::openapi($q, $r), ['summary' => 'This OpenAPI 3.1 document']);
        $r->post('/contact', [Contact::class, 'contact'], ['summary' => 'Send a website enquiry', 'body' => ['name' => '', 'email' => '', 'phone' => '', 'service' => '', 'message' => '']]);
        $r->post('/newsletter', [Contact::class, 'newsletter'], ['summary' => 'Subscribe an email']);
    });

    $r->group('/services', 'Care services', function (Router $r): void {
        $r->get('', [Cat::class, 'services'], ['summary' => 'List care services', 'query' => ['featured' => '1', 'category' => 'code']]);
        $r->get('/options', [Cat::class, 'options'], ['summary' => 'List add-on options']);
        $r->get('/{slug}', [Cat::class, 'service'], ['summary' => 'One service with add-ons']);
    });

    $r->group('/locations', 'Locations', function (Router $r): void {
        $r->get('/areas', [Cat::class, 'areas'], ['summary' => 'Service areas, counties and cities']);
        $r->get('/cities', [Cat::class, 'cities'], ['summary' => 'Cities we serve', 'query' => ['county' => '']]);
        $r->get('/zip/{zip}', [Cat::class, 'zip'], ['summary' => 'Resolve a ZIP to city, county and coverage']);
    });

    $r->group('/quote', 'Quote', function (Router $r): void {
        $r->post('', [Book::class, 'quote'], ['summary' => 'Price a care plan', 'body' => ['service_code' => 'personal-care', 'frequency' => 'weekly', 'hours_per_visit' => 4, 'visits_per_week' => 5, 'start_date' => '2027-01-05', 'start_time' => '09:00', 'zip' => '94608', 'options' => []]]);
    });

    $r->group('/bookings', 'Bookings', function (Router $r): void {
        $r->post('', [Book::class, 'create'], ['summary' => 'Create a care booking (guest or signed in)',
            'body' => ['service_code' => 'personal-care', 'frequency' => 'weekly', 'hours_per_visit' => 4, 'visits_per_week' => 5,
                       'start_date' => '2027-01-05', 'start_time' => '09:00', 'address_line1' => '', 'city' => '', 'zip' => '94608',
                       'contact' => ['name' => '', 'email' => '', 'phone' => ''], 'recipient' => ['full_name' => ''], 'care_notes' => '']]);
        $r->get('/{ref}', [Book::class, 'show'], ['summary' => 'One booking (owner)', 'auth' => 'customer']);
        $r->post('/{ref}/cancel', [Book::class, 'cancel'], ['summary' => 'Cancel a booking', 'auth' => 'customer']);
        $r->post('/{ref}/rate', [Book::class, 'rate'], ['summary' => 'Rate a completed booking', 'auth' => 'customer', 'body' => ['rating' => 5, 'body' => '']]);
    });

    $r->group('/auth', 'Sign in', function (Router $r): void {
        $r->post('/request-code', [AuthCtl::class, 'requestCode'], ['summary' => 'Send a 6-digit code by email or WhatsApp', 'body' => ['identifier' => 'you@example.com or 5105550134']]);
        $r->post('/otp/request', [AuthCtl::class, 'requestCode'], ['summary' => 'Send a 6-digit code by email or WhatsApp', 'body' => ['identifier' => 'you@example.com or 5105550134']]);
        $r->post('/verify', [AuthCtl::class, 'verify'], ['summary' => 'Verify a code and start a session', 'body' => ['identifier' => '', 'code' => '', 'full_name' => '', 'remember' => false]]);
        $r->post('/otp/verify', [AuthCtl::class, 'verify'], ['summary' => 'Verify a code and start a session', 'body' => ['identifier' => '', 'code' => '', 'full_name' => '', 'remember' => false]]);
        $r->post('/logout', [AuthCtl::class, 'logout'], ['summary' => 'End the session']);
        $r->get('/me', [AuthCtl::class, 'me'], ['summary' => 'Current client']);
    });

    $r->group('/account', 'Account', function (Router $r): void {
        $d = ['auth' => 'customer'];
        $r->get('/profile', [Acc::class, 'profile'], ['summary' => 'Profile, recipients and addresses'] + $d);
        $r->patch('/profile', [Acc::class, 'updateProfile'], ['summary' => 'Update profile'] + $d);
        $r->get('/bookings', [Acc::class, 'bookings'], ['summary' => 'My bookings'] + $d);
        $r->get('/invoices', [Acc::class, 'invoices'], ['summary' => 'My invoices'] + $d);
        $r->get('/documents', [Acc::class, 'documents'], ['summary' => 'My documents'] + $d);
        $r->get('/recipients', [Acc::class, 'recipients'], ['summary' => 'My care recipients'] + $d);
        $r->post('/recipients', [Acc::class, 'createRecipient'], ['summary' => 'Add a care recipient'] + $d);
    });

    $r->group('/payments', 'Payments', function (Router $r): void {
        $r->post('/begin', [Pay::class, 'begin'], ['summary' => 'Start payment for an invoice (demo or Stripe Checkout)', 'body' => ['invoice_ref' => '', 'email' => '']]);
        $r->post('/demo', [Pay::class, 'demo'], ['summary' => 'Complete a demo payment', 'body' => ['invoice_ref' => '']]);
        $r->get('/status', [Pay::class, 'status'], ['summary' => 'Payment status for an invoice', 'query' => ['invoice_ref' => '', 'session_id' => '']]);
        $r->post('/stripe-webhook', [Pay::class, 'stripeWebhook'], ['summary' => 'Stripe webhook receiver', 'auth' => 'signature']);
    });

    $r->group('/admin', 'Back office', function (Router $r): void {
        $r->post('/auth/login', [Adm::class, 'login'], ['summary' => 'Staff sign-in', 'body' => ['username' => '', 'password' => '']]);
        $r->post('/auth/logout', [Adm::class, 'logout'], ['summary' => 'Staff sign-out']);
        $r->get('/auth/me', [Adm::class, 'me'], ['summary' => 'Current staff member']);

        $r->get('/dashboard', [Adm::class, 'dashboard'], ['summary' => 'KPIs, revenue series and mix', 'auth' => 'scope:reports:read']);
        $r->get('/bookings', [Adm::class, 'bookings'], ['summary' => 'Bookings', 'auth' => 'scope:bookings:read', 'query' => ['status' => '']]);
        $r->get('/bookings/{ref}', [Adm::class, 'booking'], ['summary' => 'One booking and history', 'auth' => 'scope:bookings:read']);
        $r->patch('/bookings/{ref}', [Adm::class, 'updateBooking'], ['summary' => 'Schedule, assign, note or move a booking', 'auth' => 'scope:bookings:write']);
        $r->get('/clients', [Adm::class, 'clients'], ['summary' => 'Clients', 'auth' => 'scope:clients:read']);
        $r->get('/clients/{id}', [Adm::class, 'client'], ['summary' => 'One client', 'auth' => 'scope:clients:read']);
        $r->get('/caregivers', [Adm::class, 'caregivers'], ['summary' => 'Caregivers', 'auth' => 'scope:caregivers:read']);
        $r->post('/caregivers', [Adm::class, 'saveCaregiver'], ['summary' => 'Create a caregiver', 'auth' => 'scope:caregivers:write']);
        $r->patch('/caregivers/{id}', [Adm::class, 'saveCaregiver'], ['summary' => 'Update a caregiver', 'auth' => 'scope:caregivers:write']);
        $r->delete('/caregivers/{id}', [Adm::class, 'deleteCaregiver'], ['summary' => 'Deactivate a caregiver', 'auth' => 'scope:caregivers:write']);
        $r->get('/services', [Adm::class, 'services'], ['summary' => 'Services and rates', 'auth' => 'scope:services:read']);
        $r->patch('/services/{id}', [Adm::class, 'updateService'], ['summary' => 'Update a service rate', 'auth' => 'scope:services:write']);
        $r->get('/invoices', [Adm::class, 'invoices'], ['summary' => 'Invoices', 'auth' => 'scope:invoices:read']);
        $r->post('/invoices/{ref}/pay', [Adm::class, 'payInvoice'], ['summary' => 'Record a manual payment', 'auth' => 'scope:payments:write']);
        $r->get('/payments', [Adm::class, 'payments'], ['summary' => 'Payments', 'auth' => 'scope:payments:read']);
        $r->get('/settlements', [Adm::class, 'settlements'], ['summary' => 'Commission settlements and ledger', 'auth' => 'scope:reports:read']);
        $r->get('/documents', [Adm::class, 'documents'], ['summary' => 'Documents', 'auth' => 'scope:documents:write']);
        $r->post('/documents/{ref}/send', [Adm::class, 'sendDocument'], ['summary' => 'Send a document', 'auth' => 'scope:documents:write']);
        $r->get('/settings', [Adm::class, 'settings'], ['summary' => 'Business settings', 'auth' => 'scope:settings:read']);
        $r->patch('/settings', [Adm::class, 'updateSettings'], ['summary' => 'Update settings', 'auth' => 'scope:settings:write']);
        $r->get('/tax', [Adm::class, 'tax'], ['summary' => 'Sales tax report', 'auth' => 'scope:reports:read']);
        $r->get('/events', [Adm::class, 'events'], ['summary' => 'Integration events', 'auth' => 'scope:integration_events:read']);
        $r->post('/api-keys', [Adm::class, 'createApiKey'], ['summary' => 'Issue an API key', 'auth' => 'scope:api_keys:write']);
        $r->post('/webhooks', [Adm::class, 'createWebhook'], ['summary' => 'Register a webhook', 'auth' => 'scope:webhook_endpoints:write']);
        $r->get('/resources', [Adm::class, 'resources'], ['summary' => 'Every table', 'auth' => 'scope:reports:read']);
        $r->get('/resources/{name}/schema', [Adm::class, 'resourceSchema'], ['summary' => 'Table schema', 'auth' => 'scope:reports:read']);
        $r->get('/resources/{name}', [Adm::class, 'resourceList'], ['summary' => 'List rows', 'auth' => 'scope:reports:read']);
        $r->get('/resources/{name}/{id}', [Adm::class, 'resourceGet'], ['summary' => 'One row', 'auth' => 'scope:reports:read']);
        $r->post('/resources/{name}', [Adm::class, 'resourceCreate'], ['summary' => 'Create a row', 'auth' => 'scope:reports:read']);
        $r->patch('/resources/{name}/{id}', [Adm::class, 'resourceUpdate'], ['summary' => 'Update a row', 'auth' => 'scope:reports:read']);
        $r->delete('/resources/{name}/{id}', [Adm::class, 'resourceDelete'], ['summary' => 'Delete a row', 'auth' => 'scope:reports:read']);
    });
};
