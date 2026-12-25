<?php

namespace App\Filament\Resources\Entregas\Pages;

use App\Exports\EntregasExcel;
use App\Filament\Resources\Entregas\EntregaResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListEntregas extends ListRecords
{
    protected static string $resource = EntregaResource::class;

    public function getTabs(): array
    {
        return [
            'todas' => Tab::make('Todas'),

            'en_uso' => Tab::make('En uso')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNull('cerrada_en')),

            'devueltas' => Tab::make('Devueltas')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('cerrada_en')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            // Exporta lo que se ve: respeta la pestaña, los filtros y la búsqueda.
            Action::make('exportar')
                ->label('Exportar a Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->visible(fn (): bool => auth()->user()?->can('entregas.viewAny') ?? false)
                ->action(fn (): StreamedResponse => EntregasExcel::descargar($this->getFilteredSortedTableQuery())),

            CreateAction::make()
                ->visible(fn (): bool => auth()->user()?->can('entregas.create') ?? false),
        ];
    }
}
