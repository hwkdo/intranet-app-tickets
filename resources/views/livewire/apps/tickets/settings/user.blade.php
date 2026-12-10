<?php

use function Livewire\Volt\title;

title('Tickets – Meine Einstellungen');

?>

<div>
    <x-intranet-app-tickets::tickets-layout
        heading="Meine Einstellungen"
        subheading="Ticket-Webhooks für Ihr Konto"
    >
        @livewire('intranet-app-base::user-settings', ['appIdentifier' => 'tickets'])
    </x-intranet-app-tickets::tickets-layout>
</div>
