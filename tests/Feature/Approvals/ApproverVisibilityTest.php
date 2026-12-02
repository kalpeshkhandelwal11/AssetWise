<?php

namespace Tests\Feature\Approvals;

use App\Models\ApprovalStep;
use App\Models\ApprovalWorkflow;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Location;
use App\Models\User;
use App\Notifications\GenericNotification;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\SeedsRolesAndPermissions;
use Tests\TestCase;

/**
 * Approval notifications respect company / location isolation: an approver who cannot see
 * the request's subject is not notified, reminded or escalated to, and does not block the
 * submitter as "someone else who could approve".
 */
class ApproverVisibilityTest extends TestCase
{
    use RefreshDatabase, SeedsRolesAndPermissions;

    private Company $a;

    private Company $b;

    private Location $plazaA;

    private Location $plazaB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();

        $this->a = Company::factory()->create();
        $this->b = Company::factory()->create();
        $this->plazaA = Location::create(['name' => 'Plaza A', 'code' => 'PA', 'is_active' => true]);
        $this->plazaB = Location::create(['name' => 'Plaza B', 'code' => 'PB', 'is_active' => true]);

        $wf = ApprovalWorkflow::factory()->module('asset_creation')->create(['is_active' => true]);
        ApprovalStep::factory()->forRole('Approver', 1)->create(['workflow_id' => $wf->id]);
    }

    private function approver(callable $configure): User
    {
        $user = $configure(User::factory())->create();
        $user->assignRole('Approver');

        return $user;
    }

    private function assetAt(Company $company, Location $location): Asset
    {
        return Asset::factory()->create(['company_id' => $company->id, 'location_id' => $location->id]);
    }

    public function test_only_approvers_who_can_see_the_asset_are_notified(): void
    {
        Notification::fake();

        $sameCompany = $this->approver(fn ($f) => $f->restrictedTo($this->a->id));
        $otherCompany = $this->approver(fn ($f) => $f->restrictedTo($this->b->id));
        $samePlaza = $this->approver(fn ($f) => $f->restrictedToLocations($this->plazaA->id));
        $otherPlaza = $this->approver(fn ($f) => $f->restrictedToLocations($this->plazaB->id));
        $everywhere = $this->approver(fn ($f) => $f);

        $asset = $this->assetAt($this->a, $this->plazaA);
        $submitter = User::factory()->create();

        app(WorkflowService::class)->submit($asset, 'asset_creation', $submitter);

        foreach ([$sameCompany, $samePlaza, $everywhere] as $user) {
            Notification::assertSentTo($user, GenericNotification::class);
        }
        foreach ([$otherCompany, $otherPlaza] as $user) {
            Notification::assertNotSentTo($user, GenericNotification::class);
        }
    }

    public function test_reminders_skip_approvers_who_cannot_see_the_asset(): void
    {
        $visible = $this->approver(fn ($f) => $f->restrictedToLocations($this->plazaA->id));
        $hidden = $this->approver(fn ($f) => $f->restrictedToLocations($this->plazaB->id));
        $request = app(WorkflowService::class)->submit($this->assetAt($this->a, $this->plazaA), 'asset_creation', User::factory()->create());

        Notification::fake();
        $this->travel(25)->hours();
        app(WorkflowService::class)->remind(24);
        $this->travelBack();

        Notification::assertSentTo($visible, GenericNotification::class, fn ($n) => ($n->payload['request_id'] ?? null) === $request->id);
        Notification::assertNotSentTo($hidden, GenericNotification::class);
        $this->assertEqualsCanonicalizing([$visible->id], app(WorkflowService::class)->eligibleApprovers($request)->pluck('id')->all());
    }

    public function test_submitter_who_is_the_only_approver_able_to_see_it_may_act(): void
    {
        // The other Approver works at plaza B and can never open plaza A's request, so they
        // must not count as "someone else could approve" (that would deadlock the request).
        $this->approver(fn ($f) => $f->restrictedToLocations($this->plazaB->id));
        $siteManager = $this->approver(fn ($f) => $f->restrictedToLocations($this->plazaA->id));

        $request = app(WorkflowService::class)->submit($this->assetAt($this->a, $this->plazaA), 'asset_creation', $siteManager);

        $this->assertTrue(app(WorkflowService::class)->canAct($siteManager, $request));
    }

    public function test_separation_of_duties_still_holds_when_another_visible_approver_exists(): void
    {
        $this->approver(fn ($f) => $f->restrictedToLocations($this->plazaA->id));
        $siteManager = $this->approver(fn ($f) => $f->restrictedToLocations($this->plazaA->id));

        $request = app(WorkflowService::class)->submit($this->assetAt($this->a, $this->plazaA), 'asset_creation', $siteManager);

        $this->assertFalse(app(WorkflowService::class)->canAct($siteManager, $request));
    }
}
