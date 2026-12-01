<?php

namespace Hibira\Filament;

use Hibira\Laravel\Events\WebhookReceived;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Stores when each user last had the panel open, from the member_removed
 * webhook Hibira sends when a user's last tab leaves the online channel.
 */
class OnlineUsers
{
    /** @param  class-string|null  $userModel */
    public static function recordLastSeen(string $panelId, ?string $userModel, string $column): void
    {
        $key = 'hibira-filament.last-seen.'.$panelId;

        if ($userModel === null || app()->bound($key)) {
            return;
        }

        app()->instance($key, true);
        $channel = 'presence-'.Presence::onlineChannel($panelId);

        Event::listen(WebhookReceived::class, function (WebhookReceived $webhook) use ($channel, $userModel, $column) {
            if ($webhook->name !== 'member_removed' || $webhook->channel !== $channel || $webhook->userId() === null) {
                return;
            }

            static::touch($userModel, $webhook->userId(), $column, $webhook->timeMs);
        });
    }

    /** @param  class-string  $userModel */
    public static function touch(string $userModel, string $userId, string $column, int $timeMs): void
    {
        try {
            /** @var Model $model */
            $model = new $userModel;

            // A plain query, so no model events or updated_at change.
            $model->newQuery()
                ->whereKey($userId)
                ->toBase()
                ->update([$column => $model->fromDateTime(now()->setTimestamp(intdiv($timeMs, 1000)))]);
        } catch (Throwable $e) {
            Log::warning('Hibira last seen: '.$e->getMessage());
        }
    }
}
