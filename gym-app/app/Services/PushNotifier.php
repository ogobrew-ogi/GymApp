<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PushSubscription;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Sends Web Push notifications to users' devices.
 *
 * notifyUsers() only schedules the delivery: it runs after the response
 * has been sent, so tapping "Cancel" or "Post" never waits on Google's
 * or Apple's push servers. A failed delivery is logged and never breaks
 * the action that triggered it.
 *
 * Not final so tests can replace it with a mock.
 */
class PushNotifier
{
    public function isConfigured(): bool
    {
        return filled(config('webpush.public_key')) && filled(config('webpush.private_key'));
    }

    /**
     * Endpoint hosts we deliver to. Anything else is refused at subscribe
     * time (see PushSubscriptionController).
     */
    public function isAllowedEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);

        if (($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host'])) {
            return false;
        }

        $host = strtolower($parts['host']);

        foreach (config('webpush.allowed_hosts', []) as $allowed) {
            $allowed = strtolower((string) $allowed);

            if (str_starts_with($allowed, '.') ? str_ends_with($host, $allowed) : $host === $allowed) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  iterable<int>  $userIds
     */
    public function notifyUsers(iterable $userIds, string $title, string $body, string $url = '/'): void
    {
        $ids = collect($userIds)->map(fn ($id): int => (int) $id)->unique()->values()->all();

        if ($ids === [] || ! $this->isConfigured()) {
            return;
        }

        app()->terminating(fn () => $this->deliver($ids, $title, $body, $url));
    }

    /**
     * Sends right away. Active users only; devices the push service
     * reports as gone are removed.
     *
     * @param  list<int>  $userIds
     */
    public function deliver(array $userIds, string $title, string $body, string $url = '/'): void
    {
        try {
            $subscriptions = PushSubscription::query()
                ->whereIn('user_id', $userIds)
                ->whereHas('user', fn ($q) => $q->where('is_active', true))
                ->get();

            if ($subscriptions->isEmpty()) {
                return;
            }

            $payload = json_encode([
                'title' => Str::limit($title, 60),
                'body' => Str::limit($body, 200),
                'url' => $url,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $webPush = $this->webPush();

            foreach ($subscriptions as $subscription) {
                $webPush->queueNotification(Subscription::create([
                    'endpoint' => $subscription->endpoint,
                    'publicKey' => $subscription->public_key,
                    'authToken' => $subscription->auth_token,
                    'contentEncoding' => $subscription->content_encoding,
                ]), $payload);
            }

            foreach ($webPush->flush() as $report) {
                if ($report->isSuccess()) {
                    continue;
                }

                if ($report->isSubscriptionExpired()) {
                    PushSubscription::query()->where('endpoint', $report->getEndpoint())->delete();

                    continue;
                }

                Log::warning('Push delivery failed.', [
                    'host' => parse_url($report->getEndpoint(), PHP_URL_HOST),
                    'reason' => $report->getReason(),
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('Push delivery crashed.', ['error' => $e->getMessage()]);
        }
    }

    protected function webPush(): WebPush
    {
        return new WebPush(
            [
                'VAPID' => [
                    'subject' => (string) config('webpush.subject'),
                    'publicKey' => (string) config('webpush.public_key'),
                    'privateKey' => (string) config('webpush.private_key'),
                ],
            ],
            // Keep it for a day if the phone is offline; drop it after.
            ['TTL' => 86400, 'urgency' => 'normal'],
        );
    }
}
