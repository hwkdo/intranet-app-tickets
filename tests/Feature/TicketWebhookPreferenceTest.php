<?php

declare(strict_types=1);

use App\Data\UserSettings;
use App\Models\User;
use Hwkdo\IntranetAppBase\Services\TaskService;
use Hwkdo\IntranetAppTickets\Data\UserSettings as TicketUserSettings;
use Hwkdo\IntranetAppTickets\Enums\ZammadWebhookOutcomeStatus;
use Hwkdo\IntranetAppTickets\Events\TicketUpdated;
use Hwkdo\IntranetAppTickets\Models\TicketReadState;
use Hwkdo\IntranetAppTickets\Models\ZammadWebhookOutcome;
use Hwkdo\IntranetAppTickets\Services\TicketReadStateService;
use Hwkdo\IntranetAppTickets\Services\ZammadWebhookOutcomeRecorder;
use Hwkdo\IntranetAppTickets\Webhooks\Jobs\ZammadWebhookJob;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\WebhookClient\Models\WebhookCall;

beforeEach(function (): void {
    Permission::findOrCreate('see-app-tickets', 'web');
    Role::findOrCreate((string) config('intranet-app-tickets.roles.user.name'), 'web');
});

test('ticket webhooks are enabled until the user turns them off', function () {
    $user = User::factory()->create();

    expect($user->settings->app->tickets)->toBeInstanceOf(TicketUserSettings::class)
        ->and($user->settings->app->tickets->webhooksEnabled)->toBeTrue();
});

test('zammad webhook job discards the update when the customer disabled ticket webhooks', function () {
    Event::fake([TicketUpdated::class]);

    $user = ticketsWebhookPreferenceUser();
    $user->settings = $user->settings->updateAppSettings('tickets', [
        'webhooksEnabled' => false,
    ]);
    $user->save();

    $webhookCall = WebhookCall::create([
        'name' => 'tickets-zammad',
        'url' => 'https://example.com/webhooks/zammad',
        'headers' => [],
        'payload' => [
            'ticket' => [
                'id' => 81,
                'number' => '10081',
                'title' => 'Webhook Test',
                'customer' => [
                    'email' => $user->email,
                ],
            ],
            'article' => [
                'id' => 104,
                'internal' => false,
                'sender' => 'Agent',
                'body' => 'Agent reply',
            ],
        ],
    ]);

    (new ZammadWebhookJob($webhookCall))->handle(
        app(TicketReadStateService::class),
        app(ZammadWebhookOutcomeRecorder::class),
    );

    $outcome = ZammadWebhookOutcome::query()->where('webhook_call_id', $webhookCall->id)->first();

    expect(TicketReadState::query()->where('user_id', $user->id)->exists())->toBeFalse();
    expect($outcome)->not->toBeNull()
        ->and($outcome->status)->toBe(ZammadWebhookOutcomeStatus::SkippedDisabled)
        ->and($outcome->user_id)->toBe($user->id);

    Event::assertNotDispatched(TicketUpdated::class);
});

test('unread ticket tasks and the apps menu count stay visible while webhooks are enabled', function () {
    $user = ticketsWebhookPreferenceUser();
    ticketsUnreadState($user);

    $tasks = app(TaskService::class)->getTasksForUser($user);

    expect($tasks)->toHaveCount(1)
        ->and($tasks->first()->title)->toBe('Ticket #10081')
        ->and($tasks->first()->appIdentifier)->toBe('tickets');
});

test('turning ticket webhooks off clears open unread marks for that user', function () {
    $user = ticketsWebhookPreferenceUser();
    $other = User::factory()->create();
    ticketsUnreadState($user);
    TicketReadState::query()->create([
        'user_id' => $user->id,
        'zammad_ticket_id' => 82,
        'ticket_number' => '10082',
        'ticket_title' => 'Schon gelesen',
        'has_unread' => false,
        'last_notified_at' => now(),
    ]);
    TicketReadState::query()->create([
        'user_id' => $other->id,
        'zammad_ticket_id' => 83,
        'ticket_number' => '10083',
        'ticket_title' => 'Fremdes Ticket',
        'has_unread' => true,
        'last_notified_at' => now(),
    ]);

    $user->settings = $user->settings->updateAppSettings('tickets', [
        'webhooksEnabled' => false,
    ]);
    $user->save();

    $cleared = TicketReadState::query()->where('user_id', $user->id)->where('zammad_ticket_id', 81)->first();
    $alreadyRead = TicketReadState::query()->where('user_id', $user->id)->where('zammad_ticket_id', 82)->first();
    $foreign = TicketReadState::query()->where('user_id', $other->id)->where('zammad_ticket_id', 83)->first();

    expect($cleared)->not->toBeNull()
        ->and($cleared->has_unread)->toBeFalse();
    expect($alreadyRead)->not->toBeNull()
        ->and($alreadyRead->has_unread)->toBeFalse();
    expect($foreign)->not->toBeNull()
        ->and($foreign->has_unread)->toBeTrue();
});

test('saving ticket settings while webhooks stay enabled keeps unread marks', function () {
    $user = ticketsWebhookPreferenceUser();
    ticketsUnreadState($user);

    $user->settings = $user->settings->updateAppSettings('tickets', [
        'webhooksEnabled' => true,
    ]);
    $user->save();

    expect(TicketReadState::query()->where('user_id', $user->id)->where('zammad_ticket_id', 81)->first())
        ->not->toBeNull()
        ->has_unread->toBeTrue();
});

test('the tickets settings page clears unread marks when webhooks are switched off', function () {
    $user = ticketsWebhookPreferenceUser();
    ticketsUnreadState($user);

    $this->actingAs($user);

    Livewire::test('intranet-app-base::user-settings', ['appIdentifier' => 'tickets'])
        ->set('userSettings.webhooksEnabled', false)
        ->call('save');

    expect($user->fresh()->settings->app->tickets->webhooksEnabled)->toBeFalse();
    expect(TicketReadState::query()->where('user_id', $user->id)->where('zammad_ticket_id', 81)->first())
        ->not->toBeNull()
        ->has_unread->toBeFalse();
});

test('unread ticket tasks disappear from dashboard and apps menu when webhooks are disabled', function () {
    $user = ticketsWebhookPreferenceUser();
    $settings = UserSettings::from($user->settings);
    $settings->app->updateApp('tickets', ['webhooksEnabled' => false]);
    $user->settings = $settings;
    $user->save();
    ticketsUnreadState($user);

    $tasks = app(TaskService::class)->getTasksForUser($user->fresh());

    expect($tasks)->toHaveCount(0);
});

test('tickets user settings page shows the webhook switch', function () {
    $user = ticketsWebhookPreferenceUser();

    $this->actingAs($user)
        ->get(route('apps.tickets.settings.user'))
        ->assertOk()
        ->assertSee('Meine Einstellungen')
        ->assertSee('Ticket-Webhooks')
        ->assertSee('werden diese Webhooks für Sie verworfen')
        ->assertSeeLivewire('intranet-app-base::user-settings');
});

test('all settings page includes the ticket webhook switch', function () {
    $user = ticketsWebhookPreferenceUser();

    $this->actingAs($user)
        ->get(route('settings.all'))
        ->assertOk()
        ->assertSee('Ticket-Webhooks')
        ->assertSee('werden diese Webhooks für Sie verworfen');
});

test('tickets user settings page is forbidden without permission', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('apps.tickets.settings.user'))
        ->assertForbidden();
});

test('tickets user settings page redirects guests to login', function () {
    $this->get(route('apps.tickets.settings.user'))
        ->assertRedirect(route('login'));
});

function ticketsWebhookPreferenceUser(): User
{
    $user = User::factory()->create([
        'email' => 'customer@example.com',
    ]);
    $user->givePermissionTo('see-app-tickets');
    $user->assignRole((string) config('intranet-app-tickets.roles.user.name'));

    return $user;
}

function ticketsUnreadState(User $user): void
{
    TicketReadState::query()->create([
        'user_id' => $user->id,
        'zammad_ticket_id' => 81,
        'ticket_number' => '10081',
        'ticket_title' => 'Webhook Test',
        'has_unread' => true,
        'last_notified_at' => now(),
    ]);
}
