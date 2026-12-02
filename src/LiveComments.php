<?php

namespace Hibira\Filament;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Throwable;

/**
 * Makes comment threads live: new comments appear for everyone who has the
 * record open, and they see who is typing.
 *
 * Works with kirschbaum-development/commentions and parallax/filament-comments
 * without depending on either. A thread is told when a comment (or a
 * reaction to one) is saved or deleted, once at the end of the request or
 * queued job, naming who did it but never what they wrote.
 */
class LiveComments
{
    public const EVENT = 'hibira-comments-changed';

    /** commentions' thread: the form and its list. */
    public const COMMENTIONS = 'Kirschbaum\\Commentions\\Livewire\\Comments';

    public const COMMENTIONS_MODEL = 'Kirschbaum\\Commentions\\Comment';

    public const COMMENTIONS_REACTION = 'Kirschbaum\\Commentions\\CommentReaction';

    /** parallax/filament-comments' thread, in its slide-over and infolist entry. */
    public const PARALLAX = 'Parallax\\FilamentComments\\Livewire\\CommentsComponent';

    public const PARALLAX_MODEL = 'Parallax\\FilamentComments\\Models\\FilamentComment';

    /** @var array<class-string, array<string, true>> model => panel IDs */
    protected array $models = [];

    /** @var array<string, array{id: string, name: string}|null> channel => who changed it */
    protected array $pending = [];

    protected bool $flushes = false;

    /**
     * Comment models of the installed comment plugins.
     *
     * @return list<class-string<Model>>
     */
    public static function installedModels(): array
    {
        $models = [
            config('commentions.comment.model'),
            self::COMMENTIONS_MODEL,
            self::COMMENTIONS_REACTION,
            config('filament-comments.comment_model'),
            self::PARALLAX_MODEL,
        ];

        return array_values(array_unique(array_filter(
            $models,
            fn ($model): bool => is_string($model) && class_exists($model) && is_subclass_of($model, Model::class),
        )));
    }

    /** @param  iterable<class-string>  $models */
    public function watch(string $panelId, iterable $models): void
    {
        foreach ($models as $model) {
            if (! isset($this->models[$model])) {
                Event::listen(
                    ["eloquent.saved: {$model}", "eloquent.deleted: {$model}", "eloquent.restored: {$model}"],
                    fn (Model $comment) => $this->touch($comment),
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

    /**
     * Whether the component is a comment thread this plugin knows: one of the
     * plugins' own, or one listed in ->liveComments(components: [...]).
     *
     * @param  list<class-string>  $components
     */
    public static function isThread(?object $component, array $components = []): bool
    {
        if ($component === null) {
            return false;
        }

        foreach ([self::COMMENTIONS, self::PARALLAX, ...$components] as $class) {
            if ($component instanceof $class) {
                return static::recordOf($component) !== null;
            }
        }

        return false;
    }

    /** The record a thread's comments are on. */
    public static function recordOf(object $component): ?Model
    {
        try {
            $record = $component->record ?? null;
        } catch (Throwable) {
            return null;
        }

        return $record instanceof Model && $record->getKey() !== null ? $record : null;
    }

    /** Laravel channel name (without the presence- prefix) of a record's comments. */
    public static function channel(string $panelId, string $model, int | string $key): string
    {
        return "hibira.{$panelId}.comments.".substr(sha1($model.'|'.$key), 0, 24);
    }

    /** Marks the thread a comment belongs to as changed. */
    public function touch(Model $comment): void
    {
        try {
            $owner = static::ownerOf($comment);
        } catch (Throwable $e) {
            Log::debug('Hibira live comments: '.$e->getMessage());

            return;
        }

        if ($owner === null) {
            return;
        }

        [$model, $key] = $owner;
        $by = static::currentUser();

        foreach (array_keys($this->models[$comment::class] ?? []) as $panelId) {
            $channel = 'presence-'.static::channel($panelId, $model, $key);

            // Changes by more than one person in one go are nobody's.
            $this->pending[$channel] = array_key_exists($channel, $this->pending) && $this->pending[$channel] !== $by ? null : $by;
        }
    }

    /**
     * The class and key of the record a comment is on: the commentable or
     * subject morph of a comment, or the comment of a reaction.
     *
     * @return array{0: class-string, 1: int|string}|null
     */
    public static function ownerOf(Model $comment): ?array
    {
        foreach (['commentable', 'subject'] as $morph) {
            $type = $comment->getAttribute("{$morph}_type");
            $id = $comment->getAttribute("{$morph}_id");

            if (filled($type) && filled($id)) {
                return [Relation::getMorphedModel($type) ?? $type, $id];
            }
        }

        if (filled($comment->getAttribute('comment_id')) && method_exists($comment, 'comment')) {
            $parent = $comment->comment()->withoutGlobalScopes()->first();

            return $parent instanceof Model ? static::ownerOf($parent) : null;
        }

        return null;
    }

    /** Tells the threads marked as changed so far. */
    public function flush(): void
    {
        $pending = $this->pending;
        $this->pending = [];

        foreach ($pending as $channel => $by) {
            try {
                app('hibira')->trigger($channel, static::EVENT, ['by' => $by]);
            } catch (Throwable $e) {
                Log::warning('Hibira live comments: '.$e->getMessage());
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

    /**
     * The markup a comment thread gets, or null for other components.
     *
     * @param  list<class-string>  $components
     */
    public static function markup(string $panelId, Component $component, array $components = []): ?string
    {
        if (! static::isThread($component, $components)) {
            return null;
        }

        // commentions renders its list as a child of the form; the form's
        // markup serves both.
        if (is_a($component, 'Kirschbaum\\Commentions\\Livewire\\CommentList')) {
            return null;
        }

        $user = Filament::auth()->user();

        if (! $user) {
            return null;
        }

        $record = static::recordOf($component);

        return view('hibira-filament::live-comments', [
            'channel' => static::channel($panelId, $record::class, $record->getKey()),
            'me' => Presence::member($panelId, $user) ?: [
                'id' => $user->getAuthIdentifier(),
                'name' => Filament::getUserName($user),
                'avatar' => Filament::getUserAvatarUrl($user),
            ],
            // commentions' list and form refresh on its own event.
            'event' => $component instanceof (self::COMMENTIONS) ? 'commentions:refresh' : null,
            'messages' => [
                'typing' => __('hibira-filament::comments.typing', ['name' => '__NAME__']),
                'typing_two' => __('hibira-filament::comments.typing_two', ['name' => '__NAME__', 'other' => '__OTHER__']),
                'typing_many' => __('hibira-filament::comments.typing_many', ['count' => '__COUNT__']),
            ],
        ])->render();
    }
}
