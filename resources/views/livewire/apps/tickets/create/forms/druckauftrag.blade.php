@use('Hwkdo\IntranetAppTickets\Services\TicketFormValidation')

<flux:switch wire:model.live="meisterbrief" label="Meisterbrief" />
@if (! $meisterbrief)
    <flux:input wire:model="Druckanzahl" type="number" min="1" label="Druckanzahl" required />
    <flux:select wire:model="druckseitig" label="Ein-/Beidseitig" placeholder="Wählen">
        @foreach (TicketFormValidation::DRUCK_SEITEN as $option)
            <flux:select.option value="{{ $option }}">{{ $option }}</flux:select.option>
        @endforeach
    </flux:select>
    <flux:select wire:model="farbe" label="Druckfarbe" placeholder="Wählen">
        @foreach (TicketFormValidation::DRUCK_FARBEN as $option)
            <flux:select.option value="{{ $option }}">{{ $option }}</flux:select.option>
        @endforeach
    </flux:select>
@endif
<flux:input wire:model="datum" type="date" label="Fertigstellung" min="{{ now()->toDateString() }}" required />
<flux:select wire:model="binden" label="Binden/Lochen/Heften" placeholder="Optional">
    @foreach (TicketFormValidation::DRUCK_BINDEN as $option)
        <flux:select.option value="{{ $option }}">{{ $option }}</flux:select.option>
    @endforeach
</flux:select>
<flux:select wire:model="sortieren" label="Sortieren/Stapeln" placeholder="Optional">
    @foreach (TicketFormValidation::DRUCK_SORTIEREN_LABELS as $option => $label)
        <flux:select.option value="{{ $option }}">{{ $label }}</flux:select.option>
    @endforeach
</flux:select>
<flux:textarea wire:model="inhalt" label="Bemerkung" rows="8" maxlength="3000" required />
@include('intranet-app-tickets::livewire.apps.tickets.create.partials.attachments')
