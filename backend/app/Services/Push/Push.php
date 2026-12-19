<?php

namespace App\Services\Push;

use App\Jobs\SendPushMessages;
use App\Models\PushToken;
use App\Models\User;

/**
 * Sends phone notifications to the passenger or the driver app through the
 * Expo push service. Sending happens on the queue, so a slow push service
 * never slows down booking or bidding.
 */
class Push
{
    /** Android notification channels; the apps create the same ids. */
    public const CHANNEL_REQUESTS = 'ride_requests'; // loud: a new ride for a driver

    public const CHANNEL_UPDATES = 'ride_updates';   // the ride moved on

    public const CHANNEL_SCHEDULED = 'scheduled';    // quiet: booked rides far ahead

    public const CHANNEL_ACCOUNT = 'account';        // approval, warnings

    /**
     * @param  iterable<User|null>  $users
     * @param  array{title: string, body: string, data?: array, channel?: string, ttl?: int}  $message
     */
    public function send(iterable $users, string $app, array $message): int
    {
        if (! config('services.expo_push.enabled')) {
            return 0;
        }

        $ids = collect($users)->filter()->map(fn (User $u) => $u->id)->unique()->values();
        if ($ids->isEmpty()) {
            return 0;
        }

        $tokens = PushToken::whereIn('user_id', $ids)->where('app', $app)->pluck('token');
        if ($tokens->isEmpty()) {
            return 0;
        }

        $channel = $message['channel'] ?? self::CHANNEL_UPDATES;
        $quiet = $channel === self::CHANNEL_SCHEDULED;

        $messages = $tokens->map(fn (string $token) => array_filter([
            'to' => $token,
            'title' => $message['title'],
            'body' => $message['body'],
            'data' => $message['data'] ?? [],
            'channelId' => $channel,
            // High priority wakes the phone; Android then shows it at once.
            'priority' => $quiet ? 'normal' : 'high',
            'sound' => $quiet ? null : 'default',
            // A ride request is useless after its window: don't deliver it late.
            'ttl' => $message['ttl'] ?? null,
        ], fn ($v) => $v !== null))->values()->all();

        foreach (array_chunk($messages, 100) as $chunk) {
            SendPushMessages::dispatch($chunk);
        }

        return count($messages);
    }

    public function toPassenger(?User $user, array $message): int
    {
        return $this->send([$user], 'passenger', $message);
    }

    public function toDriver(?User $user, array $message): int
    {
        return $this->send([$user], 'driver', $message);
    }
}
