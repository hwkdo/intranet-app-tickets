@if ($ticketRequest->attachments->isNotEmpty())
    <flux:card>
        <flux:heading size="sm" class="mb-3">Anhänge</flux:heading>
        <div class="space-y-4">
            @foreach ($ticketRequest->attachments as $attachment)
                @php
                    $downloadUrl = route('apps.tickets.requests.attachments.download', [$ticketRequest, $attachment]);
                    $isImage = str_starts_with((string) $attachment->mime_type, 'image/');
                @endphp
                <div class="space-y-2">
                    @if ($isImage)
                        <a href="{{ $downloadUrl }}" target="_blank" rel="noopener noreferrer" class="inline-block">
                            <img
                                src="{{ $downloadUrl }}"
                                alt="{{ $attachment->original_name }}"
                                class="max-h-80 max-w-full rounded-lg border border-zinc-200 dark:border-zinc-700"
                            />
                        </a>
                    @endif
                    <flux:button
                        size="sm"
                        variant="ghost"
                        icon="paper-clip"
                        :href="$downloadUrl"
                        target="_blank"
                    >
                        {{ $attachment->original_name }}
                    </flux:button>
                </div>
            @endforeach
        </div>
    </flux:card>
@endif
