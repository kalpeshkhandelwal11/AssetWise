<x-app-layout>
    @section('page-title', $user->exists ? 'Edit User' : 'New User')

    <div class="max-w-2xl">
        <div class="flex items-center gap-3 mb-6">
            <a href="{{ route('admin.users.index') }}" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
            </a>
            <h1 class="text-xl font-bold text-gray-900 dark:text-gray-100">
                {{ $user->exists ? 'Edit User' : 'New User' }}
            </h1>
        </div>

        <form method="POST"
              action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}"
              class="space-y-5 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-6">
            @csrf
            @if($user->exists) @method('PUT') @endif

            {{-- Name & Email --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <x-input-label for="name" value="Full Name *" />
                    <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name', $user->name)" required autofocus />
                    <x-input-error :messages="$errors->get('name')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="email" value="Email *" />
                    <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)" required />
                    <x-input-error :messages="$errors->get('email')" class="mt-1" />
                </div>
            </div>

            {{-- Password --}}
            <div>
                <x-input-label for="password" :value="$user->exists ? 'New Password' : 'Password *'" />
                <x-text-input id="password" name="password" type="password" class="mt-1 block w-full" autocomplete="new-password" :required="! $user->exists" />
                <p class="mt-1 text-xs text-gray-400">
                    @if($user->exists)
                        Leave blank to keep the current password.
                    @endif
                    Minimum 8 characters, with mixed case, a number, and a symbol.
                </p>
                <x-input-error :messages="$errors->get('password')" class="mt-1" />
            </div>

            {{-- Org fields --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <x-input-label for="department_id" value="Department" />
                    <x-searchable-select id="department_id" name="department_id">
                        <option value="">— None —</option>
                        @foreach($departments as $department)
                            <option value="{{ $department->id }}" @selected(old('department_id', $user->department_id) == $department->id)>{{ $department->name }}</option>
                        @endforeach
                    </x-searchable-select>
                    <x-input-error :messages="$errors->get('department_id')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="branch_id" value="Branch" />
                    <x-searchable-select id="branch_id" name="branch_id">
                        <option value="">— None —</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}" @selected(old('branch_id', $user->branch_id) == $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </x-searchable-select>
                    <x-input-error :messages="$errors->get('branch_id')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="designation_id" value="Designation" />
                    <x-searchable-select id="designation_id" name="designation_id">
                        <option value="">— None —</option>
                        @foreach($designations as $designation)
                            <option value="{{ $designation->id }}" @selected(old('designation_id', $user->designation_id) == $designation->id)>{{ $designation->name }}</option>
                        @endforeach
                    </x-searchable-select>
                    <x-input-error :messages="$errors->get('designation_id')" class="mt-1" />
                </div>
            </div>

            {{-- Roles --}}
            <div class="pt-2 border-t border-gray-100 dark:border-gray-700">
                <x-input-label value="Roles *" />
                <div class="mt-2 grid grid-cols-2 sm:grid-cols-3 gap-2">
                    @foreach($roles as $role)
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" name="roles[]" value="{{ $role->name }}"
                                   class="rounded border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500"
                                   @checked(in_array($role->name, old('roles', $userRoles)))>
                            {{ $role->name }}
                        </label>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('roles')" class="mt-1" />
            </div>

            {{-- Company access (company isolation) --}}
            @php
                $access = old('company_access', ($user->exists ? $user->all_companies : false) ? 'all' : 'selected');
                $pickedCompanies = array_map('intval', old('companies', $userCompanyIds));
            @endphp
            <div class="pt-2 border-t border-gray-100 dark:border-gray-700" x-data="{ access: @js($access) }">
                <x-input-label value="Company access *" />
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">The user sees only assets, movements, reports and approvals of these companies.</p>
                <div class="mt-2 flex flex-wrap gap-4 text-sm text-gray-700 dark:text-gray-300">
                    <label class="flex items-center gap-2">
                        <input type="radio" name="company_access" value="selected" x-model="access"
                               class="border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500">
                        Selected companies
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="radio" name="company_access" value="all" x-model="access"
                               class="border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500">
                        All companies
                    </label>
                </div>
                <div class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-2" x-show="access === 'selected'">
                    @foreach($companies as $company)
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" name="companies[]" value="{{ $company->id }}"
                                   class="rounded border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500"
                                   @checked(in_array($company->id, $pickedCompanies, true))>
                            {{ $company->name }} <span class="text-xs text-gray-400">({{ $company->code }})</span>
                        </label>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('company_access')" class="mt-1" />
                <x-input-error :messages="$errors->get('companies')" class="mt-1" />
                <x-input-error :messages="$errors->get('companies.*')" class="mt-1" />
            </div>

            {{-- Location access (toll plaza / site isolation), on top of company access --}}
            @php
                $locAccess = old('location_access', ($user->exists ? $user->all_locations : true) ? 'all' : 'selected');
                $pickedLocations = array_map('intval', old('locations', $userLocationIds));
            @endphp
            <div class="pt-2 border-t border-gray-100 dark:border-gray-700" x-data="{ access: @js($locAccess), q: '' }">
                <x-input-label value="Location / toll plaza access *" />
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">With selected locations, the user sees only the assets at those sites, plus their movements, maintenance, audits, reports and approvals. Inbound transfers to their sites are visible before they arrive.</p>
                <div class="mt-2 flex flex-wrap gap-4 text-sm text-gray-700 dark:text-gray-300">
                    <label class="flex items-center gap-2">
                        <input type="radio" name="location_access" value="all" x-model="access"
                               class="border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500">
                        All locations
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="radio" name="location_access" value="selected" x-model="access"
                               class="border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500">
                        Selected locations
                    </label>
                </div>
                <div x-show="access === 'selected'" x-cloak class="mt-2">
                    <input type="text" x-model="q" placeholder="Filter locations…"
                           class="mb-2 w-full text-sm rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 focus:ring-indigo-500">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-64 overflow-y-auto">
                        @foreach($locations as $location)
                            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300"
                                   x-show="q === '' || @js(strtolower($location->name.' '.$location->code)).includes(q.toLowerCase())">
                                <input type="checkbox" name="locations[]" value="{{ $location->id }}"
                                       class="rounded border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500"
                                       @checked(in_array($location->id, $pickedLocations, true))>
                                {{ $location->name }}
                                <span class="text-xs text-gray-400">({{ $location->code }}){{ $location->is_toll_plaza ? ' · Toll plaza' : '' }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <x-input-error :messages="$errors->get('location_access')" class="mt-1" />
                <x-input-error :messages="$errors->get('locations')" class="mt-1" />
                <x-input-error :messages="$errors->get('locations.*')" class="mt-1" />
            </div>

            {{-- Employee record (custodian). Replaces the old standalone Add Employee screen. --}}
            @php
                $linked = $employee?->exists;
                $isEmployee = (bool) old('is_employee', $linked);
            @endphp
            <div class="pt-2 border-t border-gray-100 dark:border-gray-700" x-data="{ emp: @js($isEmployee) }">
                <label class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                    <input type="checkbox" name="is_employee" value="1" x-model="emp"
                           class="rounded border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500"
                           @if($linked) checked onclick="return false" @endif>
                    This user is also an employee (can hold assets as a custodian)
                </label>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 ml-6">
                    @if($linked)
                        Linked to employee {{ $employee->employee_code }}. Name, email, department, branch and designation are kept in sync from this user.
                    @else
                        Name, email, department, branch and designation are copied from this user. If the Employee ID belongs to an existing employee who has no login yet, that employee is linked to this user instead of creating a new one.
                    @endif
                </p>
                <div x-show="emp" x-cloak class="mt-3 ml-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="employee_code" value="Employee ID *" />
                        <x-text-input id="employee_code" name="employee_code" class="mt-1 block w-full" :value="old('employee_code', $employee?->employee_code)" x-bind:required="emp" />
                        <x-input-error :messages="$errors->get('employee_code')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="employee_company_id" value="Employer company *" />
                        <select id="employee_company_id" name="employee_company_id" x-bind:required="emp"
                                class="mt-1 block w-full text-sm rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 focus:ring-indigo-500">
                            <option value="">— Select —</option>
                            @foreach($companies as $company)
                                <option value="{{ $company->id }}" @selected(old('employee_company_id', $employee?->company_id) == $company->id)>{{ $company->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('employee_company_id')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="employee_phone" value="Phone *" />
                        <x-text-input id="employee_phone" name="employee_phone" class="mt-1 block w-full" :value="old('employee_phone', $employee?->phone)" x-bind:required="emp" />
                        <x-input-error :messages="$errors->get('employee_phone')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="date_of_joining" value="Date of joining" />
                        <x-text-input id="date_of_joining" name="date_of_joining" type="date" class="mt-1 block w-full" :value="old('date_of_joining', $employee?->date_of_joining?->format('Y-m-d'))" />
                        <x-input-error :messages="$errors->get('date_of_joining')" class="mt-1" />
                    </div>
                </div>
            </div>

            {{-- Flags --}}
            <div class="flex items-center gap-6 pt-2 border-t border-gray-100 dark:border-gray-700">
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                    <input type="checkbox" name="is_active" value="1"
                           class="rounded border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500"
                           @checked(old('is_active', $user->is_active))>
                    Active
                </label>
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                    <input type="checkbox" name="must_change_password" value="1"
                           class="rounded border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500"
                           @checked(old('must_change_password', $user->must_change_password))>
                    Force password change at next login
                </label>
            </div>

            {{-- Actions --}}
            <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100 dark:border-gray-700">
                <a href="{{ route('admin.users.index') }}"
                   class="px-4 py-2 text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100 rounded-lg border border-gray-300 dark:border-gray-700 transition-colors">
                    Cancel
                </a>
                <x-primary-button>
                    {{ $user->exists ? 'Update User' : 'Create User' }}
                </x-primary-button>
            </div>
        </form>
    </div>
</x-app-layout>
