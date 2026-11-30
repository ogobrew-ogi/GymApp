<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Info;
use App\Models\GymInfo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class InfoTest extends TestCase
{
    use RefreshDatabase;

    public function test_info_tab_starts_empty_and_is_in_the_nav(): void
    {
        $member = User::factory()->create(['must_change_password' => false]);

        $this->actingAs($member)->get(route('info'))
            ->assertOk()
            ->assertSee('No gym info yet.')
            ->assertSee('href="'.route('info').'"', false)
            ->assertDontSee('Edit Info');
    }

    public function test_admin_fills_in_the_info_and_everyone_sees_it(): void
    {
        $admin = User::factory()->admin()->create(['must_change_password' => false]);
        $member = User::factory()->create(['must_change_password' => false]);

        Livewire::actingAs($admin)->test(Info::class)
            ->call('edit')
            ->set('address', ' ul. Vitosha 1, Sofia ')
            ->set('phone', '+359 888 123 456')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('editing', false);

        $info = GymInfo::current();
        $this->assertSame('ul. Vitosha 1, Sofia', $info->address);
        $this->assertNull($info->maps_url);

        $this->actingAs($member)->get(route('info'))
            ->assertSee('ul. Vitosha 1, Sofia')
            ->assertSee('Open in Maps')
            ->assertSee('https://www.google.com/maps/search/?api=1&amp;query=ul.%20Vitosha%201%2C%20Sofia', false)
            ->assertSee('tel:+359888123456', false);
    }

    public function test_admin_map_link_is_used_and_must_be_https(): void
    {
        $admin = User::factory()->admin()->create(['must_change_password' => false]);

        Livewire::actingAs($admin)->test(Info::class)
            ->call('edit')
            ->set('maps_url', 'not a link')
            ->call('save')
            ->assertHasErrors('maps_url')
            ->set('maps_url', 'https://maps.app.goo.gl/abc123')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('https://maps.app.goo.gl/abc123', GymInfo::current()->mapsLink());
    }

    public function test_members_cannot_edit(): void
    {
        $member = User::factory()->create(['must_change_password' => false]);

        Livewire::actingAs($member)->test(Info::class)->call('edit')->assertForbidden();
        Livewire::actingAs($member)->test(Info::class)->set('address', 'Hacked')->call('save')->assertForbidden();

        $this->assertNull(GymInfo::current()->address);
    }
}
