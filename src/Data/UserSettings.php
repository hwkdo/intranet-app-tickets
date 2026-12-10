<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppTickets\Data;

use Hwkdo\IntranetAppBase\Data\Attributes\Description;
use Hwkdo\IntranetAppBase\Data\BaseUserSettings;

class UserSettings extends BaseUserSettings
{
    public function __construct(
        #[Description('Wenn aktiv, verarbeitet das Intranet Zammad-Webhooks für Sie. Agent-Antworten und Statusänderungen erscheinen dann als Aufgabe auf dem Dashboard und als Zahl im Apps-Menü. Wenn aus, werden diese Webhooks für Sie verworfen.')]
        public bool $webhooksEnabled = true,
    ) {}
}
