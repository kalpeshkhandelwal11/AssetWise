<?php

namespace Tests\Feature\Reports;

use App\Models\AmcContract;
use App\Models\Asset;
use App\Models\Location;
use App\Models\MaintenanceRecord;
use App\Models\WarrantyRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRolesAndPermissions;
use Tests\TestCase;

/** Location dropdown on the assets list and on every report. */
class LocationFilterTest extends TestCase
{
    use RefreshDatabase, SeedsRolesAndPermissions;

    private function twoLocatedAssets(): array
    {
        $here = Location::create(['name' => 'Here-Loc', 'code' => strtoupper('Here-Loc'), 'is_active' => true]);
        $there = Location::create(['name' => 'There-Loc', 'code' => strtoupper('There-Loc'), 'is_active' => true]);

        return [
            $here,
            Asset::factory()->create(['name' => 'Asset-At-Here', 'location_id' => $here->id]),
            Asset::factory()->create(['name' => 'Asset-At-There', 'location_id' => $there->id]),
        ];
    }

    public function test_assets_list_has_a_location_dropdown_and_filters_by_it(): void
    {
        $admin = $this->createUserWithRole('Super Admin');
        [$here] = $this->twoLocatedAssets();

        $this->actingAs($admin)->get(route('assets.index'))
            ->assertOk()->assertSee('All Locations')->assertSee('Here-Loc');

        $this->actingAs($admin)->get(route('assets.index', ['location_id' => $here->id]))
            ->assertOk()->assertSee('Asset-At-Here')->assertDontSee('Asset-At-There');
    }

    public function test_every_report_renders_the_location_dropdown(): void
    {
        $admin = $this->createUserWithRole('Super Admin');
        Location::create(['name' => 'Dropdown-Loc', 'code' => strtoupper('Dropdown-Loc'), 'is_active' => true]);

        foreach (['asset_register', 'movement', 'intercompany_transfer', 'disposal', 'maintenance', 'amc_warranty',
            'aging', 'utilization', 'audit_compliance', 'audit_campaign', 'depreciation_schedule', 'depreciation_register'] as $type) {
            $this->actingAs($admin)->get(route('reports.show', $type))
                ->assertOk()->assertSee('All Locations')->assertSee('Dropdown-Loc');
        }
    }

    public function test_asset_register_and_aging_filter_by_location(): void
    {
        $admin = $this->createUserWithRole('Super Admin');
        [$here, $a, $b] = $this->twoLocatedAssets();
        $a->update(['purchase_date' => now()->subYear()]);
        $b->update(['purchase_date' => now()->subYear()]);

        foreach (['asset_register', 'aging'] as $type) {
            $this->actingAs($admin)->get(route('reports.show', ['type' => $type, 'location_id' => $here->id]))
                ->assertOk()->assertSee('Asset-At-Here')->assertDontSee('Asset-At-There');
        }
    }

    public function test_maintenance_report_filters_by_asset_location(): void
    {
        $admin = $this->createUserWithRole('Super Admin');
        [$here, $a, $b] = $this->twoLocatedAssets();
        MaintenanceRecord::factory()->create(['asset_id' => $a->id]);
        MaintenanceRecord::factory()->create(['asset_id' => $b->id]);

        $this->actingAs($admin)->get(route('reports.show', ['type' => 'maintenance', 'location_id' => $here->id]))
            ->assertOk()->assertSee('Asset-At-Here')->assertDontSee('Asset-At-There');
    }

    /** The filter must reach both UNION legs, like the company filter (AmcWarrantyCompanyScopeTest). */
    public function test_amc_warranty_location_filter_applies_to_both_union_legs(): void
    {
        $admin = $this->createUserWithRole('Super Admin');
        [$here, $a, $b] = $this->twoLocatedAssets();
        AmcContract::factory()->create(['asset_id' => $a->id, 'vendor' => 'Here-AMC']);
        WarrantyRecord::factory()->create(['asset_id' => $a->id, 'provider' => 'Here-Warranty']);
        AmcContract::factory()->create(['asset_id' => $b->id, 'vendor' => 'There-AMC']);
        WarrantyRecord::factory()->create(['asset_id' => $b->id, 'provider' => 'There-Warranty']);

        $this->actingAs($admin)->get(route('reports.show', ['type' => 'amc_warranty', 'location_id' => $here->id]))
            ->assertOk()
            ->assertSee('Here-AMC')->assertSee('Here-Warranty')
            ->assertDontSee('There-AMC')->assertDontSee('There-Warranty');
    }
}
