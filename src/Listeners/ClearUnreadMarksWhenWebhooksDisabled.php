<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppTickets\Listeners;

use Hwkdo\IntranetAppTickets\Services\TicketReadStateService;
use Hwkdo\IntranetAppTickets\Support\TicketWebhookPreference;
use Illuminate\Database\Eloquent\Model;

final class ClearUnreadMarksWhenWebhooksDisabled
{
    public function __construct(
        private readonly TicketReadStateService $readStates,
    ) {}

    public function __invoke(Model $user): void
    {
        if (! $user->wasChanged('settings')) {
            return;
        }

        $previous = $user->getPrevious()['settings'] ?? null;

        if (! TicketWebhookPreference::enabledInStoredValue($previous)) {
            return;
        }

        if (TicketWebhookPreference::enabledFor($user)) {
            return;
        }

        $this->readStates->clearUnread($user);
    }
}
