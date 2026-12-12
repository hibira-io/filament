# hibira-io/filament

<img src="art/cover.jpg" alt="hibira-io/filament" class="filament-hidden">

[![ci](https://github.com/hibira-io/filament/actions/workflows/ci.yml/badge.svg)](https://github.com/hibira-io/filament/actions/workflows/ci.yml)

Live notifications for [Filament](https://filamentphp.com) panels, on
[Hibira](https://hibira.io).

Most presence and lock plugins for Filament poll the server every few
seconds and keep their state in a database table. This one uses WebSockets
instead: a change reaches everyone at once, nothing polls, and a closed tab
drops out of "who's here" straight away instead of after a timeout. Hibira's
free plan covers 100 connections, enough for most admin teams.

| Who's online, and where | Edit locks |
| --- | --- |
| ![Who's online: four people, the page each is on, one away](art/online-users.png) | ![Banner: Support assistant, an AI agent, is editing this record](art/agent-lock.png) |
| **Live records** | **Waiting rooms** |
| ![Ken saved the post while Mei was editing it, and Load changes brings in his fields](art/live-record.png) | ![Waiting rooms page](art/waiting-rooms.png) |

Filament can already talk to any Pusher-compatible WebSocket service, once
you publish `config/filament.php`, uncomment its Echo block and fill in the
host, port and key. This plugin does that for you from the same `HIBIRA_*`
settings the rest of your app uses, and adds:

- **Live database notifications.** The bell updates the moment a
  notification is sent, instead of every 30 seconds.
- **A connection light** next to the user menu, so you can see at a glance
  whether the browser is connected.
- **A live channels widget** for the dashboard: channels in use, presence
  channels and the members in them.
- **Who's here.** Avatars in the page header show who else has the same page
  open.
- **Who's online.** A count next to the user menu shows who has the panel
  open right now and which page each person is on, plus a dashboard widget,
  a live online dot for user tables and an "Online now" filter. No polling
  and no `last_seen` writes on every request.
- **Edit locks.** One person edits a record at a time. Others see who holds
  it, can ask for it, and get it as soon as the holder hands it over or
  leaves, with no heartbeat polling and no lock table.
- **AI agents in the room.** When an AI agent edits a record, it shows up in
  the avatars with a robot face and takes the record's edit lock, just like
  a person, so nobody saves over its work and it never saves over theirs.
- **Live tables.** Resource tables refresh for everyone who has them open
  when records are saved or deleted, instead of polling.
- **Live Kanban boards.** Boards built with Flowforge, mokhosh/filament-kanban
  or asign's Kanban become multiplayer: a card someone moves moves on
  everyone's board, a card someone is dragging shows who has it and can't be
  picked up by anyone else, and a moved card says who moved it.
- **Live calendars.** Calendars built with saade/filament-fullcalendar or
  guava/calendar become multiplayer: an event someone is dragging shows who
  has it, a moved event says who moved it, and calendars reload when their
  events change anywhere.
- **Live comments.** Comment threads of commentions and
  parallax/filament-comments update the moment someone comments, and show
  who is typing, instead of polling.
- **Live job monitor.** croustibat/filament-jobs-monitor's tables update as
  jobs start, progress, finish and fail, instead of polling, and a failed
  job raises a notification.
- **Approval before impersonating.** With stechstudio/filament-impersonate,
  signing in as another user first needs an approver's OK in Hibira
  Approvals, and the user is told afterwards.
- **Import and export progress.** A progress bar shows how many rows of an
  import or export are done, chunk by chunk.
- **Team chat.** A Chat page for the panel's users, one to one or in
  groups, with unread counts, online status and message history.
- **Waiting rooms.** A Waiting rooms page to run a ticket drop or a launch:
  watch the line move live, pause, open, let more in, post a notice to
  everyone in line, or close the room when you sell out.

Supports Filament 3, 4 and 5. It builds on
[hibira-io/laravel](https://github.com/hibira-io/laravel), which sets up
broadcasting, push notifications and webhooks.

## Install

```sh
composer require hibira-io/filament
php artisan hibira:filament
```

`hibira:filament` sets everything up in one go and then checks it:

- adds the `HIBIRA_*` settings to `.env`, sets `BROADCAST_CONNECTION=hibira`
  and asks for your app ID, key and secret (copy them from your app page on
  [hibira.io/portal](https://hibira.io/portal); the free plan needs no card)
- turns on the broadcasting auth route and creates `routes/channels.php`,
  if your app doesn't have them yet
- creates the notifications table migration and offers to run it
- adds the plugin to each panel provider in `app/Providers/Filament`, with
  live notifications, who's here, who's online, live tables, live records
  and live Kanban on
- checks the connection, the broadcasting route, each panel's guard and
  user model, and reminds you to add your site to **Allowed origins**

Run it again at any time: it only changes what is missing. To check without
changing anything, run `php artisan hibira:filament --check`.

That's it. Filament's own JavaScript already includes Laravel Echo, so there
is nothing to build. You don't need `npm run build` for the panel, and you
don't need to publish `config/filament.php`.

### Setting it up by hand

```sh
composer require hibira-io/filament
php artisan hibira:install --no-echo
php artisan install:broadcasting --without-reverb --without-node
php artisan make:notifications-table
php artisan migrate
```

```ini
BROADCAST_CONNECTION=hibira
HIBIRA_APP_ID=your-app-id
HIBIRA_APP_KEY=your-app-key
HIBIRA_APP_SECRET=your-app-secret
HIBIRA_HOST=ws.hibira.io
```

Then add the plugin to your panel:

```php
use Hibira\Filament\HibiraPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(
            HibiraPlugin::make()
                ->databaseNotifications()
                ->presence()
                ->onlineUsers()
                ->liveTables()
                ->liveRecords()
                ->liveKanban()
        );
}
```

Until `HIBIRA_APP_KEY` is set the plugin stays out of the way: the panel
loads without Echo and database notifications keep polling.

## Live database notifications

`->databaseNotifications()` turns on the panel's notification bell and
turns off its polling. Every database notification then shows up straight
away, however it is sent, with no change to your code:

![The notification bell opens with a refund notice that arrived seconds ago, without polling](art/database-notifications.png)

```php
use Filament\Notifications\Notification;

Notification::make()
    ->title('Order #1024 shipped')
    ->success()
    ->sendToDatabase($user);

// Laravel notifications stored with the database channel too.
$user->notify(new OrderShipped($order));
```

Filament on its own only updates the bell for notifications sent with
`isEventDispatched: true`, and does it with a second queued job. The plugin
tells the bell itself, straight to Hibira, once per user when the request or
queued job that stored the notification ends. It also refreshes the bell itself, because Filament 4 and 5 only
start listening once a user already has a notification, so the first one
would otherwise wait for a page load. To go back to Filament's behaviour,
pass `->databaseNotifications(live: false)`.

Filament stores its database notifications from the queue, so keep
`php artisan queue:work` running (or use `QUEUE_CONNECTION=sync` while
developing). `hibira:filament` reminds you.

To send a toast that is not stored, to a user who is online now:

```php
Notification::make()
    ->title('Export ready')
    ->broadcast($user);
```

Both go out on the user's private channel (`App.Models.User.{id}` for the
default user model). The plugin lets each user listen on their own channel,
so you don't need a rule in `routes/channels.php`; a rule you write there
wins. The broadcasting auth route has to be on, which `hibira:filament`
does for you.

If you'd rather keep polling as a fallback, give it an interval:

```php
HibiraPlugin::make()->databaseNotifications(polling: '60s')
```

### Panels with their own guard

Echo authorizes private channels at `/broadcasting/auth`, which uses the
`web` guard by default. If your panel signs users in with another guard,
register the broadcasting routes with that guard, and point Echo at them if
you changed the path:

```php
// bootstrap/app.php
->withBroadcasting(__DIR__.'/../routes/channels.php', [
    'middleware' => ['web', 'auth:admin'],
])
```

```php
HibiraPlugin::make()->echoOptions(['authEndpoint' => '/admin/broadcasting/auth'])
```

## Connection light

A small dot next to the user menu shows the connection: green when
connected, amber while connecting, red when the service can't be reached and
grey when disconnected. Hovering shows the state in words.

![Green dot next to the user menu with the tooltip Connected to Hibira](art/connection-light.png)

Move it or turn it off:

```php
use Filament\View\PanelsRenderHook;

HibiraPlugin::make()->connectionStatus(renderHook: PanelsRenderHook::TOPBAR_END)
HibiraPlugin::make()->connectionStatus(false)
```

## Live channels widget

`->channelsWidget()` adds `HibiraChannelsWidget` to the dashboard. It shows:

![Dashboard widget: 13 live channels, 3 presence channels, 8 presence members](art/channels-widget.png)

- **Live channels**: channels with at least one subscriber
- **Presence channels**: channels that track who is online
- **Presence members**: members across all presence channels (someone in two
  rooms counts twice)

It refreshes every 10 seconds through the Channels HTTP API. API calls don't
count as messages on your plan.

To place it yourself, for example on a custom page or only for some users,
leave `->channelsWidget()` off and register the class like any other widget:

```php
use Hibira\Filament\Widgets\HibiraChannelsWidget;

$panel->widgets([HibiraChannelsWidget::class]);
```

## Who's here

`->presence()` shows the avatars of everyone else on the same page, next to
the page's header actions. Each page path is its own room, so people on the
posts list don't show up on a post's edit page.

![Avatars of Leo, Sara and Ken next to the Orders page header, with Leo's name on hover](art/whos-here.png)

```php
HibiraPlugin::make()->presence()
```

The plugin registers the presence channels itself and lets in anyone who may
use the panel (the same `canAccessPanel()` check Filament makes). Echo joins
them through `/broadcasting/auth`, so the broadcasting routes need to be on,
as for [live notifications](#live-database-notifications). Move the avatars
with `->presence(renderHook: PanelsRenderHook::TOPBAR_END)`.

## Who's online

`->onlineUsers()` shows who has the panel open right now, across every page.

```php
HibiraPlugin::make()->onlineUsers()
```

It adds:

- **A count next to the user menu.** Click it to see each person, the page
  they are on and whether they have switched to another tab (amber). Click a
  person to open the same page.
- **A dashboard widget**, `OnlineUsersWidget`, with the same list. Leave it
  off with `->onlineUsers(widget: false)` and register the class yourself.
- **A table column and filter** for your users resource:

```php
use Hibira\Filament\Tables\OnlineColumn;
use Hibira\Filament\Tables\OnlineFilter;

$table
    ->columns([
        OnlineColumn::make('online'),
        // ...
    ])
    ->filters([
        OnlineFilter::make(),
    ]);
```

![Users table with live online dots and a "Last seen 18 minutes ago" tooltip](art/online-column.png)

The dot turns green the moment someone opens the panel and grey when their
last tab closes. The filter asks Hibira who is online when the table loads.

Everyone signed in joins one presence channel for the panel, with the same
`canAccessPanel()` check as [who's here](#whos-here). Someone with five tabs
open counts once. The page each person is on is shared with client events,
so turn on **Client events** on your app page at
[hibira.io/portal](https://hibira.io/portal); without them the list still
shows who is online, just not where.

### Last seen

To store when each user last had the panel open, add a nullable timestamp
column to the users table and name it:

```php
HibiraPlugin::make()->onlineUsers(lastSeen: 'last_seen_at')
```

Hibira sends a `member_removed` webhook when a user's last tab closes, and the
plugin writes the time to that column. Turn on the webhook route
(`HIBIRA_WEBHOOK_PATH=hibira/webhook`, see
[hibira-io/laravel](https://github.com/hibira-io/laravel#webhooks)) and add
the URL under Webhooks on your app page. `OnlineColumn` then shows "Last seen
5 minutes ago" for people who are offline. Nothing is written while people
use the panel.

### Online over time

To chart how many people had the panel open, turn on the history:

```php
HibiraPlugin::make()->onlineUsers(history: true)
```

This adds an **Online over time** chart to the dashboard for the last 24
hours, 7 days or 30 days, with the peak for the range.

![Online over time chart for the last 7 days, with a peak of 11 online](art/online-history.png)

Run `php artisan migrate` once for the `hibira_online_samples` table. The
scheduler then runs `hibira:online-snapshot` every five minutes, so make sure
`php artisan schedule:run` runs every minute (as it does on Forge, Vapor and
Laravel Cloud). Each sample is one small row per panel. Samples older than 90
days are deleted; change that with `historyDays:`. A gap in the chart means no
samples were taken, for example while the scheduler was down.

Move the count with `->onlineUsers(renderHook: PanelsRenderHook::TOPBAR_END)`.

## Edit locks

Add `InteractsWithHibiraLock` to an edit page:

```php
use Filament\Resources\Pages\EditRecord;
use Hibira\Filament\Concerns\InteractsWithHibiraLock;

class EditPost extends EditRecord
{
    use InteractsWithHibiraLock;

    protected static string $resource = PostResource::class;
}
```

The first person to open a record holds its lock. Anyone else who opens it
sees who is editing, and Save is turned off for them. They can:

- **Ask to edit.** The holder gets a prompt with **Save and hand over**,
  which saves the holder's changes and passes the lock across.
- **Wait.** When the holder closes the page, the next person on it takes the
  lock within a few seconds.

Everyone on the edit page joins a presence channel for that record. When the
holder's connection drops, Hibira tells the others, and the server checks
Hibira's member list before moving the lock, so a stale lock never blocks
anyone and nothing polls. If Hibira can't be reached, the lock stays where it
is.

The holder is kept in your cache store, so use one that supports atomic
locks (`redis`, `database`, `memcached`, `dynamodb`, `file` or `array`).
Presence for locks works with or without `->presence()`.

## AI agents

![AI agents in your Filament team: robot avatars in "who's here", and the same edit lock as people](art/agents-cover.jpg)

Agents that change records, such as a [Laravel AI SDK](https://laravel.com/docs/ai)
tool, a support bot or an approved action from
[hibira-io/filament-approvals](https://github.com/hibira-io/filament-approvals),
can join a record's page the same way a person does. Wrap the change in
`Agent::edit()`:

```php
use Hibira\Filament\Agents\Agent;

Agent::make('support-assistant')
    ->name('Support assistant')
    ->edit($order, function () use ($order) {
        $order->update(['status' => 'refunded']);
    });
```

While the callback runs:

- **The agent shows up in "Who's here"** on the record's view and edit pages,
  with a robot avatar and an "AI agent" label. Pass `->avatar($url)` for your
  own image.
- **It holds the edit lock.** People on the edit page see a banner saying the
  agent is editing, and their Save button is off.
- **It lets go when done**, even if the callback throws. The next person on
  the page takes the lock and their form reloads with the agent's changes.

| The agent is editing | It's done, its changes are loaded |
| --- | --- |
| ![Banner: Support assistant, an AI agent, is editing this record](art/agent-lock.png) | ![Toast: You can edit now. We loaded the latest changes](art/agent-done.png) |

The agent follows the lock rules too. If a person is editing the record,
`edit()` throws `RecordLockedException` without running the callback. Pass
`wait:` to ask them for it instead: they get the usual **Save and hand over**
prompt, and the agent waits up to that many seconds for the record.

![Banner: Support assistant asks to edit this record, with Not now and Save and hand over](art/agent-asks.png)

In a Laravel AI SDK tool, tell the model when the record is busy so it can
say so or try later:

```php
use Hibira\Filament\Agents\Agent;
use Hibira\Filament\Agents\RecordLockedException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class RefundOrder implements Tool
{
    public function handle(Request $request): string
    {
        $order = Order::findOrFail($request['order_id']);

        try {
            return Agent::for(SupportAssistant::class)->edit($order, function () use ($order) {
                $order->refund();

                return "Order {$order->id} refunded.";
            }, wait: 20);
        } catch (RecordLockedException $e) {
            return "{$e->holder['name']} is editing this order right now. Try again later.";
        }
    }

    // description() and schema() as usual.
}
```

`Agent::for()` names the agent after a class: `SupportAssistant` becomes
"Support Assistant".

The agent appears in every panel that uses this plugin and has a resource for
the record's model, and takes the lock of each edit page that uses
`InteractsWithHibiraLock`. Limit it with `->panels('admin')`.

Agents run in a queued job or a request, not a browser, so they can't keep a
WebSocket open. They are kept in your cache store and announced to the page
with events instead. If the agent's process dies, it times out after five
minutes (`->ttl(seconds)`). For longer work, call `touch()` on the session the
callback receives, or use `start()` and `stop()` yourself:

```php
$session = Agent::make('importer')->start($record);

try {
    foreach ($rows as $row) {
        // ...
        $session->touch();
    }
} finally {
    $session->stop();
}
```

## Live tables

`->liveTables()` refreshes tables for everyone who has them open, whenever
one of their records is created, updated, deleted or restored: in the
panel, in a queued job, an API controller or a console command. That covers
resource list pages, relation managers (a post's comments, an order's
items) and table widgets.

![A new order, #4801 from Lucia Romero, at the top of the Orders table without a reload](art/live-tables.png)

```php
HibiraPlugin::make()->liveTables()
```

Changes are collected and sent once when the request or queued job ends, so
an import of a thousand rows refreshes each open table once per chunk, not a
thousand times. Browsers wait 300 ms after the last message before
refreshing.

The plugin watches the models of the panel's resources and of their
relation managers. For other tables, such as a table widget that lists
another model, pass it:

```php
HibiraPlugin::make()->liveTables(models: [AuditEntry::class])
```

Only Eloquent model events are seen. After a mass update through the query
builder, mark the table yourself:

```php
Post::query()->where('draft', true)->update(['draft' => false]);

app(\Hibira\Filament\LiveTables::class)->touch(Post::class);
```

## Live records

`->liveRecords()` keeps view and edit pages up to date when their record is
changed somewhere else: by a teammate, a queued job, an API call or an AI
agent.

```php
HibiraPlugin::make()->liveRecords()
```

- **View pages** show the new values at once.
- **Edit pages** say who changed the record, with a **Load changes** button.
  It loads only the fields they changed, so your other unsaved edits stay.
  If the record is deleted, the page says so.

![Ken saved the post while Mei was editing it: the page says so, and Load changes brings in only his fields](art/live-record.png)

Messages name the changed fields and who changed them, never their values.
Edit pages that use [edit locks](#edit-locks) are kept up to date by the
lock instead. Like live tables, only Eloquent model events are seen.

## Live Kanban

`->liveKanban()` makes the Kanban boards in your panel multiplayer. It works
with the boards of these plugins as they are, with no changes to your board
pages:

- [Flowforge](https://github.com/Relaticle/flowforge) (`relaticle/flowforge`)
- [Kanban](https://github.com/mokhosh/filament-kanban) by Mo Khosh (`mokhosh/filament-kanban`)
- [Kanban](https://filamentphp.com/plugins/asign-kanban) by asign (`asignua/filament-kanban`)

```php
HibiraPlugin::make()->liveKanban()
```

- **Moves show up everywhere.** When someone moves a card, everyone else's
  board updates. A board is never redrawn while you are dragging a card; it
  catches up as soon as you let go.
- **Who's moving what.** While someone drags a card, the others see it
  outlined in that person's color with their name and avatar, and can't
  pick it up until they let go.
- **Who moved it.** Right after a move, the card says who moved it for a few
  seconds.
- **Changes from elsewhere.** Boards also refresh when a card is saved
  somewhere else: an edit page, a queued job, an API call.

![Ken is dragging a card on his board; on Mei's board the same card is outlined with his name](art/live-kanban.png)

![Ken drops the card in Done; a moment later it is in Done on Mei's board too, saying Ken moved it](art/live-kanban-moved.png)

Turn on **Client events** on your app page at
[hibira.io/portal](https://hibira.io/portal): who's dragging what travels
between browsers as client events.

The plugin watches the models of the panel's resources. If a board's cards
are another model, pass it, so the board refreshes when its cards change
elsewhere:

```php
HibiraPlugin::make()->liveKanban(models: [Task::class])
```

**Your own board.** Any Livewire page can join in. Give it a
`getHibiraKanbanModel()` method that returns the cards' model, and put a
`data-hibira-kanban-card` attribute with the record's key on each card:

```php
public function getHibiraKanbanModel(): string
{
    return Task::class;
}
```

```blade
<div data-hibira-kanban-card="{{ $task->getKey() }}">{{ $task->title }}</div>
```

**asign's realtime option.** asign's Kanban can refresh its boards by
itself over any Pusher-compatible service, so it works on Hibira too. Point
Laravel's broadcasting at Hibira (`php artisan hibira:filament` does that)
and set `FILAMENT_KANBAN_REALTIME=true`. When it is on, `->liveKanban()`
leaves the refreshing to asign and adds the dragging and "moved by" hints.

## Live calendars

| ![Mei sees a ring and a tag on the event Ken is dragging: Ken Ito is moving this](art/live-calendar-dragging.png) | ![After Ken drops it, Mei's calendar shows the event at its new time and a toast: Ken Ito moved Design review](art/live-calendar-moved.png) |
|---|---|

`->liveCalendar()` makes the calendars in your panel multiplayer. It works
with the calendar widgets of these plugins as they are:

- [FullCalendar](https://github.com/saade/filament-fullcalendar) by Saade (`saade/filament-fullcalendar`)
- [Calendar](https://github.com/GuavaCZ/calendar) by Guava (`guava/calendar`)

```php
HibiraPlugin::make()->liveCalendar()
```

- **Who's moving what.** While someone drags an event, the others see it
  outlined in that person's color with their name and avatar, and can't
  pick it up until they let go.
- **Who moved it.** After a move or a new time, everyone else gets a short
  notice naming who changed which event, and the event moves on their
  calendar too.
- **Changes from elsewhere.** Calendars reload their events when one is
  saved anywhere: the calendar's own edit modal, a resource page, a queued
  job, an API call. A calendar is never reloaded while you are dragging.

Turn on **Client events** on your app page at
[hibira.io/portal](https://hibira.io/portal): who's dragging what travels
between browsers as client events.

The plugin watches the models of the panel's resources. If a calendar's
events are another model, pass it:

```php
HibiraPlugin::make()->liveCalendar(models: [Meeting::class])
```

FullCalendar widgets name their model, so they reload only when it changes.
Guava calendars reload when any watched model changes; give one a
`getHibiraCalendarModels()` method to narrow that down. Any other Livewire
calendar can join with the same method, and a
`data-hibira-calendar-event` attribute on each event.

## Live comments

![Above the comment box: Ken Ito is typing](art/live-comments-typing.png)

`->liveComments()` makes comment threads live. It works with the threads of
these plugins as they are:

- [Commentions](https://github.com/kirschbaum-development/commentions) by Kirschbaum (`kirschbaum-development/commentions`)
- [Comments](https://github.com/parallax/filament-comments) by Parallax (`parallax/filament-comments`)

```php
HibiraPlugin::make()->liveComments()
```

- **Comments appear at once** for everyone who has the record open, with
  replies, edits, deletions and reactions too. You can turn off
  Commentions' `->poll()`.
- **Who's typing.** While someone writes a comment, the others see their
  avatar and "Mia is typing…" over the editor.
- **Mentions reach people right away.** Commentions' mention notifications
  show up at once when they go to the database channel and
  `->databaseNotifications()` is on.

Messages name who commented, never what they wrote. Typing travels between
browsers as client events, so turn on **Client events** for your app.

For a thread of your own, pass its comment model and its Livewire component
(it needs a public `$record`). Comments are matched to their record by a
`commentable` or `subject` morph:

```php
HibiraPlugin::make()->liveComments(models: [Note::class], components: [NotesThread::class])
```

## Live job monitor

![The job monitor table updates by itself and a toast says Job failed: SyncInventory, it threw RuntimeException](art/live-jobs-failed.png)

`->liveJobs()` keeps the tables of
[Jobs monitor](https://github.com/croustibat/filament-jobs-monitor)
(`croustibat/filament-jobs-monitor`) up to date as jobs start, report
progress, finish and fail, and turns their polling off.

```php
HibiraPlugin::make()->liveJobs(
    notify: fn () => User::where('is_admin', true)->get(),
)
```

- **No polling.** Rows change as the worker saves them, at most once a
  second per worker, so progress in a loop doesn't flood anyone.
- **Failed jobs say so.** Everyone looking at a job table gets a
  notification naming the job and the exception's class. The exception's
  message stays on your server, since it can hold customer data.
- **Tell the right people.** `notify:` sends a database notification to the
  users it returns, once per job class every ten minutes, so a job retried
  a thousand times is one notification.

Pass the models of other job tables with `models: [JobRun::class]`.

## Approval before impersonating

| ![Ask to sign in as Ken Ito: a reason box and an Ask for approval button](art/impersonate-reason.png) | ![Toast: Sara Park approved. Press Impersonate again to continue](art/impersonate-approved.png) |
|---|---|

`->impersonationApprovals()` puts an approval step in front of
[Filament Impersonate](https://github.com/stechstudio/filament-impersonate)
(`stechstudio/filament-impersonate`, 3.x and later). The approver answers
on a page Hibira hosts, from their phone, without signing in to the panel.

```php
HibiraPlugin::make()->impersonationApprovals(
    approvers: ['lee@example.com'],
)
```

1. Pressing **Impersonate** asks for a reason, and sends the request to
   [Hibira Approvals](https://hibira.io/approvals).
2. The approvers get it by push, email or chat, as your Approvals workspace
   sends it. The person asking sees the answer live in the panel.
3. Once approved, pressing **Impersonate** again signs them in. An approval
   works once.
4. The user who was impersonated gets a notification naming who signed in
   and who approved it.

| Option | Default | |
| --- | --- | --- |
| `approvers:` | none | Emails of your Approvals workspace's members who decide, or a closure that gets the impersonator and the target. Without approvers, the person asking shares the request's link. |
| `quorum:` | 1 | How many approvers must agree. |
| `expiresInMinutes:` | 30 | When an unanswered request expires. |
| `requireReason:` | `true` | Ask for a reason before sending the request. |
| `notifyImpersonated:` | `true` | Tell the user afterwards. |
| `skip:` | none | A closure that returns `true` for impersonations that need no approval, such as a super admin's. |

If Hibira can't be reached, nobody gets in: the request fails closed.
Approvals uses your app's `HIBIRA_APP_*` key and secret; approvers and
quorum need an Approvals workspace's app.

## Import and export progress

Filament runs imports and exports as queued jobs and tells you when they are
finished. `->importProgress()` also shows how far along they are: a small
card in the corner fills up as each chunk of rows is processed, and goes
away a few seconds after the last one.

![Card in the corner while exporting orders: 500 of 1,201 rows, 42%](art/import-progress.png)

```php
HibiraPlugin::make()->importProgress()
```

It works with Filament's own `ImportAction` and `ExportAction`, including
custom importers and exporters, and picks up imports that were already
running when the page loads. The card only goes to the user who started the
import.

## Team chat

`->chat()` adds a **Chat** page and a chat button with the unread count to
the top bar. Panel users can message each other one to one or start a group,
see who is online, and scroll back through earlier messages.

![Chat page: Leo tells Mia the refund is approved and Mia replies; Sara's chat has one unread message](art/team-chat.png)

```php
HibiraPlugin::make()->chat()
```

Messages are stored by Hibira's Chat API, so there are no tables to migrate
and nothing to queue. The Chat API is in beta and is turned on per account:
ask us at [hibira.io](https://hibira.io) to turn it on. Until then the Chat
page says chat is unavailable.

How it fits together:

- Each browser signs in to Hibira as its panel user, through a route the
  plugin adds to the panel (`/admin/hibira/user-auth`). New messages, read
  receipts and online status arrive over that sign-in, with no channel per
  conversation.
- Anyone who may use the panel (`canAccessPanel()`) can chat. Users are
  found by `name` and `email`; pass other columns with
  `->chat(searchColumns: ['name', 'username'])`.
- Chat users are named `<panel>.<user key>`, so each panel has its own
  conversations.
- A group holds up to 50 people. Messages are up to 4,000 characters.

Hide the page from the navigation with `->chat(navigation: false)` (the top
bar button still links to it), or move the button with
`->chat(buttonRenderHook: PanelsRenderHook::TOPBAR_END)`.

Every message counts as one message per member toward your plan, like any
other event.

### Keep the chat in your own database

With `hibira-io/laravel` 0.9 and `HIBIRA_CHAT_DRIVER=local`, the same Chat
page and button store conversations and messages in your app's database
instead of Hibira's Chat API:

```sh
php artisan hibira:chat:install --driver=local && php artisan migrate
```

- Messages are written through the page into your tables, each in one
  transaction with its hint. Hibira only carries hints such as
  `{"id": "01J…", "rev": 12}` on the user's private channel
  `private-chat-user.{id}`. The page then loads what is new through
  Livewire calls.
- Channel auth is your app's `/broadcasting/auth`: only the user themself
  can subscribe to their channel. Non-members get nothing for a conversation.
- Conversations started on a panel are tagged with that panel, and each
  panel lists only its own. Chat IDs are your user keys.
- No Chat API plan is needed, and nothing falls back to Hibira's storage.
  Online dots are not shown in this mode. See
  [hibira-io/laravel](https://github.com/hibira-io/laravel#chat-in-your-own-database-customer-managed)
  for the outbox, routes and settings.

## Waiting rooms

`->waitingRooms()` adds a **Waiting rooms** page for the
[waiting rooms](https://github.com/hibira-io/laravel#waiting-rooms) that
protect your routes with `Route::middleware('hibira.waiting:presale')`.
It needs hibira-io/laravel 0.4 or later.

```php
HibiraPlugin::make()->waitingRooms()
```

![Waiting rooms page](art/waiting-rooms.png)

Each room shows how many people are waiting, how far the line has got, the
rate per minute and about how long the last person in line will wait. The
numbers update live from the room's status channel, and the page refreshes
every 15 seconds as well. From the page you can:

- **Pause** (the line keeps its places) and **Open** again.
- **Let in now:** move the line forward by a number of visitors, even while
  paused.
- **Notice:** a message shown at once to everyone on the waiting page, such
  as "Restock at 3pm". Leave it empty to remove it.
- **Close** when you sell out: nobody new can join, and people already let
  in keep their pass until it expires.
- Create a room, change its title, rate or opening time, open its waiting
  page, or delete it.

Every panel user may open the page unless you say who can:

```php
HibiraPlugin::make()->waitingRooms(
    authorize: fn ($user) => $user->is_admin,
    navigationGroup: 'Shop',
)
```

Rooms are listed from Hibira. A Hibira server that cannot list rooms yet
shows only the rooms you name: `->waitingRooms(rooms: ['presale'])`.

## Secretary

`->secretary()` adds [Hibira Secretary](https://hibira.io) to the
panel: an assistant that works the panel for the signed-in user. Ask it to
"mark order 1002 as shipped with a note that it went by DHL", and it finds
the order, fills in the form and asks before it saves. It works in the
user's own browser with their own permissions, so it can only do what they
could do by hand. It never types on sign-in or password pages, and it waits
for the user to approve anything that saves, sends, deletes or pays.

```php
HibiraPlugin::make()->secretary()
```

Create a workspace on the Secretary page of
[hibira.io/portal](https://hibira.io/portal), add your panel's address to its
sites, and put its keys in `.env`:

```dotenv
HIBIRA_SECRETARY_KEY=pk_...
HIBIRA_SECRETARY_SECRET=sk_...
```

![Secretary in a Filament panel](art/secretary.png)

The secret key stays on your server: the plugin adds a
`hibira/secretary/session` route to the panel that signs the panel user in
and gives the browser a session token for that user only. The assistant
follows the app locale, and keeps working across `->spa()` page changes.
Without both keys the panel shows no assistant. Secretary does not need a
Realtime app, so it works on a panel without `HIBIRA_APP_KEY`.

## Echo options

The plugin builds these Echo options from `config/hibira.php`:

| Option | From |
| --- | --- |
| `key` | `HIBIRA_APP_KEY` |
| `wsHost` | `HIBIRA_HOST` (default `ws.hibira.io`) |
| `wsPort`, `wssPort` | `HIBIRA_PORT` (default `443`) |
| `forceTLS` | `HIBIRA_SCHEME` is `https` |
| `cluster` | always `hkg`; pusher-js requires one but ignores it once `wsHost` is set |

Anything else can be added or replaced with `->echoOptions([...])`.

The settings are applied only while the panel with the plugin is being
served, so other panels keep their own `filament.broadcasting.echo` config.

## Translations

Everything the plugin shows comes in English, Traditional Chinese,
Simplified Chinese, Japanese, Korean, Thai and Vietnamese, following the app
locale. To change the wording:

```sh
php artisan vendor:publish --tag=hibira-filament-translations
```

## Development

```sh
composer install
composer test
```

## 中文摘要

Filament 3/4/5 插件，把面板的 Laravel Echo 接到 Hibira。`composer require hibira-io/filament`
後執行 `php artisan hibira:filament`，一條命令就會寫好 `.env` 設定、開啟廣播授權路由、建立通知資料表，
並把插件加進 Panel，最後檢查連線與設定。功能：所有資料庫通知一存入就即時更新鈴鐺（不必加
`isEventDispatched`）、連線指示燈、誰在線、編輯鎖、AI 代理、即時表格（含關聯表與表格小工具）、
即時行事曆（`->liveCalendar()`，saade/filament-fullcalendar 與 guava/calendar 不用改程式：看得到誰正在拖哪個行程、別人改了馬上更新）、
即時留言（`->liveComments()`，commentions 與 parallax/filament-comments：留言立刻出現、顯示誰正在輸入，不必輪詢）、
即時工作監控（`->liveJobs()`，croustibat/filament-jobs-monitor 的表格不再輪詢，工作失敗時跳出通知，`notify:` 指定要通知的人）、
模擬登入審批（`->impersonationApprovals()`，stechstudio/filament-impersonate 模擬登入前要先經過 Hibira Approvals 核准，被模擬的使用者事後會收到通知）、
即時 Kanban 看板（`->liveKanban()`，Flowforge、mokhosh/filament-kanban 與 asign Kanban 的看板不用改程式就能多人協作：別人移動卡片你的看板馬上更新、
有人正在拖的卡片會標出是誰而且別人拖不動、移動後顯示是誰移的）、全站在線名單（`->onlineUsers()`，`history: true` 另有在線人數趨勢圖：右上角顯示幾人在線與各自所在頁面，另有儀表板小工具、使用者表格的即時在線欄位與「現在在線上」篩選，
可用 `member_removed` webhook 記錄最後上線時間）、即時記錄（查看頁自動更新，編輯頁提示誰改了並可載入對方的修改）、匯入匯出進度與團隊聊天。團隊聊天也能設 `HIBIRA_CHAT_DRIVER=local`（hibira-io/laravel 0.9），把對話存在你自己的資料庫，Hibira 只送提示，不經過 Chat API。
`->waitingRooms()` 加上「等候室」頁面：即時看排隊人數與放行進度，可暫停、開放、立即放行、對排隊的人發布公告，
售完時關閉等候室（需要 hibira-io/laravel 0.4 以上）。
`->secretary()` 加上 Hibira Secretary 助理：替登入的使用者操作面板，在使用者自己的瀏覽器裡、以使用者的權限執行，
儲存、送出、刪除或付款前都會先徵求同意，也不會在登入或密碼頁面輸入。在 `.env` 設定 `HIBIRA_SECRETARY_KEY` 與
`HIBIRA_SECRETARY_SECRET`，私密金鑰只留在伺服器。

## License

[MIT](LICENSE)
