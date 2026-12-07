<?php

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Prices are in the main currency only; the others follow from their rate. */
return new class extends Migration
{
    /** Taka for a dollar, to start with. The administrator sets the real one. */
    private const TAKA = '120';

    public function up(): void
    {
        Schema::create('currency_rates', function (Blueprint $table) {
            $table->char('code', 3)->primary();
            $table->decimal('rate', 24, 12);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Until now there were only these two.
        $main = DB::table('settings')->where('key', 'default_currency')->value('value') ?: 'BDT';
        $other = $main === 'BDT' ? 'USD' : 'BDT';
        $isUsed = collect(['plan_prices', 'tld_prices', 'services', 'domains', 'orders', 'invoices', 'coupons'])
            ->contains(fn (string $table) => DB::table($table)->where('currency', $other)->exists());
        if (! $isUsed) {
            return;
        }
        $rate = $other === 'USD' ? BigDecimal::of(self::TAKA) : BigDecimal::one()->dividedBy(self::TAKA, 12, RoundingMode::HalfUp);
        DB::table('currency_rates')->insert(['code' => $other, 'rate' => (string) $rate, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->toMain('plan_prices', ['plan_id', 'cycle'], ['amount', 'setup_fee'], $main, $other, $rate);
        $this->toMain('tld_prices', ['tld_id'], ['register', 'renew', 'transfer'], $main, $other, $rate);
    }

    public function down(): void
    {
        Schema::dropIfExists('currency_rates');
    }

    /**
     * What was sold only in the other currency gets a price in the main one.
     *
     * @param  list<string>  $keys
     * @param  list<string>  $amounts
     */
    private function toMain(string $table, array $keys, array $amounts, string $main, string $other, BigDecimal $rate): void
    {
        foreach (DB::table($table)->where('currency', $other)->get() as $row) {
            $same = DB::table($table)->where('currency', $main)->where(array_intersect_key((array) $row, array_flip($keys)));
            if ($same->exists()) {
                DB::table($table)->where('id', $row->id)->delete();

                continue;
            }
            $values = ['currency' => $main];
            foreach ($amounts as $amount) {
                $values[$amount] = $row->{$amount} === null ? null : $rate->multipliedBy($row->{$amount})->toScale(0, RoundingMode::HalfUp)->toInt();
            }
            DB::table($table)->where('id', $row->id)->update($values);
        }
    }
};
