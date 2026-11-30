<div class="max-w-md mx-auto px-4 pt-4 pb-8 space-y-4">
    <h1 class="text-xl font-semibold">Profile</h1>

    <div class="bg-white rounded-2xl shadow-sm p-4">
        <p class="font-medium">{{ auth()->user()->name }}</p>
        <p class="text-sm text-gray-500">{{ auth()->user()->username }}</p>
    </div>

    <form wire:submit="savePhone" class="bg-white rounded-2xl shadow-sm p-4 space-y-3">
        <div>
            <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">Phone (optional)</label>
            <input
                type="tel"
                id="phone"
                wire:model="phone"
                autocomplete="tel"
                inputmode="tel"
                placeholder="+359 888 123 456"
                class="w-full min-h-[48px] rounded-lg border-gray-300 px-4"
            >
            <p class="mt-1 text-xs text-gray-500">Everyone in the gym can see it, so they can call you.</p>
            @error('phone') <p class="mt-1 text-sm text-status-full">{{ $message }}</p> @enderror
            @if ($phoneSaved)
                <p class="mt-1 text-sm text-status-open">Saved.</p>
            @endif
        </div>
        <button type="submit" wire:loading.attr="disabled" class="w-full min-h-[44px] rounded-lg border border-gray-300 text-sm font-medium">
            Save Phone
        </button>
    </form>

    {{-- Install + notifications. Browser-only state, driven by Alpine
         (resources/js/app.js); wire:ignore keeps Livewire re-renders
         (e.g. Save Phone) from resetting it. --}}
    <div id="app" wire:ignore class="bg-white rounded-2xl shadow-sm p-4 space-y-4 scroll-mt-4">
        <h2 class="font-medium">App on Your Phone</h2>

        <div x-data class="space-y-2">
            <p class="text-sm font-medium text-gray-700">Home screen icon</p>

            <template x-if="$store.pwa.installed">
                <p class="text-sm text-status-open">Installed. You're using the app.</p>
            </template>

            <template x-if="! $store.pwa.installed && $store.pwa.canPrompt">
                <div class="space-y-1">
                    <button type="button" x-on:click="$store.pwa.install()"
                            class="w-full min-h-[44px] rounded-lg bg-brand text-white text-sm font-medium">
                        Install App
                    </button>
                    <p class="text-xs text-gray-500">Adds Fight Dojo to your home screen, like a normal app.</p>
                </div>
            </template>

            <template x-if="! $store.pwa.installed && ! $store.pwa.canPrompt && $store.pwa.ios">
                <ol class="text-sm text-gray-700 list-decimal pl-5 space-y-1">
                    <li>Tap the <span class="font-medium">Share</span> button
                        <svg class="inline w-4 h-4 -mt-1 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-label="Share icon"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0-12L8 7m4-4 4 4M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7"/></svg>
                        at the bottom of Safari.</li>
                    <li>Scroll down and choose <span class="font-medium">Add to Home Screen</span>.</li>
                    <li>Tap <span class="font-medium">Add</span>, then open Fight Dojo from the new icon.</li>
                </ol>
            </template>

            <template x-if="! $store.pwa.installed && ! $store.pwa.canPrompt && ! $store.pwa.ios">
                <p class="text-sm text-gray-700">
                    Open your browser menu (<span class="font-medium">⋮</span>) and choose
                    <span class="font-medium">Install app</span> or <span class="font-medium">Add to Home screen</span>.
                </p>
            </template>
        </div>

        <div x-data="pushToggle" class="space-y-2 pt-4 border-t border-gray-100">
            <p class="text-sm font-medium text-gray-700">Notifications</p>

            <p x-show="state === 'loading'" class="text-sm text-gray-500">Checking…</p>
            <p x-show="state === 'unavailable'" x-cloak class="text-sm text-gray-500">Notifications aren't set up yet.</p>
            <p x-show="state === 'unsupported'" x-cloak class="text-sm text-gray-500">This browser doesn't support notifications.</p>
            <p x-show="state === 'ios-install'" x-cloak class="text-sm text-gray-700">
                On iPhone, notifications work only in the installed app (iOS 16.4 or newer).
                Add it to your Home Screen first, open it from the icon, then come back here.
            </p>
            <p x-show="state === 'denied'" x-cloak class="text-sm text-gray-700">
                Notifications are blocked. Allow them for this site in your phone or browser settings, then reload.
            </p>

            <div x-show="state === 'off'" x-cloak class="space-y-1">
                <button type="button" x-on:click="enable()" x-bind:disabled="busy"
                        class="w-full min-h-[44px] rounded-lg bg-brand text-white text-sm font-medium disabled:opacity-60">
                    Turn On Notifications
                </button>
                <p class="text-xs text-gray-500">Get a notice for new announcements and cancelled trainings.</p>
            </div>

            <div x-show="state === 'on'" x-cloak class="space-y-2">
                <p class="text-sm text-status-open">Notifications are on for this device.</p>
                <button type="button" x-on:click="disable()" x-bind:disabled="busy"
                        class="w-full min-h-[44px] rounded-lg border border-gray-300 text-sm font-medium disabled:opacity-60">
                    Turn Off
                </button>
            </div>

            <p x-show="error" x-text="error" x-cloak class="text-sm text-status-full"></p>
        </div>
    </div>

    <div class="bg-white rounded-2xl shadow-sm divide-y divide-gray-100">
        <a href="{{ route('password.change') }}" wire:navigate class="block px-4 py-4 text-sm font-medium">
            Change Password
        </a>

        @can('viewAny', App\Models\User::class)
            <a href="{{ route('admin.users.index') }}" wire:navigate class="block px-4 py-4 text-sm font-medium">
                User Management
            </a>
        @endcan

        @can('viewAny', App\Models\GymClosure::class)
            <a href="{{ route('admin.recurring.index') }}" wire:navigate class="block px-4 py-4 text-sm font-medium">
                Regular Trainings
            </a>
            <a href="{{ route('admin.announcements.index') }}" wire:navigate class="block px-4 py-4 text-sm font-medium">
                Announcements
            </a>
            <a href="{{ route('admin.closures.index') }}" wire:navigate class="block px-4 py-4 text-sm font-medium">
                Gym Closures
            </a>
        @endcan

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="w-full text-left px-4 py-4 text-sm font-medium text-status-full">
                Log Out
            </button>
        </form>
    </div>
</div>
