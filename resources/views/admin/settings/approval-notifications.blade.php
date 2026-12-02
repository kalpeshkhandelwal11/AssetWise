<x-app-layout>
    @section('page-title', 'Approval Notifications')

    <div class="max-w-xl">
        <h1 class="text-xl font-bold text-gray-900 dark:text-gray-100 mb-1">Approval Notifications</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">Applies to every approval workflow, for both the bell and email. Approvers only ever hear about requests they can see under their company and location access.</p>

        <form method="POST" action="{{ route('admin.settings.approval-notifications.update') }}"
              class="space-y-5 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-6">
            @csrf
            @method('PATCH')

            <div>
                <x-input-label value="When should approvers be notified? *" />
                <div class="mt-2 space-y-3">
                    <label class="flex items-start gap-2">
                        <input type="radio" name="approval_alert_mode" value="immediate" @checked(old('approval_alert_mode', $mode) === 'immediate')
                               class="mt-1 rounded-full border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        <span class="text-sm text-gray-700 dark:text-gray-300"><strong>Immediately + reminder</strong>: an alert the moment a request reaches an approver's step (and on escalation), plus one reminder if it is still pending after 24 hours.</span>
                    </label>
                    <label class="flex items-start gap-2">
                        <input type="radio" name="approval_alert_mode" value="reminder_only" @checked(old('approval_alert_mode', $mode) === 'reminder_only')
                               class="mt-1 rounded-full border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        <span class="text-sm text-gray-700 dark:text-gray-300"><strong>Reminder after 24 hours only</strong>: no alert on submit, step change or escalation. Approvers get one reminder per step, only if the request is still waiting after 24 hours. New requests still appear in the Approvals inbox right away.</span>
                    </label>
                </div>
                <x-input-error :messages="$errors->get('approval_alert_mode')" class="mt-1" />
            </div>

            <div class="pt-4 border-t border-gray-100 dark:border-gray-700">
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="approval_outcome_notices" value="1" @checked(old('approval_outcome_notices', $outcomes))
                           class="mt-1 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    <span class="text-sm text-gray-700 dark:text-gray-300"><strong>Tell the requester when their request is approved or rejected</strong> (a rejection includes the approver's reason).</span>
                </label>
            </div>

            <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100 dark:border-gray-700">
                <x-primary-button>Save</x-primary-button>
            </div>
        </form>
    </div>
</x-app-layout>
