<x-filament-widgets::widget>
    <x-filament::section compact>
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl font-bold tracking-tight text-gray-950 dark:text-white">
                    Dashboard Utama
                </h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Selamat datang kembali,
                    <span class="font-semibold text-gray-800 dark:text-gray-200">{{ $this->getUserName() }}</span>
                    @if ($this->hasDistinctRole())
                        <span class="mx-1.5 text-gray-300 dark:text-gray-600">&bull;</span>
                        <span>{{ $this->getRoleName() }}</span>
                    @endif
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3 lg:justify-end">
                <span class="text-xs font-medium text-gray-500 dark:text-gray-400">
                    {{ now()->translatedFormat('l, d F Y') }}
                </span>

                <span class="hidden h-4 w-px bg-gray-200 dark:bg-gray-700 sm:inline-block" aria-hidden="true"></span>

                <div class="flex flex-wrap items-center gap-2">
                    @if ($this->canAccessApprovalCenter())
                        <x-filament::button
                            tag="a"
                            :href="$this->getApprovalCenterUrl()"
                            size="sm"
                            color="gray"
                            outlined
                            icon="heroicon-m-check-badge"
                        >
                            Approval Center
                        </x-filament::button>
                    @endif

                    @if ($this->canAccessLocations())
                        <x-filament::button
                            tag="a"
                            :href="$this->getLocationsUrl()"
                            size="sm"
                            color="primary"
                            icon="heroicon-m-qr-code"
                        >
                            Plakat QR Lemari
                        </x-filament::button>
                    @endif
                </div>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
