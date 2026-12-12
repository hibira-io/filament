<?php

namespace Hibira\Filament\Tests;

use Filament\Facades\Filament;
use Hibira\Filament\Pages\Chat;
use Hibira\Filament\Tests\Fixtures\User;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/**
 * The panel chat on the customer-managed driver (HIBIRA_CHAT_DRIVER=local,
 * hibira-io/laravel 0.9+): conversations live in the app's database and the
 * Chat API is never called.
 */
class LocalChatTest extends TestCase
{
    protected User $ada;

    protected User $bob;

    protected User $cy;

    protected function setUp(): void
    {
        if (! class_exists('Hibira\\Laravel\\Chat\\Local\\LocalChat')
            || ! \Hibira\Laravel\HibiraServiceProvider::localChatSupported()) {
            $this->markTestSkipped('Needs hibira-io/laravel 0.9 with the local chat driver.');
        }
        parent::setUp();
        $file = (new \ReflectionClass('Hibira\\Laravel\\HibiraServiceProvider'))->getFileName();
        $this->loadMigrationsFrom(dirname($file, 2).'/database/migrations');

        $this->ada = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'x']);
        $this->bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'x']);
        $this->cy = User::create(['name' => 'Cy', 'email' => 'cy@example.com', 'password' => 'x']);

        Http::preventStrayRequests();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);
        $app['config']->set('hibira.chat.driver', 'local');
        $app['config']->set('hibira.chat.local.user_model', User::class);
        $app['config']->set('hibira.chat.local.outbox.delivery', 'worker');
    }

    public function test_one_to_one_chats_have_one_conversation_in_the_app_database()
    {
        $this->actingAs($this->ada);
        $first = Livewire::test(Chat::class)->call('startConversation', [(string) $this->bob->id])->effects['returns'][0];

        $this->assertSame('Bob', $first['title']);
        $this->assertTrue($first['direct']);
        $this->assertEqualsCanonicalizing([(string) $this->ada->id, (string) $this->bob->id], $first['members']);

        $this->actingAs($this->bob);
        $again = Livewire::test(Chat::class)->call('startConversation', [(string) $this->ada->id])->effects['returns'][0];

        $this->assertSame($first['id'], $again['id']);
        $this->assertSame('Ada', $again['title']);
        $this->assertDatabaseCount('chat_conversations', 1);
    }

    public function test_members_send_read_and_load_new_messages()
    {
        $this->actingAs($this->ada);
        $id = Livewire::test(Chat::class)->call('startConversation', [(string) $this->bob->id, (string) $this->cy->id], 'Launch')->effects['returns'][0]['id'];
        $sent = Livewire::test(Chat::class)->call('sendMessage', $id, '  Ship it  ')->effects['returns'][0];
        $this->assertSame('Ship it', $sent['text']);
        $this->assertSame(1, $sent['seq']);

        $this->actingAs($this->bob);
        $page = Livewire::test(Chat::class);
        $list = $page->call('loadConversations')->effects['returns'][0];
        $this->assertSame('Launch', $list[0]['title']);
        $this->assertSame(1, $list[0]['unread']);

        $opened = $page->call('openConversation', $id)->effects['returns'][0];
        $this->assertSame(['Ship it'], array_column($opened['messages'], 'text'));
        $this->assertSame(0, $page->call('loadConversations')->effects['returns'][0][0]['unread']);

        $this->actingAs($this->ada);
        Livewire::test(Chat::class)->call('sendMessage', $id, 'Today');
        $this->actingAs($this->bob);
        $new = Livewire::test(Chat::class)->call('newMessages', $id, 1)->effects['returns'][0];
        $this->assertSame(['Today'], array_column($new, 'text'));
    }

    public function test_outsiders_get_nothing()
    {
        $this->actingAs($this->ada);
        $id = Livewire::test(Chat::class)->call('startConversation', [(string) $this->bob->id])->effects['returns'][0]['id'];
        Livewire::test(Chat::class)->call('sendMessage', $id, 'secret');

        $this->actingAs($this->cy);
        $page = Livewire::test(Chat::class);
        $this->assertNull($page->call('openConversation', $id)->effects['returns'][0]);
        $this->assertSame([], $page->call('newMessages', $id, 0)->effects['returns'][0]);
        $this->assertNull($page->call('sendMessage', $id, 'hi')->effects['returns'][0]);
        $this->assertSame([], $page->call('loadConversations')->effects['returns'][0]);
    }

    public function test_hints_carry_no_text()
    {
        $this->actingAs($this->ada);
        $id = Livewire::test(Chat::class)->call('startConversation', [(string) $this->bob->id])->effects['returns'][0]['id'];
        Livewire::test(Chat::class)->call('sendMessage', $id, 'nothing to see');

        $payloads = \Hibira\Laravel\Chat\Local\Models\OutboxEvent::query()->get()->map(fn ($e) => json_encode($e->payload))->implode("\n");
        $this->assertStringNotContainsString('nothing to see', $payloads);
        $this->assertStringContainsString('"seq":1', $payloads);
    }
}
