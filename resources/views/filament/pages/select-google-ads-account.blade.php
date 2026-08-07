<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit">
                Save Customer ID
            </x-filament::button>

            <x-filament::button type="button" color="gray" wire:click="refreshList">
                Refresh accessible accounts
            </x-filament::button>

            <x-filament::button type="button" color="gray" tag="a" href="{{ url('/admin/connected-accounts') }}">
                Cancel
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
