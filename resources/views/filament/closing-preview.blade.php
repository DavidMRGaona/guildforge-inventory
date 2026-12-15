{{-- Second step of «Cerrar inventario»: what the copy will hold and what is worth telling first --}}
@use('Modules\Inventory\Domain\Enums\ClosingRefusal')
@use('Modules\Inventory\Filament\Support\ClosingTexts')
<div class="space-y-4 text-sm">
    @if ($preview === null)
        <p class="text-gray-500 dark:text-gray-400">{{ ClosingTexts::text('preview.invalid') }}</p>
    @else
        <div>
            <p class="text-gray-700 dark:text-gray-200">{{ ClosingTexts::text('preview.intro', ['date' => $date]) }}</p>
            <p class="mt-1 font-medium text-gray-950 dark:text-white">{{ ClosingTexts::totals($preview->items, $preview->units, $preview->value, $preview->unvalued) }}</p>
        </div>

        @if ($preview->value === null)
            {{-- Closing would be refused: told before, not only once it is tried --}}
            <div role="alert" class="rounded-lg border border-danger-300 bg-danger-50 p-3 text-gray-950 dark:border-danger-500/40 dark:bg-danger-500/10 dark:text-white">
                {{ ClosingTexts::refusal(ClosingRefusal::TotalOutOfRange) }}
            </div>
        @endif

        @foreach (['laterMovements' => 'later_movements', 'acquiredLater' => 'acquired_later'] as $property => $key)
            @php($names = $preview->{$property})
            @if ($names !== [])
                <div class="rounded-lg border border-warning-300 bg-warning-50 p-3 dark:border-warning-500/40 dark:bg-warning-500/10">
                    <p class="text-gray-950 dark:text-white">{{ trans_choice('inventory::messages.closings.preview.'.$key, count($names)) }}</p>
                    <ul class="mt-1 list-disc ps-5 text-gray-700 dark:text-gray-200">
                        @foreach (ClosingTexts::firstNames($names) as $name)
                            <li class="break-words">{{ $name }}</li>
                        @endforeach
                    </ul>
                    @if (count($names) > ClosingTexts::WARNING_NAMES)
                        @php($more = count($names) - ClosingTexts::WARNING_NAMES)
                        <p class="mt-1 text-gray-500 dark:text-gray-400">{{ trans_choice('inventory::messages.closings.preview.more', $more, ['count' => $more]) }}</p>
                    @endif
                </div>
            @endif
        @endforeach
    @endif
</div>
