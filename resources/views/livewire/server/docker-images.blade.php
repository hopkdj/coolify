<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Docker Images | Coolify
    </x-slot>
    <livewire:server.navbar :server="$server" />
    <div x-data="{ activeTab: window.location.hash ? window.location.hash.substring(1) : 'general' }" class="flex flex-col h-full gap-8 sm:flex-row">
        <x-server.sidebar :server="$server" activeMenu="docker-images" />
        <div class="w-full">
            <div class="flex items-center gap-2 mb-6">
                <h2>Docker Images</h2>
                <x-forms.button wire:click='loadImages' wire:loading.attr="disabled">
                    Refresh
                </x-forms.button>
                @can('update', $server)
                    <x-modal-confirmation title="Confirm Prune Unused Images?" buttonTitle="Prune Unused"
                        isHighlightedButton submitAction="pruneUnused" :actions="[
                            'Permanently deletes all dangling (unused) Docker images',
                            'Images used by running/stopped containers will NOT be affected',
                        ]" :confirmWithText="false"
                        :confirmWithPassword="false" step2ButtonText="Prune Unused Images" />
                    <x-modal-confirmation title="Confirm Remove ALL Unused Images?" buttonTitle="Remove All Unused"
                        submitAction="deleteAllUnused" :actions="[
                            'Permanently deletes all unused Docker images',
                            'Images NOT tagged with any container will be removed',
                            'This action cannot be undone',
                        ]" :confirmWithText="false"
                        :confirmWithPassword="false" step2ButtonText="Remove All Unused" />
                @endcan
            </div>
            <div class="mb-6">
                View and manage Docker images on this server. Remove unused images to free up disk space.
            </div>

            {{-- Summary cards --}}
            <div class="grid grid-cols-1 gap-4 mb-6 sm:grid-cols-3">
                <div class="p-4 border rounded-lg dark:border-coolgray-200">
                    <div class="text-sm text-gray-500">Total Images</div>
                    <div class="text-2xl font-bold">{{ $this->totalImages }}</div>
                </div>
                <div class="p-4 border rounded-lg dark:border-coolgray-200">
                    <div class="text-sm text-gray-500">Total Size</div>
                    <div class="text-2xl font-bold">{{ $this->totalSize }}</div>
                </div>
                <div class="p-4 border rounded-lg dark:border-coolgray-200">
                    <div class="text-sm text-gray-500">Dangling Images</div>
                    <div class="text-2xl font-bold">{{ count($this->danglingImages) }}</div>
                </div>
            </div>

            {{-- Images table --}}
            <div class="border rounded-lg dark:border-coolgray-200 overflow-hidden">
                <table class="w-full text-left">
                    <thead>
                        <tr class="border-b dark:border-coolgray-200 bg-gray-50 dark:bg-coolgray-100">
                            <th class="px-4 py-3 text-sm font-medium text-gray-500">Repository</th>
                            <th class="px-4 py-3 text-sm font-medium text-gray-500">Tag</th>
                            <th class="px-4 py-3 text-sm font-medium text-gray-500">Image ID</th>
                            <th class="px-4 py-3 text-sm font-medium text-gray-500">Size</th>
                            <th class="px-4 py-3 text-sm font-medium text-gray-500">Created</th>
                            <th class="px-4 py-3 text-sm font-medium text-gray-500">Status</th>
                            @can('update', $server)
                                <th class="px-4 py-3 text-sm font-medium text-gray-500">Actions</th>
                            @endcan
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($images as $image)
                            <tr class="border-b dark:border-coolgray-200 {{ data_get($image, 'IsDangling') ? 'bg-yellow-50 dark:bg-yellow-900/10' : '' }}">
                                <td class="px-4 py-3 text-sm font-mono">
                                    {{ data_get($image, 'Repository', 'N/A') }}
                                </td>
                                <td class="px-4 py-3 text-sm font-mono">
                                    {{ data_get($image, 'Tag', 'N/A') }}
                                </td>
                                <td class="px-4 py-3 text-sm font-mono">
                                    <div class="flex items-center gap-2">
                                        <span>{{ substr(data_get($image, 'ID', ''), 7, 12) }}</span>
                                        <x-forms.button class="!p-0 !h-auto"
                                            x-on:click="navigator.clipboard.writeText('{{ data_get($image, 'ID', '') }}')">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z">
                                                </path>
                                            </svg>
                                        </x-forms.button>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-sm">{{ data_get($image, 'Size', 'N/A') }}</td>
                                <td class="px-4 py-3 text-sm">{{ data_get($image, 'CreatedAt', 'N/A') }}</td>
                                <td class="px-4 py-3 text-sm">
                                    @if (data_get($image, 'IsDangling'))
                                        <x-badge type="warning">Dangling</x-badge>
                                    @else
                                        <x-badge type="success">In Use</x-badge>
                                    @endif
                                </td>
                                @can('update', $server)
                                    <td class="px-4 py-3 text-sm">
                                        @if (data_get($image, 'IsDangling'))
                                            <x-modal-confirmation title="Delete Image?"
                                                buttonTitle="Delete" isDeleteButton submitAction="deleteImage('{{ data_get($image, 'ID', '') }}')"
                                                :actions="['Permanently deletes this Docker image']"
                                                :confirmWithText="true" :confirmWithPassword="false"
                                                step2ButtonText="Delete Image" />
                                        @endif
                                    </td>
                                @endcan
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-gray-500">
                                    No Docker images found on this server.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
