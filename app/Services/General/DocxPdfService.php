<?php

namespace App\Services\General;

use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\TemplateProcessor;
use Symfony\Component\Process\Process;

/**
 * Completes an approved DOCX template and converts it to PDF.
 *
 * The service has no knowledge of a business domain or persistence rules.
 */
class DocxPdfService
{
    /**
     * Generate a PDF from a DOCX template.
     *
     * Expected data keys:
     * - values: scalar replacements keyed by template variable (without ${}).
     * - rows: repeatable table rows keyed by the marker in the template row.
     * - images: image paths or image definitions keyed by marker.
     * - qr: optional { marker, content, size? } QR code to insert as an image.
     *
     * @throws \InvalidArgumentException
     * @throws \RuntimeException
     */
    public function generate(string $templatePath, array $data = []): string
    {
        $this->validateTemplate($templatePath);

        $temporaryDirectory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR.'docx-pdf-'.Str::uuid();

        if (! mkdir($temporaryDirectory, 0700) && ! is_dir($temporaryDirectory)) {
            throw new \RuntimeException('No se pudo crear el directorio temporal de documentos.');
        }

        try {
            return $this->processTemplate($templatePath, $data, $temporaryDirectory);
        } finally {
            $this->removeDirectory($temporaryDirectory);
        }
    }

    private function processTemplate(string $templatePath, array $data, string $temporaryDirectory): string
    {
        foreach (['values', 'images', 'rows'] as $mapKey) {
            if (isset($data[$mapKey]) && ! is_array($data[$mapKey])) {
                throw new \InvalidArgumentException("El campo {$mapKey} debe ser un mapa.");
            }
        }

        $processor = new TemplateProcessor($templatePath);
        $this->applyRows($processor, $data['rows'] ?? []);

        $qr = $data['qr'] ?? null;
        if ($qr !== null) {
            if (! is_array($qr)
                || ! isset($qr['marker'], $qr['content'])
                || ! is_string($qr['marker'])
                || $qr['marker'] === ''
                || ! is_scalar($qr['content'])
            ) {
                throw new \InvalidArgumentException('La definición QR requiere marker y content.');
            }

            $qrPath = $temporaryDirectory.DIRECTORY_SEPARATOR.'verification-qr.png';
            $size = filter_var($qr['size'] ?? 256, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 64, 'max_range' => 1200],
            ]);
            if ($size === false) {
                throw new \InvalidArgumentException('El tamaño del QR debe estar entre 64 y 1200 píxeles.');
            }

            (new PngWriter())->write(
                QrCode::create((string) $qr['content'])
                    ->setSize($size)
                    ->setMargin(8)
                    ->setErrorCorrectionLevel(ErrorCorrectionLevel::Medium)
            )->saveToFile($qrPath);

            $data['images'][$qr['marker']] = ['path' => $qrPath, 'width' => $size, 'height' => $size];
        }

        foreach (($data['images'] ?? []) as $marker => $image) {
            $definition = is_string($image) ? ['path' => $image] : $image;
            if (! is_array($definition) || ! isset($definition['path']) || ! is_file($definition['path'])) {
                throw new \InvalidArgumentException("La imagen del marcador {$marker} no existe o es inválida.");
            }

            $processor->setImageValue((string) $marker, $definition);
        }

        foreach (($data['values'] ?? []) as $marker => $value) {
            if (! is_scalar($value) && $value !== null && ! $value instanceof \Stringable) {
                throw new \InvalidArgumentException("El valor del marcador {$marker} debe ser escalar o Stringable.");
            }

            $processor->setValue((string) $marker, $value === null ? '' : (string) $value);
        }

        $remaining = $processor->getVariables();
        if ($remaining !== []) {
            throw new \InvalidArgumentException(
                'La plantilla contiene marcadores sin resolver: '.implode(', ', array_unique($remaining))
            );
        }

        $completedDocx = $temporaryDirectory.DIRECTORY_SEPARATOR.'completed.docx';
        $processor->saveAs($completedDocx);

        return $this->convertToPdf($completedDocx, $temporaryDirectory);
    }

    private function applyRows(TemplateProcessor $processor, array $rowsByMarker): void
    {
        foreach ($rowsByMarker as $marker => $rows) {
            if (! is_array($rows) || ! array_is_list($rows)) {
                throw new \InvalidArgumentException("Las filas de {$marker} deben ser una lista.");
            }

            $normalizedRows = [];
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    throw new \InvalidArgumentException("Cada fila de {$marker} debe ser un mapa de valores.");
                }

                $normalized = [];
                foreach ($row as $column => $value) {
                    if (! is_scalar($value) && $value !== null && ! $value instanceof \Stringable) {
                        throw new \InvalidArgumentException("El valor {$column} de la fila {$marker} no es escalar.");
                    }
                    $normalized[(string) $column] = $value === null ? '' : (string) $value;
                }
                $normalizedRows[] = $normalized;
            }

            $processor->cloneRowAndSetValues((string) $marker, $normalizedRows);
        }
    }

    private function convertToPdf(string $docxPath, string $temporaryDirectory): string
    {
        $binary = (string) config('general_documents.soffice_binary', 'soffice');
        $timeout = (int) config('general_documents.conversion_timeout_seconds', 120);
        $profile = $temporaryDirectory.DIRECTORY_SEPARATOR.'libreoffice-profile';

        $process = new Process([
            $binary,
            '--headless',
            '-env:UserInstallation=file://'.$profile,
            '--convert-to',
            'pdf:writer_pdf_Export',
            '--outdir',
            $temporaryDirectory,
            $docxPath,
        ]);
        $process->setTimeout(max(1, $timeout));

        try {
            $process->run();
        } catch (\Throwable $exception) {
            throw new \RuntimeException('No se pudo ejecutar LibreOffice para convertir el DOCX a PDF.', 0, $exception);
        }

        $pdfPath = $temporaryDirectory.DIRECTORY_SEPARATOR.'completed.pdf';
        if (! $process->isSuccessful() || ! is_file($pdfPath)) {
            throw new \RuntimeException('LibreOffice no pudo generar el PDF: '.trim($process->getErrorOutput()));
        }

        $pdf = file_get_contents($pdfPath);
        if ($pdf === false || ! str_starts_with($pdf, '%PDF-')) {
            throw new \RuntimeException('LibreOffice produjo un archivo PDF inválido.');
        }

        return $pdf;
    }

    private function validateTemplate(string $templatePath): void
    {
        if (! is_file($templatePath) || ! is_readable($templatePath)) {
            throw new \InvalidArgumentException('La plantilla DOCX no existe o no se puede leer.');
        }

        if (strtolower(pathinfo($templatePath, PATHINFO_EXTENSION)) !== 'docx') {
            throw new \InvalidArgumentException('La plantilla debe tener extensión .docx.');
        }

        $maxBytes = (int) config('general_documents.max_template_bytes', 20 * 1024 * 1024);
        if (filesize($templatePath) > $maxBytes) {
            throw new \InvalidArgumentException('La plantilla DOCX excede el tamaño máximo permitido.');
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $item) {
            if ($item->isDir() && ! $item->isLink()) {
                $this->removeDirectory($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($directory);
    }
}
