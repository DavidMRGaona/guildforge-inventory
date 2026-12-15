{{-- «Ver historial» of an item: what was recorded, newest first; nothing here can be changed --}}
<div class="text-sm">
    @if ($entries === [])
        <p class="text-gray-500 dark:text-gray-400">{{ __('inventory::messages.items.movements.history.empty') }}</p>
    @else
        <ol class="space-y-3">
            @foreach ($entries as $entry)
                <li class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
                    <p class="font-medium text-gray-950 dark:text-white">{{ $entry['date'] }} · {{ $entry['type'] }}</p>
                    @foreach ($entry['lines'] as $line)
                        <p class="mt-1 break-words text-gray-700 dark:text-gray-200">{{ $line }}</p>
                    @endforeach
                    @if ($entry['note'] !== null)
                        <p class="mt-1 whitespace-pre-line break-words text-gray-700 dark:text-gray-200">{{ __('inventory::messages.items.movements.history.note', ['note' => $entry['note']]) }}</p>
                    @endif
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('inventory::messages.items.movements.history.by', ['name' => $entry['actor']]) }}@if ($entry['recordedAt'] !== null) · {{ __('inventory::messages.items.movements.history.recorded_at', ['when' => $entry['recordedAt']]) }}@endif
                    </p>
                </li>
            @endforeach
        </ol>
    @endif
</div>
