<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Shops outside Pakistan: every shop gets a country, the currency its own sales are in, and its time zone
 * (so "today" is the shop's today). Plans get US-dollar prices for shops billed in USD.
 * Existing shops are Pakistani: PK, PKR, Asia/Karachi.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement("ALTER TABLE tenants ADD COLUMN IF NOT EXISTS country char(2) NOT NULL DEFAULT 'PK'");
        DB::statement("ALTER TABLE tenants ADD COLUMN IF NOT EXISTS currency char(3) NOT NULL DEFAULT 'PKR'");
        DB::statement("ALTER TABLE tenants ADD COLUMN IF NOT EXISTS timezone varchar(64) NOT NULL DEFAULT 'Asia/Karachi'");
        DB::statement('ALTER TABLE plans ADD COLUMN IF NOT EXISTS price_usd_minor bigint NULL');
        DB::statement('ALTER TABLE plans ADD COLUMN IF NOT EXISTS yearly_price_usd_minor bigint NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE tenants DROP COLUMN IF EXISTS country, DROP COLUMN IF EXISTS currency, DROP COLUMN IF EXISTS timezone');
        DB::statement('ALTER TABLE plans DROP COLUMN IF EXISTS price_usd_minor, DROP COLUMN IF EXISTS yearly_price_usd_minor');
    }
};
