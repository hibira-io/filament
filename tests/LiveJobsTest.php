<?php

namespace Hibira\Filament\Tests;

use Croustibat\FilamentJobsMonitor\Models\QueueMonitor;
use Hibira\Filament\LiveJobs;
use Hibira\Filament\LiveTables;
use Hibira\Filament\Presence;
use Hibira\Filament\Tests\Fixtures\User;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobFailed;
use Mockery;
use Pusher\Pusher;
use RuntimeException;

class LiveJobsTest extends TestCase
{
    /** @var list<array{0: mixed, 1: string, 2: array}> */
    protected array $triggered = [];

    protected function setUp(): void
    {
        parent::setUp();

        $hibira = Mockery::mock(Pusher::class);
        $hibira->shouldReceive('trigger')->andReturnUsing(function ($channels, $event, $data) {
            $this->triggered[] = [$channels, $event, $data];

            return true;
        });
        $this->app->instance('hibira', $hibira);
    }

    protected function job(): Job
    {
        $job = Mockery::mock(Job::class);
        $job->shouldReceive('resolveName')->andReturn('App\\Jobs\\SendInvoice');
        $job->shouldReceive('getQueue')->andReturn('default');

        return $job;
    }

    public function test_the_job_monitor_is_watched_and_stops_polling()
    {
        $this->assertSame([QueueMonitor::class], app(LiveJobs::class)->models());
        $this->assertContains(QueueMonitor::class, app(LiveTables::class)->models());
        $this->assertNull(config('filament-jobs-monitor.resources.polling_interval'));
        $this->assertNull(config('filament-jobs-monitor.failures.polling_interval'));
    }

    public function test_job_rows_are_sent_while_the_job_runs()
    {
        app(LiveTables::class)->flush();
        $this->triggered = [];

        // As the monitor does when a job starts, in the worker.
        $run = QueueMonitor::create(['name' => 'SendInvoice']);

        $sent = array_merge(...array_map(fn ($t) => (array) $t[0], $this->triggered));
        $this->assertContains('private-'.Presence::tableChannel('ops', QueueMonitor::class), $sent);

        // Progress a moment later waits for the next second.
        $this->triggered = [];
        $run->update(['name' => 'SendInvoice 50%']);
        $this->assertSame([], $this->triggered);
    }

    public function test_a_failed_job_is_announced_and_notified_once()
    {
        User::create(['name' => 'Ops', 'email' => 'ops@example.com', 'password' => 'x']);
        $this->triggered = [];

        event(new JobFailed('database', $this->job(), new RuntimeException('card 4242 declined')));
        event(new JobFailed('database', $this->job(), new RuntimeException('card 4242 declined')));

        $failed = array_values(array_filter($this->triggered, fn ($t) => $t[1] === LiveJobs::FAILED_EVENT));
        $this->assertSame('SendInvoice', $failed[0][2]['job']);
        $this->assertSame('RuntimeException', $failed[0][2]['exception']);
        $this->assertStringNotContainsString('4242', json_encode($failed), 'exception messages are not sent');

        // The notification's own broadcast fails here too, and is not notified.
        $this->assertDatabaseCount('notifications', 1);
    }
}
