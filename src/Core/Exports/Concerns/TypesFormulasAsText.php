<?php

namespace Said\ReportHub\Exports\Concerns;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Para un Excel de textos que escriben las personas (nombres, etiquetas, títulos) y sin fórmulas
 * propias: lo que un programa de hojas de cálculo ejecutaría como fórmula (inyección CSV de OWASP)
 * queda como texto. La exportación llama a typeFormulasAsText() con la hoja llena.
 *
 * No usa un value binder: el de PhpSpreadsheet es estático, y uno que deje puesto una exportación
 * fallida cambiaría todos los archivos siguientes del mismo proceso.
 */
trait TypesFormulasAsText
{
    /**
     * Pone como texto cada celda que PhpSpreadsheet tomó por fórmula (un valor que empieza con
     * `=`). Solo recorre las celdas que existen (el iterador de filas crearía las vacías). Esas, y
     * las de texto que neutralised() cambiaría (`@SUM(…)`, `+cmd`, ` =1+1`), quedan además con
     * quotePrefix, para que editarlas en Excel (F2, Enter) no las vuelva fórmula; el prefijo no se
     * ve. Los números y el texto corriente no se tocan.
     */
    protected static function typeFormulasAsText(Worksheet $sheet): void
    {
        // El getStyle() de una celda también la selecciona (y activa su hoja): se reponen las dos.
        $selected = $sheet->getSelectedCells();
        $workbook = $sheet->getParent();
        $activeSheet = $workbook?->getActiveSheetIndex();

        foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
            $cell = $sheet->getCell($coordinate);
            if ($cell->getDataType() === DataType::TYPE_FORMULA) {
                $cell->setValueExplicit($cell->getValue(), DataType::TYPE_STRING);
                $cell->getStyle()->setQuotePrefix(true);
            } elseif ($cell->getDataType() === DataType::TYPE_STRING && static::neutralised($cell->getValue()) !== $cell->getValue()) {
                $cell->getStyle()->setQuotePrefix(true);
            }
        }

        $sheet->setSelectedCells($selected);
        if ($workbook !== null && $activeSheet !== null) {
            $workbook->setActiveSheetIndex($activeSheet);
        }
    }

    /**
     * El valor con un `'` delante si un programa de hojas de cálculo lo tomaría por fórmula: texto
     * cuyo primer carácter que no es blanco es `=`, `+`, `-`, `@` (o sus formas de ancho completo),
     * o que empieza con tabulador o retorno de carro. Los números se dejan: `-150.00` sigue siendo
     * un número.
     */
    protected static function neutralised(mixed $value): mixed
    {
        if (! is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }

        if ($value[0] === "\t" || $value[0] === "\r") {
            return "'" . $value;
        }

        $first = mb_substr(preg_replace('/^[\s\x{00A0}\x{3000}]+/u', '', $value) ?? $value, 0, 1);

        return in_array($first, ['=', '+', '-', '@', '＝', '＋', '－', '＠'], true) ? "'" . $value : $value;
    }
}
