<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{DB, Http};

/** Switches Safepay on from the panel, as the super admin does. */
function safepayOn(string $webhookSecret = 'whsec_test'): void
{
    $admin = platformAdmin();
    platform($admin, 'PUT', '/payment-settings', ['provider' => 'safepay', 'environment' => 'sandbox', 'public_key' => 'sec_pub_test', 'secret_key' => 'sec_secret_test', 'webhook_secret' => $webhookSecret])->assertOk();
}

function startSafepayCheckout(array $shop): array
{
    Http::fake([
        'sandbox.api.getsafepay.com/order/payments/v3/' => Http::response(['data' => ['tracker' => ['token' => 'track_123', 'state' => 'TRACKER_STARTED']]]),
        'sandbox.api.getsafepay.com/client/passport/v1/token' => Http::response(['data' => 'tbt_abc']),
    ]);
    $invoice = invoiceFor($shop);
    $url = call($shop, 'POST', "/billing/invoices/{$invoice}/checkout")->assertOk()['url'];

    return [$invoice, $url];
}

function safepayWebhook(string $body, string $signature)
{
    app('auth')->forgetGuards();
    return test()->flushHeaders()->call('POST', '/api/v1/webhooks/safepay', [], [], [], ['HTTP_X_SFPY_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $body);
}

it('sends the shop to Safepay checkout for the invoice amount', function () {
    safepayOn();
    $shop = registerShop();
    call($shop, 'GET', '/billing')->assertOk()->assertJsonPath('options.gateway', 'safepay')->assertJsonPath('options.manual', []);

    [$invoice, $url] = startSafepayCheckout($shop);

    expect($url)->toStartWith('https://sandbox.api.getsafepay.com/embedded/?')->toContain('tracker=track_123')->toContain('tbt=tbt_abc')
        ->toContain('environment=sandbox')->toContain('redirect_url=' . urlencode('http://localhost:3000/billing?paid=1'));

    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/order/payments/v3/')
        && $r->header('X-SFPY-MERCHANT-SECRET')[0] === 'sec_secret_test'
        && $r['merchant_api_key'] === 'sec_pub_test' && $r['amount'] === 600000 && $r['currency'] === 'PKR' && $r['metadata']['order_id'] === (string) $invoice);

    $p = DB::table('payments')->first();
    expect($p->provider)->toBe('safepay')->and($p->reference)->toBe('track_123')->and($p->status)->toBe('pending')->and((int) $p->amount_minor)->toBe(600000);
});

it('turns the plan on from a signed Safepay webhook, once', function () {
    safepayOn();
    $shop = registerShop();
    startSafepayCheckout($shop);
    app(\App\Shared\Tenancy\TenantContext::class)->set((int) DB::table('tenants')->where('slug', 'shop-a')->value('id'));
    DB::table('users')->where('username', 'owner')->update(['email' => 'owner@shop-a.pk']);
    app(\App\Shared\Tenancy\TenantContext::class)->clear();

    $body = json_encode(['token' => 'evt_1', 'type' => 'payment.succeeded', 'data' => ['tracker' => 'track_123', 'state' => 'TRACKER_ENDED', 'amount' => 600000]]);

    safepayWebhook($body, hash_hmac('sha512', $body, 'wrong'))->assertStatus(400)->assertJsonPath('code', 'INVALID_SIGNATURE');
    expect(DB::table('tenants')->where('slug', 'shop-a')->value('status'))->toBe('trial');

    safepayWebhook($body, hash_hmac('sha512', $body, 'whsec_test'))->assertOk();
    $t = DB::table('tenants')->where('slug', 'shop-a')->first();
    expect($t->status)->toBe('active')->and(DB::table('payments')->value('status'))->toBe('succeeded');

    safepayWebhook($body, hash_hmac('sha512', $body, 'whsec_test'))->assertOk(); // Safepay retries
    expect(DB::table('tenants')->where('slug', 'shop-a')->value('current_period_ends_at'))->toBe($t->current_period_ends_at);

    // The owner got a receipt.
    $mails = sentMails();
    expect($mails)->toHaveCount(1)->and($mails[0]['to'])->toBe(['owner@shop-a.pk'])->and($mails[0]['body'])->toContain('6,000.00');
});

it('accepts the signature over the data object too (older Safepay libraries)', function () {
    safepayOn();
    $shop = registerShop();
    startSafepayCheckout($shop);
    $data = ['tracker' => ['token' => 'track_123'], 'state' => 'TRACKER_ENDED'];
    $body = json_encode(['type' => 'payment.succeeded', 'data' => $data]);

    safepayWebhook($body, hash_hmac('sha512', json_encode($data, JSON_UNESCAPED_SLASHES), 'whsec_test'))->assertOk();
    expect(DB::table('tenants')->where('slug', 'shop-a')->value('status'))->toBe('active');
});

it('checks with Safepay when the shop comes back from the payment page', function () {
    safepayOn();
    $shop = registerShop();
    startSafepayCheckout($shop);

    Http::fake(['sandbox.api.getsafepay.com/reporter/api/v1/payments/track_123' => Http::sequence()
        ->push(['data' => ['tracker' => ['token' => 'track_123', 'state' => 'TRACKER_STARTED']]])
        ->push(['data' => ['tracker' => ['token' => 'track_123', 'state' => 'TRACKER_ENDED']]])]);

    call($shop, 'POST', '/billing/verify')->assertOk()->assertJsonPath('status', 'pending');
    expect(DB::table('tenants')->where('slug', 'shop-a')->value('status'))->toBe('trial');

    call($shop, 'POST', '/billing/verify')->assertOk()->assertJsonPath('status', 'paid');
    expect(DB::table('tenants')->where('slug', 'shop-a')->value('status'))->toBe('active');
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/reporter/api/v1/payments/track_123') && $r->header('X-SFPY-MERCHANT-SECRET')[0] === 'sec_secret_test');
});

it('settles open online payments every few minutes and gives up after 48 hours', function () {
    safepayOn();
    $shop = registerShop();
    startSafepayCheckout($shop);
    Http::fake(['sandbox.api.getsafepay.com/reporter/*' => Http::response(['data' => ['tracker' => ['state' => 'TRACKER_STARTED']]])]);

    DB::table('payments')->update(['created_at' => now()->subMinutes(10)]);
    $this->artisan('billing:reconcile')->assertSuccessful();
    expect(DB::table('payments')->value('status'))->toBe('pending');

    DB::table('payments')->update(['created_at' => now()->subHours(49)]);
    $this->artisan('billing:reconcile')->assertSuccessful();
    expect(DB::table('payments')->value('status'))->toBe('failed');
});

it('lets the super admin ask Safepay about one payment', function () {
    safepayOn();
    $shop = registerShop();
    startSafepayCheckout($shop);
    Http::fake(['sandbox.api.getsafepay.com/reporter/*' => Http::response(['data' => ['tracker' => ['state' => 'TRACKER_ENDED']]])]);

    $admin = test()->flushHeaders()->postJson('/api/v1/platform/auth/login', ['email' => 'root@example.com', 'password' => 'Str0ng-pass-1'])['token'];
    $id = DB::table('payments')->value('id');
    platform($admin, 'POST', "/payments/{$id}/verify")->assertOk()->assertJsonPath('status', 'succeeded');
    expect(DB::table('tenants')->where('slug', 'shop-a')->value('status'))->toBe('active');
    platform($admin, 'GET', '/payments?provider=safepay&status=')->assertOk()->assertJsonPath('totals.count', 1);
});

it('tells the shop clearly when online payment is not set up', function () {
    $shop = registerShop();
    $invoice = invoiceFor($shop);
    call($shop, 'GET', '/billing')->assertJsonPath('options.gateway', null);
    call($shop, 'POST', "/billing/invoices/{$invoice}/checkout")->assertStatus(422)->assertJsonPath('code', 'NO_GATEWAY');
});

it('lets the shop try again after leaving the Safepay page without paying', function () {
    safepayOn();
    $shop = registerShop();
    [$invoice] = startSafepayCheckout($shop);

    call($shop, 'GET', '/billing')->assertOk()
        ->assertJsonPath('invoices.0.status', 'pending')->assertJsonPath('invoices.0.payment_method', 'gateway');
    DB::table('payments')->update(['reference' => 'track_old']); // Safepay gives a new tracker for every attempt
    call($shop, 'POST', "/billing/invoices/{$invoice}/checkout")->assertOk();
    expect(DB::table('payments')->where('invoice_id', $invoice)->count())->toBe(2);

    // choosing another plan replaces the unpaid invoice even with an unfinished online attempt
    $plan = DB::table('plans')->where('is_active', true)->value('id');
    call($shop, 'POST', '/billing/invoices', ['plan_id' => $plan, 'months' => 1])->assertCreated();
    expect(DB::table('subscription_invoices')->where('id', $invoice)->value('status'))->toBe('cancelled');
});

it('gives the shop a clear message when Safepay cannot be reached', function () {
    safepayOn();
    $shop = registerShop();
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));
    $invoice = invoiceFor($shop);
    call($shop, 'POST', "/billing/invoices/{$invoice}/checkout")->assertStatus(502)->assertJsonPath('code', 'GATEWAY_UNREACHABLE');
    expect(DB::table('payments')->count())->toBe(0);
});
