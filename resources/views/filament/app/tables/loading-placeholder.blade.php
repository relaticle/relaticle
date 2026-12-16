@php
    use Filament\Tables\Columns\Column;
    use Illuminate\View\ComponentAttributeBag;

    $barWidths = [70, 45, 60, 35, 55];
    $resizable = collect($columns)->contains(fn (Column $column): bool => array_key_exists('data-resizable-width', $column->getExtraHeaderAttributes()));
    $headers = collect($columns)->map(function (Column $column): ComponentAttributeBag {
        $width = $column->getWidth();

        return $column->getExtraHeaderAttributeBag()
            ->only(['style', 'data-column-pinned'])
            ->style(["width: {$width}" => filled($width)]);
    });
    $cells = $headers->map(fn (ComponentAttributeBag $header): ComponentAttributeBag => $header->only(['style'])->class(['fi-ta-cell']));
@endphp

<div class="fi-ta-content-loading fi-ta-skeleton">
    <table @class(['fi-ta-table', 'fi-ta-resizable-table' => $resizable, 'fi-ta-table-stacked-on-mobile' => $stackedOnMobile])>
        <thead>
            <tr>
                @if ($selectable)
                    <th scope="col" class="fi-ta-cell fi-ta-selection-cell"><span class="fi-ta-skeleton-box"></span></th>
                @endif

                @foreach ($columns as $name => $column)
                    <th scope="col" {{ $headers[$name]->class(['fi-ta-header-cell']) }}>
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

                    @foreach ($columns as $name => $column)
                        <td {{ $cells[$name] }}>
                            <span class="flex h-6 items-center">
                                <span class="fi-ta-skeleton-bar" style="width: {{ $barWidths[($row + $loop->index) % count($barWidths)] }}%"></span>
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
