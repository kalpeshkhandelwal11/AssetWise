<?php

namespace Tests\Feature\Approvals;

use App\Models\ApprovalStep;
use App\Models\ApprovalWorkflow;
use App\Models\Asset;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\GenericNotification;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\SeedsRolesAndPermissions;
use Tests\TestCase;

/** "Reminder after 24 hours only" switch at /admin/settings/approval-notifications. */
class ApprovalNotificationSettingTest extends TestCase
{
    use RefreshDatabase, SeedsRolesAndPermissions;

    private function twoStepWorkflow(): void
    {
        $wf = ApprovalWorkflow::factory()->module('asset_creation')->create(['is_active' => true]);
        ApprovalStep::factory()->forRole('Approver', 1)->create(['workflow_id' => $wf->id]);
        ApprovalStep::factory()->forRole('Asset Manager', 2)->create(['workflow_id' => $wf->id]);
    }

    private function sentTypes(User $user): array
    {
        return Notification::sent($user, GenericNotification::class)->map(fn ($n) => $n->notificationType)->all();
    }

    public function test_admin_can_switch_to_reminder_only(): void
    {
        $admin = $this->createUserWithRole('Super Admin');

        $this->actingAs($admin)->get(route('admin.settings.approval-notifications.edit'))
            ->assertOk()->assertSee('Reminder after 24 hours only');

        $this->actingAs($admin)->patch(route('admin.settings.approval-notifications.update'), [
            'approval_alert_mode' => 'reminder_only',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertFalse(WorkflowService::instantAlertsEnabled());
        $this->assertFalse(WorkflowService::outcomeNoticesEnabled()); // unticked checkbox

        $this->actingAs($this->createUserWithRole('Viewer'))
            ->get(route('admin.settings.approval-notifications.edit'))->assertForbidden();
    }

    public function test_reminder_only_mode_sends_nothing_until_the_24h_reminder_of_each_step(): void
    {
        Setting::set('approval_alert_mode', 'reminder_only');
        $this->twoStepWorkflow();
        $step1 = $this->createUserWithRole('Approver');
        $step2 = $this->createUserWithRole('Asset Manager');
        $submitter = User::factory()->create();
        $workflows = app(WorkflowService::class);

        Notification::fake();
        $request = $workflows->submit(Asset::factory()->create(), 'asset_creation', $submitter);
        Notification::assertNothingSent();

        // Approvers still see it in their inbox straight away.
        $this->assertTrue($workflows->pendingFor($step1)->contains('id', $request->id));

        $this->travel(25)->hours();
        $workflows->remind(24);
        $this->assertSame(['approval.reminder'], $this->sentTypes($step1));

        // Step 1 approves -> step 2 hears nothing now, but gets its own reminder 24h later.
        $workflows->approve($request->fresh(), $step1);
        $this->assertSame([], $this->sentTypes($step2));
        $this->travel(25)->hours();
        $workflows->remind(24);
        $this->assertSame(['approval.reminder'], $this->sentTypes($step2));
        $this->travelBack();
    }

    public function test_immediate_mode_is_the_default_and_unchanged(): void
    {
        $this->twoStepWorkflow();
        $step1 = $this->createUserWithRole('Approver');
        $submitter = User::factory()->create();

        Notification::fake();
        $request = app(WorkflowService::class)->submit(Asset::factory()->create(), 'asset_creation', $submitter);
        $this->assertSame(['approval.pending'], $this->sentTypes($step1));

        app(WorkflowService::class)->reject($request, $step1, 'No');
        $this->assertContains('approval.rejected', $this->sentTypes($submitter));
    }

    public function test_outcome_notices_can_be_turned_off(): void
    {
        Setting::set('approval_outcome_notices', '0');
        $this->twoStepWorkflow();
        $step1 = $this->createUserWithRole('Approver');
        $submitter = User::factory()->create();

        $request = app(WorkflowService::class)->submit(Asset::factory()->create(), 'asset_creation', $submitter);
        Notification::fake();
        app(WorkflowService::class)->reject($request, $step1, 'No');

        Notification::assertNotSentTo($submitter, GenericNotification::class);
    }
}
