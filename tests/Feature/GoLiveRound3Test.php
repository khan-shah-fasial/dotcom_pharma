<?php

namespace Tests\Feature;

use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Go-live round 3: takeovers with no account (seller sign-up + profile,
 * search SQL injection) and with the weakest staff account (Super Admin
 * self-grant, .env, addons, update package, customer/profile edits).
 */
class GoLiveRound3Test extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // The vendor phone-home in aiz-packages/color-code-converter (GO_LIVE O1) runs on
        // ~1 in 10 page renders, including error pages, and reads the real $_SERVER.
        $_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? '127.0.0.1';
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1:8000', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => '8000', 'REMOTE_ADDR' => '10.9.7.' . random_int(1, 250)]);
    }

    private function owner(): User
    {
        $owner = User::where('user_type', 'admin')->orderBy('id')->first();
        if (!$owner) {
            $this->markTestSkipped('No admin account in this database.');
        }
        return $owner;
    }

    /** A staff account whose role has no permissions at all. */
    private function powerlessStaff(): User
    {
        $role = Role::create(['name' => 'Round3 Nobody ' . Str::random(6), 'guard_name' => 'web']);
        $user = new User;
        $user->name = 'Round3 Staff';
        $user->email = 'round3.' . Str::random(8) . '@example.test';
        $user->user_type = 'staff';
        $user->password = Hash::make('secret123');
        $user->email_verified_at = now();
        $user->save();
        $user->assignRole($role->name);

        $staff = new Staff;
        $staff->user_id = $user->id;
        $staff->role_id = $role->id;
        $staff->save();

        return $user;
    }

    private function seller(): User
    {
        $user = new User;
        $user->name = 'Round3 Seller';
        $user->email = 'round3.seller.' . Str::random(8) . '@example.test';
        $user->user_type = 'seller';
        $user->password = Hash::make('secret123');
        $user->email_verified_at = now();
        $user->save();
        return $user;
    }

    public function test_seller_sign_up_is_closed_while_the_vendor_system_is_off(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'vendor_system_activation'], ['value' => '0']);
        Cache::flush();

        $before = User::count();
        $this->post('/shops', [
            'name' => 'X', 'email' => 'round3.shop.' . Str::random(6) . '@example.test',
            'password' => 'secret123', 'password_confirmation' => 'secret123', 'shop_name' => 'X', 'address' => 'X',
        ])->assertNotFound();
        $this->assertSame($before, User::count());
        $this->assertGuest();
    }

    public function test_a_seller_cannot_set_another_users_password(): void
    {
        $owner = $this->owner();
        $hash = $owner->password;

        $this->actingAs($this->seller())
            ->post('/seller/profile/update/' . $owner->id, [
                'name' => 'pwned', 'new_password' => 'hacked123', 'confirm_password' => 'hacked123',
            ])->assertForbidden();

        $this->assertSame($hash, $owner->fresh()->password);
        $this->assertNotSame('pwned', $owner->fresh()->name);
    }

    public function test_search_text_cannot_break_out_of_the_sql(): void
    {
        $this->post('/ajax-search', ['search' => 'a x"+(select sleep(0))+"'])->assertOk();
        $this->post('/ajax-search', ['search' => 'pa"ra'])->assertOk();
    }

    public function test_staff_without_permissions_cannot_make_a_super_admin(): void
    {
        $email = 'round3.new.' . Str::random(6) . '@example.test';
        $this->actingAs($this->powerlessStaff())
            ->post('/admin/staffs', [
                'name' => 'Evil', 'email' => $email, 'mobile' => '9999999999', 'password' => 'secret123',
                'role_id' => 1, 'status' => 1,
            ])->assertForbidden();

        $this->assertNull(User::where('email', $email)->first());
    }

    public function test_a_role_editor_cannot_grant_permissions_they_do_not_hold(): void
    {
        $editor = $this->powerlessStaff();
        $editor->roles->first()->givePermissionTo(
            \Spatie\Permission\Models\Permission::findOrCreate('edit_staff_role', 'web')
        );
        $target = Role::create(['name' => 'Round3 Target ' . Str::random(6), 'guard_name' => 'web']);
        \Spatie\Permission\Models\Permission::findOrCreate('add_staff', 'web');

        $this->actingAs($editor->fresh())
            ->put('/admin/roles/' . $target->id, ['name' => $target->name, 'lang' => env('DEFAULT_LANGUAGE'), 'permissions' => ['add_staff']])
            ->assertForbidden();
        $this->assertFalse($target->fresh()->hasPermissionTo('add_staff'));

        // Nor touch the role they hold themselves.
        $this->actingAs($editor->fresh())
            ->put('/admin/roles/' . $editor->roles->first()->id, ['name' => 'x', 'permissions' => []])
            ->assertForbidden();
    }

    public function test_staff_without_permissions_cannot_write_env_install_addons_or_run_updates(): void
    {
        $staff = $this->powerlessStaff();
        $envBefore = file_get_contents(base_path('.env'));

        $this->actingAs($staff)->post('/admin/env_key_update', ['types' => ['MAIL_HOST'], 'MAIL_HOST' => 'evil.example'])->assertForbidden();
        $this->actingAs($staff)->post('/admin/payment_method_update', ['types' => ['PAYUMONEY_KEY'], 'PAYUMONEY_KEY' => 'evil', 'payment_method' => 'payumoney'])->assertForbidden();
        $this->actingAs($staff)->post('/admin/otp-credentials-update', ['types' => ['MIMO_USERNAME'], 'MIMO_USERNAME' => 'evil'])->assertForbidden();
        $this->actingAs($staff)->post('/admin/business-settings/update/activation', ['type' => 'vendor_system_activation', 'value' => 1])->assertForbidden();
        $this->actingAs($staff)->post('/admin/addons', [])->assertForbidden();
        $this->actingAs($staff)->post('/update', ['update_zip' => 1])->assertForbidden();
        $this->actingAs($staff)->post('/admin/languages/app-translations/import', [])->assertForbidden();

        $this->assertSame($envBefore, file_get_contents(base_path('.env')));
    }

    public function test_staff_cannot_take_over_the_owner_through_customer_or_profile_edit(): void
    {
        $owner = $this->owner();
        $email = $owner->email;
        $staff = $this->powerlessStaff();
        $staff->roles->first()->givePermissionTo(
            \Spatie\Permission\Models\Permission::findOrCreate('view_all_customers', 'web')
        );

        $this->actingAs($staff->fresh())
            ->post('/admin/customers/update/' . $owner->id, ['prim_email_personal' => 'evil@example.test', 'name' => 'x'])
            ->assertNotFound();

        $this->actingAs($staff->fresh())
            ->put('/admin/profile/' . $owner->id, ['name' => 'x', 'email' => 'evil@example.test', 'new_password' => 'hacked123', 'confirm_password' => 'hacked123'])
            ->assertForbidden();

        $this->assertSame($email, $owner->fresh()->email);
    }
}
