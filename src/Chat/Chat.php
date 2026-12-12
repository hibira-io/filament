<?php

namespace Hibira\Filament\Chat;

use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Panel chat on Hibira's Chat API.
 *
 * Each panel user signs in to Hibira as "<panel>.<user key>", so users of
 * two panels (or of the rest of the app) never share a chat identity, and
 * conversation IDs start with the panel ID too.
 *
 * With HIBIRA_CHAT_DRIVER=local (hibira-io/laravel 0.9+) conversations live
 * in the app's own database instead (LocalChat): chat IDs are the user keys
 * that LocalChat uses, conversation IDs are ULIDs tagged with the panel in
 * their metadata, and Hibira only carries hints.
 */
class Chat
{
    public function __construct(
        protected Panel $panel,
        protected ChatApi $api,
    ) {}

    public static function forPanel(Panel $panel): static
    {
        return new static($panel, app(ChatApi::class));
    }

    public function api(): ChatApi
    {
        return $this->api;
    }

    /** The customer-managed chat service, when the app runs HIBIRA_CHAT_DRIVER=local. */
    public function local(): ?object
    {
        $class = 'Hibira\\Laravel\\Chat\\Local\\LocalChat';
        $provider = 'Hibira\\Laravel\\HibiraServiceProvider';

        if (! class_exists($class) || ! method_exists($provider, 'localChatEnabled') || ! $provider::localChatEnabled(app())) {
            return null;
        }

        return app($class);
    }

    /** LocalChat's view of a panel user (local driver only). */
    public function actor(Authenticatable $user): object
    {
        return $this->local()->actor($user);
    }

    public function userId(Authenticatable $user): string
    {
        if ($local = $this->local()) {
            return $local->actor($user)->id;
        }

        return $this->panel->getId().'.'.$user->getAuthIdentifier();
    }

    /** The private channel that carries a user's conversation hints (local driver). */
    public function userChannel(Authenticatable $user): ?string
    {
        $local = $this->local();

        return $local ? $local->userChannel($local->actor($user)->id) : null;
    }

    /** The panel user behind a chat user ID, if they may still use the panel. */
    public function user(string $chatUserId): ?Authenticatable
    {
        if ($this->local()) {
            $user = $this->provider()->retrieveById($chatUserId);

            return $user && $this->canChat($user) ? $user : null;
        }

        $prefix = $this->panel->getId().'.';

        if (! str_starts_with($chatUserId, $prefix)) {
            return null;
        }

        $user = $this->provider()->retrieveById(substr($chatUserId, strlen($prefix)));

        return $user && $this->canChat($user) ? $user : null;
    }

    public function canChat(Authenticatable $user): bool
    {
        return $user instanceof FilamentUser ? $user->canAccessPanel($this->panel) : app()->isLocal();
    }

    public function name(Authenticatable $user): string
    {
        return Filament::getUserName($user);
    }

    public function owns(string $conversationId): bool
    {
        if ($this->local()) {
            // ULIDs; LocalChat itself refuses anyone who isn't a member.
            return $conversationId !== '';
        }

        return str_starts_with($conversationId, $this->panel->getId().'.');
    }

    /** Conversation ID of the one-to-one chat between two users. */
    public function directId(string $a, string $b): string
    {
        $ids = [$a, $b];
        sort($ids, SORT_STRING);

        return $this->panel->getId().'.dm.'.substr(sha1(implode("\n", $ids)), 0, 32);
    }

    public function groupId(): string
    {
        return $this->panel->getId().'.group.'.Str::lower((string) Str::ulid());
    }

    /**
     * The user's conversations in this panel, as the chat page shows them.
     *
     * @return list<array<string, mixed>>
     */
    public function conversations(Authenticatable $user): array
    {
        if ($local = $this->local()) {
            $actor = $local->actor($user);

            return collect($local->conversations($actor, null, 100)['conversations'])
                ->filter(fn (array $conversation): bool => $this->inPanel($conversation))
                ->map(fn (array $conversation): array => $this->presentLocal(
                    $conversation,
                    $local->members($actor, $conversation['id']),
                    $actor->id,
                ))
                ->values()
                ->all();
        }

        $me = $this->userId($user);

        return collect($this->api->conversationsOf($me)['conversations'])
            ->filter(fn (array $conversation): bool => $this->owns($conversation['id']))
            ->map(fn (array $conversation): array => $this->present($conversation, $me))
            ->values()
            ->all();
    }

    /**
     * The fields the chat page needs from a conversation.
     *
     * @param  array<string, mixed>  $conversation
     * @return array<string, mixed>
     */
    public function present(array $conversation, string $me): array
    {
        $names = (array) ($conversation['metadata']['names'] ?? []);
        $direct = ($conversation['metadata']['kind'] ?? null) === 'direct';
        $members = array_column($conversation['members'] ?? [], 'user_id');
        $others = array_values(array_diff($members, [$me]));
        $read = collect($conversation['members'] ?? [])->firstWhere('user_id', $me)['read_seq'] ?? 0;

        return [
            'id' => $conversation['id'],
            'title' => $direct
                ? ($names[$others[0] ?? ''] ?? $conversation['name'] ?? '')
                : (($conversation['name'] ?? '') ?: implode(', ', array_map(fn ($id) => $names[$id] ?? $id, $others))),
            'direct' => $direct,
            'members' => $members,
            'names' => $names,
            'last_seq' => (int) ($conversation['last_seq'] ?? 0),
            'unread' => (int) ($conversation['unread'] ?? max(0, ($conversation['last_seq'] ?? 0) - $read)),
            'updated_at' => $conversation['updated_at'] ?? null,
        ];
    }

    /** Whether a local conversation belongs to this panel (untagged ones show everywhere). */
    public function inPanel(array $conversation): bool
    {
        $panel = $conversation['metadata']['panel'] ?? null;

        return $panel === null || $panel === $this->panel->getId();
    }

    /**
     * The chat page's fields for a conversation from LocalChat.
     *
     * @param  array<string, mixed>  $conversation
     * @param  list<array<string, mixed>>  $members
     * @return array<string, mixed>
     */
    public function presentLocal(array $conversation, array $members, string $me): array
    {
        $names = [];
        foreach ($members as $member) {
            $names[(string) $member['user_id']] = (string) ($member['name'] ?? $member['user_id']);
        }
        $ids = array_keys($names);
        $others = array_values(array_diff($ids, [$me]));
        $direct = ($conversation['type'] ?? null) === 'direct';

        return [
            'id' => $conversation['id'],
            'title' => $direct
                ? ($names[$others[0] ?? ''] ?? '')
                : (($conversation['title'] ?? '') ?: implode(', ', array_map(fn ($id) => $names[$id] ?? $id, $others))),
            'direct' => $direct,
            'members' => array_map('strval', $ids),
            'names' => $names,
            'last_seq' => (int) ($conversation['last_seq'] ?? 0),
            'unread' => (int) ($conversation['unread'] ?? 0),
            'updated_at' => $conversation['last_message_at'] ?? null,
        ];
    }

    /**
     * Whom a user's sign-in watches for online and offline: the people they
     * share conversations with, up to Hibira's limit of 100.
     *
     * @return list<string>
     */
    public function watchlist(Authenticatable $user): array
    {
        if ($this->local()) {
            return [];
        }

        $me = $this->userId($user);

        return collect($this->api->conversationsOf($me)['conversations'])
            ->filter(fn (array $conversation): bool => $this->owns($conversation['id']))
            ->flatMap(fn (array $conversation) => array_column($conversation['members'] ?? [], 'user_id'))
            ->reject(fn (string $id): bool => $id === $me)
            ->unique()
            ->take(100)
            ->values()
            ->all();
    }

    /**
     * Panel users matching a search, for starting a conversation.
     *
     * @param  list<string>  $columns
     * @return list<array{id: string, name: string, avatar: ?string}>
     */
    public function search(string $term, Authenticatable $except, array $columns): array
    {
        $model = $this->provider()->getModel();

        if (! is_a($model, Model::class, true)) {
            return [];
        }

        $term = trim($term);

        return $model::query()
            ->when($term !== '', fn ($query) => $query->where(function ($query) use ($columns, $term) {
                foreach ($columns as $column) {
                    $query->orWhere($column, 'like', '%'.addcslashes($term, '%_\\').'%');
                }
            }))
            ->whereKeyNot($except->getAuthIdentifier())
            ->limit(20)
            ->get()
            ->filter(fn (Authenticatable $user): bool => $this->canChat($user))
            ->take(10)
            ->map(fn (Authenticatable $user): array => [
                'id' => $this->userId($user),
                'name' => $this->name($user),
                'avatar' => Filament::getUserAvatarUrl($user),
            ])
            ->values()
            ->all();
    }

    protected function provider(): \Illuminate\Contracts\Auth\UserProvider
    {
        return auth()->guard($this->panel->getAuthGuard())->getProvider();
    }
}
