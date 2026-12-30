<?php

namespace Tests\Feature;

use App\Models\Currency;
use Tests\TestCase;

/** exchange_rate is the price of 1 foreign unit in the shop's currency, so shop prices are divided by it. */
class ForeignPriceTest extends TestCase
{
    private function shopIn(string $code, $rate, string $symbol = '$'): void
    {
        session(['currency_code' => $code, 'currency_exchange_rate' => $rate, 'currency_symbol' => $symbol]);
    }

    public function test_a_rupee_price_is_divided_by_the_rate(): void
    {
        $this->shopIn('USD', 95.24);
        $this->assertEqualsWithDelta(1.0, convert_price(95.24), 0.000001);
        $this->assertSame('$ 10.00', str_replace("\u{a0}", ' ', single_price(952.4)));

        $this->shopIn('JPY', 0.6, '¥');
        $this->assertEqualsWithDelta(100.0, convert_price(60), 0.000001);
    }

    public function test_the_shops_own_currency_is_not_converted(): void
    {
        $this->shopIn(get_system_default_currency()->code, 1, '₹');
        $this->assertEquals(26.548, convert_price(26.548));
    }

    public function test_the_app_header_converts_the_same_way(): void
    {
        request()->headers->set('Currency-Code', 'AED');
        request()->headers->set('Currency-Exchange-Rate', '26.2');
        $this->assertEqualsWithDelta(2.0, convert_price(52.4), 0.000001);
    }

    public function test_a_missing_rate_does_not_break_the_page(): void
    {
        $this->shopIn('XXX', 0);
        $this->assertEquals(50.0, convert_price(50));
    }

    public function test_every_listed_currency_agrees_with_its_rate(): void
    {
        foreach (Currency::where('status', 1)->where('exchange_rate', '>', 0)->where('code', '!=', get_system_default_currency()->code)->get() as $currency) {
            $this->shopIn($currency->code, $currency->exchange_rate);
            $this->assertEqualsWithDelta(1.0, convert_price($currency->exchange_rate), 0.0001, $currency->code);
        }
    }
}
