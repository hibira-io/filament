<?php

namespace Hibira\Filament;

use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks for approval before anyone impersonates another user with
 * stechstudio/filament-impersonate, and tells the user who was impersonated.
 *
 * The request goes to Hibira Approvals: the approver answers on a page Hibira
 * hosts, from a phone, without signing in to the panel. The person asking is
 * told live when it is answered, and an approval lets them in once.
 */
class ImpersonationApprovals
{
    /** filament-impersonate 4.x and later (Filament 4 and 5): table and page action. */
    public const ACTION = 'STS\\FilamentImpersonate\\Actions\\Impersonate';

    /** filament-impersonate 3.x (Filament 3). */
    public const TABLE_ACTION = 'STS\\FilamentImpersonate\\Tables\\Actions\\Impersonate';

    public const PAGE_ACTION = 'STS\\FilamentImpersonate\\Pages\\Actions\\Impersonate';

    public const ENTER_EVENT = 'STS\\FilamentImpersonate\\Events\\EnterImpersonation';

    public const TAKE_EVENT = 'Lab404\\Impersonate\\Events\\TakeImpersonation';

    /** The event Hibira sends on the request's channel when it is answered. */
    public const APPROVAL_EVENT = 'approval';

    protected string $panelId = '';

    /** @var list<string>|Closure|null */
    protected array | Closure | null $approvers = null;

    protected ?int $quorum = null;

    protected int $expiresInMinutes = 30;

    protected bool $notifyImpersonated = true;

    protected bool $requireReason = true;

    protected ?Closure $skip = null;

    protected bool $listening = false;

    /**
     * @param  list<string>|Closure|null  $approvers  emails of the Approvals workspace's members who decide
     * @param  (Closure(Authenticatable $impersonator, Authenticatable $target): bool)|null  $skip
     */
    public function configure(
        string $panelId,
        array | Closure | null $approvers = null,
        ?int $quorum = null,
        int $expiresInMinutes = 30,
        bool $notifyImpersonated = true,
        bool $requireReason = true,
        ?Closure $skip = null,
    ): void {
        $this->panelId = $panelId;
        $this->approvers = $approvers;
        $this->quorum = $quorum;
        $this->expiresInMinutes = $expiresInMinutes;
        $this->notifyImpersonated = $notifyImpersonated;
        $this->requireReason = $requireReason;
        $this->skip = $skip;
    }

    /** Puts the approval step in front of every impersonate action of the installed plugin. */
    public function install(): void
    {
        foreach ([self::ACTION, self::TABLE_ACTION, self::PAGE_ACTION] as $class) {
            if (class_exists($class) && method_exists($class, 'configureUsing')) {
                $class::configureUsing(fn ($action) => $this->gateAction($action));
            }
        }

        if ($this->listening) {
            return;
        }

        $this->listening = true;

        foreach ([self::ENTER_EVENT, self::TAKE_EVENT] as $event) {
            Event::listen($event, function ($event) {
                $this->entered($event->impersonator ?? null, $event->impersonated ?? null);
            });
        }
    }

    /** @param  object  $action  an impersonate action of any filament-impersonate version */
    public function gateAction(object $action): void
    {
        $fields = function ($record): array {
            $impersonator = Filament::auth()->user();

            if (! $this->requireReason || ! $impersonator || ! $record instanceof Authenticatable || $this->status($impersonator, $record) !== 'ask') {
                return [];
            }

            return [
                Textarea::make('hibira_reason')
                    ->label(__('hibira-filament::impersonate.reason'))
                    ->placeholder(__('hibira-filament::impersonate.reason_placeholder'))
                    ->required()
                    ->maxLength(500)
                    ->rows(3),
            ];
        };

        method_exists($action, 'schema') ? $action->schema($fields) : $action->form($fields);

        $action->modalHeading(fn ($record) => $this->needsAsking($record)
            ? __('hibira-filament::impersonate.heading', ['name' => static::nameOf($record)])
            : null);
        $action->modalDescription(fn ($record) => $this->needsAsking($record)
            ? __('hibira-filament::impersonate.description')
            : null);
        $action->modalSubmitActionLabel(fn ($record) => $this->needsAsking($record)
            ? __('hibira-filament::impersonate.submit')
            : null);

        $action->before(function ($action, $record, array $data = []) {
            if (! $record instanceof Authenticatable) {
                return;
            }

            if (! $this->allows($record, $data['hibira_reason'] ?? null)) {
                $action->cancel();
            }
        });
    }

    /** Whether the action would open the request form for this user. */
    protected function needsAsking($record): bool
    {
        $impersonator = Filament::auth()->user();

        return $this->requireReason && $impersonator && $record instanceof Authenticatable
            && $this->status($impersonator, $record) === 'ask';
    }

    /**
     * What happens when the impersonator presses the action: ask (a new
     * request), wait (one is pending) or go.
     */
    public function status(Authenticatable $impersonator, Authenticatable $target): string
    {
        if ($this->skip && ($this->skip)($impersonator, $target)) {
            return 'go';
        }

        if (Cache::has($this->grantKey($impersonator, $target))) {
            return 'go';
        }

        return Cache::has($this->requestKey($impersonator, $target)) ? 'wait' : 'ask';
    }

    /**
     * Whether the signed-in user may impersonate the target now. Asks for
     * approval, or checks the request already made, and tells them in a
     * notification when not.
     */
    public function allows(Authenticatable $target, ?string $reason = null): bool
    {
        $impersonator = Filament::auth()->user();

        if (! $impersonator) {
            return false;
        }

        if ($this->skip && ($this->skip)($impersonator, $target)) {
            return true;
        }

        $requestKey = $this->requestKey($impersonator, $target);
        $pending = Cache::get($requestKey);

        try {
            if (is_array($pending)) {
                $approval = app(Approvals::class)->get($pending['id']);

                switch ($approval['status'] ?? 'pending') {
                    case 'approved':
                        Cache::forget($requestKey);
                        // Lets the impersonation through once, and names the
                        // approver to the impersonated user.
                        Cache::put($this->grantKey($impersonator, $target), static::answeredBy($approval), 300);

                        return true;

                    case 'rejected':
                        Cache::forget($requestKey);
                        $this->notifyRejected($approval);

                        return false;

                    case 'pending':
                        $this->notifyWaiting($pending['url']);

                        return false;
                }

                // Expired: ask again.
                Cache::forget($requestKey);
            }

            if (Cache::has($this->grantKey($impersonator, $target))) {
                return true;
            }

            $this->ask($impersonator, $target, $reason);
        } catch (Throwable $e) {
            Log::warning('Hibira impersonation approvals: '.$e->getMessage());

            Notification::make()
                ->title(__('hibira-filament::impersonate.unavailable'))
                ->danger()
                ->send();
        }

        return false;
    }

    protected function ask(Authenticatable $impersonator, Authenticatable $target, ?string $reason): void
    {
        $approvers = $this->approvers instanceof Closure ? ($this->approvers)($impersonator, $target) : $this->approvers;

        $panel = Filament::getPanels()[$this->panelId] ?? null;

        $approval = app(Approvals::class)->request(array_filter([
            'title' => __('hibira-filament::impersonate.title', [
                'name' => Filament::getUserName($impersonator),
                'target' => static::nameOf($target),
            ]),
            'details' => trim(implode("\n\n", array_filter([
                filled($reason) ? __('hibira-filament::impersonate.details_reason', ['reason' => $reason]) : null,
                __('hibira-filament::impersonate.details_who', [
                    'name' => Filament::getUserName($impersonator),
                    'email' => static::emailOf($impersonator),
                    'target' => static::nameOf($target),
                    'target_email' => static::emailOf($target),
                ]),
                $panel ? __('hibira-filament::impersonate.details_panel', ['url' => $panel->getUrl()]) : null,
            ]))),
            'options' => [__('hibira-filament::impersonate.allow'), __('hibira-filament::impersonate.deny')],
            'channel' => 'private-'.Presence::userChannel($this->panelId, $impersonator->getAuthIdentifier()),
            'approvers' => $approvers ? array_values((array) $approvers) : null,
            'quorum' => $this->quorum,
            'expires_in_minutes' => $this->expiresInMinutes,
            'agent' => 'Filament',
        ], fn ($value) => $value !== null && $value !== []));

        Cache::put(
            $this->requestKey($impersonator, $target),
            ['id' => $approval['approval_id'], 'url' => $approval['url'] ?? null],
            $this->expiresInMinutes * 60,
        );

        Notification::make()
            ->title(__('hibira-filament::impersonate.asked'))
            ->body(__($approvers ? 'hibira-filament::impersonate.asked_body' : 'hibira-filament::impersonate.asked_body_link'))
            ->info()
            ->icon('heroicon-o-shield-check')
            ->actions(static::openActions($approval['url'] ?? null))
            ->persistent()
            ->send();
    }

    protected function notifyWaiting(?string $url): void
    {
        Notification::make()
            ->title(__('hibira-filament::impersonate.waiting'))
            ->warning()
            ->actions(static::openActions($url))
            ->send();
    }

    /** @param  array<string, mixed>  $approval */
    protected function notifyRejected(array $approval): void
    {
        Notification::make()
            ->title(__('hibira-filament::impersonate.rejected', ['name' => static::answeredBy($approval) ?? '?']))
            ->body(filled($approval['comment'] ?? null) ? (string) $approval['comment'] : null)
            ->danger()
            ->persistent()
            ->send();
    }

    /** Tells the impersonated user, and uses up the approval. */
    public function entered(?Authenticatable $impersonator, ?Authenticatable $impersonated): void
    {
        if (! $impersonator || ! $impersonated) {
            return;
        }

        $grantKey = $this->grantKey($impersonator, $impersonated);
        $approvedBy = Cache::pull($grantKey);

        if (! $this->notifyImpersonated || ! $impersonated instanceof Model) {
            return;
        }

        try {
            Notification::make()
                ->title(__('hibira-filament::impersonate.entered', ['name' => Filament::getUserName($impersonator)]))
                ->body(is_string($approvedBy) ? __('hibira-filament::impersonate.entered_body', ['name' => $approvedBy]) : null)
                ->icon('heroicon-o-eye')
                ->info()
                ->sendToDatabase($impersonated, isEventDispatched: true);
        } catch (Throwable $e) {
            Log::warning('Hibira impersonation approvals: '.$e->getMessage());
        }
    }

    /**
     * A button that opens the request on Hibira. Notification actions are
     * Filament\\Actions\\Action since Filament 4, and their own class before.
     *
     * @return list<object>
     */
    protected static function openActions(?string $url): array
    {
        if (blank($url)) {
            return [];
        }

        $class = class_exists('Filament\\Notifications\\Actions\\Action')
            ? 'Filament\\Notifications\\Actions\\Action'
            : Action::class;

        return [
            $class::make('open')
                ->label(__('hibira-filament::impersonate.open'))
                ->url($url, shouldOpenInNewTab: true),
        ];
    }

    /** @param  array<string, mixed>  $approval */
    protected static function answeredBy(array $approval): ?string
    {
        $by = $approval['answered_by'] ?? null;

        return match (true) {
            is_array($by) => $by['name'] ?? $by['email'] ?? null,
            is_string($by) && $by !== '' => $by,
            default => null,
        };
    }

    protected function requestKey(Authenticatable $impersonator, Authenticatable $target): string
    {
        return 'hibira-filament:impersonate:'.$this->panelId.':'.$impersonator->getAuthIdentifier().':'.sha1(get_class($target).'|'.$target->getAuthIdentifier());
    }

    protected function grantKey(Authenticatable $impersonator, Authenticatable $target): string
    {
        return $this->requestKey($impersonator, $target).':granted';
    }

    protected static function nameOf($user): string
    {
        return $user instanceof Authenticatable && $user instanceof Model ? Filament::getUserName($user) : '';
    }

    protected static function emailOf(Authenticatable $user): string
    {
        return $user instanceof Model ? (string) $user->getAttribute('email') : '';
    }
}
