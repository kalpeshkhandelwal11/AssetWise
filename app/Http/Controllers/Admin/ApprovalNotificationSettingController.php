<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\WorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Global switch for approval notifications (instant alerts vs. the 24h reminder only). */
class ApprovalNotificationSettingController extends Controller
{
    public function edit(): View
    {
        $this->authorize('workflow.manage');

        return view('admin.settings.approval-notifications', [
            'mode'     => WorkflowService::instantAlertsEnabled() ? 'immediate' : 'reminder_only',
            'outcomes' => WorkflowService::outcomeNoticesEnabled(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize('workflow.manage');

        $data = $request->validate([
            'approval_alert_mode' => 'required|in:immediate,reminder_only',
        ]);

        Setting::set('approval_alert_mode', $data['approval_alert_mode']);
        Setting::set('approval_outcome_notices', $request->boolean('approval_outcome_notices') ? '1' : '0');

        activity('settings')->causedBy($request->user())
            ->withProperties(['attributes' => ['approval_alert_mode' => $data['approval_alert_mode'], 'approval_outcome_notices' => $request->boolean('approval_outcome_notices')]])
            ->log('approval notification settings updated');

        return redirect()->route('admin.settings.approval-notifications.edit')->with('success', 'Approval notification settings saved.');
    }
}
