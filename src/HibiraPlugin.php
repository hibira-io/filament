<?php

namespace Hibira\Filament;

use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Facades\FilamentView;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\ViewRecord;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Hibira\Filament\Chat\Chat;
use Hibira\Filament\Concerns\InteractsWithHibiraLock;
use Hibira\Filament\Http\ChatController;
use Hibira\Filament\Http\SecretaryController;
use Hibira\Filament\Pages\Chat as ChatPage;
use Hibira\Filament\Pages\WaitingRooms as WaitingRoomsPage;
use Hibira\Filament\Widgets\HibiraChannelsWidget;
use Hibira\Filament\Widgets\OnlineUsersChartWidget;
use Hibira\Filament\Widgets\OnlineUsersWidget;
use Hibira\Laravel\Hibira;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Throwable;

/**
 * Points a Filament panel's Laravel Echo client at Hibira.
 */
class HibiraPlugin implements Plugin
{
    /** pusher-js requires a cluster, but does not use it once wsHost is set. */
    public const CLUSTER = 'hkg';

    protected bool $hasDatabaseNotifications = false;

    protected ?string $databaseNotificationsPolling = null;

    protected bool $hasConnectionStatus = true;

    protected string $connectionStatusHook = PanelsRenderHook::USER_MENU_BEFORE;

    protected bool $hasChannelsWidget = false;

    protected bool $hasPresence = false;

    protected string $presenceHook = PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE;

    protected bool $hasOnlineUsers = false;

    protected string $onlineUsersHook = PanelsRenderHook::USER_MENU_BEFORE;

    protected bool $hasOnlineUsersWidget = true;

    protected ?string $lastSeenColumn = null;

    protected bool $hasOnlineHistory = false;

    protected int $onlineHistoryDays = 90;

    protected bool $hasLiveTables = false;

    /** @var list<class-string> */
    protected array $liveTableModels = [];

    protected bool $hasLiveRecords = false;

    protected bool $hasLiveKanban = false;

    /** @var list<class-string> */
    protected array $liveKanbanModels = [];

    protected bool $hasLiveCalendar = false;

    /** @var list<class-string> */
    protected array $liveCalendarModels = [];

    protected bool $hasLiveComments = false;

    /** @var list<class-string> */
    protected array $liveCommentModels = [];

    /** @var list<class-string> */
    protected array $liveCommentComponents = [];

    protected bool $hasLiveJobs = false;

    /** @var list<class-string> */
    protected array $liveJobModels = [];

    protected ?\Closure $liveJobsNotify = null;

    protected bool $hasImpersonationApprovals = false;

    /** @var array<string, mixed> */
    protected array $impersonationApprovalOptions = [];

    protected bool $hasLiveNotifications = true;

    protected bool $hasImportProgress = false;

    protected bool $hasChat = false;

    protected bool $hasChatNavigation = true;

    protected ?int $chatNavigationSort = null;

    /** @var list<string> */
    protected array $chatSearchColumns = ['name', 'email'];

    protected string $chatButtonHook = PanelsRenderHook::USER_MENU_BEFORE;

    protected bool $hasWaitingRooms = false;

    /** @var list<string> */
    protected array $waitingRoomNames = [];

    protected ?int $waitingRoomsNavigationSort = null;

    protected ?string $waitingRoomsNavigationGroup = null;

    protected ?\Closure $waitingRoomsAuthorization = null;

    protected bool $hasSecretary = false;

    /** @var array<string, mixed> */
    protected array $echoOptions = [];

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static */
        return filament(app(static::class)->getId());
    }

    public function getId(): string
    {
        return 'hibira';
    }

    /**
     * Turns on the panel's database notifications. They arrive over Hibira
     * as soon as they are sent, so polling is off unless you pass an
     * interval as a fallback.
     *
     * With $live on, every database notification updates the bell as soon
     * as it is stored, without isEventDispatched: true.
     * Turn it off to update the bell only for notifications sent with
     * isEventDispatched: true, as Filament does on its own.
     */
    public function databaseNotifications(bool $condition = true, ?string $polling = null, bool $live = true): static
    {
        $this->hasDatabaseNotifications = $condition;
        $this->databaseNotificationsPolling = $polling;
        $this->hasLiveNotifications = $live;

        return $this;
    }

    /** Shows whether the browser is connected to Hibira, next to the user menu. */
    public function connectionStatus(bool $condition = true, ?string $renderHook = null): static
    {
        $this->hasConnectionStatus = $condition;

        if ($renderHook !== null) {
            $this->connectionStatusHook = $renderHook;
        }

        return $this;
    }

    /** Adds the live channels widget to the panel's dashboard. */
    public function channelsWidget(bool $condition = true): static
    {
        $this->hasChannelsWidget = $condition;

        return $this;
    }

    /** Shows the avatars of the other users on the same page. */
    public function presence(bool $condition = true, ?string $renderHook = null): static
    {
        $this->hasPresence = $condition;

        if ($renderHook !== null) {
            $this->presenceHook = $renderHook;
        }

        return $this;
    }

    /**
     * Shows who has the panel open right now: a count next to the user menu
     * that lists each person and the page they are on, a dashboard widget,
     * and OnlineColumn and OnlineFilter for user tables. Pass a timestamp
     * column of the user model as $lastSeen to store when each user left,
     * from Hibira's member_removed webhook. Pass $history to chart how many
     * people were online over time, sampled every five minutes by the
     * scheduler and kept for $historyDays.
     */
    public function onlineUsers(
        bool $condition = true,
        ?string $renderHook = null,
        bool $widget = true,
        ?string $lastSeen = null,
        bool $history = false,
        int $historyDays = 90,
    ): static {
        $this->hasOnlineUsers = $condition;
        $this->hasOnlineUsersWidget = $widget;
        $this->lastSeenColumn = $lastSeen;
        $this->hasOnlineHistory = $history;
        $this->onlineHistoryDays = max(1, $historyDays);

        if ($renderHook !== null) {
            $this->onlineUsersHook = $renderHook;
        }

        return $this;
    }

    public function hasOnlineUsers(): bool
    {
        return $this->hasOnlineUsers;
    }

    public function hasOnlineHistory(): bool
    {
        return $this->hasOnlineUsers && $this->hasOnlineHistory;
    }

    public function getOnlineHistoryDays(): int
    {
        return $this->onlineHistoryDays;
    }

    public function getLastSeenColumn(): ?string
    {
        return $this->lastSeenColumn;
    }

    /**
     * Refreshes resource tables when their records are saved or deleted,
     * for everyone who has them open. Pass more models for tables that list
     * something other than a resource's model.
     *
     * @param  list<class-string>  $models
     */
    public function liveTables(bool $condition = true, array $models = []): static
    {
        $this->hasLiveTables = $condition;
        $this->liveTableModels = $models;

        return $this;
    }

    /**
     * Keeps view and edit pages up to date when their record changes
     * somewhere else. View pages show the new values at once; edit pages
     * say who changed it and load the changes when the user is ready,
     * keeping their other unsaved edits.
     */
    public function liveRecords(bool $condition = true): static
    {
        $this->hasLiveRecords = $condition;

        return $this;
    }

    /**
     * Makes Kanban boards multiplayer: a card someone moves moves on
     * everyone's board, a card someone is dragging shows who has it and
     * can't be picked up by anyone else, and a moved card says who moved
     * it. Works with relaticle/flowforge, mokhosh/filament-kanban and
     * asignua/filament-kanban boards as they are.
     *
     * Boards also refresh when their cards change somewhere else, such as an
     * edit page or a queued job. Resource models are watched for that; pass
     * the models of boards whose cards are not a resource's model.
     *
     * @param  list<class-string>  $models
     */
    public function liveKanban(bool $condition = true, array $models = []): static
    {
        $this->hasLiveKanban = $condition;
        $this->liveKanbanModels = $models;

        return $this;
    }

    public function hasLiveKanban(): bool
    {
        return $this->hasLiveKanban;
    }

    /**
     * Makes calendars multiplayer: an event someone is dragging shows who has
     * it and can't be picked up by anyone else, a moved event says who moved
     * it, and calendars reload when their events change anywhere. Works with
     * saade/filament-fullcalendar and guava/calendar widgets as they are.
     *
     * Resource models are watched; pass the models of calendars whose events
     * are not a resource's model.
     *
     * @param  list<class-string>  $models
     */
    public function liveCalendar(bool $condition = true, array $models = []): static
    {
        $this->hasLiveCalendar = $condition;
        $this->liveCalendarModels = $models;

        return $this;
    }

    public function hasLiveCalendar(): bool
    {
        return $this->hasLiveCalendar;
    }

    /**
     * Makes comment threads live: new comments appear at once for everyone
     * who has the record open, and they see who is typing. Works with
     * kirschbaum-development/commentions and parallax/filament-comments as
     * they are.
     *
     * Pass your own comment models, and Livewire components with a public
     * $record, for threads of your own.
     *
     * @param  list<class-string>  $models
     * @param  list<class-string>  $components
     */
    public function liveComments(bool $condition = true, array $models = [], array $components = []): static
    {
        $this->hasLiveComments = $condition;
        $this->liveCommentModels = $models;
        $this->liveCommentComponents = $components;

        return $this;
    }

    public function hasLiveComments(): bool
    {
        return $this->hasLiveComments;
    }

    /**
     * Keeps job monitor tables up to date as jobs start, report progress,
     * finish and fail, and turns their polling off. Works with
     * croustibat/filament-jobs-monitor as it is; pass the models of other
     * job tables. A failed job shows a notification on those tables, and
     * goes to the people $notify returns as a database notification.
     *
     * @param  list<class-string>  $models
     * @param  (\Closure(): iterable<Model>)|null  $notify
     */
    public function liveJobs(bool $condition = true, array $models = [], ?\Closure $notify = null): static
    {
        $this->hasLiveJobs = $condition;
        $this->liveJobModels = $models;
        $this->liveJobsNotify = $notify;

        return $this;
    }

    public function hasLiveJobs(): bool
    {
        return $this->hasLiveJobs;
    }

    /**
     * Asks for approval in Hibira Approvals before anyone impersonates a user
     * with stechstudio/filament-impersonate, and tells the impersonated user.
     *
     * @param  list<string>|\Closure|null  $approvers  emails of your Approvals workspace's members who decide; without them, share the request's link
     * @param  (\Closure(\Illuminate\Contracts\Auth\Authenticatable $impersonator, \Illuminate\Contracts\Auth\Authenticatable $target): bool)|null  $skip  who needs no approval
     */
    public function impersonationApprovals(
        bool $condition = true,
        array | \Closure | null $approvers = null,
        ?int $quorum = null,
        int $expiresInMinutes = 30,
        bool $notifyImpersonated = true,
        bool $requireReason = true,
        ?\Closure $skip = null,
    ): static {
        $this->hasImpersonationApprovals = $condition;
        $this->impersonationApprovalOptions = compact('approvers', 'quorum', 'expiresInMinutes', 'notifyImpersonated', 'requireReason', 'skip');

        return $this;
    }

    public function hasImpersonationApprovals(): bool
    {
        return $this->hasImpersonationApprovals;
    }

    public function hasDatabaseNotifications(): bool
    {
        return $this->hasDatabaseNotifications;
    }

    public function hasLiveTables(): bool
    {
        return $this->hasLiveTables;
    }

    public function hasLiveRecords(): bool
    {
        return $this->hasLiveRecords;
    }

    public function hasPresence(): bool
    {
        return $this->hasPresence;
    }

    /** Shows the progress of the user's imports and exports as their rows are processed. */
    public function importProgress(bool $condition = true): static
    {
        $this->hasImportProgress = $condition;

        return $this;
    }

    /**
     * Adds a Chat page where the panel's users talk to each other, one to
     * one or in groups, and a button with the unread count to the top bar.
     * Messages are stored by Hibira's Chat API.
     *
     * @param  list<string>|null  $searchColumns  user columns searched when starting a conversation
     */
    public function chat(
        bool $condition = true,
        bool $navigation = true,
        ?int $navigationSort = null,
        ?array $searchColumns = null,
        ?string $buttonRenderHook = null,
    ): static {
        $this->hasChat = $condition;
        $this->hasChatNavigation = $navigation;
        $this->chatNavigationSort = $navigationSort;
        $this->chatSearchColumns = $searchColumns ?? $this->chatSearchColumns;
        $this->chatButtonHook = $buttonRenderHook ?? $this->chatButtonHook;

        return $this;
    }

    public function hasChat(): bool
    {
        return $this->hasChat;
    }

    public function hasChatNavigation(): bool
    {
        return $this->hasChatNavigation;
    }

    public function getChatNavigationSort(): ?int
    {
        return $this->chatNavigationSort;
    }

    /** @return list<string> */
    public function getChatSearchColumns(): array
    {
        return $this->chatSearchColumns;
    }

    /**
     * Extra or replaced Laravel Echo options, such as authEndpoint.
     *
     * @param  array<string, mixed>  $options
     */
    public function echoOptions(array $options): static
    {
        $this->echoOptions = $options;

        return $this;
    }

    /**
     * Adds a Waiting rooms page where operators watch the line move and
     * pause, open, admit, close and post a notice to their Hibira waiting
     * rooms. Rooms are listed from Hibira; on servers that cannot list them
     * yet, name them in $rooms.
     *
     * @param  list<string>  $rooms
     * @param  (\Closure(\Illuminate\Contracts\Auth\Authenticatable): bool)|null  $authorize  who may open the page (default: every panel user)
     */
    public function waitingRooms(
        bool $condition = true,
        array $rooms = [],
        ?int $navigationSort = null,
        ?string $navigationGroup = null,
        ?\Closure $authorize = null,
    ): static {
        $this->hasWaitingRooms = $condition;
        $this->waitingRoomNames = array_values($rooms);
        $this->waitingRoomsNavigationSort = $navigationSort;
        $this->waitingRoomsNavigationGroup = $navigationGroup;
        $this->waitingRoomsAuthorization = $authorize;

        return $this;
    }

    public function hasWaitingRooms(): bool
    {
        return $this->hasWaitingRooms;
    }

    /** @return list<string> */
    public function getWaitingRoomNames(): array
    {
        return $this->waitingRoomNames;
    }

    public function getWaitingRoomsNavigationSort(): ?int
    {
        return $this->waitingRoomsNavigationSort;
    }

    public function getWaitingRoomsNavigationGroup(): ?string
    {
        return $this->waitingRoomsNavigationGroup;
    }

    public function canManageWaitingRooms(?\Illuminate\Contracts\Auth\Authenticatable $user): bool
    {
        if (! $this->hasWaitingRooms || $user === null) {
            return false;
        }

        return $this->waitingRoomsAuthorization === null || (bool) ($this->waitingRoomsAuthorization)($user);
    }

    /**
     * Adds Hibira Secretary to the panel: an assistant that works the panel
     * for the signed-in user, in their browser and with their permissions.
     * It asks before anything that saves, sends, deletes or pays, and never
     * touches sign-in or password pages. Set HIBIRA_SECRETARY_KEY and
     * HIBIRA_SECRETARY_SECRET from the Secretary page on hibira.io/portal,
     * and add the panel's URL to the workspace's sites.
     */
    public function secretary(bool $condition = true): static
    {
        $this->hasSecretary = $condition;

        return $this;
    }

    public function hasSecretary(): bool
    {
        return $this->hasSecretary && filled(config('hibira-filament.secretary.key')) && filled(config('hibira-filament.secretary.secret'));
    }

    public function register(Panel $panel): void
    {
        if ($this->hasSecretary) {
            $panel->authenticatedRoutes(function () {
                Route::post('hibira/secretary/session', [SecretaryController::class, 'session'])->name('hibira.secretary-session');
            });
        }

        if ($this->hasWaitingRooms) {
            $panel->pages([WaitingRoomsPage::class]);
        }

        if ($this->hasDatabaseNotifications) {
            $panel->databaseNotifications();

            // Without an app key there is no connection, so keep Filament's
            // own polling until one is set.
            if ($this->isConfigured() || $this->databaseNotificationsPolling !== null) {
                $panel->databaseNotificationsPolling($this->databaseNotificationsPolling);
            }
        }

        if ($this->hasChannelsWidget) {
            $panel->widgets([HibiraChannelsWidget::class]);
        }

        // Job tables are told when to refresh instead.
        if ($this->hasLiveJobs && $this->isConfigured()) {
            LiveJobs::stopPolling();
        }

        if ($this->hasOnlineUsers && $this->hasOnlineUsersWidget) {
            $panel->widgets([OnlineUsersWidget::class]);
        }

        if ($this->hasOnlineHistory()) {
            $panel->widgets([OnlineUsersChartWidget::class]);
        }

        if ($this->hasChat) {
            $panel->pages([ChatPage::class]);
            $panel->authenticatedRoutes(function () {
                // Like Laravel's own /broadcasting/user-auth, which pusher-js
                // posts to without a CSRF token.
                Route::post('hibira/user-auth', [ChatController::class, 'userAuth'])
                    ->name('hibira.user-auth')
                    ->withoutMiddleware([
                        'Illuminate\\Foundation\\Http\\Middleware\\VerifyCsrfToken',
                        'Illuminate\\Foundation\\Http\\Middleware\\ValidateCsrfToken',
                        'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestForgery',
                        'App\\Http\\Middleware\\VerifyCsrfToken',
                    ]);
                Route::get('hibira/chat/unread', [ChatController::class, 'unread'])->name('hibira.chat-unread');
            });
        }

        // Channels are authorized on /broadcasting/auth, outside the panel,
        // so they are registered for every request. After boot, so the
        // hibira broadcaster exists.
        app()->booted(function () use ($panel) {
            Presence::registerChannels($panel->getId(), $panel->getAuthGuard());

            $resourceModels = array_map(fn (string $resource): string => $resource::getModel(), $panel->getResources());

            // Records change in queued jobs and other panels too, so the
            // models are watched on every request, not only this panel's.
            if ($this->hasLiveTables) {
                app(LiveTables::class)->watch($panel->getId(), array_unique([
                    ...$resourceModels,
                    ...LiveTables::relatedModels($panel->getResources()),
                    ...$this->liveTableModels,
                ]));
            }

            if ($this->hasLiveKanban) {
                app(LiveTables::class)->watch($panel->getId(), array_unique([
                    ...$resourceModels,
                    ...$this->liveKanbanModels,
                ]));
            }

            if ($this->hasLiveCalendar) {
                app(LiveCalendar::class)->watch($panel->getId(), array_unique([
                    ...$resourceModels,
                    ...$this->liveCalendarModels,
                ]));
            }

            if ($this->hasLiveComments) {
                app(LiveComments::class)->watch($panel->getId(), array_unique([
                    ...LiveComments::installedModels(),
                    ...$this->liveCommentModels,
                ]));
            }

            if ($this->hasLiveJobs) {
                app(LiveJobs::class)->watch($panel->getId(), array_unique([
                    ...LiveJobs::installedModels(),
                    ...$this->liveJobModels,
                ]), $this->liveJobsNotify);
            }

            if ($this->hasLiveRecords) {
                app(LiveRecords::class)->watch($panel->getId(), array_unique($resourceModels));
            }

            if ($this->hasDatabaseNotifications && $this->hasLiveNotifications && $this->isConfigured()) {
                app(LiveNotifications::class)->watch();
                LiveNotifications::authorizeChannel(static::userModel($panel), $panel->getAuthGuard());
            }

            if ($this->hasImportProgress) {
                app(JobProgress::class)->watch($panel->getId());
            }

            if ($this->hasOnlineUsers && $this->lastSeenColumn !== null) {
                OnlineUsers::recordLastSeen($panel->getId(), static::userModel($panel), $this->lastSeenColumn);
            }
        });
    }

    public function boot(Panel $panel): void
    {
        // Secretary needs no Realtime app.
        if ($this->hasSecretary()) {
            FilamentView::registerRenderHook(PanelsRenderHook::BODY_END, function () use ($panel): string {
                if (! Filament::auth()->check()) {
                    return '';
                }

                return view('hibira-filament::secretary', [
                    'url' => rtrim((string) config('hibira-filament.secretary.url'), '/'),
                    'key' => config('hibira-filament.secretary.key'),
                    'session' => route("filament.{$panel->getId()}.hibira.secretary-session", absolute: false),
                    'lang' => str_replace('_', '-', app()->getLocale()),
                ])->render();
            });
        }

        // Booted only for the panel being served, so other panels keep their
        // own Echo settings.
        if (! $this->isConfigured()) {
            return;
        }

        config(['filament.broadcasting.echo' => $this->getEchoConfig($panel)]);

        if ($this->hasConnectionStatus) {
            FilamentView::registerRenderHook(
                $this->connectionStatusHook,
                fn (): string => view('hibira-filament::connection-status')->render(),
            );
        }

        if ($this->hasPresence) {
            FilamentView::registerRenderHook(
                $this->presenceHook,
                fn (): string => Filament::auth()->check()
                    ? view('hibira-filament::presence-avatars', [
                        'panel' => $panel->getId(),
                        'me' => Filament::auth()->id(),
                        'max' => 5,
                        // Only full page loads matter: Livewire updates keep the first render.
                        'agents' => Presence::agentsIn(Presence::pageChannel(
                            $panel->getId(),
                            request()->getBaseUrl().request()->getPathInfo(),
                        )),
                    ])->render()
                    : '',
            );
        }

        if ($this->hasOnlineUsers) {
            FilamentView::registerRenderHook(
                $this->onlineUsersHook,
                fn (): string => Filament::auth()->check()
                    ? view('hibira-filament::online-users', [
                        'channel' => Presence::onlineChannel($panel->getId()),
                        'me' => (string) Filament::auth()->id(),
                    ])->render()
                    : '',
            );
        }

        FilamentView::registerRenderHook(PanelsRenderHook::PAGE_START, function (): string {
            $page = Livewire::current();

            if (! $page || ! in_array(InteractsWithHibiraLock::class, class_uses_recursive($page), true)) {
                return '';
            }

            return view('hibira-filament::lock-banner', [
                'channel' => $page->getHibiraLockChannel(),
                'me' => (string) Filament::auth()->id(),
                'holder' => $page->hibiraLockHolder,
                'holds' => $page->holdsHibiraLock(),
                'agent' => $page->hibiraLockHeldByAgent(),
            ])->render();
        });

        if ($this->hasChat) {
            FilamentView::registerRenderHook($this->chatButtonHook, function () use ($panel): string {
                $user = Filament::auth()->user();
                $chat = Chat::forPanel($panel);

                if (! $user || ! $chat->canChat($user)) {
                    return '';
                }

                return view('hibira-filament::chat-button', [
                    'me' => $chat->userId($user),
                    'url' => ChatPage::getUrl(panel: $panel->getId()),
                    'unreadUrl' => route("filament.{$panel->getId()}.hibira.chat-unread", absolute: false),
                    // Local driver: hints on the user's own private channel, no sign-in.
                    'userChannel' => $chat->userChannel($user),
                ])->render();
            });
        }

        if ($this->hasLiveTables || $this->hasLiveJobs) {
            // Every table renders this hook: list pages, relation managers
            // and table widgets.
            FilamentView::registerRenderHook(TablesRenderHook::HEADER_BEFORE, function () use ($panel): string {
                $component = Livewire::current();

                if (! $component instanceof HasTable) {
                    return '';
                }

                $model = $component->getTable()->getModel();
                $isJobTable = $this->hasLiveJobs && in_array($model, app(LiveJobs::class)->models(), true);

                // Without live tables, only job tables are live.
                $live = $this->hasLiveTables
                    ? in_array($model, app(LiveTables::class)->models(), true)
                    : $isJobTable;

                if (! $live) {
                    return '';
                }

                return view('hibira-filament::live-table', [
                    'channel' => Presence::tableChannel($panel->getId(), $model),
                    'failed' => $isJobTable ? [
                        'title' => __('hibira-filament::jobs.failed', ['job' => '__JOB__']),
                        'body' => __('hibira-filament::jobs.failed_body', ['exception' => '__EXCEPTION__']),
                    ] : null,
                ])->render();
            });
        }

        $hooks = app(ComponentHooks::class);

        if ($this->hasLiveCalendar) {
            $hooks->add('live calendar', fn ($component) => LiveCalendar::markup($panel->getId(), $component));
        }

        if ($this->hasLiveComments) {
            $components = $this->liveCommentComponents;
            $hooks->add('live comments', fn ($component) => LiveComments::markup($panel->getId(), $component, $components));
        }

        if ($this->hasImpersonationApprovals) {
            $approvals = app(ImpersonationApprovals::class);
            $approvals->configure($panel->getId(), ...$this->impersonationApprovalOptions);
            $approvals->install();

            FilamentView::registerRenderHook(PanelsRenderHook::BODY_END, function () use ($panel): string {
                $user = Filament::auth()->user();

                if (! $user) {
                    return '';
                }

                return view('hibira-filament::impersonation-approvals', [
                    'channel' => Presence::userChannel($panel->getId(), $user->getAuthIdentifier()),
                    'messages' => [
                        'approved' => __('hibira-filament::impersonate.approved', ['name' => '__NAME__']),
                        'rejected' => __('hibira-filament::impersonate.rejected', ['name' => '__NAME__']),
                    ],
                ])->render();
            });
        }

        if ($this->hasLiveKanban) {
            FilamentView::registerRenderHook(PanelsRenderHook::PAGE_START, function () use ($panel): string {
                $page = Livewire::current();
                $user = Filament::auth()->user();

                if (! $user || ! LiveKanban::isBoard($page)) {
                    return '';
                }

                $model = LiveKanban::modelFor($page);
                $watched = $model !== null && in_array($model, app(LiveTables::class)->models(), true);

                return view('hibira-filament::live-kanban', [
                    'panel' => $panel->getId(),
                    'me' => Presence::member($panel->getId(), $user) ?: [
                        'id' => $user->getAuthIdentifier(),
                        'name' => Filament::getUserName($user),
                        'avatar' => Filament::getUserAvatarUrl($user),
                    ],
                    'refresh' => ! LiveKanban::refreshesItself($page),
                    'tableChannel' => $watched ? Presence::tableChannel($panel->getId(), $model) : null,
                    'messages' => [
                        'moving' => __('hibira-filament::kanban.moving', ['name' => '__NAME__']),
                        'moved' => __('hibira-filament::kanban.moved', ['name' => '__NAME__']),
                    ],
                ])->render();
            });
        }

        if ($this->hasLiveRecords) {
            FilamentView::registerRenderHook(PanelsRenderHook::PAGE_START, function () use ($panel): string {
                $page = Livewire::current();

                // Edit locks already keep their page up to date.
                if (
                    ! ($page instanceof EditRecord || $page instanceof ViewRecord)
                    || in_array(InteractsWithHibiraLock::class, class_uses_recursive($page), true)
                ) {
                    return '';
                }

                $record = $page->getRecord();

                if (! $record instanceof Model || ! app(LiveRecords::class)->watches($record)) {
                    return '';
                }

                return view('hibira-filament::live-record', [
                    'channel' => Presence::recordChannel($panel->getId(), $record),
                    'me' => (string) Filament::auth()->id(),
                    'editing' => $page instanceof EditRecord,
                    'messages' => [
                        'changed' => __('hibira-filament::record.changed'),
                        'changed_by' => __('hibira-filament::record.changed_by', ['name' => '__NAME__']),
                        'deleted' => __('hibira-filament::record.deleted'),
                        'deleted_by' => __('hibira-filament::record.deleted_by', ['name' => '__NAME__']),
                    ],
                ])->render();
            });
        }

        if ($this->hasDatabaseNotifications && $this->hasLiveNotifications) {
            FilamentView::registerRenderHook(PanelsRenderHook::BODY_END, function (): string {
                $user = Filament::auth()->user();

                if (! $user instanceof Model) {
                    return '';
                }

                return view('hibira-filament::live-notifications', [
                    'channel' => LiveNotifications::channel($user),
                ])->render();
            });
        }

        if ($this->hasImportProgress) {
            FilamentView::registerRenderHook(PanelsRenderHook::BODY_END, function () use ($panel): string {
                $user = Filament::auth()->user();

                if (! $user) {
                    return '';
                }

                return view('hibira-filament::job-progress', [
                    'channel' => Presence::userChannel($panel->getId(), $user->getAuthIdentifier()),
                    'running' => JobProgress::running($user),
                ])->render();
            });
        }
    }

    /** @return array<string, mixed> */
    public function getEchoConfig(?Panel $panel = null): array
    {
        $config = config('hibira');
        $scheme = $config['scheme'] ?? 'https';
        $port = (int) ($config['port'] ?? ($scheme === 'https' ? 443 : 80));

        return array_replace([
            'broadcaster' => 'pusher',
            'key' => (string) $config['key'],
            'cluster' => self::CLUSTER,
            'wsHost' => $config['host'] ?? Hibira::DEFAULT_HOST,
            'wsPort' => $port,
            'wssPort' => $port,
            'forceTLS' => $scheme === 'https',
            'enabledTransports' => ['ws', 'wss'],
            'disableStats' => true,
            'authEndpoint' => '/broadcasting/auth',
        ], $this->hasChat && $panel ? [
            'userAuthentication' => [
                'endpoint' => route("filament.{$panel->getId()}.hibira.user-auth", absolute: false),
                'transport' => 'ajax',
                // Laravel Echo adds the CSRF token here.
                'headers' => (object) [],
            ],
        ] : [], $this->echoOptions);
    }

    /** @return class-string|null the user model of the panel's guard */
    public static function userModel(Panel $panel): ?string
    {
        try {
            $provider = config('auth.guards.'.($panel->getAuthGuard() ?? config('auth.defaults.guard')).'.provider');
            $model = config("auth.providers.{$provider}.model");

            return is_string($model) ? $model : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function isConfigured(): bool
    {
        return filled(config('hibira.key'));
    }
}
