<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

function login(array $body)
{
    app('auth')->forgetGuards();
    return test()->flushHeaders()->postJson('/api/v1/auth/login', $body);
}

it('signs up with shop name, name, email and password only', function () {
    $r = test()->postJson('/api/v1/auth/register', ['shop_name' => 'Ali Mobile Zone', 'name' => 'Ali', 'email' => ' Ali@Example.PK ', 'password' => 'Str0ng-pass-1'])->assertCreated();

    expect($r['tenant'])->toBe('ali-mobile-zone')->and($r['user']['email'])->toBe('ali@example.pk')->and($r['user']['username'])->toBe('ali');
    test()->postJson('/api/v1/auth/register', ['shop_name' => 'Ali Mobile Zone', 'name' => 'X', 'email' => 'other@example.pk', 'password' => 'Str0ng-pass-1'])
        ->assertCreated()->assertJsonPath('tenant', 'ali-mobile-zone-2');
    test()->postJson('/api/v1/auth/register', ['shop_name' => 'Third', 'name' => 'Y', 'email' => 'ALI@example.pk', 'password' => 'Str0ng-pass-1'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('signs in with email and password, no shop code, and the token works without it too', function () {
    registerShop('shop-a');
    $r = login(['login' => 'Owner@Shop-A.pk', 'password' => 'Str0ng-pass-1'])->assertOk()->assertJsonPath('tenant', 'shop-a');

    app('auth')->forgetGuards();
    test()->flushHeaders()->withHeaders(['Authorization' => 'Bearer ' . $r['token']])->getJson('/api/v1/auth/me')
        ->assertOk()->assertJsonPath('user.email', 'owner@shop-a.pk');

    login(['login' => 'owner@shop-a.pk', 'password' => 'wrong-pass'])->assertUnauthorized()->assertJsonPath('code', 'INVALID_CREDENTIALS');
    login(['login' => 'nobody@shop-a.pk', 'password' => 'Str0ng-pass-1'])->assertUnauthorized()->assertJsonPath('code', 'INVALID_CREDENTIALS');
});

it('signs in with a username; the password picks the right shop when two shops share it', function () {
    $a = registerShop('shop-a');
    $b = registerShop('shop-b');
    unlimited('shop-a'); unlimited('shop-b');
    call($a, 'POST', '/admin/users', ['name' => 'Cashier A', 'username' => 'cashier', 'password' => 'Pass-for-a1', 'role' => 'staff'])->assertCreated();
    call($b, 'POST', '/admin/users', ['name' => 'Cashier B', 'username' => 'cashier', 'password' => 'Pass-for-b1', 'role' => 'staff'])->assertCreated();

    login(['login' => 'cashier', 'password' => 'Pass-for-b1'])->assertOk()->assertJsonPath('tenant', 'shop-b')->assertJsonPath('user.name', 'Cashier B');
    login(['login' => 'cashier', 'password' => 'Pass-for-a1'])->assertOk()->assertJsonPath('tenant', 'shop-a');
    login(['username' => 'owner', 'password' => 'Str0ng-pass-1'])->assertStatus(409)->assertJsonPath('code', 'USE_EMAIL');
});

it('keeps staff emails unique across shops and lets the owner change them', function () {
    $a = registerShop('shop-a');
    $b = registerShop('shop-b');
    unlimited('shop-a'); unlimited('shop-b');
    $id = call($a, 'POST', '/admin/users', ['name' => 'Sara', 'username' => 'sara', 'email' => 'sara@mail.pk', 'password' => 'Pass-for-a1', 'role' => 'staff'])
        ->assertCreated()->assertJsonPath('email', 'sara@mail.pk')['id'];
    call($b, 'POST', '/admin/users', ['name' => 'S', 'username' => 's', 'email' => 'SARA@mail.pk', 'password' => 'Pass-for-b1', 'role' => 'staff'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');

    call($a, 'PUT', "/admin/users/{$id}", ['email' => 'sara.new@mail.pk'])->assertOk()->assertJsonPath('email', 'sara.new@mail.pk');
    login(['login' => 'sara@mail.pk', 'password' => 'Pass-for-a1'])->assertUnauthorized();
    login(['login' => 'sara.new@mail.pk', 'password' => 'Pass-for-a1'])->assertOk()->assertJsonPath('tenant', 'shop-a');
    expect(DB::table('user_logins')->count())->toBe(3);
});

it('sends a one-time reset link and changes the password with it', function () {
    registerShop('shop-a');
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@x.pk'])->assertOk();
    expect(sentMails())->toHaveCount(0);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'OWNER@shop-a.pk'])->assertOk();
    $mails = sentMails();
    expect($mails)->toHaveCount(1)->and($mails[0]['to'])->toBe(['owner@shop-a.pk']);
    preg_match('/token=([A-Za-z0-9]+)/', $mails[0]['body'], $m);

    $this->postJson('/api/v1/auth/reset-password', ['token' => $m[1], 'password' => 'Brand-new-pass1', 'password_confirmation' => 'Brand-new-pass1'])->assertOk();
    $this->postJson('/api/v1/auth/reset-password', ['token' => $m[1], 'password' => 'Again-new-pass1', 'password_confirmation' => 'Again-new-pass1'])
        ->assertStatus(422)->assertJsonPath('code', 'RESET_LINK_INVALID');
    login(['login' => 'owner@shop-a.pk', 'password' => 'Brand-new-pass1'])->assertOk();
});

it('lets the super admin give a locked-out owner an email and a new password', function () {
    $admin = platformAdmin();
    registerShop('shop-a');
    $tenant = DB::table('tenants')->where('slug', 'shop-a')->value('id');
    app(\App\Shared\Tenancy\TenantContext::class)->set((int) $tenant);
    $owner = DB::table('users')->where('username', 'owner')->value('id');
    app(\App\Shared\Tenancy\TenantContext::class)->clear();

    platform($admin, 'PUT', "/tenants/{$tenant}/users/{$owner}/login", ['email' => 'Real@Owner.pk', 'password' => 'Reset-by-admin1'])->assertOk()->assertJsonPath('email', 'real@owner.pk');
    login(['login' => 'real@owner.pk', 'password' => 'Reset-by-admin1'])->assertOk()->assertJsonPath('tenant', 'shop-a');
    expect(DB::table('platform_audit_logs')->where('action', 'shop.user_login')->count())->toBe(1);
});
