<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('servicios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::table('trabajadores', function (Blueprint $table) {
            $table->foreignId('servicio_id')->nullable()->constrained('servicios')->restrictOnDelete();
            $table->string('grupo')->nullable(); // japon | regular (solo planta)
        });

        Schema::table('codigos', function (Blueprint $table) {
            // Dueña del código: una persona, un código.
            $table->foreignId('trabajador_id')->nullable()->unique()->constrained('trabajadores')->restrictOnDelete();
            $table->unsignedInteger('stock_incompletos')->default(0);
        });

        Schema::table('entregas', function (Blueprint $table) {
            $table->unsignedInteger('incompletos_entregados')->default(0);
            $table->string('procedencia_snapshot')->nullable();
            $table->date('cerrada_en')->nullable()->index();
        });

        Schema::create('devoluciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entrega_id')->constrained('entregas')->restrictOnDelete();
            $table->date('fecha');
            $table->unsignedInteger('completos')->default(0);
            $table->unsignedInteger('incompletos')->default(0);
            $table->boolean('cierra')->default(true);
            $table->string('observacion')->nullable();
            $table->timestamps();
        });

        // Procedencia de las entregas que ya existen.
        foreach (['planta' => 'Planta', 'servicio' => 'Servicio'] as $tipo => $texto) {
            DB::table('entregas')
                ->whereIn('trabajador_id', DB::table('trabajadores')->where('tipo', $tipo)->pluck('id'))
                ->update(['procedencia_snapshot' => $texto]);
        }

        // Asignar dueña solo cuando no hay duda: ese código lo tuvo una sola
        // persona y esa persona solo tuvo ese código.
        $pares = DB::table('entregas')->select('codigo_id', 'trabajador_id')->distinct()->get();
        $porCodigo = $pares->countBy('codigo_id');
        $porTrabajador = $pares->countBy('trabajador_id');

        foreach ($pares as $par) {
            if ($porCodigo[$par->codigo_id] === 1 && $porTrabajador[$par->trabajador_id] === 1) {
                DB::table('codigos')
                    ->where('id', $par->codigo_id)
                    ->update(['trabajador_id' => $par->trabajador_id]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('devoluciones');

        Schema::table('entregas', function (Blueprint $table) {
            $table->dropIndex(['cerrada_en']);
            $table->dropColumn(['incompletos_entregados', 'procedencia_snapshot', 'cerrada_en']);
        });

        Schema::table('codigos', function (Blueprint $table) {
            $table->dropForeign(['trabajador_id']);
            $table->dropUnique(['trabajador_id']);
            $table->dropColumn(['trabajador_id', 'stock_incompletos']);
        });

        Schema::table('trabajadores', function (Blueprint $table) {
            $table->dropConstrainedForeignId('servicio_id');
            $table->dropColumn('grupo');
        });

        Schema::dropIfExists('servicios');
    }
};
