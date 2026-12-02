<?php

namespace Hibira\Filament\Tests;

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Hibira\Filament\ImpersonationApprovals;
use Hibira\Filament\Tests\Fixtures\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use STS\FilamentImpersonate\Actions\Impersonate;
use STS\FilamentImpersonate\Events\EnterImpersonation;

class ImpersonationApprovalsTest extends TestCase
{
    protected User $ada;

    protected User $bo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ada = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'x']);
        $this->bo = User::create(['name' => 'Bo', 'email' => 'bo@example.com', 'password' => 'x']);
        $this->actingAs($this->ada);

        Filament::setCurrentPanel(Filament::getPanel('ops'));
        Filament::bootCurrentPanel();
    }

    protected function approvals(): ImpersonationApprovals
    {
        return app(ImpersonationApprovals::class);
    }

    public function test_the_first_press_asks_for_approval()
    {
        Http::fake(['*/apps/1001/approvals*' => Http::response(['approval_id' => 'apr_1', 'url' => 'https://ws.hibira.io/a/apr_1', 'status' => 'pending'])]);

        $this->assertSame('ask', $this->approvals()->status($this->ada, $this->bo));
        $this->assertFalse($this->approvals()->allows($this->bo, 'Checkout is broken for them'));
        $this->assertSame('wait', $this->approvals()->status($this->ada, $this->bo));
        Notification::assertNotified(__('hibira-filament::impersonate.asked'));

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $request->method() === 'POST'
                && str_starts_with($request->url(), 'https://ws.hibira.io/apps/1001/approvals?')
                && str_contains($request->url(), 'auth_signature=')
                && str_contains($request->url(), 'body_md5='.md5($request->body()))
                && $body['title'] === 'Ada wants to sign in as Bo'
                && str_contains($body['details'], 'Checkout is broken for them')
                && $body['approvers'] === ['lee@example.com']
                && $body['expires_in_minutes'] === 20
                && $body['channel'] === 'private-hibira.ops.user.'.$this->ada->id;
        });
    }

    public function test_an_approval_lets_them_in_once_and_tells_the_user()
    {
        Http::fakeSequence()
            ->push(['approval_id' => 'apr_1', 'url' => 'https://ws.hibira.io/a/apr_1', 'status' => 'pending'])
            ->push(['approval_id' => 'apr_1', 'status' => 'pending'])
            ->push(['approval_id' => 'apr_1', 'status' => 'approved', 'answered_by' => ['name' => 'Lee', 'email' => 'lee@example.com']]);

        $this->assertFalse($this->approvals()->allows($this->bo, 'Help with checkout'));
        $this->assertFalse($this->approvals()->allows($this->bo), 'still pending');
        $this->assertTrue($this->approvals()->allows($this->bo), 'approved');

        event(new EnterImpersonation($this->ada, $this->bo));

        $this->assertSame('ask', $this->approvals()->status($this->ada, $this->bo), 'the approval is used up');
        $notification = $this->bo->notifications()->first();
        $this->assertNotNull($notification);
        $this->assertStringContainsString('Ada signed in to your account', json_encode($notification->data));
        $this->assertStringContainsString('Approved by Lee', json_encode($notification->data));
    }

    public function test_a_rejection_ends_the_request()
    {
        Http::fakeSequence()
            ->push(['approval_id' => 'apr_1', 'url' => 'https://ws.hibira.io/a/apr_1', 'status' => 'pending'])
            ->push(['approval_id' => 'apr_1', 'status' => 'rejected', 'answered_by' => ['name' => 'Lee'], 'comment' => 'Ask the customer first']);

        $this->assertFalse($this->approvals()->allows($this->bo, 'Help'));
        $this->assertFalse($this->approvals()->allows($this->bo));
        $this->assertSame('ask', $this->approvals()->status($this->ada, $this->bo));
    }

    public function test_hibira_being_unreachable_never_lets_anyone_in()
    {
        Http::fake(['*' => Http::response('down', 503)]);

        $this->assertFalse($this->approvals()->allows($this->bo, 'Help'));
    }

    public function test_the_action_asks_for_a_reason_only_the_first_time()
    {
        Http::fake(['*' => Http::response(['approval_id' => 'apr_1', 'url' => 'https://ws.hibira.io/a/apr_1', 'status' => 'pending'])]);

        $action = Impersonate::make()->record($this->bo);

        // A description is what opens the modal (shouldOpenModal() needs a Livewire component on Filament 3).
        $this->assertNotNull($action->getModalDescription());
        $this->assertSame('Ask to sign in as Bo', $action->getModalHeading());

        $this->approvals()->allows($this->bo, 'Help');

        $this->assertNull(Impersonate::make()->record($this->bo)->getModalDescription(), 'a pending request needs no form');
    }

    public function test_the_page_listens_for_answers()
    {
        $this->get('/ops')->assertOk()->assertSee('data-hibira-impersonation-approvals', false);
    }
}
