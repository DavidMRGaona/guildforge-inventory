{{-- The copy a closing keeps of the items, by category, with each category's total and the grand total --}}
<div class="space-y-6 text-sm">
    @if ($groups === [])
        <p class="text-gray-500 dark:text-gray-400">{{ __('inventory::messages.closings.items.empty') }}</p>
    @else
        @foreach ($groups as $group)
            <section>
                <h3 class="font-semibold text-gray-950 dark:text-white">{{ $group['category'] }}</h3>
                <ul class="mt-2 divide-y divide-gray-200 dark:divide-white/10">
                    @foreach ($group['items'] as $item)
                        <li class="py-2">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <p class="break-words font-medium text-gray-950 dark:text-white">{{ $item['name'] }}</p>
                                <p class="text-gray-700 dark:text-gray-200">{{ $item['units'] }} · {{ $item['value'] }}</p>
                            </div>
                            @foreach ($item['details'] as $detail)
                                <p class="mt-1 break-words text-gray-500 dark:text-gray-400">{{ $detail }}</p>
                            @endforeach
                        </li>
                    @endforeach
                </ul>
                <p class="mt-2 border-t border-gray-200 pt-2 font-medium text-gray-950 dark:border-white/10 dark:text-white">{{ $group['subtotal'] }}</p>
            </section>
        @endforeach

        <p class="border-t-2 border-gray-300 pt-3 font-semibold text-gray-950 dark:border-white/20 dark:text-white">{{ __('inventory::messages.closings.items.total') }}: {{ $total }}</p>
    @endif
</div>
