<div class="max-w-md mx-auto px-4 pt-4 pb-8 space-y-4">
    <h1 class="text-xl font-semibold">Info</h1>

    @if ($saved)
        <div class="bg-green-50 text-status-open text-sm rounded-lg p-3">Info saved.</div>
    @endif

    @if ($editing)
        <form wire:submit="save" class="bg-white rounded-2xl shadow-sm p-5 space-y-4">
            <div>
                <label for="address" class="block text-sm font-medium text-gray-700 mb-1">Address</label>
                <textarea id="address" wire:model="address" maxlength="255" rows="2" class="w-full rounded-lg border-gray-300 px-4 py-2"></textarea>
                @error('address') <p class="mt-1 text-sm text-status-full">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="maps_url" class="block text-sm font-medium text-gray-700 mb-1">Map link (optional)</label>
                <input type="url" id="maps_url" wire:model="maps_url" maxlength="500" placeholder="https://maps.app.goo.gl/..." class="w-full min-h-[48px] rounded-lg border-gray-300 px-4">
                <p class="mt-1 text-xs text-gray-500">In Google Maps: find the gym → Share → Copy link. If empty, the button searches for the address.</p>
                @error('maps_url') <p class="mt-1 text-sm text-status-full">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">Phone</label>
                <input type="tel" id="phone" wire:model="phone" maxlength="30" class="w-full min-h-[48px] rounded-lg border-gray-300 px-4">
                @error('phone') <p class="mt-1 text-sm text-status-full">{{ $message }}</p> @enderror
            </div>

            <div class="flex gap-2">
                <button type="button" wire:click="cancel" class="flex-1 min-h-[48px] rounded-lg border border-gray-300 font-medium">Cancel</button>
                <button type="submit" wire:loading.attr="disabled" class="flex-1 min-h-[48px] rounded-lg bg-brand text-white font-medium">Save</button>
            </div>
        </form>
    @else
        <div class="bg-white rounded-2xl shadow-sm p-5 space-y-4">
            @if ($info->isEmpty())
                <p class="text-sm text-gray-500">No gym info yet.</p>
            @endif

            @if (filled($info->address))
                <div>
                    <p class="text-xs font-medium uppercase text-gray-400">Address</p>
                    <p class="mt-1 text-gray-800 whitespace-pre-line break-words">{{ $info->address }}</p>
                </div>
            @endif

            @if ($info->mapsLink())
                <a href="{{ $info->mapsLink() }}" target="_blank" rel="noopener"
                   class="flex items-center justify-center w-full min-h-[48px] rounded-lg bg-brand text-white font-medium">
                    Open in Maps
                </a>
            @endif

            @if ($info->phoneLink())
                <div>
                    <p class="text-xs font-medium uppercase text-gray-400">Phone</p>
                    <a href="{{ $info->phoneLink() }}" class="mt-1 inline-block text-lg font-medium text-brand">{{ $info->phone }}</a>
                </div>
            @endif
        </div>

        @if (auth()->user()->is_admin)
            <button wire:click="edit" class="w-full min-h-[48px] rounded-lg border border-gray-300 bg-white font-medium">
                Edit Info
            </button>
        @endif
    @endif
</div>
