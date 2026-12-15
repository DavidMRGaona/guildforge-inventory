@php
    /** @var \Modules\Inventory\Application\DTOs\Import\ItemImportPreviewDTO|null $preview */
    /** @var string|null $error */
    /** @var list<string> $problems */
    /** @var int $moreProblems */
    /** @var string $totals */
    /** @var string $missingColumns */
    /** @var string|null $importDate */
    $problemCount = $preview === null ? 0 : count($preview->problems);
@endphp

<div class="gf-inventory-import-preview" style="display: grid; gap: 1rem; font-size: 0.875rem;">
    {{-- The panel theme does not compile module classes: the error colour follows the scheme here --}}
    <style>
        .gf-inventory-import-preview .gf-inventory-import-error { color: var(--danger-600); }
        .dark .gf-inventory-import-preview .gf-inventory-import-error { color: var(--danger-400); }
    </style>

    @if ($error !== null)
        <p class="gf-inventory-import-error">{{ $error }}</p>
    @elseif ($preview === null)
        <p>{{ __('inventory::messages.import.preview.no_file') }}</p>
    @else
        @if ($missingColumns !== '')
            <p class="gf-inventory-import-error" style="font-weight: 600;">{{ __('inventory::messages.import.preview.missing_columns', ['columns' => $missingColumns]) }}</p>
        @endif

        @if ($preview->repeatedColumns !== [])
            <p class="gf-inventory-import-error" style="font-weight: 600;">{{ __('inventory::messages.import.preview.repeated_columns', ['columns' => implode(', ', $preview->repeatedColumns)]) }}</p>
        @endif

        @if ($importDate !== null)
            <p class="gf-inventory-import-error" style="font-weight: 600;">{{ __('inventory::messages.import.preview.import_date', ['reason' => $importDate]) }}</p>
        @endif

        @if ($preview->unknownColumns !== [])
            <p>{{ __('inventory::messages.import.preview.unknown_columns', ['columns' => implode(', ', $preview->unknownColumns)]) }}</p>
        @endif

        @if ($missingColumns === '' && $preview->repeatedColumns === [])
            <p><strong>{{ $totals }}</strong></p>

            @if ($preview->totalTooHigh)
                <p class="gf-inventory-import-error" style="font-weight: 600;">{{ __('inventory::messages.import.preview.total_too_high', ['max' => \Modules\Inventory\Filament\Actions\ImportItemsAction::maxAmount()]) }}</p>
            @endif

            @if ($preview->canImport())
                <p>{{ __('inventory::messages.import.preview.ready') }}</p>
            @elseif ($problemCount > 0)
                <p style="font-weight: 600;">{{ __('inventory::messages.import.preview.blocked') }}</p>
            @elseif ($preview->totals->items === 0)
                <p style="font-weight: 600;">{{ __('inventory::messages.import.preview.empty') }}</p>
            @endif

            @foreach (['new_categories' => $preview->newCategories, 'new_locations' => $preview->newLocations] as $key => $names)
                @if ($names !== [])
                    <div>
                        <p style="font-weight: 600; margin-bottom: 0.25rem;">{{ __('inventory::messages.import.preview.'.$key) }}</p>
                        <ul style="margin: 0; padding-inline-start: 1.25rem; list-style: disc;">
                            @foreach ($names as $name)
                                <li style="overflow-wrap: anywhere;">{{ $name }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endforeach

            @if ($problems !== [])
                <div>
                    <p class="gf-inventory-import-error" style="font-weight: 600; margin-bottom: 0.25rem;">
                        {{ trans_choice('inventory::messages.import.preview.problems', $problemCount, ['count' => $problemCount]) }}
                    </p>
                    <ul style="margin: 0; padding-inline-start: 1.25rem; list-style: disc;">
                        @foreach ($problems as $problem)
                            <li style="overflow-wrap: anywhere;">{{ $problem }}</li>
                        @endforeach
                    </ul>
                    @if ($moreProblems > 0)
                        <p style="margin-top: 0.25rem;">{{ trans_choice('inventory::messages.import.preview.more_problems', $moreProblems, ['count' => $moreProblems]) }}</p>
                    @endif
                </div>
            @endif
        @endif
    @endif
</div>
