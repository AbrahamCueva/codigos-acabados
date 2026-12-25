<?php

namespace App\Exports;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

abstract class ExcelBase
{
    /** Nombre de la hoja y del archivo. */
    protected const NOMBRE = 'Datos';

    /** Encabezado => ancho de la columna. */
    protected const COLUMNAS = [];

    /** Relaciones y conteos que necesita la fila. */
    abstract protected static function preparar(Builder $consulta): Builder;

    /** @return array<int, Cell> */
    abstract protected static function fila(Model $registro): array;

    public static function descargar(Builder $consulta): StreamedResponse
    {
        $ruta = static::generar($consulta);

        return response()->streamDownload(function () use ($ruta): void {
            readfile($ruta);
            unlink($ruta);
        }, str(static::NOMBRE)->slug() . '_' . now()->format('Y-m-d_Hi') . '.xlsx');
    }

    public static function generar(Builder $consulta): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'excel');

        $escritor = new Writer();
        $escritor->openToFile($ruta);

        $hoja = $escritor->getCurrentSheet();
        $hoja->setName(static::NOMBRE);
        $hoja->setSheetView((new SheetView())->setFreezeRow(2));

        foreach (array_values(static::COLUMNAS) as $i => $ancho) {
            $hoja->setColumnWidth($ancho, $i + 1);
        }

        $escritor->addRow(Row::fromValues(
            array_keys(static::COLUMNAS),
            (new Style())
                ->setFontBold()
                ->setFontColor('FFFFFF')
                ->setBackgroundColor('1F2937')
                ->setCellAlignment(CellAlignment::CENTER),
        ));

        $filas = 1;

        foreach (static::preparar($consulta)->orderBy('id')->lazy(500) as $registro) {
            $escritor->addRow(new Row(static::fila($registro)));
            $filas++;
        }

        $hoja->setAutoFilter(new AutoFilter(0, 1, count(static::COLUMNAS) - 1, $filas));
        $escritor->close();

        return $ruta;
    }

    protected static function numero(int $valor): Cell
    {
        return Cell::fromValue($valor);
    }

    protected static function fecha(?DateTimeInterface $valor): Cell
    {
        return Cell::fromValue(
            $valor,
            (new Style())->setFormat('dd/mm/yyyy')->setCellAlignment(CellAlignment::CENTER),
        );
    }

    /** Siempre como texto, para que Excel no interprete "=..." como fórmula. */
    protected static function texto(?string $valor): Cell
    {
        return new StringCell($valor ?? '', null);
    }

    /** Como número si lo es, para que Excel lo ordene bien. */
    protected static function codigo(?string $valor): Cell
    {
        return (string) (int) $valor === $valor ? self::numero((int) $valor) : self::texto($valor);
    }
}
