<?php

namespace Tests\Feature\Companies;

use App\Models\AmcContract;
use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Location;
use App\Models\MaintenanceRecord;
use App\Models\User;
use App\Models\WarrantyRecord;
use App\Support\CompanyVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolesAndPermissions;
use Tests\TestCase;

/**
 * Location (toll plaza / site) isolation, layered on company isolation: a user assigned to
 * plaza A sees only assets at plaza A, and everything hanging off them. Inbound movements to
 * their plaza stay visible before arrival. The user screen sets it and also creates the
 * user's employee record (Employee ID / company / phone mandatory).
 */
class LocationIsolationTest extends TestCase
{
    use RefreshDatabase, SeedsRolesAndPermissions;

    private Location $plazaA;

    private Location $plazaB;

    private Asset $assetA;

    private Asset $assetB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();

        $this->plazaA = Location::create(['name' => 'Alpha Plaza', 'code' => 'PLZ-A', 'is_active' => true, 'is_toll_plaza' => true]);
        $this->plazaB = Location::create(['name' => 'Bravo Plaza', 'code' => 'PLZ-B', 'is_active' => true, 'is_toll_plaza' => true]);
        $this->assetA = Asset::factory()->create(['location_id' => $this->plazaA->id, 'name' => 'ALPHA-CAMERA']);
        $this->assetB = Asset::factory()->create(['location_id' => $this->plazaB->id, 'name' => 'BRAVO-CAMERA']);
    }

    private function userOfPlazaA(string $role = 'Asset Manager'): User
    {
        $user = User::factory()->restrictedToLocations($this->plazaA->id)->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_asset_list_and_detail_show_only_own_location(): void
    {
        $user = $this->userOfPlazaA();

        $this->actingAs($user)->get(route('assets.index'))
            ->assertOk()->assertSee('ALPHA-CAMERA')->assertDontSee('BRAVO-CAMERA')
            // the Location filter only offers the user's own sites
            ->assertSee('Alpha Plaza')->assertDontSee('Bravo Plaza');

        $this->actingAs($user)->get(route('assets.show', $this->assetA))->assertOk();
        $this->actingAs($user)->get(route('assets.show', $this->assetB))->assertNotFound();
    }

    public function test_unlocated_assets_are_hidden_from_location_restricted_users(): void
    {
        Asset::factory()->create(['location_id' => null, 'name' => 'NOWHERE-ASSET']);

        $this->actingAs($this->userOfPlazaA())->get(route('assets.index'))
            ->assertOk()->assertDontSee('NOWHERE-ASSET');
    }

    public function test_dependent_records_and_both_amc_union_legs_follow_the_location(): void
    {
        MaintenanceRecord::factory()->create(['asset_id' => $this->assetA->id]);
        $hidden = MaintenanceRecord::factory()->create(['asset_id' => $this->assetB->id]);
        AmcContract::factory()->create(['asset_id' => $this->assetA->id, 'vendor' => 'ALPHA-AMC']);
        WarrantyRecord::factory()->create(['asset_id' => $this->assetA->id, 'provider' => 'ALPHA-WARRANTY']);
        AmcContract::factory()->create(['asset_id' => $this->assetB->id, 'vendor' => 'BRAVO-AMC']);
        WarrantyRecord::factory()->create(['asset_id' => $this->assetB->id, 'provider' => 'BRAVO-WARRANTY']);

        $user = $this->userOfPlazaA();

        CompanyVisibility::actingAs($user, function () use ($hidden) {
            $this->assertFalse(MaintenanceRecord::whereKey($hidden->id)->exists());
            $this->assertSame(1, MaintenanceRecord::count());
        });

        $this->actingAs($user)->get(route('reports.show', ['type' => 'amc_warranty']))
            ->assertOk()
            ->assertSee('ALPHA-AMC')->assertSee('ALPHA-WARRANTY')
            ->assertDontSee('BRAVO-AMC')->assertDontSee('BRAVO-WARRANTY');
    }

    public function test_inbound_movement_to_own_plaza_is_visible_before_arrival(): void
    {
        $inbound = AssetMovement::factory()->create([
            'asset_id' => $this->assetB->id, 'from_location_id' => $this->plazaB->id, 'to_location_id' => $this->plazaA->id,
        ]);
        AssetMovement::factory()->create([
            'asset_id' => $this->assetB->id, 'from_location_id' => $this->plazaB->id, 'to_location_id' => $this->plazaB->id,
        ]);

        CompanyVisibility::actingAs($this->userOfPlazaA(), function () use ($inbound) {
            $this->assertSame([$inbound->id], AssetMovement::pluck('id')->all());
        });
    }

    public function test_company_and_location_restrictions_combine(): void
    {
        $other = Company::factory()->create();
        $foreign = Asset::factory()->create(['company_id' => $other->id, 'location_id' => $this->plazaA->id, 'name' => 'FOREIGN-AT-A']);

        $user = User::factory()->restrictedTo($this->assetA->company_id)->create(['all_locations' => false]);
        $user->locations()->sync([$this->plazaA->id]);
        $user->assignRole('Asset Manager');

        $this->actingAs($user)->get(route('assets.index'))
            ->assertOk()->assertSee('ALPHA-CAMERA')->assertDontSee('FOREIGN-AT-A')->assertDontSee('BRAVO-CAMERA');
        $this->assertNotNull($foreign->id);
    }

    public function test_location_restricted_user_cannot_create_an_asset_elsewhere(): void
    {
        $this->actingAs($this->userOfPlazaA())
            ->post(route('assets.store'), ['name' => 'X', 'location_id' => $this->plazaB->id])
            ->assertSessionHasErrors('location_id');
    }

    public function test_user_screen_assigns_locations_and_creates_the_employee(): void
    {
        $admin = $this->createUserWithRole('Super Admin');
        $company = Company::factory()->create();

        $this->actingAs($admin)->get(route('admin.users.create'))
            ->assertOk()->assertSee('Location / toll plaza access')->assertSee('Employee ID');

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Plaza Pat', 'email' => 'pat@assetwise.test', 'password' => 'NewPass@9876',
            'roles' => ['Department User'], 'is_active' => '1',
            'location_access' => 'selected', 'locations' => [$this->plazaA->id],
            'is_employee' => '1', 'employee_code' => 'EMP-PAT', 'employee_company_id' => $company->id, 'employee_phone' => '9999999999',
        ])->assertRedirect(route('admin.users.index'))->assertSessionHasNoErrors();

        $user = User::where('email', 'pat@assetwise.test')->firstOrFail();
        $this->assertFalse($user->all_locations);
        $this->assertSame([$this->plazaA->id], $user->visibleLocationIds());
        $this->assertDatabaseHas('employees', [
            'user_id' => $user->id, 'employee_code' => 'EMP-PAT', 'name' => 'Plaza Pat',
            'email' => 'pat@assetwise.test', 'company_id' => $company->id, 'phone' => '9999999999',
        ]);
    }

    public function test_employee_id_and_fields_are_mandatory_when_ticked(): void
    {
        $admin = $this->createUserWithRole('Super Admin');

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'No Code', 'email' => 'nocode@assetwise.test', 'password' => 'NewPass@9876',
            'roles' => ['Viewer'], 'is_employee' => '1',
        ])->assertSessionHasErrors(['employee_code', 'employee_company_id', 'employee_phone']);

        $this->assertDatabaseMissing('users', ['email' => 'nocode@assetwise.test']);
    }

    public function test_existing_login_less_employee_is_linked_by_employee_id(): void
    {
        $admin = $this->createUserWithRole('Super Admin');
        $company = Company::factory()->create();
        $staff = Employee::factory()->create(['employee_code' => 'EMP-OLD', 'user_id' => null]);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Old Staff', 'email' => 'old@assetwise.test', 'password' => 'NewPass@9876', 'roles' => ['Viewer'],
            'is_employee' => '1', 'employee_code' => 'EMP-OLD', 'employee_company_id' => $company->id, 'employee_phone' => '123',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Employee::where('employee_code', 'EMP-OLD')->count());
        $this->assertSame(User::where('email', 'old@assetwise.test')->value('id'), $staff->fresh()->user_id);
    }

    public function test_location_restricted_admin_cannot_grant_other_locations_or_all(): void
    {
        $admin = $this->userOfPlazaA('Super Admin');

        $base = ['name' => 'N', 'email' => 'n@assetwise.test', 'password' => 'NewPass@9876', 'roles' => ['Viewer']];

        $this->actingAs($admin)->post(route('admin.users.store'), $base + ['location_access' => 'selected', 'locations' => [$this->plazaB->id]])
            ->assertSessionHasErrors('locations.0');
        $this->actingAs($admin)->post(route('admin.users.store'), $base + ['location_access' => 'all'])
            ->assertSessionHasErrors('location_access');
    }
}
