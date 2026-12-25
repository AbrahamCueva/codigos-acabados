<?php

use App\Filament\Resources\Entregas\Pages\CreateEntrega;
use App\Filament\Resources\Entregas\Pages\ListEntregas;
use App\Filament\Resources\Trabajadors\Pages\CreateTrabajador;
use App\Filament\Resources\Trabajadors\Pages\EditTrabajador;
use App\Models\Codigo;
use App\Models\Entrega;
use App\Models\Servicio;
use App\Models\Trabajador;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Filament\Actions\Testing\TestAction;


beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole('operario'));
    $this->ana = Trabajador::create(['nombre' => 'Ana', 'tipo' => 'planta', 'grupo' => 'japon', 'activo' => true]);
    $this->codigo = Codigo::create(['codigo' => '27', 'stock' => 5, 'stock_incompletos' => 1]);
});

function crearEntrega($t, $c): Entrega
{
    return Entrega::create(['fecha' => today()->subDays(4), 'trabajador_id' => $t->id, 'codigo_id' => $c->id, 'rollos_entregados' => 2]);
}

function leerExcel(string $ruta): array
{
    $lector = new OpenSpout\Reader\XLSX\Reader();
    $lector->open($ruta);
    $filas = [];

    foreach ($lector->getSheetIterator() as $hoja) {
        foreach ($hoja->getRowIterator() as $fila) {
            $filas[] = $fila->toArray();
        }
    }

    $lector->close();
    unlink($ruta);

    return $filas;
}

it('registra una entrega desde el formulario y luego propone su código', function () {
    Livewire\Livewire::test(CreateEntrega::class)
        ->fillForm(['trabajador_id' => $this->ana->id])
        ->fillForm(['codigo_id' => $this->codigo->id])
        ->fillForm(['rollos_entregados' => 2, 'incompletos_entregados' => 1])
        ->assertSchemaStateSet(['rollos_restantes' => 3])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Entrega::sole()->incompletos_entregados)->toBe(1);

    Livewire\Livewire::test(CreateEntrega::class)
        ->fillForm(['trabajador_id' => $this->ana->id])
        ->assertSchemaStateSet(['codigo_id' => $this->codigo->id])
        ->call('create')
        ->assertHasFormErrors(['rollos_entregados']);
});

it('devuelve desde la tabla y valida el máximo', function () {
    $entrega = crearEntrega($this->ana, $this->codigo);

    Livewire\Livewire::test(ListEntregas::class)
        ->assertCanSeeTableRecords([$entrega])
        ->assertSee('hace 4 días')
        ->callAction(TestAction::make('devolver')->table($entrega), ['completos' => 1, 'incompletos' => 2])
        ->assertHasFormErrors(['incompletos']);

    Livewire\Livewire::test(ListEntregas::class)
        ->callAction(TestAction::make('devolver')->table($entrega), ['completos' => 0, 'incompletos' => 1])
        ->assertHasNoFormErrors()
        ->assertCanSeeTableRecords([$entrega->fresh()])
        ->set('activeTab', 'en_uso')
        ->assertCanNotSeeTableRecords([$entrega->fresh()])
        ->set('activeTab', 'devueltas')
        ->assertCanSeeTableRecords([$entrega->fresh()])
        ->assertActionHidden(TestAction::make('deshacer')->table($entrega));

    expect($entrega->fresh()->cerrada_en)->not->toBeNull();
});

it('avisa al desactivar a alguien con código pendiente', function () {
    crearEntrega($this->ana, $this->codigo);
    $this->actingAs(User::factory()->create()->assignRole('supervisor'));

    Livewire\Livewire::test(EditTrabajador::class, ['record' => $this->ana->id])
        ->fillForm(['activo' => false])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Todavía no devolvió su código');
});

it('pide servicio a las de servicio', function () {
    $this->actingAs(User::factory()->create()->assignRole('supervisor'));
    $servicio = Servicio::create(['nombre' => 'Servicio Norte']);

    Livewire\Livewire::test(CreateTrabajador::class)
        ->fillForm(['nombre' => 'Luz', 'tipo' => 'servicio'])
        ->call('create')
        ->assertHasFormErrors(['servicio_id'])
        ->fillForm(['servicio_id' => $servicio->id])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Trabajador::firstWhere('nombre', 'Luz')->servicio_id)->toBe($servicio->id);
});

it('abre todas las pantallas', function () {
    $admin = User::factory()->create()->assignRole('administrador');
    $this->actingAs($admin);
    $entrega = crearEntrega($this->ana, $this->codigo);

    foreach (['entregas', "entregas/{$entrega->id}/edit", 'entregas/create', 'codigos', "codigos/{$this->codigo->id}/edit", 'trabajadors', "trabajadors/{$this->ana->id}/edit", 'servicios', 'actividades/actividads'] as $ruta) {
        $this->get("/admin/{$ruta}")->assertOk();
    }
});

it('muestra y ordena el stock total en la tabla de códigos', function () {
    $otro = Codigo::create(['codigo' => '28', 'stock' => 2, 'stock_incompletos' => 9]);

    Livewire\Livewire::test(App\Filament\Resources\Codigos\Pages\ListCodigos::class)
        ->assertTableColumnStateSet('stock_total', 6, $this->codigo)
        ->sortTable('stock_total', 'desc')
        ->assertCanSeeTableRecords([$otro, $this->codigo], inOrder: true);
});

it('alerta stock bajo según el total de rollos', function () {
    Codigo::create(['codigo' => '30', 'stock' => 0, 'stock_incompletos' => 2]);
    Codigo::create(['codigo' => '31', 'stock' => 0]);
    Codigo::create(['codigo' => '32', 'stock' => 1, 'stock_incompletos' => 5]);

    $widget = Livewire\Livewire::test(App\Filament\Widgets\Dashboard\StockBajoWidget::class)->assertOk()->instance();

    expect($widget->getCodigos()->pluck('stock', 'codigo')->all())->toBe([31 => 0, 30 => 2])
        ->and($widget->getTotalAlertas())->toBe(2)
        ->and($widget->getTotalCriticos())->toBe(1);
});

it('exporta a Excel solo lo que muestra la pestaña', function () {
    $entrega = crearEntrega($this->ana, $this->codigo);
    App\Models\Devolucion::create(['entrega_id' => $entrega->id, 'fecha' => today(), 'completos' => 1, 'incompletos' => 0, 'observacion' => '=1+1']);
    crearEntrega($this->ana, $this->codigo);

    $pagina = Livewire\Livewire::test(ListEntregas::class)
        ->set('activeTab', 'devueltas')
        ->callAction('exportar')
        ->assertFileDownloaded();

    $ruta = App\Exports\EntregasExcel::generar($pagina->instance()->getFilteredSortedTableQuery());
    $filas = leerExcel($ruta);

    expect($filas)->toHaveCount(2)
        ->and($filas[1][1])->toBe(27)
        ->and($filas[1][2])->toBe('Ana')
        ->and($filas[1][6])->toBe('Devuelta')
        ->and($filas[1][10])->toBe('=1+1');
});

it('exporta los códigos con su stock y respeta la búsqueda', function () {
    Codigo::create(['codigo' => '30', 'stock' => 0]);
    crearEntrega($this->ana, $this->codigo);

    $pagina = Livewire\Livewire::test(App\Filament\Resources\Codigos\Pages\ListCodigos::class)
        ->sortTable('stock_total', 'desc')
        ->callAction('exportar')
        ->assertFileDownloaded();
    $filas = leerExcel(App\Exports\CodigosExcel::generar($pagina->instance()->getFilteredSortedTableQuery()));

    expect($filas)->toHaveCount(3)
        ->and(array_slice($filas[1], 0, 10))->toBe([27, 4, 3, 1, 'Disponible', 'Ana', 'Planta · Japón', 'Sí', 2, 1])
        ->and(array_slice($filas[2], 0, 6))->toBe([30, 0, 0, 0, 'Agotado', 'Libre']);

    $pagina->searchTable('30');
    expect(leerExcel(App\Exports\CodigosExcel::generar($pagina->instance()->getFilteredSortedTableQuery())))->toHaveCount(2);
});
