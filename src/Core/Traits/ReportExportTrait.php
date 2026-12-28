<?php

namespace Said\ReportHub\Traits;

use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use PhpOffice\PhpSpreadsheet\Writer\Exception;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;

trait ReportExportTrait
{
    /**
     * Returns the export types.
     * By default, it returns an array with the 'excel' and 'pdf' types.
     * The report can override this method to provide custom export types.
     *
     * @return array
     */
    public function exports(): array
    {
        return [
            'excel' => [
                'label' => 'Excel',
                'icon' => 'file-excel',
                'format' => 'xlsx',
            ],
            'pdf' => [
                'label' => 'PDF',
                'icon' => 'file-pdf',
                'format' => 'pdf',
            ],
        ];
    }

    /**
     * Returns the export data.
     * By default, it calls getExportFormattedData(), so the report doesn't need to implement
     * a custom method if not required.
     *
     * @param array $filters
     * @return Collection
     */
    public function getExportData(array $filters = []): Collection
    {
        return $this->getExportFormattedData($filters);
    }

    /**
     * Export headings, one per column of headers() in the same order. Uses
     * reports.catalog.<slug>.export.<field> when the file heading differs from
     * the column title; otherwise the column title. Reports whose export has a
     * different column set override this method.
     *
     * @return array<int, string>
     */
    public function getExportHeadings(): array
    {
        $prefix = 'reports.catalog.' . $this->slug() . '.export.';

        return array_map(
            fn ($header) => Lang::has($prefix . $header->getField()) ? __($prefix . $header->getField()) : $header->getTitle(),
            $this->headers()
        );
    }

    /**
     * Returns the PDF page orientation.
     * Override in a report to use 'landscape'. Defaults to 'portrait'.
     *
     * @return string
     */
    public function getPdfOrientation(): string
    {
        return 'portrait';
    }

    /**
     * Returns the PDF paper size.
     * Override in a report to change size. Defaults to 'letter'.
     *
     * @return string
     */
    public function getPdfPaperSize(): string
    {
        return 'letter';
    }

    /**
     * Returns the Blade view used for PDF rendering.
     * Override in a report to use a custom template.
     *
     * @return string
     */
    public function getPdfView(): string
    {
        return 'report-hub::exports.pdf';
    }

    /**
     * Custom export method.
     * Override this method in the report to customize the export behavior.
     *
     * @param mixed $exportInstance The export instance (e.g., a ReportExport object)
     * @param string $title Title for the exported file.
     * @param string $exportType Export type: 'excel' or 'pdf'
     * @return BinaryFileResponse|JsonResponse|Response
     */
    public function export(mixed $exportInstance, string $title, string $exportType = 'excel'): BinaryFileResponse|JsonResponse|Response
    {
        if ($exportType === 'excel') {
            try {
                return Excel::download($exportInstance, $this->getExportFilename($title, 'xlsx'));
            } catch (Exception|\PhpOffice\PhpSpreadsheet\Exception $e) {
                report($e);
                return response()->json(['error' => 'Export failed: ' . $e->getMessage()], 500);
            }
        }

        if ($exportType === 'pdf') {
            try {
                return $this->exportPdf($exportInstance, $title);
            } catch (\Throwable $e) {
                report($e);
                return response()->json(['error' => 'PDF export failed: ' . $e->getMessage()], 500);
            }
        }

        return response()->json(['error' => 'Unsupported export type.'], 400);
    }

    /**
     * Generates a styled PDF using a Blade template and DOMPDF.
     *
     * @param mixed $exportInstance The export instance with collection/headings
     * @param string $title Title for the exported file
     * @return Response
     */
    protected function exportPdf(mixed $exportInstance, string $title): Response
    {
        $data = $exportInstance->collection()->map(fn ($row) => array_values(
            is_array($row) ? $row : (method_exists($row, 'toArray') ? $row->toArray() : (array) $row)
        ));

        $headings = $exportInstance->headings();

        $pdf = Pdf::loadView($this->getPdfView(), [
            'title' => $this->getExportTitle($title),
            'headings' => $headings,
            'data' => $data,
            'logoPath' => $this->getPdfLogo(),
        ]);

        $pdf->setPaper($this->getPdfPaperSize(), $this->getPdfOrientation());

        $pdf->setOption('isPhpEnabled', true);
        $pdf->setOption('isRemoteEnabled', true);

        $filename = $this->getExportFilename($title, 'pdf');
        $response = $pdf->download($filename);

        /**
         * DOMPDF arma `Content-Disposition` concatenando el nombre a pelo, sin
         * fallback ASCII: con un título acentuado (`Catálogo sin ventas`) la
         * cabecera lleva UTF-8 crudo y el cliente ve el nombre corrompido. El
         * Excel no sufre esto porque `response()->download()` de Laravel ya
         * genera el fallback. Aquí se reemplaza por una cabecera bien formada:
         * `filename` ASCII para clientes viejos y `filename*` UTF-8 para el resto.
         */
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            $filename,
            // Symfony no admite `%` ni barras en la alternativa, y la transliteración puede traerlos.
            str_replace(['%', '/', '\\'], ['', '-', '-'], Str::ascii($filename))
        ));

        return $response;
    }

    /**
     * El título traducido, porque puede venir como llave de traducción. Si la traducción no es un
     * texto (un título igual al nombre de un grupo de `lang/` devuelve el grupo entero), se usa
     * como vino.
     */
    protected function getExportTitle(string $title): string
    {
        $translated = __($title);

        return is_string($translated) ? $translated : $title;
    }

    /**
     * El nombre del archivo, el mismo para Excel y PDF. Las barras se cambian por guiones: la
     * cabecera `Content-Disposition` no las admite.
     */
    protected function getExportFilename(string $title, string $extension): string
    {
        return str_replace(['/', '\\'], '-', $this->getExportTitle($title)) . '.' . $extension;
    }

    /**
     * El logo del pie del PDF como `data:`, desde `reports.pdf_logo` (ruta relativa a
     * public_path()). `null` si no hay logo configurado o el archivo no existe.
     */
    protected function getPdfLogo(): ?string
    {
        $logo = config('reports.pdf_logo');
        $file = $logo ? public_path($logo) : null;

        if ($file === null || ! is_file($file)) {
            return null;
        }

        return 'data:' . mime_content_type($file) . ';base64,' . base64_encode(file_get_contents($file));
    }
}
