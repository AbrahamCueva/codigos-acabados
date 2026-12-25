<?php

namespace App\Filament\Resources\Codigos\Pages;

use App\Exports\CodigosExcel;
use App\Filament\Resources\Codigos\CodigoResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListCodigos extends ListRecords
{
    protected static string $resource = CodigoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Exporta lo que se ve: respeta los filtros y la búsqueda.
            Action::make('exportar')
                ->label('Exportar a Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->visible(fn (): bool => auth()->user()?->can('codigos.viewAny') ?? false)
                ->action(fn (): StreamedResponse => CodigosExcel::descargar($this->getFilteredSortedTableQuery())),

            CreateAction::make()
                ->visible(fn(): bool => auth()->user()?->can('codigos.create') ?? false),
        ];
    }
}
