<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApprovalStep;
use App\Models\Branch;
use App\Models\Company;
use App\Support\CompanyVisibility;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('users.view');

        $query = User::with(['roles', 'department', 'branch', 'designation']);

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn ($q) => $q->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%"));
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        if ($request->filled('role')) {
            $query->role($request->role);
        }

        $users = $query->orderBy('name')->paginate(20)->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'roleOptions' => Role::orderBy('name')->pluck('name'),
        ]);
    }

    public function create(): View
    {
        $this->authorize('users.create');

        return view('admin.users.form', $this->formData(new User(['is_active' => true, 'must_change_password' => true])));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('users.create');

        $data = $request->validate([
            'name'           => 'required|string|max:255',
            'email'          => 'required|email|max:255|unique:users,email',
            'password'       => ['required', Password::defaults()],
            'department_id'  => 'nullable|exists:departments,id',
            'branch_id'      => 'nullable|exists:branches,id',
            'designation_id' => 'nullable|exists:designations,id',
            'roles'          => 'required|array|min:1',
            'roles.*'        => 'exists:roles,name',
        ]);

        $roles = $data['roles'];
        unset($data['roles']);

        $data['password']             = Hash::make($data['password']);
        $data['is_active']            = $request->boolean('is_active');
        $data['must_change_password'] = $request->boolean('must_change_password');
        $data['email_verified_at']    = now();

        [$allCompanies, $companyIds] = $this->companyAccess($request, null);
        $data['all_companies'] = $allCompanies;
        [$allLocations, $locationIds] = $this->locationAccess($request, null);
        $data['all_locations'] = $allLocations;
        $employeeData = $this->employeeData($request, null);

        $user = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $roles, $companyIds, $locationIds, $employeeData) {
            $user = User::create($data);
            $user->syncRoles($roles);
            $user->companies()->sync($companyIds);
            $user->locations()->sync($locationIds);
            $this->syncEmployee($user, $employeeData);

            return $user;
        });

        activity('user')
            ->causedBy($request->user())
            ->performedOn($user)
            ->withProperties(['attributes' => ['roles' => $roles]])
            ->log('roles assigned');

        return redirect()->route('admin.users.index')->with('success', 'User created successfully.');
    }

    public function edit(User $user): View
    {
        $this->authorize('users.edit');

        return view('admin.users.form', $this->formData($user));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorize('users.edit');

        $data = $request->validate([
            'name'           => 'required|string|max:255',
            'email'          => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password'       => ['nullable', Password::defaults()],
            'department_id'  => 'nullable|exists:departments,id',
            'branch_id'      => 'nullable|exists:branches,id',
            'designation_id' => 'nullable|exists:designations,id',
            'roles'          => 'required|array|min:1',
            'roles.*'        => 'exists:roles,name',
        ]);

        $roles = $data['roles'];
        unset($data['roles']);

        if (empty($data['password'])) {
            unset($data['password']);
        } else {
            $data['password'] = Hash::make($data['password']);
            $data['password_changed_at'] = now();
        }

        $data['is_active']            = $request->boolean('is_active');
        $data['must_change_password'] = $request->boolean('must_change_password');

        $isSelf         = $user->is($request->user());
        $oldRoles       = $user->getRoleNames()->sort()->values()->all();
        $newRoles       = collect($roles)->sort()->values()->all();
        $rolesChanged   = $oldRoles !== $newRoles;
        $deactivating   = $user->is_active && ! $data['is_active'];
        $removesSuperAdmin = $user->hasRole('Super Admin') && ! in_array('Super Admin', $roles, true);

        // G1: cannot deactivate yourself
        if ($isSelf && $deactivating) {
            return back()->withInput()->with('error', 'You cannot deactivate your own account.');
        }

        // G2: cannot change your own roles
        if ($isSelf && $rolesChanged) {
            return back()->withInput()->with('error', 'You cannot change your own roles.');
        }

        // G3: cannot deactivate/de-role the last active Super Admin
        if (($deactivating || $removesSuperAdmin) && $this->isLastActiveSuperAdmin($user)) {
            return back()->withInput()->with('error', 'Cannot remove or deactivate the last active Super Admin.');
        }

        // G4: cannot deactivate a user who is custodian of active assets
        if ($deactivating && $this->activeCustodyCount($user) > 0) {
            return back()->withInput()->with('error', 'Cannot deactivate: this user is custodian of active assets. Reassign them first.');
        }

        [$allCompanies, $companyIds] = $this->companyAccess($request, $user);
        $data['all_companies'] = $allCompanies;
        [$allLocations, $locationIds] = $this->locationAccess($request, $user);
        $data['all_locations'] = $allLocations;
        $employeeData = $this->employeeData($request, $user);

        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $data, $companyIds, $locationIds, $employeeData) {
            $user->update($data);

            if ($companyIds !== null) {
                $user->companies()->sync($companyIds);
            }

            if ($locationIds !== null) {
                $user->locations()->sync($locationIds);
            }

            $this->syncEmployee($user, $employeeData);
        });

        if ($rolesChanged) {
            $user->syncRoles($roles);

            activity('user')
                ->causedBy($request->user())
                ->performedOn($user)
                ->withProperties(['old' => ['roles' => $oldRoles], 'attributes' => ['roles' => $newRoles]])
                ->log('roles updated');
        }

        return redirect()->route('admin.users.index')->with('success', 'User updated successfully.');
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        $this->authorize('users.edit');

        // G1
        if ($user->is($request->user())) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        if ($user->is_active) {
            // G3
            if ($this->isLastActiveSuperAdmin($user)) {
                return back()->with('error', 'Cannot deactivate the last active Super Admin.');
            }

            // G4
            $custodyCount = $this->activeCustodyCount($user);
            if ($custodyCount > 0) {
                return back()->with('error', "Cannot deactivate: custodian of {$custodyCount} active asset(s). Reassign them first.");
            }
        }

        $user->update(['is_active' => ! $user->is_active]);

        $response = back()->with('success', $user->is_active ? 'User activated.' : 'User deactivated.');

        // G5: warn only — does not block
        if (! $user->is_active && $this->isNamedApprover($user)) {
            $response->with('warning', 'This user is a named approver on one or more approval steps.');
        }

        return $response;
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $this->authorize('users.edit');

        $data = $request->validate([
            'password' => ['required', Password::defaults()],
        ]);

        $user->update([
            'password'             => Hash::make($data['password']),
            'password_changed_at'  => now(),
            'must_change_password' => true,
        ]);

        return back()->with('success', 'Password reset. The user must change it at next login.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorize('users.delete');

        // G1
        if ($user->is($request->user())) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        // G3
        if ($this->isLastActiveSuperAdmin($user)) {
            return back()->with('error', 'Cannot deactivate the last active Super Admin.');
        }

        // G4
        if ($this->activeCustodyCount($user) > 0) {
            return back()->with('error', 'Cannot deactivate: this user is custodian of active assets. Reassign them first.');
        }

        $user->update(['is_active' => false]);

        return redirect()->route('admin.users.index')->with('success', 'User deactivated.');
    }

    private function isLastActiveSuperAdmin(User $user): bool
    {
        if (! $user->is_active || ! $user->hasRole('Super Admin')) {
            return false;
        }

        return User::role('Super Admin')
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->doesntExist();
    }

    private function activeCustodyCount(User $user): int
    {
        return CompanyVisibility::unrestricted(
            fn () => $user->custodiedAssets()->where('assets.is_active', true)->count()
        );
    }

    private function isNamedApprover(User $user): bool
    {
        return ApprovalStep::where('approver_user_id', $user->id)->exists();
    }

    /**
     * Company access from the form's `company_access` (all|selected) + `companies[]`.
     *
     * When the field is absent (older clients / API callers) a new user defaults to all
     * companies and an existing user's access is left untouched (null company list).
     * A restricted admin may only grant companies they can see themselves, and can never
     * grant "all companies".
     *
     * @return array{0: bool, 1: int[]|null}
     */
    private function companyAccess(Request $request, ?User $user): array
    {
        if (! $request->has('company_access')) {
            return [$user?->all_companies ?? true, $user ? null : []];
        }

        $visible = CompanyVisibility::ids();

        $request->validate([
            'company_access' => ['required', Rule::in(['all', 'selected'])],
            'companies'      => ['required_if:company_access,selected', 'array'],
            'companies.*'    => array_values(array_filter(['integer', Rule::exists('companies', 'id'),
                $visible === null ? null : Rule::in($visible)])),
        ], [
            'companies.required_if' => 'Pick at least one company, or give access to all companies.',
            'companies.*.in'        => 'You can only grant access to companies you can see yourself.',
        ]);

        if ($request->input('company_access') === 'all') {
            if ($visible !== null) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'company_access' => 'Only an administrator with access to all companies can grant it.',
                ]);
            }

            return [true, []];
        }

        return [false, array_map('intval', $request->input('companies', []))];
    }

    /**
     * Location access from the form's `location_access` (all|selected) + `locations[]` —
     * same contract as companyAccess(). A location-restricted admin may only grant their own
     * locations and can never grant "all locations".
     *
     * @return array{0: bool, 1: int[]|null}
     */
    private function locationAccess(Request $request, ?User $user): array
    {
        if (! $request->has('location_access')) {
            return [$user?->all_locations ?? true, $user ? null : []];
        }

        $visible = CompanyVisibility::locationIds();

        $request->validate([
            'location_access' => ['required', Rule::in(['all', 'selected'])],
            'locations'       => ['required_if:location_access,selected', 'array'],
            'locations.*'     => array_values(array_filter(['integer', Rule::exists('locations', 'id'),
                $visible === null ? null : Rule::in($visible)])),
        ], [
            'locations.required_if' => 'Pick at least one location, or give access to all locations.',
            'locations.*.in'        => 'You can only grant access to locations you can see yourself.',
        ]);

        if ($request->input('location_access') === 'all') {
            if ($visible !== null) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'location_access' => 'Only an administrator with access to all locations can grant it.',
                ]);
            }

            return [true, []];
        }

        return [false, array_map('intval', $request->input('locations', []))];
    }

    /**
     * Validated employee-record fields when "This user is also an employee" is ticked (or the
     * user is already linked), else null. Employee ID, employer company and phone are mandatory.
     * An Employee ID that belongs to an existing employee without a login links that employee.
     */
    private function employeeData(Request $request, ?User $user): ?array
    {
        $current = $user?->employee;

        if (! $request->boolean('is_employee') && ! $current) {
            return null;
        }

        // A linked user saved without the employee fields (API / older client): leave the record alone.
        if ($current && ! $request->has('employee_code')) {
            return null;
        }

        // The employee this user will end up linked to: their own, or an unlinked one with this code.
        $target = $current ?? Employee::whereNull('user_id')->where('employee_code', $request->input('employee_code'))->first();
        $visible = CompanyVisibility::ids();

        $data = $request->validate([
            'employee_code'       => ['required', 'string', 'max:50', Rule::unique('employees', 'employee_code')->ignore($target?->id)],
            'employee_company_id' => array_values(array_filter(['required', 'exists:companies,id', $visible === null ? null : Rule::in($visible)])),
            'employee_phone'      => 'required|string|max:50',
            'date_of_joining'     => 'nullable|date',
        ], [
            'employee_code.required'       => 'Employee ID is required for an employee.',
            'employee_code.unique'         => 'This Employee ID already belongs to another user\'s employee record.',
            'employee_company_id.required' => 'Pick the employer company.',
            'employee_phone.required'      => 'Phone is required for an employee.',
        ]);

        return ['target' => $target, 'fields' => [
            'employee_code'   => $data['employee_code'],
            'company_id'      => (int) $data['employee_company_id'],
            'phone'           => $data['employee_phone'],
            'date_of_joining' => $data['date_of_joining'] ?? null,
        ]];
    }

    /** Create, link or update the user's employee record, mirroring the user's identity fields. */
    private function syncEmployee(User $user, ?array $employeeData): void
    {
        if ($employeeData === null) {
            return;
        }

        $fields = $employeeData['fields'] + [
            'name'           => $user->name,
            'email'          => $user->email,
            'department_id'  => $user->department_id,
            'branch_id'      => $user->branch_id,
            'designation_id' => $user->designation_id,
            'user_id'        => $user->id,
        ];

        $employee = $employeeData['target'];

        if ($employee) {
            $employee->update($fields);
        } else {
            Employee::create($fields + ['is_active' => true]);
        }

        $user->unsetRelation('employee');
    }

    private function formData(User $user): array
    {
        return [
            'locations'    => Location::visible()->where('is_active', true)->orderByDesc('is_toll_plaza')->orderBy('name')->get(),
            'userLocationIds' => $user->exists ? $user->locations()->pluck('locations.id')->all() : [],
            'employee'     => $user->exists ? $user->employee : null,
            'companies'    => Company::visible()->where('is_active', true)->orderBy('name')->get(),
            'userCompanyIds' => $user->exists ? $user->companies()->pluck('companies.id')->all() : [],
            'user'         => $user,
            'roles'        => Role::orderBy('name')->get(),
            'userRoles'    => $user->exists ? $user->getRoleNames()->all() : [],
            'departments'  => Department::where('is_active', true)->orderBy('name')->get(),
            'branches'     => Branch::where('is_active', true)->orderBy('name')->get(),
            'designations' => Designation::where('is_active', true)->orderBy('name')->get(),
        ];
    }
}
