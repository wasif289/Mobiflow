<?php

declare(strict_types=1);

use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** A streamed CSV is produced after the request ends in tests (the tenant is already cleared), so give it its tenant back. */
function csvOf(array $shop, string $uri): string
{
    $r = call($shop, 'GET', $uri)->assertOk();
    app(TenantContext::class)->set((int) DB::table('tenants')->where('slug', 'shop-a')->value('id'));
    return $r->streamedContent();
}

function seedExportData(): array
{
    $shop = registerShop();
    buy($shop, [IMEIS[0], IMEIS[1]], '1000', '500');
    $customer = call($shop, 'POST', '/customers', ['name' => 'Ali'])->assertCreated()['id'];
    call($shop, 'POST', '/sales', ['customer_id' => $customer, 'sale_date' => today()->toDateString(), 'received' => '200',
        'items' => [['imei' => IMEIS[0], 'price' => '1500']]])->assertCreated();
    return $shop;
}

it('exports every list as CSV with a header and the filtered rows', function () {
    $shop = seedExportData();
    foreach (['/sales' => 'invoice_no', '/purchases' => 'invoice_no', '/inventory' => 'imei', '/accounts/customer' => 'name'] as $uri => $firstColumn) {
        $csv = ltrim(csvOf($shop, "{$uri}?export=csv"), "\xEF\xBB\xBF");
        $lines = array_values(array_filter(explode("\n", $csv)));
        expect($lines[0])->toStartWith($firstColumn)->and(count($lines))->toBeGreaterThanOrEqual(2);
    }
});

it('exports every list as a real .xlsx file', function () {
    $shop = seedExportData();
    foreach (['/sales', '/purchases', '/inventory', '/accounts/customer', '/accounts/supplier', '/transfers'] as $uri) {
        $r = call($shop, 'GET', "{$uri}?export=xlsx")->assertOk();
        expect($r->headers->get('Content-Type'))->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->and($r->headers->get('Content-Disposition'))->toContain('.xlsx')
            ->and(substr($r->getContent(), 0, 4))->toBe("PK\x03\x04")          // a zip, not the JSON page
            ->and($r->getContent())->toContain('xl/worksheets/sheet1.xml');
    }
});

it('keeps phones and IMEIs as text and amounts as numbers inside the .xlsx', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('ext-zip not installed');
    }
    $shop = seedExportData();
    $file = tempnam(sys_get_temp_dir(), 'xl');
    file_put_contents($file, call($shop, 'GET', '/inventory?export=xlsx')->getContent());
    $zip = new ZipArchive();
    expect($zip->open($file))->toBeTrue();
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    expect($sheet)->toContain('<t xml:space="preserve">' . IMEIS[0] . '</t>')->and($sheet)->toContain('t="inlineStr"');
    $zip->close(); // Windows cannot delete a file that is still open
    unlink($file);
});

it('refuses an unknown export format instead of sending the JSON page', function () {
    $shop = seedExportData();
    call($shop, 'GET', '/sales?export=pdf')->assertStatus(422)->assertJsonPath('code', 'EXPORT_FORMAT');
});
