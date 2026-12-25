<?php

namespace App\Filament\Widgets\Dashboard;

use App\Models\Codigo;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Collection;

class StockBajoWidget extends Widget
{
    // Lo que queda en total, completos e incompletos.
    private const TOTAL = '(codigos.stock + codigos.stock_incompletos)';

    protected string $view = 'filament.widgets.dashboard.stock-bajo-widget';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $usuario = auth()->user();

        return (bool) (
            $usuario?->hasRole('administrador')
            || $usuario?->can('codigos.viewAny')
        );
    }

    public function getCodigos(): Collection
    {
        return Codigo::query()
            ->whereRaw(self::TOTAL . ' <= 2')
            ->select('id', 'codigo')
            ->selectRaw(self::TOTAL . ' as stock')
            ->orderByRaw(self::TOTAL)
            ->orderBy('codigo')
            ->limit(10)
            ->get();
    }

    public function getTotalAlertas(): int
    {
        return Codigo::query()
            ->whereRaw(self::TOTAL . ' <= 2')
            ->count();
    }

    public function getTotalCriticos(): int
    {
        return Codigo::query()
            ->whereRaw(self::TOTAL . ' = 0')
            ->count();
    }
}
