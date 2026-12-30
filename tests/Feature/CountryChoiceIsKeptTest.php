<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Utility\LocationUtility;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Tests\TestCase;

/** The country picked by the customer stays, whichever background request ends last. */
class CountryChoiceIsKeptTest extends TestCase
{
    private function visit(array $data = []): Store
    {
        $session = new Store('test', new ArraySessionHandler(10));
        $session->start();
        $session->put($data);

        return $session;
    }

    private function countryWithCurrency(string $not = 'INR'): Country
    {
        return Country::query()->isEnabled()->whereHas('defaultCurrency', fn ($q) => $q->where('status', 1)->where('code', '!=', $not))->firstOrFail();
    }

    public function test_the_choice_survives_a_request_that_wrote_the_old_session_back(): void
    {
        $country = $this->countryWithCurrency();
        $code = $country->defaultCurrency->code;

        $cookie = LocationUtility::choose($this->visit(), $country->id, $code, 'en', 200.5);
        $stale = $this->visit(['currency_code' => 'INR', 'location_chosen_at' => 100.0, 'live_area_name' => 'Kurla']);
        LocationUtility::restoreChoice($stale, $cookie);

        $this->assertSame($code, $stale->get('currency_code'));
        $this->assertSame($country->id, $stale->get('country_id'));
        $this->assertEquals($country->defaultCurrency->exchange_rate, $stale->get('currency_exchange_rate'));
        $this->assertSame('Kurla', $stale->get('live_area_name'));
    }

    public function test_an_older_cookie_does_not_undo_a_newer_choice(): void
    {
        $country = $this->countryWithCurrency();
        $cookie = LocationUtility::choose($this->visit(), $country->id, null, 'en', 100.0);

        $session = $this->visit(['currency_code' => 'INR', 'location_chosen_at' => 200.0]);
        LocationUtility::restoreChoice($session, $cookie);

        $this->assertSame('INR', $session->get('currency_code'));
    }

    public function test_a_broken_or_made_up_cookie_changes_nothing(): void
    {
        foreach ([null, '', 'x', ['a'], '300.000000|999999999|USD|en', "300.000000|1|USD' or 1|en", '300|1|USD|en'] as $cookie) {
            $session = $this->visit(['currency_code' => 'INR']);
            LocationUtility::restoreChoice($session, $cookie);
            $this->assertSame('INR', $session->get('currency_code'));
        }
    }

    public function test_the_picker_sends_the_cookie_and_the_next_page_follows_it(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $country = $this->countryWithCurrency();
        $code = $country->defaultCurrency->code;

        $response = $this->postJson(route('location.change'), ['country_id' => $country->id, 'currency_code' => $code, 'locale' => 'en'])
            ->assertOk()->assertJson(['success' => true]);
        $cookie = $response->getCookie(LocationUtility::CHOICE_COOKIE, false)->getValue();

        $this->withSession(['currency_code' => 'INR', 'location_override' => true, 'location_chosen_at' => 1.0])
            ->withUnencryptedCookie(LocationUtility::CHOICE_COOKIE, $cookie)
            ->get('/users/login')->assertSessionHas('currency_code', $code);
    }
}
