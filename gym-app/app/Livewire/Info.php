<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\GymInfo;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Info tab: the gym's address, a map button and a phone number.
 * Everyone can view it; admins edit it in place.
 */
#[Layout('components.layouts.app')]
final class Info extends Component
{
    public bool $editing = false;

    public bool $saved = false;

    public string $address = '';

    public string $maps_url = '';

    public string $phone = '';

    public function edit(): void
    {
        abort_unless(auth()->user()->is_admin, 403);

        $info = GymInfo::current();
        $this->address = (string) $info->address;
        $this->maps_url = (string) $info->maps_url;
        $this->phone = (string) $info->phone;
        $this->resetValidation();
        $this->saved = false;
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->editing = false;
        $this->resetValidation();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'address' => ['nullable', 'string', 'max:255'],
            'maps_url' => ['nullable', 'url:https', 'max:500'],
            'phone' => ['nullable', 'regex:/^\+?[0-9][0-9 ()\-]{5,28}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'maps_url.url' => 'Paste a full link starting with https://',
            'phone.regex' => 'Use digits, spaces, dashes or brackets, optionally starting with +.',
        ];
    }

    public function save(): void
    {
        abort_unless(auth()->user()->is_admin, 403);

        $this->address = trim($this->address);
        $this->maps_url = trim($this->maps_url);
        $this->phone = trim($this->phone);
        $this->validate();

        GymInfo::current()->update([
            'address' => $this->address !== '' ? $this->address : null,
            'maps_url' => $this->maps_url !== '' ? $this->maps_url : null,
            'phone' => $this->phone !== '' ? $this->phone : null,
        ]);

        $this->editing = false;
        $this->saved = true;
    }

    public function render(): View
    {
        return view('livewire.info', ['info' => GymInfo::current()]);
    }
}
