<?php

declare(strict_types=1);

/** Sells phones. Local helper (own name, so it never clashes with helpers of other test files). */
function saleFor(array $shop, array $imeis, string $price, ?int $customer = null, ?string $received = null)
{
    return call($shop, 'POST', '/sales', array_filter([
        'customer_id' => $customer, 'sale_date' => today()->toDateString(), 'received' => $received ?? ($customer ? '0' : (string) ($price * count($imeis))),
        'items' => array_map(fn ($i) => ['imei' => $i, 'price' => $price], $imeis),
    ], fn ($v) => $v !== null));
}

/** Opens a saved purchase for editing and sends it back with $change applied to each phone row: fn(array $row): array. */
function putPurchase(array $shop, int $id, array $base, ?callable $change = null, array $extra = [])
{
    $edit = call($shop, 'GET', "/purchases/{$id}/edit")->assertOk();
    $items = collect($edit['items'])->map(fn ($i) => ['imei' => $i['imei'], 'device_model_id' => $i['device_model_id'], 'cost' => $i['cost']])
        ->map($change ?? fn ($r) => $r)->all();
    return call($shop, 'PUT', "/purchases/{$id}", $extra + [
        'version' => $edit['version'], 'supplier_id' => $base['supplier'], 'purchase_date' => $edit['purchase_date'], 'paid' => $edit['paid'], 'items' => $items,
    ]);
}

function putSale(array $shop, int $id, array $items, array $extra = [])
{
    $edit = call($shop, 'GET', "/sales/{$id}/edit")->assertOk();
    return call($shop, 'PUT', "/sales/{$id}", $extra + [
        'version' => $edit['version'], 'customer_id' => $edit['customer_id'], 'sale_date' => $edit['sale_date'], 'received' => $edit['received'], 'items' => $items,
    ]);
}

it('edits a purchase cost and moves the supplier balance by the difference only', function () {
    $shop = registerShop();
    $b = buy($shop, [IMEIS[0], IMEIS[1]], '1000', '500'); // total 2000, paid 500 -> owe 1500
    call($shop, 'GET', '/accounts/supplier')->assertJsonPath('data.0.balance', '1500.00');

    putPurchase($shop, $b['purchase'], $b, fn ($r) => $r['imei'] === IMEIS[0] ? ['cost' => '1200'] + $r : $r)
        ->assertOk()->assertJsonPath('total', '2200.00');

    call($shop, 'GET', '/accounts/supplier')->assertJsonPath('data.0.balance', '1700.00');
    call($shop, 'GET', "/purchases/{$b['purchase']}")->assertJsonPath('history.0.changes.0', IMEIS[0] . ': cost 1000.00 → 1200.00');
});

it('adds a phone to a purchase and removes an unsold one', function () {
    $shop = registerShop();
    $b = buy($shop, [IMEIS[0], IMEIS[1]], '1000');
    $row = fn ($imei) => ['imei' => $imei, 'device_model_id' => $b['model'], 'cost' => '1000'];

    $edit = call($shop, 'GET', "/purchases/{$b['purchase']}/edit")->assertOk();
    call($shop, 'PUT', "/purchases/{$b['purchase']}", ['version' => $edit['version'], 'supplier_id' => $b['supplier'], 'purchase_date' => $edit['purchase_date'],
        'paid' => '0', 'items' => [$row(IMEIS[1]), $row(IMEIS[2])]])->assertOk()->assertJsonPath('total', '2000.00'); // IMEIS[0] out, IMEIS[2] in

    call($shop, 'GET', '/inventory?status=in_stock')->assertJsonPath('meta.total', 2);
});

it('keeps a sold phone locked on its purchase', function () {
    $shop = registerShop();
    $b = buy($shop, [IMEIS[0], IMEIS[1]], '1000');
    saleFor($shop, [IMEIS[0]], '1500')->assertCreated();

    $edit = call($shop, 'GET', "/purchases/{$b['purchase']}/edit")->assertOk();
    expect(collect($edit['items'])->firstWhere('imei', IMEIS[0])['locked'])->toBeTrue();

    $only = fn ($imei, $cost) => ['imei' => $imei, 'device_model_id' => $b['model'], 'cost' => $cost];
    $send = fn (array $items) => call($shop, 'PUT', "/purchases/{$b['purchase']}", ['version' => $edit['version'], 'supplier_id' => $b['supplier'],
        'purchase_date' => $edit['purchase_date'], 'paid' => '0', 'items' => $items]);

    $send([$only(IMEIS[1], '1000')])->assertStatus(409)->assertJsonPath('code', 'ITEMS_LOCKED');                       // cannot drop the sold phone
    $send([$only(IMEIS[0], '900'), $only(IMEIS[1], '1000')])->assertStatus(409)->assertJsonPath('code', 'ITEMS_LOCKED'); // cannot change its cost
    $send([$only(IMEIS[0], '1000'), $only(IMEIS[1], '1100')])->assertOk();                                               // the other phone is free to change
});

it('refuses to cut a purchase below what was already paid, and to move it to another supplier after a payment', function () {
    $shop = registerShop();
    $b = buy($shop, [IMEIS[0]], '1000', '800');
    putPurchase($shop, $b['purchase'], $b, fn ($r) => ['cost' => '500'] + $r)->assertStatus(422)->assertJsonPath('code', 'OVERPAID');

    call($shop, 'POST', '/vouchers', ['party_type' => 'supplier', 'party_id' => $b['supplier'], 'direction' => 'payment', 'method' => 'cash',
        'amount' => '100', 'purchase_id' => $b['purchase'], 'voucher_date' => today()->toDateString()])->assertCreated();
    $other = call($shop, 'POST', '/suppliers', ['name' => 'Someone else'])->assertCreated()['id'];
    putPurchase($shop, $b['purchase'], ['supplier' => $other] + $b)->assertStatus(409)->assertJsonPath('code', 'SUPPLIER_LOCKED');

    // the 100 paid later by voucher is never touched by editing the bill
    call($shop, 'GET', "/purchases/{$b['purchase']}/edit")->assertJsonPath('paid', '800.00')->assertJsonPath('voucher_paid', '100.00');
});

it('edits a sale: new price, extra phone, phone taken off goes back to stock', function () {
    $shop = registerShop();
    buy($shop, [IMEIS[0], IMEIS[1]], '1000');
    $customer = call($shop, 'POST', '/customers', ['name' => 'Ali'])->assertCreated()['id'];
    $sale = saleFor($shop, [IMEIS[0]], '1500', $customer, '1000')->assertCreated()['id']; // Ali owes 500
    call($shop, 'GET', '/accounts/customer')->assertJsonPath('data.0.balance', '500.00');
    call($shop, 'GET', '/inventory?status=in_stock')->assertJsonPath('meta.total', 1);

    putSale($shop, $sale, [['imei' => IMEIS[0], 'price' => '1800'], ['imei' => IMEIS[1], 'price' => '1700']])->assertOk()->assertJsonPath('total', '3500.00');
    call($shop, 'GET', '/accounts/customer')->assertJsonPath('data.0.balance', '2500.00');
    call($shop, 'GET', '/inventory?status=in_stock')->assertJsonPath('meta.total', 0);

    putSale($shop, $sale, [['imei' => IMEIS[0], 'price' => '1800']])->assertOk()->assertJsonPath('total', '1800.00');
    call($shop, 'GET', '/accounts/customer')->assertJsonPath('data.0.balance', '800.00');
    call($shop, 'GET', '/inventory?status=in_stock')->assertJsonPath('meta.total', 1);
    call($shop, 'GET', "/sales/{$sale}")->assertJsonCount(2, 'history'); // two edits
});

it('never lets an edit sell a phone twice or touch a returned line', function () {
    $shop = registerShop();
    buy($shop, [IMEIS[0], IMEIS[1]], '1000');
    $first = saleFor($shop, [IMEIS[0]], '1500')->assertCreated()['id'];
    $second = saleFor($shop, [IMEIS[1]], '1500')->assertCreated()['id'];

    // IMEIS[1] already belongs to the second sale
    putSale($shop, $first, [['imei' => IMEIS[0], 'price' => '1500'], ['imei' => IMEIS[1], 'price' => '1500']])
        ->assertStatus(409)->assertJsonPath('code', 'ITEMS_NOT_AVAILABLE');

    call($shop, 'POST', "/sales/{$second}/returns", ['imeis' => [IMEIS[1]], 'reason' => 'Defective', 'return_date' => today()->toDateString()])->assertCreated();
    $edit = call($shop, 'GET', "/sales/{$second}/edit")->assertOk();
    expect($edit['items'][0]['locked'])->toBeTrue();
    putSale($shop, $second, [['imei' => IMEIS[1], 'price' => '1600']])->assertStatus(409);
});

it('keeps profit honest: an edit never changes the cost frozen at sale time', function () {
    $shop = registerShop();
    $b = buy($shop, [IMEIS[0]], '1000');
    $sale = saleFor($shop, [IMEIS[0]], '1500')->assertCreated()['id'];
    putSale($shop, $sale, [['imei' => IMEIS[0], 'price' => '1700']])->assertOk()->assertJsonPath('profit', '700.00');
});

it('refuses a stale edit', function () {
    $shop = registerShop();
    $b = buy($shop, [IMEIS[0]], '1000');
    $old = call($shop, 'GET', "/purchases/{$b['purchase']}/edit")->assertOk();

    test()->travel(5)->minutes();
    putPurchase($shop, $b['purchase'], $b, fn ($r) => ['cost' => '1100'] + $r)->assertOk();

    test()->travel(5)->minutes();
    call($shop, 'PUT', "/purchases/{$b['purchase']}", ['version' => $old['version'], 'supplier_id' => $b['supplier'], 'purchase_date' => $old['purchase_date'],
        'paid' => '0', 'items' => [['imei' => IMEIS[0], 'device_model_id' => $b['model'], 'cost' => '1300']]])->assertStatus(409)->assertJsonPath('code', 'STALE');
});

it('needs the edit permission, which staff do not have by default', function () {
    $owner = registerShop();
    $b = buy($owner, [IMEIS[0]], '1000');
    call($owner, 'POST', '/admin/users', ['name' => 'Keeper', 'username' => 'keeper', 'password' => 'Str0ng-pass-1', 'role' => 'staff',
        'branch_ids' => [$owner['branch']], 'permissions' => ['purchases.view', 'purchases.create']])->assertCreated();
    $staff = loginAs($owner['tenant'], 'keeper');

    call($staff, 'GET', "/purchases/{$b['purchase']}/edit")->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
    call($staff, 'PUT', "/purchases/{$b['purchase']}", [])->assertForbidden();
});

it('keeps the edit history append-only at the database level', function () {
    $shop = registerShop();
    $b = buy($shop, [IMEIS[0]], '1000');
    putPurchase($shop, $b['purchase'], $b, fn ($r) => ['cost' => '1100'] + $r)->assertOk();
    app(App\Shared\Tenancy\TenantContext::class)->set((int) Illuminate\Support\Facades\DB::table('tenants')->where('slug', 'shop-a')->value('id'));
    expect(fn () => Illuminate\Support\Facades\DB::table('document_edits')->update(['invoice_no' => 'tampered']))->toThrow(Illuminate\Database\QueryException::class);
});
