<?php

declare(strict_types=1);

use App\Modules\Platform\Infrastructure\{SuperAdmin, Totp};
use Illuminate\Support\Facades\DB;

it('signs a super admin in with an authenticator code once two-step sign-in is on', function () {
    config(['platform.require_2fa' => true]);
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // many sign-ins in one minute here
    $token = platformAdmin();

    // Real work waits until two-step sign-in is on.
    platform($token, 'GET', '/overview')->assertForbidden()->assertJsonPath('code', 'TWO_FACTOR_REQUIRED');
    platform($token, 'GET', '/auth/me')->assertOk()->assertJsonPath('admin.two_factor', false)->assertJsonPath('admin.two_factor_required', true);

    $secret = platform($token, 'POST', '/auth/2fa/setup')->assertOk()->assertJsonStructure(['secret', 'uri'])['secret'];
    platform($token, 'POST', '/auth/2fa/confirm', ['code' => '000000'])->assertStatus(422);
    platform($token, 'POST', '/auth/2fa/confirm', ['code' => Totp::code($secret, intdiv(time(), 30))])->assertOk()->assertJsonPath('admin.two_factor', true);
    platform($token, 'GET', '/overview')->assertOk();

    // From now on the password alone is not enough.
    $login = fn (array $extra = []) => test()->flushHeaders()->postJson('/api/v1/platform/auth/login', ['email' => 'root@example.com', 'password' => 'Str0ng-pass-1'] + $extra);
    $login()->assertOk()->assertJsonPath('two_factor', true)->assertJsonMissingPath('token');
    $login(['code' => '123456'])->assertStatus(422);
    $login(['code' => Totp::code($secret, intdiv(time(), 30))])->assertOk()->assertJsonStructure(['token']);

    expect(DB::table('super_admins')->value('two_factor_secret'))->not->toContain($secret); // stored encrypted
});

it('lets admins add, switch off and reset other admins, and logs it', function () {
    $token = platformAdmin();
    $id = platform($token, 'POST', '/admins', ['name' => 'Sara', 'email' => 'Sara@Example.com', 'password' => 'An0ther-pass-9'])->assertCreated()['id'];
    platform($token, 'POST', '/admins', ['name' => 'X', 'email' => 'sara@example.com', 'password' => 'An0ther-pass-9'])->assertStatus(422);

    $sara = test()->flushHeaders()->postJson('/api/v1/platform/auth/login', ['email' => 'sara@example.com', 'password' => 'An0ther-pass-9'])->assertOk()['token'];
    platform($sara, 'GET', '/overview')->assertOk();

    $me = SuperAdmin::where('email', 'root@example.com')->value('id');
    platform($token, 'POST', "/admins/{$me}/active", ['is_active' => false])->assertStatus(422);
    platform($token, 'POST', "/admins/{$id}/active", ['is_active' => false])->assertOk();
    platform($sara, 'GET', '/overview')->assertUnauthorized(); // signed out everywhere
    test()->flushHeaders()->postJson('/api/v1/platform/auth/login', ['email' => 'sara@example.com', 'password' => 'An0ther-pass-9'])->assertForbidden();

    platform($token, 'POST', "/admins/{$id}/reset-2fa")->assertOk();
    $log = platform($token, 'GET', '/audit-logs?per_page=50')->assertOk()['data'];
    expect(collect($log)->pluck('action')->all())->toContain('admin.created', 'admin.disabled', 'admin.2fa_reset', 'admin.login');
    expect(collect($log)->firstWhere('action', 'admin.created')['admin'])->toBe('Root');
});

it('shows one shop in full and lets the admin give it more users than its plan', function () {
    $shop = registerShop();
    $token = platformAdmin();
    $id = DB::table('tenants')->where('slug', 'shop-a')->value('id');

    $d = platform($token, 'GET', "/tenants/{$id}")->assertOk();
    $d->assertJsonPath('shop.slug', 'shop-a')->assertJsonPath('users.0.username', 'owner')->assertJsonPath('users.0.role', 'owner')
        ->assertJsonPath('plan.name', 'Starter')->assertJsonPath('usage.branches', 1);

    // Starter allows 3 users: the owner + 2.
    foreach (['u1', 'u2'] as $u) {
        call($shop, 'POST', '/admin/users', ['name' => $u, 'username' => $u, 'password' => 'Str0ng-pass-1', 'role' => 'staff', 'permissions' => [], 'branch_ids' => [$shop['branch']]])->assertCreated();
    }
    call($shop, 'POST', '/admin/users', ['name' => 'u3', 'username' => 'u3', 'password' => 'Str0ng-pass-1', 'role' => 'staff', 'permissions' => [], 'branch_ids' => [$shop['branch']]])
        ->assertStatus(402)->assertJsonPath('code', 'PLAN_LIMIT_REACHED');

    platform($token, 'PUT', "/tenants/{$id}/limits", ['max_users' => 5])->assertOk();
    call($shop, 'POST', '/admin/users', ['name' => 'u3', 'username' => 'u3', 'password' => 'Str0ng-pass-1', 'role' => 'staff', 'permissions' => [], 'branch_ids' => [$shop['branch']]])->assertCreated();

    platform($token, 'PUT', "/tenants/{$id}/note", ['note' => 'Called on Monday'])->assertOk();
    platform($token, 'GET', "/tenants/{$id}")->assertJsonPath('shop.note', 'Called on Monday')->assertJsonPath('shop.limit_overrides.max_users', 5);
    platform($token, 'GET', '/tenants/999999')->assertNotFound();
});

it('opens a shop as its owner for support, for a short while, and logs it', function () {
    registerShop();
    $token = platformAdmin();
    $id = DB::table('tenants')->where('slug', 'shop-a')->value('id');

    $r = platform($token, 'POST', "/tenants/{$id}/impersonate")->assertOk()->assertJsonPath('tenant', 'shop-a')->assertJsonPath('user.username', 'owner');
    $as = ['tenant' => 'shop-a', 'token' => $r['token'], 'branch' => $r['user']['branches'][0]['id']];

    call($as, 'GET', '/auth/me')->assertOk()->assertJsonPath('user.impersonated', true);
    call($as, 'GET', '/sales')->assertOk();
    expect(DB::table('personal_access_tokens')->where('name', 'like', 'impersonation:%')->value('expires_at'))->not->toBeNull();
    expect(DB::table('platform_audit_logs')->where('action', 'shop.impersonate')->where('target_id', $id)->exists())->toBeTrue();

    // The shop's own sign-in is not marked.
    $owner = loginAs('shop-a', 'owner');
    call($owner, 'GET', '/auth/me')->assertJsonPath('user.impersonated', false);
});

it('raises an invoice for a shop, marks it paid by hand and turns the plan on', function () {
    registerShop();
    $token = platformAdmin();
    $id = DB::table('tenants')->where('slug', 'shop-a')->value('id');
    $growth = DB::table('plans')->where('code', 'growth')->value('id');

    $inv = platform($token, 'POST', "/tenants/{$id}/invoices", ['plan_id' => $growth, 'months' => 3])->assertCreated()['id'];
    expect(DB::table('subscription_invoices')->where('id', $inv)->value('amount_minor'))->toBe(1800000); // 3 x 6,000

    platform($token, 'POST', "/invoices/{$inv}/mark-paid", ['reference' => 'CASH-1'])->assertOk();
    platform($token, 'POST', "/invoices/{$inv}/mark-paid")->assertStatus(409);
    $t = DB::table('tenants')->where('id', $id)->first();
    expect($t->status)->toBe('active')->and($t->plan_id)->toBe($growth);

    $other = platform($token, 'POST', "/tenants/{$id}/invoices", ['plan_id' => $growth, 'months' => 1, 'amount' => '1500'])->assertCreated()['id'];
    platform($token, 'POST', "/invoices/{$other}/void")->assertOk();
    platform($token, 'GET', '/invoices')->assertOk()->assertJsonPath('totals.count', 2)->assertJsonPath('totals.paid', '18000.00');
});

it('uses the general settings for sign-ups and can switch parts of the product off', function () {
    $token = platformAdmin();
    platform($token, 'PUT', '/settings', ['general' => ['product_name' => 'MobiFlow PK', 'trial_days' => 7, 'support_email' => 'help@mobiflow.pk']])->assertOk()
        ->assertJsonPath('general.trial_days', 7);

    $shop = registerShop();
    expect(DB::table('tenants')->where('slug', 'shop-a')->value('trial_ends_at'))->toStartWith(now()->addDays(7)->toDateString());
    test()->flushHeaders()->getJson('/api/v1/public/site')->assertOk()->assertJsonPath('product_name', 'MobiFlow PK')->assertJsonPath('support_email', 'help@mobiflow.pk');

    platform($token, 'PUT', '/settings', ['modules_off' => ['transfers', 'expenses']])->assertOk();
    call($shop, 'GET', '/transfers')->assertForbidden()->assertJsonPath('code', 'MODULE_OFF');
    call($shop, 'GET', '/expenses')->assertForbidden();
    call($shop, 'GET', '/sales')->assertOk();
    call($shop, 'GET', '/auth/me')->assertJsonPath('user.modules_off', ['transfers', 'expenses']);
    platform($token, 'PUT', '/settings', ['modules_off' => ['nonsense']])->assertStatus(422);

    platform($token, 'PUT', '/settings', ['general' => ['signup_open' => false]])->assertOk();
    test()->flushHeaders()->postJson('/api/v1/auth/register', ['shop_name' => 'B', 'slug' => 'shop-b', 'name' => 'O', 'username' => 'o', 'password' => 'Str0ng-pass-1'])
        ->assertForbidden()->assertJsonPath('code', 'SIGNUP_CLOSED');
});

it('keeps the Safepay and email secrets in the panel without ever sending them back', function () {
    $token = platformAdmin();
    platform($token, 'PUT', '/payment-settings', ['provider' => 'safepay', 'environment' => 'sandbox', 'public_key' => 'sec_pub_123'])
        ->assertStatus(422)->assertJsonPath('code', 'KEYS_MISSING');

    platform($token, 'PUT', '/payment-settings', ['provider' => 'safepay', 'environment' => 'sandbox', 'public_key' => 'sec_pub_123', 'secret_key' => 'sk_live_secret_9876', 'webhook_secret' => 'whsec_abc'])
        ->assertOk()->assertJsonPath('ready', true)->assertJsonPath('secret_key_hint', '••••9876')->assertJsonMissingPath('secret_key');
    // Saving again without the secrets keeps them.
    platform($token, 'PUT', '/payment-settings', ['provider' => 'safepay', 'environment' => 'production', 'public_key' => 'sec_pub_123'])->assertOk()->assertJsonPath('ready', true);
    expect(DB::table('platform_settings')->where('key', 'payment')->value('value'))->not->toContain('sk_live_secret_9876');

    platform($token, 'PUT', '/mail-settings', ['enabled' => true, 'host' => 'smtp.example.com', 'port' => 587, 'username' => 'me', 'password' => 'mail-pass', 'encryption' => 'tls', 'from_address' => 'no-reply@example.com'])
        ->assertOk()->assertJsonPath('has_password', true)->assertJsonMissingPath('password');

    platform($token, 'GET', '/legal')->assertOk()->assertJsonCount(4);
    test()->flushHeaders()->getJson('/api/v1/public/legal/delivery')->assertOk()->assertJsonPath('title', 'Service Delivery Policy');
    platform($token, 'PUT', '/legal/refund', ['title' => 'Refund Policy', 'body' => 'Refunds within 7 days.'])->assertOk();
    test()->flushHeaders()->getJson('/api/v1/public/legal/refund')->assertOk()->assertJsonPath('body', 'Refunds within 7 days.');
});

it('emails the owner a few days before the plan ends, once', function () {
    $shop = registerShop();
    app(\App\Shared\Tenancy\TenantContext::class)->set((int) DB::table('tenants')->where('slug', 'shop-a')->value('id'));
    DB::table('users')->where('username', 'owner')->update(['email' => 'owner@shop-a.pk']);
    app(\App\Shared\Tenancy\TenantContext::class)->clear();

    DB::table('tenants')->where('slug', 'shop-a')->update(['trial_ends_at' => now()->addDays(3)->setTime(12, 0)]);
    $this->artisan('billing:sweep')->assertSuccessful();
    $this->artisan('billing:sweep')->assertSuccessful();

    $mails = sentMails();
    expect($mails)->toHaveCount(1)->and($mails[0]['to'])->toBe(['owner@shop-a.pk'])->and($mails[0]['subject'])->toContain('ends in 3 days');
});

it('feeds the website: its headline from the panel and the active plans with prices', function () {
    $admin = platformAdmin();
    platform($admin, 'PUT', '/settings', ['general' => ['site_headline' => 'Run your phone shop by IMEI', 'site_subheadline' => 'Stock, sales and khata in one place.']])->assertOk();
    \Illuminate\Support\Facades\DB::table('plans')->where('code', 'pro')->update(['is_active' => false]);

    $site = test()->flushHeaders()->getJson('/api/v1/public/site')->assertOk()
        ->assertJsonPath('headline', 'Run your phone shop by IMEI')
        ->assertJsonPath('subheadline', 'Stock, sales and khata in one place.')
        ->json();

    expect(collect($site['plans'])->pluck('code')->all())->toBe(['starter', 'growth'])
        ->and($site['plans'][0])->toMatchArray(['name' => 'Starter', 'currency' => 'PKR', 'monthly' => 2500, 'yearly' => 25000, 'max_branches' => 1, 'max_users' => 3]);
});
