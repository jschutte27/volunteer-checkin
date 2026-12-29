@php
    use Filament\Support\Facades\FilamentView;
    use Filament\Widgets\View\WidgetsRenderHook;
@endphp

{{-- A table widget; on the Reports page it sits in a section that starts collapsed. --}}
<x-filament-widgets::widget class="fi-wi-table">
    {{ FilamentView::renderHook(WidgetsRenderHook::TABLE_WIDGET_START, scopes: static::class) }}

    @if ($this->collapsible)
        <x-filament::section collapsible collapsed compact :heading="static::HEADING">
            {{ $this->table }}
        </x-filament::section>
    @else
        {{ $this->table }}
    @endif

    {{ FilamentView::renderHook(WidgetsRenderHook::TABLE_WIDGET_END, scopes: static::class) }}
</x-filament-widgets::widget>
