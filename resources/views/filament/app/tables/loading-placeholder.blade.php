@php
    use Filament\Tables\Columns\Column;

    $widths = [70, 45, 60, 35, 55];
    $size = fn (Column $column): ?string => filled($width = $column->getWidth()) ? "width: {$width}; min-width: {$width}; max-width: {$width}" : null;
    $resizable = collect($columns)->contains(fn (Column $column): bool => filled($column->getWidth()));
@endphp

<div class="fi-ta-content-loading fi-ta-skeleton">
    <table @class(['fi-ta-table', 'fi-ta-resizable-table' => $resizable, 'fi-ta-table-stacked-on-mobile' => $stackedOnMobile])>
        <thead>
            <tr>
                @if ($selectable)
                    <th scope="col" class="fi-ta-cell fi-ta-selection-cell"><span class="fi-ta-skeleton-box"></span></th>
                @endif

                @foreach ($columns as $column)
                    <th
                        scope="col"
                        class="fi-ta-header-cell"
                        style="{{ $size($column) }}"
                        data-column-pinned="{{ $column->getExtraHeaderAttributes()['data-column-pinned'] ?? '0' }}"
                    >
                        <span class="fi-ta-resizable-label">
                            <span class="inline-flex">{{ $column->getLabel() }}</span>
                        </span>
                    </th>
                @endforeach

                @if ($resizable)
                    <th class="fi-ta-skeleton-trailing-cell"><span class="block h-7"></span></th>
                @endif
            </tr>
        </thead>

        <tbody>
            @for ($row = 0; $row < $rows; $row++)
                <tr class="fi-ta-row">
                    @if ($selectable)
                        <td class="fi-ta-cell fi-ta-selection-cell"><span class="fi-ta-skeleton-box"></span></td>
                    @endif

                    @foreach ($columns as $column)
                        <td class="fi-ta-cell" style="{{ $size($column) }}">
                            <span class="flex h-6 items-center">
                                <span class="fi-ta-skeleton-bar" style="width: {{ $widths[($row + $loop->index) % count($widths)] }}%"></span>
                            </span>
                        </td>
                    @endforeach

                    @if ($resizable)
                        <td class="fi-ta-skeleton-trailing-cell"></td>
                    @endif
                </tr>
            @endfor
        </tbody>
    </table>
</div>
