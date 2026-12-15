{{-- A closing on paper: its data and approval, its copy by category with subtotals, the grand total and room to sign --}}
@php
    $text = static fn (string $key, array $replace = []): string => (string) __('inventory::messages.closings.'.$key, $replace);
@endphp
<div>
    @if ($impersonation !== null)
        <p class="impersonation" role="status">{{ $impersonation }}</p>
    @endif

    <div class="toolbar">
        <p>{{ $text('print.hint') }}</p>
        <nav aria-label="{{ $text('print.actions') }}">
            <a href="{{ $backUrl }}">{{ $text('print.back') }}</a>
            <button type="button" class="print" onclick="window.print()">{{ $text('print.print') }}</button>
        </nav>
    </div>

    <main class="stage">
        <article class="sheet">
            <header>
                <p class="site">{{ $siteName }}</p>
                <h1>{{ $text('print.heading', ['label' => $label]) }}</h1>
            </header>

            <dl class="facts">
                <dt>{{ $text('fields.closed_on') }}</dt>
                <dd>{{ $closedOn }}</dd>
                <dt>{{ $text('fields.status') }}</dt>
                <dd>{{ $status }}</dd>
                <dt>{{ $text('fields.closed_by') }}</dt>
                <dd>{{ $closedBy }}</dd>
                @if ($approved)
                    <dt>{{ $text('fields.approved_on') }}</dt>
                    <dd>{{ $approvedOn }}</dd>
                    <dt>{{ $text('fields.approval_reference') }}</dt>
                    <dd>{{ $reference }}</dd>
                    <dt>{{ $text('fields.approved_by') }}</dt>
                    <dd>{{ $approvedBy }}</dd>
                @endif
            </dl>

            @if ($groups === [])
                <p class="empty">{{ $text('items.empty') }}</p>
            @else
                <table>
                    <thead>
                        <tr>
                            <th scope="col">{{ $text('print.columns.item') }}</th>
                            <th scope="col">{{ $text('print.columns.location') }}</th>
                            <th scope="col" class="number">{{ $text('print.columns.units') }}</th>
                            <th scope="col" class="number">{{ $text('print.columns.unit_value') }}</th>
                            <th scope="col" class="number">{{ $text('print.columns.value') }}</th>
                        </tr>
                    </thead>
                    @foreach ($groups as $group)
                        <tbody class="category">
                            <tr>
                                <th scope="rowgroup" colspan="5">{{ $group['category'] }}</th>
                            </tr>
                            @foreach ($group['lines'] as $line)
                                <tr>
                                    <td>{{ $line['name'] }}</td>
                                    <td>{{ $line['location'] }}</td>
                                    <td class="number">{{ $line['units'] }}</td>
                                    <td class="number">{{ $line['unitValue'] }}</td>
                                    <td class="number">{{ $line['value'] }}</td>
                                </tr>
                            @endforeach
                            <tr class="subtotal">
                                <td colspan="2">
                                    {{ $text('items.subtotal', ['category' => $group['category']]) }}
                                    @if ($group['unvalued'] > 0)
                                        ({{ trans_choice('inventory::messages.items.totals.unvalued', $group['unvalued'], ['count' => $group['unvalued']]) }})
                                    @endif
                                </td>
                                <td class="number">{{ $group['units'] }}</td>
                                <td></td>
                                <td class="number">{{ $group['value'] }}</td>
                            </tr>
                        </tbody>
                    @endforeach
                    <tfoot>
                        <tr>
                            <td colspan="2">{{ $text('items.total') }}</td>
                            <td class="number">{{ $total['units'] }}</td>
                            <td></td>
                            <td class="number">{{ $total['value'] }}</td>
                        </tr>
                    </tfoot>
                </table>

                @if ($unvalued > 0)
                    <p class="unvalued">{{ $unvaluedText }}</p>
                @endif
            @endif

            <section class="signatures" aria-label="{{ $text('print.signatures') }}">
                <div>
                    <p>{{ $text('print.secretary') }}</p>
                    <p class="line">{{ $text('print.signature') }}</p>
                </div>
                <div>
                    <p>{{ $text('print.president') }}</p>
                    <p class="line">{{ $text('print.signature') }}</p>
                </div>
            </section>
        </article>
    </main>
</div>
