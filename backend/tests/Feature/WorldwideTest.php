<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{DB, Http};

function foreignShop(string $country = 'AE', string $slug = 'dubai-phones'): array
{
    $r = test()->postJson('/api/v1/auth/register', ['shop_name' => 'Dubai Phones', 'slug' => $slug, 'name' => 'Omar', 'email' => "omar@{$slug}.ae", 'password' => 'Str0ng-pass-1', 'country' => $country])->assertCreated();
    return ['tenant' => $slug, 'token' => $r['token'], 'branch' => $r['user']['branches'][0]['id'], 'user' => $r['user']];
}

it('gives a shop abroad its own currency and time zone, which the owner can change', function () {
    $shop = foreignShop();
    expect($shop['user']['shop'])->toBe(['country' => 'AE', 'currency' => 'AED', 'timezone' => 'Asia/Dubai']);
    call($shop, 'GET', '/shop')->assertOk()->assertJsonPath('currency', 'AED');

    call($shop, 'PUT', '/admin/settings', ['name' => 'Dubai Phones', 'currency' => 'USD', 'timezone' => 'Asia/Karachi'])->assertOk()
        ->assertJsonPath('currency', 'USD')->assertJsonPath('timezone', 'Asia/Karachi')->assertJsonPath('country', 'AE');
    call($shop, 'PUT', '/admin/settings', ['name' => 'X', 'timezone' => 'Mars/Base'])->assertUnprocessable()->assertJsonValidationErrors('timezone');

    // the shop's clock is used during its request only
    expect(date_default_timezone_get())->toBe('UTC');
    expect(collect(test()->getJson('/api/v1/public/countries')->json())->firstWhere('code', 'PK'))->toMatchArray(['currency' => 'PKR']);
});

it('runs "today" on the shop’s clock', function () {
    $shop = foreignShop('NZ', 'kiwi-phones');
    
    call($shop, 'PUT', '/admin/settings', ['name' => 'Kiwi', 'timezone' => 'Pacific/Kiritimati'])->assertOk(); // UTC+14
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-03-01 12:00:00', 'UTC'));
    call($shop, 'GET', '/dashboard')->assertOk()->assertJsonPath('to', '2026-03-02');
    expect(date_default_timezone_get())->toBe('UTC');
});

it('bills shops abroad in US dollars and only offers plans with a dollar price', function () {
    DB::table('plans')->where('code', 'starter')->update(['price_usd_minor' => 1900, 'yearly_price_usd_minor' => 19000]);
    $shop = foreignShop();

    $b = call($shop, 'GET', '/billing')->assertOk()->assertJsonPath('currency', 'USD')->assertJsonPath('options.gateway', null)->json();
    expect(collect($b['plans'])->pluck('name')->all())->toBe(['Starter'])->and($b['plans'][0]['price'])->toBe('19.00')->and($b['plans'][0]['yearly_price'])->toBe('190.00');

    $starter = DB::table('plans')->where('code', 'starter')->value('id');
    $inv = call($shop, 'POST', '/billing/invoices', ['plan_id' => $starter, 'months' => 12])->assertCreated()['id'];
    expect(DB::table('subscription_invoices')->where('id', $inv)->first(['currency', 'amount_minor']))->toEqual((object) ['currency' => 'USD', 'amount_minor' => 19000]);
    $growth = DB::table('plans')->where('code', 'growth')->value('id');
    call($shop, 'POST', '/billing/invoices', ['plan_id' => $growth, 'months' => 1])->assertStatus(422)->assertJsonPath('code', 'PLAN_NOT_PURCHASABLE');

    // nothing set up for dollars yet
    call($shop, 'POST', "/billing/invoices/{$inv}/checkout")->assertStatus(422)->assertJsonPath('code', 'NO_GATEWAY');

    // super admin switches dollars on through Stripe
    $admin = platformAdmin();
    platform($admin, 'PUT', '/payment-settings', ['provider' => 'none', 'environment' => 'sandbox', 'usd_gateway' => 'stripe', 'stripe_secret' => 'sk_test_123', 'stripe_webhook_secret' => 'whsec_s'])
        ->assertOk()->assertJsonPath('usd_ready', true)->assertJsonPath('stripe_secret_hint', '••••_123');
    Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/cs_1'])]);
    call($shop, 'POST', "/billing/invoices/{$inv}/checkout")->assertOk()->assertJsonPath('url', 'https://checkout.stripe.com/c/cs_1');
    Http::assertSent(fn (HttpRequest $r) => $r['line_items[0][price_data][currency]'] === 'usd' && (int) $r['line_items[0][price_data][unit_amount]'] === 19000);
    expect(DB::table('payments')->value('provider'))->toBe('stripe');

    // Pakistani shops still see rupees
    $pk = registerShop('lahore');
    call($pk, 'GET', '/billing')->assertJsonPath('currency', 'PKR')->assertJsonPath('plans.0.price', '2500.00');
});

it('keeps rupees and dollars apart in the super admin numbers', function () {
    DB::table('plans')->where('code', 'starter')->update(['price_usd_minor' => 1900]);
    $admin = platformAdmin();
    $shop = foreignShop();
    $tid = DB::table('tenants')->where('slug', 'dubai-phones')->value('id');
    $starter = DB::table('plans')->where('code', 'starter')->value('id');
    $inv = platform($admin, 'POST', "/tenants/{$tid}/invoices", ['plan_id' => $starter, 'months' => 1])->assertCreated()['id'];
    expect(DB::table('subscription_invoices')->where('id', $inv)->value('currency'))->toBe('USD');
    platform($admin, 'POST', "/invoices/{$inv}/mark-paid", ['reference' => 'wire'])->assertOk();

    platform($admin, 'GET', '/overview')->assertOk()->assertJsonPath('revenue_this_month', '0.00')->assertJsonPath('usd.this_month', '19.00')->assertJsonPath('usd.shops', 1);
});
