<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\State;
use App\Models\User;
use App\Services\OrderPlacementService;
use App\Support\GstState;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

/**
 * GST split: GSTIN checks and CGST + SGST vs IGST decided against the
 * billing company's state instead of a hard-coded "Maharashtra".
 * Runs inside a transaction, so nothing it writes is kept.
 */
class GstStateSplitTest extends TestCase
{
    use DatabaseTransactions;

    public function test_gstin_shape_checksum_and_state_code(): void
    {
        $this->assertTrue(GstState::isValidGstin('27AAPFU0939F1ZV'));
        $this->assertTrue(GstState::isValidGstin(' 27aapfu0939f1zv '));
        $this->assertFalse(GstState::isValidGstin('27AAPFU0939F1ZX'), 'wrong check character');
        $this->assertFalse(GstState::isValidGstin('B2CS'));
        $this->assertFalse(GstState::isValidGstin('29'));
        $this->assertSame('27', GstState::codeFromGstin('27AAPFU0939F1ZV'));
        $this->assertSame(['28', '37'], GstState::codesForStateName('Andhra Pradesh'));
        $this->assertSame(['34'], GstState::codesForStateName('Pondicherry'));
    }

    public function test_gstin_problem_messages(): void
    {
        $this->assertNull(GstState::gstinProblem('', 'Maharashtra'), 'blank GSTIN is allowed');
        $this->assertNull(GstState::gstinProblem('27AAPFU0939F1ZV', 'Maharashtra'));
        $this->assertNull(GstState::gstinProblem('27AAPFU0939F1ZV', null), 'no state to compare yet');
        $this->assertStringContainsString('15 characters', GstState::gstinProblem('B2CS', 'Maharashtra'));
        $this->assertStringContainsString('check character', GstState::gstinProblem('27AAPFU0939F1ZX', 'Maharashtra'));
        $this->assertStringContainsString('registered in Maharashtra (27)', GstState::gstinProblem('27AAPFU0939F1ZV', 'Gujarat'));
    }

    public function test_seller_state_comes_from_billing_company_then_falls_back(): void
    {
        $gujarat = State::where('name', 'Gujarat')->firstOrFail();
        $company = Company::query()->first();
        $company->state_id = $gujarat->id;
        $this->assertSame('Gujarat', GstState::sellerStateName($company->load('state')));

        // No billing company: DOTCOM PHARMA's own state (Maharashtra locally) or the old fallback.
        DB::table('company_configurations')->delete();
        $this->assertSame('Maharashtra', GstState::sellerStateName(null));

        $this->assertTrue(GstState::isIntraState('maharashtra ', 'Maharashtra'));
        $this->assertTrue(GstState::isIntraState('Pondicherry', 'Puducherry'));
        $this->assertFalse(GstState::isIntraState('Gujarat', 'Maharashtra'));
        $this->assertFalse(GstState::isIntraState('', 'Maharashtra'));
    }

    public function test_order_split_follows_the_billing_company_state(): void
    {
        $maharashtra = State::where('name', 'Maharashtra')->firstOrFail();
        $gujarat = State::where('name', 'Gujarat')->firstOrFail();

        $customer = User::where('user_type', 'customer')->whereHas('user_details')->firstOrFail();
        DB::table('user_details')->where('user_id', $customer->id)->update(['state_id_business' => $maharashtra->id]);
        $customer = $customer->fresh('user_details');

        $mhCompany = Company::query()->firstOrFail();
        DB::table('companies')->where('id', $mhCompany->id)->update(['state_id' => $maharashtra->id]);
        $gjCompanyId = DB::table('companies')->where('id', '!=', $mhCompany->id)->value('id');
        DB::table('companies')->where('id', $gjCompanyId)->update(['state_id' => $gujarat->id]);

        $method = new ReflectionMethod(OrderPlacementService::class, 'isIntraStateCustomer');
        $method->setAccessible(true);
        $service = app(OrderPlacementService::class);

        $this->assertTrue($method->invoke($service, $customer, new Request(['company_id' => $mhCompany->id])),
            'Maharashtra customer billed from a Maharashtra company: CGST + SGST');
        $this->assertFalse($method->invoke($service, $customer, new Request(['company_id' => $gjCompanyId])),
            'Maharashtra customer billed from a Gujarat company: IGST (was CGST + SGST before)');
        $this->assertTrue($method->invoke($service, $customer, new Request()),
            'No company on the request (storefront): same as before, Maharashtra seller');
    }
}
