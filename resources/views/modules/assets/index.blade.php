<x-app-layout>
    @section('page-title', 'Assets')

    @php
        $canBulkMove = auth()->user()->can('assets.bulk') && auth()->user()->canAny(['movement.assign', 'movement.transfer']);
        // Any viewer can select rows (Print/Export list); individual actions are gated below.
        $canBulkActions = $canBulkMove || auth()->user()->canAny(['assets.export', 'assets.edit', 'assets.view']);
    @endphp
    <div x-data="{ selected: [], menuOpen: false }">

    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-xl font-bold text-gray-900 dark:text-gray-100">Assets</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">All assets across companies</p>
        </div>
        <div class="flex items-center gap-2">
            @if($canBulkActions)
            <div x-show="selected.length > 0" x-cloak class="relative">
                <button type="button" @click="menuOpen = !menuOpen"
                        class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium bg-gray-800 dark:bg-gray-700 text-white rounded-lg hover:bg-gray-900 transition-colors">
                    Actions (<span x-text="selected.length"></span>)
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="menuOpen" @click.outside="menuOpen = false" x-cloak
                     class="absolute right-0 mt-2 w-56 bg-white dark:bg-gray-800 rounded-xl shadow-xl border border-gray-200 dark:border-gray-700 overflow-hidden z-50 py-1">
                    @can('assets.export')
                    <button type="button" @click="$refs.bulkFormat.value='xlsx'; $refs.bulkForm.action='{{ route('assets.export.store') }}'; $refs.bulkForm.submit()"
                            class="block w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">Export selected (Excel)</button>
                    <button type="button" @click="$refs.bulkFormat.value='pdf'; $refs.bulkForm.action='{{ route('assets.export.store') }}'; $refs.bulkForm.submit()"
                            class="block w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">Export selected (PDF)</button>
                    @endcan
                    @if($canBulkMove)
                    <a :href="'{{ route('movements.bulk.create') }}?' + selected.map(id => 'asset_ids[]=' + id).join('&')"
                       class="block px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">Assignment</a>
                    @endif
                    @can('assets.edit')
                    <button type="button" @click="$refs.bulkForm.action='{{ route('assets.bulk-submit-approval') }}'; $refs.bulkForm.submit()"
                            class="block w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">Submit from Draft</button>
                    @endcan
                    <button type="button" @click="$refs.bulkForm.action='{{ route('assets.print-list') }}'; $refs.bulkForm.submit()"
                            class="block w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">Print</button>
                    @can('assets.delete')
                    @if(request('show_deleted'))
                    <button type="button" @click="$refs.bulkForm.action='{{ route('assets.bulk-restore') }}'; $refs.bulkForm.submit()"
                            class="block w-full text-left px-4 py-2 text-sm text-green-700 dark:text-green-400 hover:bg-green-50 dark:hover:bg-green-900/20 border-t border-gray-100 dark:border-gray-700">Restore selected</button>
                    @endif
                    {{-- Set the form action directly (not via the reactive :action) — the confirm()
                         blocks before Alpine flushes the :action binding, which would otherwise
                         post to an empty action. --}}
                    <button type="button"
                            @click="if (confirm('Delete ' + selected.length + ' selected asset(s)? They can be restored from the deleted view.')) { $refs.bulkForm.action='{{ route('assets.bulk-delete') }}'; $refs.bulkForm.submit() }"
                            class="block w-full text-left px-4 py-2 text-sm text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 border-t border-gray-100 dark:border-gray-700">Delete selected</button>
                    @endcan
                    <button type="button" @click="selected = []; menuOpen = false"
                            class="block w-full text-left px-4 py-2 text-sm text-gray-500 hover:bg-gray-50 dark:hover:bg-gray-700 border-t border-gray-100 dark:border-gray-700">Cancel</button>
                </div>
            </div>
            @endif
            @can('assets.create')
            <a href="{{ route('assets.create') }}"
               class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                Add Asset
            </a>
            @endcan
        </div>
    </div>

    {{-- Hidden form carrying the checked ids to whichever bulk POST action was chosen. --}}
    {{-- action is set per bulk-action click (not via a reactive :action, which is stale at submit time) --}}
    <form method="POST" x-ref="bulkForm" class="hidden">
        @csrf
        {{-- Only read by the export action (xlsx|pdf); other bulk actions ignore it. --}}
        <input type="hidden" name="format" value="xlsx" x-ref="bulkFormat">
        <template x-for="id in selected" :key="id"><input type="hidden" name="asset_ids[]" :value="id"></template>
    </form>

    {{-- Filters --}}
    @if(in_array(request('expiring'), ['warranty', 'amc'], true))
        <div class="mb-4 flex items-center justify-between gap-3 rounded-lg border border-purple-200 dark:border-purple-800/50 bg-purple-50 dark:bg-purple-900/20 px-4 py-2.5 text-sm text-purple-800 dark:text-purple-300">
            <span>Showing assets whose {{ request('expiring') === 'amc' ? 'AMC' : 'warranty' }} expires in the next 30 days.</span>
            <a href="{{ route('assets.index') }}" class="text-xs font-medium hover:underline">Show all assets</a>
        </div>
    @endif

    <x-filter-bar :clear="route('assets.index')">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Search tag, name, serial…"
               class="text-sm rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 focus:ring-indigo-500">

        <select name="company_id" class="text-sm rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 focus:ring-indigo-500">
            <option value="">All Companies</option>
            @foreach($companies as $company)
                <option value="{{ $company->id }}" @selected(request('company_id') == $company->id)>{{ $company->name }}</option>
            @endforeach
        </select>

        <select name="category_id" class="text-sm rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 focus:ring-indigo-500">
            <option value="">All Categories</option>
            @foreach($categories as $category)
                <option value="{{ $category->id }}" @selected(request('category_id') == $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>

        <select name="asset_type_id" class="text-sm rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 focus:ring-indigo-500">
            <option value="">All Types</option>
            @foreach($types as $type)
                <option value="{{ $type->id }}" @selected(request('asset_type_id') == $type->id)>{{ $type->name }}</option>
            @endforeach
        </select>

        <select name="status_id" class="text-sm rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 focus:ring-indigo-500">
            <option value="">All Statuses</option>
            @foreach($statuses as $status)
                <option value="{{ $status->id }}" @selected(request('status_id') == $status->id)>{{ $status->name }}</option>
            @endforeach
        </select>

        <select name="location_id" class="text-sm rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 focus:ring-indigo-500">
            <option value="">All Locations</option>
            @foreach($locations as $location)
                <option value="{{ $location->id }}" @selected(request('location_id') == $location->id)>{{ $location->name }}</option>
            @endforeach
        </select>

        <select name="sort" class="text-sm rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 focus:ring-indigo-500">
            <option value="updated"  @selected($sort === 'updated')>Last updated</option>
            <option value="name"     @selected($sort === 'name')>Name (A–Z)</option>
            <option value="asset_id" @selected($sort === 'asset_id')>Asset ID</option>
            <option value="created"  @selected($sort === 'created')>Recently added</option>
        </select>

        <select name="per_page" class="text-sm rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 focus:ring-indigo-500">
            @foreach([20, 50, 100] as $n)
                <option value="{{ $n }}" @selected($perPage === $n)>{{ $n }} / page</option>
            @endforeach
        </select>

        <label class="inline-flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400 px-2">
            <input type="checkbox" name="past_eol" value="1" @checked(request('past_eol')) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
            Past end of life
        </label>

        @can('assets.delete')
        <label class="inline-flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400 px-2">
            <input type="checkbox" name="show_deleted" value="1" @checked(request('show_deleted')) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
            Show deleted
        </label>
        @endcan
    </x-filter-bar>

    <x-data-table :paginator="$assets">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        @if($canBulkActions)
                        <th class="px-4 py-3 w-8" @click.stop>
                            <input type="checkbox" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                   @change="selected = $event.target.checked ? @js($assets->pluck('id')) : []">
                        </th>
                        @endif
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Asset</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Asset ID</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Company</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Category</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Status</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Location</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Custodian</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse($assets as $asset)
                        {{-- A deleted asset has no detail page (404) — its row is not a link; restore it first. --}}
                        <tr @if(! $asset->trashed()) @click="window.location='{{ route('assets.show', $asset) }}'" @endif
                            class="{{ $asset->trashed() ? '' : 'cursor-pointer' }} hover:bg-gray-50 dark:hover:bg-gray-700/30 transition-colors {{ $asset->trashed() ? 'opacity-60' : '' }}">
                            @if($canBulkActions)
                            <td class="px-4 py-3" @click.stop>
                                <input type="checkbox" value="{{ $asset->id }}" x-model.number="selected" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            </td>
                            @endif
                            <td class="px-4 py-3">
                                <p class="font-medium text-gray-900 dark:text-gray-100">{{ $asset->name }} @include('modules.assets.partials.kit-badge', ['asset' => $asset])</p>
                                @if($asset->serial_number)
                                    <p class="text-xs text-gray-400">SN: {{ $asset->serial_number }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-gray-600 dark:text-gray-400">{{ $asset->asset_tag ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ $asset->company?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ $asset->category?->name ?? '—' }}</td>
                            <td class="px-4 py-3">
                                @if($asset->status)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium"
                                          style="background-color: {{ $asset->status->color }}20; color: {{ $asset->status->color }}">
                                        {{ $asset->status->name }}
                                    </span>
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-700 dark:text-gray-300">
                                @php $loc = collect([$asset->location?->name, $asset->building?->name, $asset->room?->name])->filter(); @endphp
                                {{ $loc->isNotEmpty() ? $loc->join(' · ') : '—' }}
                            </td>
                            <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ $asset->custodian?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canBulkActions ? 8 : 7 }}" class="px-4 py-12 text-center text-sm text-gray-400">No assets found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
    </x-data-table>
    </div>
</x-app-layout>
