<?php

namespace Hibira\Filament\Pages;

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Hibira\Filament\Chat\Chat as PanelChat;
use Hibira\Filament\Chat\ChatApiException;
use Hibira\Filament\HibiraPlugin;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Renderless;

/**
 * Conversations between the panel's users, stored and delivered by Hibira.
 *
 * The page renders once; everything after that is fetched with renderless
 * calls and drawn in the browser, and new messages arrive over the user's
 * Hibira sign-in.
 */
class Chat extends Page
{
    protected static ?string $slug = 'chat';

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-chat-bubble-left-right';
    }

    public static function getNavigationLabel(): string
    {
        return __('hibira-filament::chat.title');
    }

    public static function getNavigationSort(): ?int
    {
        return HibiraPlugin::get()->getChatNavigationSort();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return HibiraPlugin::get()->hasChatNavigation();
    }

    public function getTitle(): string
    {
        return __('hibira-filament::chat.title');
    }

    public function getView(): string
    {
        return 'hibira-filament::chat';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $chat = $this->chat();

        try {
            $conversations = $chat->conversations($this->me());
            $error = null;
        } catch (\Throwable $e) {
            report($e);
            $conversations = [];
            $error = __('hibira-filament::chat.unavailable');
        }

        return [
            'me' => $chat->userId($this->me()),
            'conversations' => $conversations,
            'error' => $error,
            'local' => $chat->local() !== null,
        ];
    }

    /** @return list<array<string, mixed>> */
    #[Renderless]
    public function loadConversations(): array
    {
        return $this->chat()->conversations($this->me());
    }

    /**
     * The newest messages of a conversation the user is in, marked as read.
     *
     * @return array<string, mixed>|null
     */
    #[Renderless]
    public function openConversation(string $id): ?array
    {
        $chat = $this->chat();

        if ($local = $chat->local()) {
            return $this->localCall(function () use ($chat, $local, $id) {
                $actor = $local->actor($this->me());
                $conversation = $local->show($actor, $id);
                if (! $chat->inPanel($conversation)) {
                    return null;
                }
                $messages = $local->history($actor, $id, $conversation['last_seq'] + 1, 50)['messages'];
                if ($conversation['last_seq'] > 0) {
                    $local->read($actor, $id, $conversation['last_seq']);
                }

                return [
                    'conversation' => $chat->presentLocal($conversation, $conversation['members'] ?? [], $actor->id),
                    'messages' => $messages,
                ];
            });
        }

        $me = $chat->userId($this->me());
        $conversation = $this->memberConversation($id);

        if ($conversation === null) {
            return null;
        }

        $messages = $chat->api()->messages($id, last: 50)['messages'];

        if ($conversation['last_seq'] > 0) {
            $chat->api()->read($id, $me, $conversation['last_seq']);
        }

        return [
            'conversation' => $chat->present($conversation, $me),
            'messages' => $messages,
        ];
    }

    /** @return list<array<string, mixed>> */
    #[Renderless]
    public function loadEarlier(string $id, int $beforeSeq): array
    {
        if ($local = $this->chat()->local()) {
            return $this->localCall(fn () => $local->history($local->actor($this->me()), $id, max(1, $beforeSeq), 50)['messages']) ?? [];
        }

        if ($this->memberConversation($id) === null || $beforeSeq <= 1) {
            return [];
        }

        $after = max(0, $beforeSeq - 51);

        return $this->chat()->api()->messages($id, after: $after, limit: $beforeSeq - 1 - $after)['messages'];
    }

    /**
     * Messages after $afterSeq, for the local driver's hints (Hibira sends
     * only {id, rev}; the page loads what is new from here).
     *
     * @return list<array<string, mixed>>
     */
    #[Renderless]
    public function newMessages(string $id, int $afterSeq): array
    {
        $local = $this->chat()->local();

        if ($local === null) {
            return [];
        }

        return $this->localCall(fn () => $local->sync($local->actor($this->me()), $id, max(0, $afterSeq), 0, 100)['messages']) ?? [];
    }

    /** @return array<string, mixed>|null */
    #[Renderless]
    public function sendMessage(string $id, string $text): ?array
    {
        $text = trim($text);
        $chat = $this->chat();

        if (($local = $chat->local()) && $text !== '') {
            $actor = $local->actor($this->me());
            $key = 'hibira-chat-send:'.$actor->id;
            if (RateLimiter::tooManyAttempts($key, (int) config('hibira.chat.local.rate_limits.send', 30))) {
                Notification::make()->title(__('hibira-filament::chat.not_sent'))->danger()->send();

                return null;
            }
            RateLimiter::hit($key, 60);
            $message = $this->localCall(fn () => $local->send($actor, $id, mb_substr($text, 0, 4000))[0]);
            if ($message === null) {
                Notification::make()->title(__('hibira-filament::chat.not_sent'))->danger()->send();
            }

            return $message;
        }

        if ($text === '' || ! $chat->owns($id)) {
            return null;
        }

        try {
            return $chat->api()->send($id, $chat->userId($this->me()), $chat->name($this->me()), mb_substr($text, 0, 4000));
        } catch (ChatApiException $e) {
            Notification::make()->title(__('hibira-filament::chat.not_sent'))->danger()->send();

            return null;
        }
    }

    #[Renderless]
    public function markRead(string $id, int $seq): void
    {
        $chat = $this->chat();

        if (($local = $chat->local()) && $seq > 0) {
            $this->localCall(fn () => $local->read($local->actor($this->me()), $id, $seq));

            return;
        }

        if ($chat->owns($id) && $seq > 0) {
            try {
                $chat->api()->read($id, $chat->userId($this->me()), $seq);
            } catch (ChatApiException) {
                // Not a member any more; nothing to mark.
            }
        }
    }

    /** @return list<array<string, mixed>> */
    #[Renderless]
    public function searchPeople(string $term): array
    {
        return $this->chat()->search($term, $this->me(), HibiraPlugin::get()->getChatSearchColumns());
    }

    /**
     * Opens the one-to-one chat with one person, or starts a group with
     * several.
     *
     * @param  list<string>  $userIds  chat user IDs from searchPeople()
     * @return array<string, mixed>|null
     */
    #[Renderless]
    public function startConversation(array $userIds, ?string $name = null): ?array
    {
        $chat = $this->chat();
        $me = $this->me();
        $meId = $chat->userId($me);

        $people = collect($userIds)
            ->unique()
            // Hibira allows 100 members and 4 KB of metadata, which holds the names.
            ->take(49)
            ->mapWithKeys(fn (string $id) => [$id => $chat->user($id)])
            ->filter();

        if ($people->isEmpty()) {
            return null;
        }

        if ($local = $chat->local()) {
            return $this->localCall(function () use ($chat, $local, $me, $people, $name) {
                $actor = $local->actor($me);
                $direct = $people->count() === 1;
                [$conversation] = $local->create($actor, $direct ? 'direct' : 'group', $people->keys()->all(), [
                    'title' => $direct ? null : mb_substr(trim((string) $name), 0, 100),
                    'metadata' => ['panel' => Filament::getCurrentPanel()->getId()],
                ]);
                $json = $local->show($actor, $conversation['id']);

                return $chat->presentLocal($json, $json['members'] ?? [], $actor->id);
            });
        }

        $names = $people->map(fn (Authenticatable $user) => mb_substr($chat->name($user), 0, 30))
            ->put($meId, mb_substr($chat->name($me), 0, 30))
            ->all();
        $members = array_keys($names);

        if ($people->count() === 1) {
            $id = $chat->directId($meId, $people->keys()->first());
            $conversation = $chat->api()->conversation($id)
                ?? $chat->api()->putConversation($id, '', $members, ['kind' => 'direct', 'names' => $names]);
        } else {
            $conversation = $chat->api()->putConversation(
                $chat->groupId(),
                mb_substr(trim((string) $name), 0, 100),
                $members,
                ['kind' => 'group', 'names' => $names],
            );
        }

        return $chat->present($conversation, $meId);
    }

    /** @return array<string, mixed>|null */
    protected function memberConversation(string $id): ?array
    {
        $chat = $this->chat();

        if (! $chat->owns($id)) {
            return null;
        }

        $conversation = $chat->api()->conversation($id);
        $me = $chat->userId($this->me());

        if ($conversation === null || ! in_array($me, array_column($conversation['members'] ?? [], 'user_id'), true)) {
            return null;
        }

        return $conversation;
    }

    /**
     * Runs a LocalChat call; a chat error (not a member, gone, refused)
     * becomes null, like a missing conversation on the Chat API.
     */
    protected function localCall(callable $call): mixed
    {
        try {
            return $call();
        } catch (\RuntimeException $e) {
            if (method_exists($e, 'status') && $e->status() < 500) {
                return null;
            }

            throw $e;
        }
    }

    protected function chat(): PanelChat
    {
        return PanelChat::forPanel(Filament::getCurrentPanel());
    }

    protected function me(): Authenticatable
    {
        return Filament::auth()->user();
    }
}
