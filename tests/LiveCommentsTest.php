<?php

namespace Hibira\Filament\Tests;

use Filament\Facades\Filament;
use Hibira\Filament\LiveComments;
use Hibira\Filament\Tests\Fixtures\Live\PlainWidget;
use Hibira\Filament\Tests\Fixtures\Post;
use Hibira\Filament\Tests\Fixtures\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Kirschbaum\Commentions\Comment;
use Kirschbaum\Commentions\CommentReaction;
use Kirschbaum\Commentions\Livewire\Comments;
use Livewire\Livewire;
use Mockery;
use Pusher\Pusher;

class LiveCommentsTest extends TestCase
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

    protected function tearDown(): void
    {
        Relation::morphMap([], false);
        parent::tearDown();
    }

    protected function signIn(): User
    {
        $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'x']);
        $this->actingAs($user);

        Filament::setCurrentPanel(Filament::getPanel('ops'));
        Filament::bootCurrentPanel();

        return $user;
    }

    public function test_installed_comment_models_are_watched()
    {
        $this->assertSame([Comment::class, CommentReaction::class], app(LiveComments::class)->models());
    }

    public function test_a_comment_thread_gets_live_comments()
    {
        $this->signIn();
        $post = Post::create(['title' => 'Order 1024']);

        Livewire::test(Comments::class, ['record' => $post])
            ->assertSee('data-hibira-live-comments', false)
            ->assertSee(LiveComments::channel('ops', Post::class, $post->getKey()), false)
            ->assertSee('commentions:refresh', false)
            ->assertSee('is typing', false);

        Livewire::test(PlainWidget::class)->assertDontSee('data-hibira-live-comments', false);
    }

    public function test_the_record_of_a_comment_and_a_reaction_is_found()
    {
        $post = Post::create(['title' => 'Order 1024']);
        $comment = Comment::create(['commentable_type' => Post::class, 'commentable_id' => $post->id, 'body' => 'Shipped?']);
        $reaction = CommentReaction::create(['comment_id' => $comment->id, 'reaction' => '👍']);

        $this->assertSame([Post::class, $post->id], LiveComments::ownerOf($comment));
        $this->assertSame([Post::class, $post->id], LiveComments::ownerOf($reaction));
    }

    public function test_morph_aliases_are_followed()
    {
        Relation::morphMap(['post' => Post::class]);
        $comment = new Comment(['commentable_type' => 'post', 'commentable_id' => 7]);

        $this->assertSame([Post::class, 7], LiveComments::ownerOf($comment));
    }

    public function test_a_new_comment_tells_the_thread_once_and_names_who_wrote_it()
    {
        $this->signIn();
        $post = Post::create(['title' => 'Order 1024']);
        app(LiveComments::class)->flush();
        $this->triggered = [];

        $comment = Comment::create(['commentable_type' => Post::class, 'commentable_id' => $post->id, 'body' => 'Shipped?']);
        CommentReaction::create(['comment_id' => $comment->id, 'reaction' => '👍']);

        $this->assertSame([], $this->triggered, 'nothing is sent before the request ends');

        app(LiveComments::class)->flush();

        $this->assertCount(1, $this->triggered);
        [$channel, $event, $data] = $this->triggered[0];
        $this->assertSame('presence-'.LiveComments::channel('ops', Post::class, $post->id), $channel);
        $this->assertSame(LiveComments::EVENT, $event);
        $this->assertSame('Ada', $data['by']['name']);
        $this->assertArrayNotHasKey('body', $data, 'what was written stays in the database');
    }
}
