<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Admin\Announcements;
use App\Livewire\Admin\GymClosures;
use App\Livewire\Trainings\Show;
use App\Models\PushSubscription;
use App\Models\Training;
use App\Models\User;
use App\Services\PushNotifier;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;
use Mockery;
use Tests\TestCase;

final class PushNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc123';

    /**
     * @return array<string, mixed>
     */
    private function subscriptionPayload(string $endpoint = self::ENDPOINT): array
    {
        return [
            'endpoint' => $endpoint,
            'keys' => ['p256dh' => 'BPublicKeyExample', 'auth' => 'AuthSecret'],
            'contentEncoding' => 'aes128gcm',
        ];
    }

    private function member(array $attributes = []): User
    {
        return User::factory()->create(['must_change_password' => false] + $attributes);
    }

    private function trainingOwnedBy(User $owner, int $daysAhead = 1): Training
    {
        $date = CarbonImmutable::now()->addDays($daysAhead)->toDateString();

        $training = Training::factory()->create([
            'owner_id' => $owner->id,
            'date' => $date,
            'start_time' => LocalTime::toUtc($date, '18:00'),
            'end_time' => LocalTime::toUtc($date, '19:00'),
            'max_participants' => 5,
        ]);
        $training->trainingParticipants()->create(['user_id' => $owner->id, 'joined_at' => now()]);

        return $training;
    }

    /**
     * @param  list<int>  $expected
     */
    private static function sameIds(iterable $actual, array $expected): bool
    {
        $ids = Collection::make($actual)->map(fn ($id): int => (int) $id)->sort()->values()->all();
        sort($expected);

        return $ids === $expected;
    }

    // --- Subscribing -------------------------------------------------------

    public function test_a_member_turns_notifications_on_and_off(): void
    {
        $user = $this->member();

        $this->actingAs($user)->postJson('/push/subscriptions', $this->subscriptionPayload())->assertNoContent();

        $this->assertDatabaseHas('push_subscriptions', [
            'user_id' => $user->id,
            'endpoint' => self::ENDPOINT,
            'public_key' => 'BPublicKeyExample',
            'auth_token' => 'AuthSecret',
        ]);

        $this->actingAs($user)->postJson('/push/subscriptions/delete', ['endpoint' => self::ENDPOINT])->assertNoContent();

        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_the_same_device_moves_to_whoever_logs_in_next(): void
    {
        $first = $this->member();
        $second = $this->member();

        $this->actingAs($first)->postJson('/push/subscriptions', $this->subscriptionPayload())->assertNoContent();
        $this->actingAs($second)->postJson('/push/subscriptions', $this->subscriptionPayload())->assertNoContent();

        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->assertDatabaseHas('push_subscriptions', ['user_id' => $second->id]);
    }

    public function test_only_known_push_services_are_accepted(): void
    {
        $user = $this->member();

        foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://evil.example/x', 'https://fcm.googleapis.com.evil.example/x'] as $endpoint) {
            $this->actingAs($user)->postJson('/push/subscriptions', $this->subscriptionPayload($endpoint))->assertStatus(422);
        }

        foreach (['https://web.push.apple.com/abc', 'https://updates.push.services.mozilla.com/wpush/v2/abc', 'https://wns2-db5p.notify.windows.com/w/?token=abc'] as $endpoint) {
            $this->actingAs($user)->postJson('/push/subscriptions', $this->subscriptionPayload($endpoint))->assertNoContent();
        }

        $this->assertDatabaseCount('push_subscriptions', 3);
    }

    public function test_a_member_cannot_remove_someone_elses_device(): void
    {
        $owner = $this->member();
        PushSubscription::query()->create([
            'user_id' => $owner->id, 'endpoint' => self::ENDPOINT, 'public_key' => 'k', 'auth_token' => 'a',
        ]);

        $this->actingAs($this->member())->postJson('/push/subscriptions/delete', ['endpoint' => self::ENDPOINT])->assertNoContent();

        $this->assertDatabaseCount('push_subscriptions', 1);
    }

    public function test_guests_cannot_subscribe(): void
    {
        $this->postJson('/push/subscriptions', $this->subscriptionPayload())->assertUnauthorized();
    }

    public function test_pages_carry_the_public_key_and_the_install_and_notification_controls(): void
    {
        config(['webpush.public_key' => 'BTestPublicKey']);
        $user = $this->member();

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('<meta name="vapid-public-key" content="BTestPublicKey">', false)
            ->assertSee('App on Your Phone')
            ->assertSee('Install App')
            ->assertSee('Add to Home Screen')
            ->assertSee('Turn On Notifications');

        $this->actingAs($user)->get('/')->assertOk()->assertSee('Show me how');
    }

    // --- What triggers a notification --------------------------------------

    public function test_a_new_announcement_notifies_every_other_active_member(): void
    {
        $admin = User::factory()->admin()->create();
        $member = $this->member();
        $other = $this->member();
        $this->member(['is_active' => false]);

        $this->mock(PushNotifier::class)
            ->shouldReceive('notifyUsers')->once()
            ->withArgs(fn ($ids, $title, $body, $url): bool => self::sameIds($ids, [$member->id, $other->id])
                && $title === 'New announcement' && $body === 'Fees on Monday' && $url === '/');

        Livewire::actingAs($admin)->test(Announcements::class)->set('body', ' Fees on Monday ')->call('save');
    }

    public function test_cancelling_a_training_notifies_its_participants_but_not_the_owner(): void
    {
        $owner = $this->member();
        $joiner = $this->member();
        $this->member(); // not in the training
        $training = $this->trainingOwnedBy($owner);
        $training->trainingParticipants()->create(['user_id' => $joiner->id, 'joined_at' => now()]);

        $this->mock(PushNotifier::class)
            ->shouldReceive('notifyUsers')->once()
            ->withArgs(fn ($ids, $title, $body, $url): bool => self::sameIds($ids, [$joiner->id])
                && $title === 'Training cancelled'
                && str_contains($body, '18:00–19:00 was cancelled.')
                && $url === "/trainings/{$training->id}");

        Livewire::actingAs($owner)->test(Show::class, ['training' => $training])
            ->call('confirmCancel')
            ->call('cancel');
    }

    public function test_a_gym_closure_notifies_each_affected_member_once(): void
    {
        $admin = User::factory()->admin()->create();
        $alice = $this->member();
        $bob = $this->member();
        $date = CarbonImmutable::now()->addDay()->toDateString();

        // Alice owns one training; Bob is in two.
        $first = $this->trainingOwnedBy($alice);
        $first->trainingParticipants()->create(['user_id' => $bob->id, 'joined_at' => now()]);
        $second = Training::factory()->create([
            'owner_id' => $bob->id,
            'date' => $date,
            'start_time' => LocalTime::toUtc($date, '20:00'),
            'end_time' => LocalTime::toUtc($date, '21:00'),
            'max_participants' => 5,
        ]);
        $second->trainingParticipants()->create(['user_id' => $bob->id, 'joined_at' => now()]);

        $calls = [];
        $this->mock(PushNotifier::class)
            ->shouldReceive('notifyUsers')->twice()
            ->andReturnUsing(function ($ids, $title, $body) use (&$calls): void {
                $calls[$body] = Collection::make($ids)->all();
            });

        Livewire::actingAs($admin)->test(GymClosures::class)
            ->set('starts_at_date', $date)
            ->set('starts_at_time', '00:00')
            ->set('ends_at_date', $date)
            ->set('ends_at_time', '23:59')
            ->set('reason', 'maintenance')
            ->call('prepareConfirmation')
            ->call('createClosure')
            ->assertSet('lastCancelledCount', 2);

        $this->assertSame([$bob->id], $calls['2 of your trainings were cancelled.']);
        $single = array_values(array_filter(array_keys($calls), fn ($b) => str_starts_with($b, 'Your training on ')));
        $this->assertCount(1, $single);
        $this->assertSame([$alice->id], $calls[$single[0]]);
    }

    // --- Delivery ------------------------------------------------------------

    public function test_nothing_is_scheduled_without_server_keys(): void
    {
        config(['webpush.public_key' => null, 'webpush.private_key' => null]);
        $notifier = new PushNotifier;

        $this->assertFalse($notifier->isConfigured());
        $notifier->notifyUsers([1], 'T', 'B'); // must not throw
    }

    public function test_delivery_skips_disabled_users_and_drops_expired_devices(): void
    {
        $active = $this->member();
        $disabled = $this->member(['is_active' => false]);
        $gone = 'https://fcm.googleapis.com/fcm/send/gone';
        $live = 'https://fcm.googleapis.com/fcm/send/live';

        foreach ([[$active, $gone], [$active, $live], [$disabled, 'https://fcm.googleapis.com/fcm/send/off']] as [$user, $endpoint]) {
            PushSubscription::query()->create([
                'user_id' => $user->id, 'endpoint' => $endpoint, 'public_key' => 'k', 'auth_token' => 'a',
            ]);
        }

        $queued = [];
        $webPush = Mockery::mock(WebPush::class);
        $webPush->shouldReceive('queueNotification')->andReturnUsing(function ($subscription, $payload) use (&$queued): void {
            $queued[] = [$subscription->getEndpoint(), json_decode($payload, true)];
        });
        $webPush->shouldReceive('flush')->andReturnUsing(function () use ($gone, $live): \Generator {
            yield new MessageSentReport(new Request('POST', $gone), new Response(410), false, 'Gone');
            yield new MessageSentReport(new Request('POST', $live), new Response(201), true);
        });

        $notifier = new class($webPush) extends PushNotifier
        {
            public function __construct(private readonly WebPush $fake) {}

            protected function webPush(): WebPush
            {
                return $this->fake;
            }
        };

        $notifier->deliver([$active->id, $disabled->id], 'Training cancelled', 'Tue · 18:00 was cancelled.', '/trainings/5');

        $this->assertEqualsCanonicalizing([$gone, $live], array_column($queued, 0));
        $this->assertSame(['title' => 'Training cancelled', 'body' => 'Tue · 18:00 was cancelled.', 'url' => '/trainings/5'], $queued[0][1]);
        $this->assertDatabaseMissing('push_subscriptions', ['endpoint' => $gone]);
        $this->assertDatabaseHas('push_subscriptions', ['endpoint' => $live]);
    }
}
