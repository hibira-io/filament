<?php

namespace Hibira\Filament;

use Closure;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Keeps job monitor tables up to date as jobs start, report progress, finish
 * and fail, instead of polling them.
 *
 * Works with croustibat/filament-jobs-monitor without depending on it, and
 * with any table of the models passed to ->liveJobs(models: [...]). Live
 * tables tell a table once a job ends; job tables are told while the job
 * runs too, at most once a second per worker.
 */
class LiveJobs
{
    public const FAILED_EVENT = 'hibira-job-failed';

    /** croustibat/filament-jobs-monitor's table of job runs. */
    public const MONITOR = 'Croustibat\\FilamentJobsMonitor\\Models\\QueueMonitor';

    /** @var array<class-string, array<string, true>> model => panel IDs */
    protected array $models = [];

    /** @var array<string, array{users: Closure|null}> panel ID => options */
    protected array $panels = [];

    protected float $sentAt = 0;

    protected bool $listening = false;

    protected bool $notifying = false;

    /**
     * Job models of the installed job monitors.
     *
     * @return list<class-string<Model>>
     */
    public static function installedModels(): array
    {
        return class_exists(self::MONITOR) ? [self::MONITOR] : [];
    }

    /**
     * Turns off the polling of the installed job monitors' tables, which are
     * now told when to refresh.
     */
    public static function stopPolling(): void
    {
        if (! class_exists(self::MONITOR)) {
            return;
        }

        config([
            'filament-jobs-monitor.resources.polling_interval' => null,
            'filament-jobs-monitor.failures.polling_interval' => null,
        ]);
    }

    /**
     * @param  iterable<class-string>  $models
     * @param  (Closure(): iterable<Model>)|null  $notify  who gets a notification when a job fails
     */
    public function watch(string $panelId, iterable $models, ?Closure $notify = null): void
    {
        foreach ($models as $model) {
            $this->models[$model][$panelId] = true;
        }

        $this->panels[$panelId] = ['users' => $notify];

        // Rows the monitor saves while the job runs: started, progress, done.
        app(LiveTables::class)->watch($panelId, array_keys($this->models));

        if ($this->listening) {
            return;
        }

        $this->listening = true;

        foreach (array_keys($this->models) as $model) {
            Event::listen(["eloquent.saved: {$model}", "eloquent.deleted: {$model}"], fn () => $this->changed($model));
        }

        // Live tables send the rest when the job ends.
        Event::listen(JobFailed::class, fn (JobFailed $event) => $this->failed($event->job, $event->exception));
    }

    /** @return list<class-string> */
    public function models(): array
    {
        return array_keys($this->models);
    }

    /**
     * Sends a job table's change now, instead of when the job ends: at most
     * once a second, so progress saved in a loop doesn't flood the channel.
     */
    public function changed(string $model): void
    {
        $tables = app(LiveTables::class);
        $tables->touch($model);

        if (microtime(true) - $this->sentAt < 1) {
            return;
        }

        $this->sentAt = microtime(true);
        $tables->flush();
    }

    /** Tells the panels' job pages, and the people to notify, that a job failed. */
    public function failed(Job $job, ?Throwable $exception): void
    {
        $name = static::jobName($job);

        // The exception's message can hold customer data: only its class is sent.
        $payload = [
            'job' => $name,
            'exception' => $exception ? class_basename($exception) : null,
            'queue' => $job->getQueue(),
        ];

        foreach ($this->panels as $panelId => $options) {
            foreach (array_keys($this->models) as $model) {
                try {
                    app('hibira')->trigger('private-'.Presence::tableChannel($panelId, $model), static::FAILED_EVENT, $payload);
                } catch (Throwable $e) {
                    Log::warning('Hibira live jobs: '.$e->getMessage());
                }
            }

            if ($options['users'] !== null) {
                $this->notify($panelId, $options['users'], $payload);
            }
        }
    }

    /**
     * A database notification for each person to notify, once per job class
     * every ten minutes, so a broken job retried a thousand times is one.
     *
     * @param  Closure(): iterable<Model>  $users
     * @param  array{job: string, exception: string|null, queue: string|null}  $payload
     */
    protected function notify(string $panelId, Closure $users, array $payload): void
    {
        // A failed notification must not notify about itself.
        if ($this->notifying || $payload['job'] === 'DatabaseNotificationsSent') {
            return;
        }

        if (! Cache::add('hibira-filament:job-failed:'.$panelId.':'.sha1($payload['job']), true, 600)) {
            return;
        }

        try {
            $notification = Notification::make()
                ->title(__('hibira-filament::jobs.failed', ['job' => $payload['job']]))
                ->body($payload['exception'] ? __('hibira-filament::jobs.failed_body', ['exception' => $payload['exception']]) : null)
                ->danger()
                ->icon('heroicon-o-exclamation-triangle');

            $this->notifying = true;

            foreach ($users() as $user) {
                if ($user instanceof Model) {
                    $notification->sendToDatabase($user, isEventDispatched: true);
                }
            }
        } catch (Throwable $e) {
            Log::warning('Hibira live jobs: '.$e->getMessage());
        } finally {
            $this->notifying = false;
        }
    }

    /** The job's class name without its namespace, as people know it. */
    public static function jobName(Job $job): string
    {
        try {
            $name = $job->resolveName();
        } catch (Throwable) {
            $name = $job->getName();
        }

        return class_basename((string) $name);
    }
}
