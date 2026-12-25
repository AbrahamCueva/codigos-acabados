<?php

use App\Enums\EstadoEntrega;
use App\Models\Codigo;
use App\Models\Devolucion;
use App\Models\Entrega;
use App\Models\Servicio;
use App\Models\Trabajador;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->ana = Trabajador::create(['nombre' => 'Ana', 'tipo' => 'planta', 'grupo' => 'japon', 'activo' => true]);
    $this->rosa = Trabajador::create(['nombre' => 'Rosa', 'tipo' => 'planta', 'grupo' => 'regular', 'activo' => true]);
    $this->c27 = Codigo::create(['codigo' => '27', 'stock' => 5, 'stock_incompletos' => 1]);
    $this->c28 = Codigo::create(['codigo' => '28', 'stock' => 5]);
});

function entregar(Trabajador $trabajador, Codigo $codigo, int $completos = 2, int $incompletos = 0): Entrega
{
    return Entrega::create([
        'fecha' => today()->subDays(3),
        'trabajador_id' => $trabajador->id,
        'codigo_id' => $codigo->id,
        'rollos_entregados' => $completos,
        'incompletos_entregados' => $incompletos,
    ])->fresh();
}

function devolver(Entrega $entrega, int $completos, int $incompletos, bool $cierra = true): Devolucion
{
    return Devolucion::create([
        'entrega_id' => $entrega->id,
        'fecha' => today(),
        'completos' => $completos,
        'incompletos' => $incompletos,
        'cierra' => $cierra,
    ]);
}

function stock(Codigo $codigo): array
{
    $codigo->refresh();

    return [$codigo->stock, $codigo->stock_incompletos];
}

it('descuenta completos e incompletos y asigna el código', function () {
    $entrega = entregar($this->ana, $this->c27, 2, 1);

    expect(stock($this->c27))->toBe([3, 0])
        ->and($this->c27->trabajador_id)->toBe($this->ana->id)
        ->and($entrega->rollos_restantes)->toBe(3)
        ->and($entrega->procedencia_snapshot)->toBe('Planta · Japón')
        ->and($entrega->estado())->toBe(EstadoEntrega::Pendiente);
});

it('no entrega el código de otra persona, ni siquiera ya devuelto', function () {
    devolver(entregar($this->ana, $this->c27), 2, 0);
    entregar($this->rosa, $this->c27);
})->throws(ValidationException::class, 'pertenece a Ana');

it('no entrega un segundo código a la misma persona', function () {
    entregar($this->ana, $this->c27);
    entregar($this->ana, $this->c28);
})->throws(ValidationException::class, 'ya tiene asignado el código 27');

it('no entrega más de lo que hay ni a inactivas', function () {
    expect(fn () => entregar($this->ana, $this->c27, 6))->toThrow(ValidationException::class)
        ->and(fn () => entregar($this->ana, $this->c27, 0, 2))->toThrow(ValidationException::class)
        ->and(fn () => entregar($this->ana, $this->c27, 0, 0))->toThrow(ValidationException::class);

    $this->ana->update(['activo' => false]);

    expect(fn () => entregar($this->ana, $this->c27))->toThrow(ValidationException::class)
        ->and(stock($this->c27))->toBe([5, 1]);
});

it('cierra la entrega aunque lo devuelto no esté completo', function () {
    $entrega = entregar($this->ana, $this->c27);
    devolver($entrega, 0, 1);

    expect(stock($this->c27))->toBe([3, 2])
        ->and($entrega->fresh()->estado())->toBe(EstadoEntrega::Devuelta);
});

it('acepta devoluciones parciales y se cierra sola al completar', function () {
    $entrega = entregar($this->ana, $this->c27);
    devolver($entrega, 1, 0, cierra: false);
    expect($entrega->fresh()->estado())->toBe(EstadoEntrega::Parcial);

    devolver($entrega, 0, 1, cierra: false);
    expect($entrega->fresh()->estado())->toBe(EstadoEntrega::Devuelta)
        ->and(stock($this->c27))->toBe([4, 2]);
});

it('no devuelve más de lo entregado', function () {
    $entrega = entregar($this->ana, $this->c27, 1, 1);

    expect(fn () => devolver($entrega, 2, 0))->toThrow(ValidationException::class)
        ->and(fn () => devolver($entrega, 1, 2))->toThrow(ValidationException::class)
        ->and(stock($this->c27))->toBe([4, 0]);
});

it('deshace una devolución', function () {
    $entrega = entregar($this->ana, $this->c27);
    devolver($entrega, 1, 1)->delete();

    expect(stock($this->c27))->toBe([3, 1])
        ->and($entrega->fresh()->estado())->toBe(EstadoEntrega::Pendiente);
});

it('no deshace si esos rollos ya se volvieron a entregar', function () {
    $devolucion = devolver(entregar($this->ana, $this->c27, 5, 1), 2, 0);
    entregar($this->ana, $this->c27, 2);
    $devolucion->delete();
})->throws(ValidationException::class, 'ya se volvieron a entregar');

it('al eliminar una entrega repone el stock y libera el código', function () {
    entregar($this->ana, $this->c27, 2, 1)->delete();

    expect(stock($this->c27))->toBe([5, 1])->and($this->c27->trabajador_id)->toBeNull();
});

it('no elimina una entrega con devoluciones ni permite cambiar de trabajador', function () {
    $entrega = entregar($this->ana, $this->c27);
    expect(fn () => $entrega->update(['trabajador_id' => $this->rosa->id]))->toThrow(ValidationException::class);

    $entrega = $entrega->fresh();
    devolver($entrega, 1, 0);
    expect(fn () => $entrega->delete())->toThrow(ValidationException::class)
        ->and(stock($this->c27))->toBe([4, 1]);
});

it('conserva la procedencia histórica al cambiar de servicio a planta', function () {
    $servicio = Servicio::create(['nombre' => 'Servicio Norte']);
    $luz = Trabajador::create(['nombre' => 'Luz', 'tipo' => 'servicio', 'servicio_id' => $servicio->id, 'activo' => true]);
    $entrega = entregar($luz, $this->c27);

    $luz->update(['tipo' => 'planta', 'grupo' => 'regular']);

    expect($entrega->fresh()->procedencia_snapshot)->toBe('Servicio · Servicio Norte')
        ->and($luz->fresh()->servicio_id)->toBeNull();
});
