<?php

namespace Hibira\Filament;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Throwable;

/**
 * Finds calendar widgets and tells them when their events change.
 *
 * Works with the widgets of saade/filament-fullcalendar and guava/calendar
 * without depending on either, and with any Livewire component that defines
 * getHibiraCalendarModels(). Changes are collected while a request or queued
 * job runs and sent once at its end, on one channel per panel.
 */
class LiveCalendar
{
    public const EVENT = 'hibira-calendar-changed';

    /** saade/filament-fullcalendar 3.x widgets. */
    public const SAADE = 'Saade\\FilamentFullCalendar\\Widgets\\FullCalendarWidget';

    /** guava/calendar 2.x and later: widgets and pages use this contract. */
    public const GUAVA = 'Guava\\Calendar\\Contracts\\HasCalendar';

    /** guava/calendar 1.x widgets. */
    public const GUAVA_V1 = 'Guava\\Calendar\\Widgets\\CalendarWidget';

    /** @var array<class-string, array<string, true>> model => panel IDs */
    protected array $models = [];

    /** @var array<string, array{models: array<string, true>, by: array{id: string, name: string}|null}> */
    protected array $pending = [];

    protected bool $flushes = false;

    /** @param  iterable<class-string>  $models */
    public function watch(string $panelId, iterable $models): void
    {
        foreach ($models as $model) {
            if (! isset($this->models[$model])) {
                Event::listen(
                    ["eloquent.saved: {$model}", "eloquent.deleted: {$model}", "eloquent.restored: {$model}"],
                    fn () => $this->touch($model),
                );
            }

            $this->models[$model][$panelId] = true;
        }

        if (! $this->flushes) {
            $this->flushes = true;
            app()->terminating(fn () => $this->flush());
            Event::listen([JobProcessed::class, JobFailed::class], fn () => $this->flush());
        }
    }

    /** @return list<class-string> */
    public function models(): array
    {
        return array_keys($this->models);
    }

    /** Whether the component is a calendar this plugin knows. */
    public static function isCalendar(?object $component): bool
    {
        if ($component === null) {
            return false;
        }

        return method_exists($component, 'getHibiraCalendarModels')
            || $component instanceof (self::SAADE)
            || $component instanceof (self::GUAVA)
            || $component instanceof (self::GUAVA_V1);
    }

    /**
     * The models of the calendar's events, or an empty list when they can't
     * be told; such a calendar refreshes when any watched model changes.
     *
     * @return list<class-string<Model>>
     */
    public static function modelsFor(object $component): array
    {
        try {
            $models = match (true) {
                method_exists($component, 'getHibiraCalendarModels') => $component->getHibiraCalendarModels(),
                // saade widgets name their model in a public $model.
                method_exists($component, 'getModel') => [$component->getModel()],
                default => [],
            };
        } catch (Throwable) {
            return [];
        }

        $models = array_map(fn ($model) => $model instanceof Model ? $model::class : $model, (array) $models);

        return array_values(array_filter(
            $models,
            fn ($model): bool => is_string($model) && is_subclass_of($model, Model::class),
        ));
    }

    /** The Livewire method that reloads the calendar's events, if it has one. */
    public static function refreshMethod(object $component): ?string
    {
        return method_exists($component, 'refreshRecords') ? 'refreshRecords' : null;
    }

    /** Laravel channel name (without the private- prefix) told when a panel's calendars change. */
    public static function channel(string $panelId): string
    {
        return "hibira.{$panelId}.calendars";
    }

    /** Short name of a model, the same in PHP and in the browser. */
    public static function modelKey(string $model): string
    {
        return substr(sha1($model), 0, 12);
    }

    /** Marks a model's calendars as changed. They are told when the request or job ends. */
    public function touch(string $model): void
    {
        $by = static::currentUser();

        foreach (array_keys($this->models[$model] ?? []) as $panelId) {
            $channel = 'private-'.static::channel($panelId);
            $this->pending[$channel]['models'][static::modelKey($model)] = true;

            // Changes by more than one person in one go are nobody's.
            $this->pending[$channel]['by'] = array_key_exists('by', $this->pending[$channel])
                && $this->pending[$channel]['by'] !== $by ? null : $by;
        }
    }

    /** Tells the calendars marked as changed so far. */
    public function flush(): void
    {
        $pending = $this->pending;
        $this->pending = [];

        foreach ($pending as $channel => $change) {
            try {
                app('hibira')->trigger($channel, static::EVENT, [
                    'models' => array_keys($change['models']),
                    'by' => $change['by'] ?? null,
                ]);
            } catch (Throwable $e) {
                Log::warning('Hibira live calendar: '.$e->getMessage());
            }
        }
    }

    /** @return array{id: string, name: string}|null */
    protected static function currentUser(): ?array
    {
        try {
            $user = Filament::auth()->user();
        } catch (Throwable) {
            return null;
        }

        return $user ? ['id' => (string) $user->getAuthIdentifier(), 'name' => Filament::getUserName($user)] : null;
    }

    /** The markup a calendar component gets, or null for other components. */
    public static function markup(string $panelId, Component $component): ?string
    {
        if (! static::isCalendar($component)) {
            return null;
        }

        $user = Filament::auth()->user();

        if (! $user) {
            return null;
        }

        return view('hibira-filament::live-calendar', [
            'panel' => $panelId,
            'channel' => static::channel($panelId),
            'me' => Presence::member($panelId, $user) ?: [
                'id' => $user->getAuthIdentifier(),
                'name' => Filament::getUserName($user),
                'avatar' => Filament::getUserAvatarUrl($user),
            ],
            'models' => array_map(static::modelKey(...), static::modelsFor($component)),
            'refresh' => static::refreshMethod($component),
            'messages' => [
                'moving' => __('hibira-filament::calendar.moving', ['name' => '__NAME__']),
                'moved' => __('hibira-filament::calendar.moved', ['name' => '__NAME__', 'event' => '__EVENT__']),
                'resized' => __('hibira-filament::calendar.resized', ['name' => '__NAME__', 'event' => '__EVENT__']),
            ],
        ])->render();
    }
}
