<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Process\Process;

class ProcesamientoBiMasivo360Controller extends Controller
{
    private const BASE_DIR = '/data/sggs-python';
    private const INPUT_DIR = '/data/INPUT';
    private const OUTPUT_DIR = '/data/OUTPUT';
    private const PYTHON_BIN = '/data/sggs-python/.venv/bin/python';
    private const SCRIPT = 'procesar_reporte_masivo360.py';
    private const LOCK_FILE = '/data/sggs-python/masivo360.lock';

    public function index()
    {
        return Inertia::render('ProcesamientoBi/Masivo360/Index');
    }

    public function store(Request $request): BinaryFileResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:51200'],
        ]);

        $this->ensureRuntimePaths();

        $lock = fopen(self::LOCK_FILE, 'c');
        abort_unless($lock, 422, 'No se pudo preparar el bloqueo del proceso Masivo360.');

        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            abort(423, 'Ya existe un procesamiento Masivo360 en curso. Intente nuevamente cuando finalice.');
        }

        try {
            return $this->processUpload($data['file']);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function processUpload(UploadedFile $uploadedFile): BinaryFileResponse
    {
        $this->cleanDirectory(self::OUTPUT_DIR);
        $this->cleanDirectory(self::INPUT_DIR);

        $startedAt = now();

        $extension = strtolower($uploadedFile->getClientOriginalExtension() ?: 'csv');
        $safeName = Str::slug(pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'reporte-masivo360';
        $inputName = now()->format('Ymd_His').'_'.Str::random(8).'_'.$safeName.'.'.$extension;

        $uploadedFile->move(self::INPUT_DIR, $inputName);
        $inputPath = self::INPUT_DIR.'/'.$inputName;
        touch($inputPath);

        $process = new Process([self::PYTHON_BIN, self::SCRIPT], self::BASE_DIR);
        $process->setTimeout(300);
        $process->run();

        try {
            if (! $process->isSuccessful()) {
                abort(422, trim($process->getErrorOutput() ?: $process->getOutput() ?: 'No se pudo procesar el reporte Masivo360.'));
            }

            $outputPath = $this->findGeneratedOutput($startedAt);

            if (! $outputPath) {
                abort(422, 'El proceso finalizó, pero no se encontró un archivo XLSX nuevo en /data/OUTPUT.');
            }

            return response()->download($outputPath, basename($outputPath));
        } finally {
            $this->cleanDirectory(self::INPUT_DIR);
        }
    }

    private function ensureRuntimePaths(): void
    {
        foreach ([self::INPUT_DIR, self::OUTPUT_DIR] as $path) {
            if (! File::isDirectory($path)) {
                File::makeDirectory($path, 0755, true);
            }
        }

        abort_unless(File::exists(self::PYTHON_BIN), 422, 'No se encontró el Python del entorno virtual.');
        abort_unless(File::exists(self::BASE_DIR.'/'.self::SCRIPT), 422, 'No se encontró el script de procesamiento Masivo360.');
    }

    private function findGeneratedOutput($startedAt): ?string
    {
        $startedTimestamp = $startedAt->copy()->subSecond()->timestamp;

        return collect(File::files(self::OUTPUT_DIR))
            ->filter(fn ($file) => strtolower($file->getExtension()) === 'xlsx')
            ->filter(fn ($file) => $file->getMTime() >= $startedTimestamp)
            ->sortByDesc(fn ($file) => $file->getMTime())
            ->map(fn ($file) => $file->getRealPath())
            ->filter()
            ->first();
    }

    private function cleanDirectory(string $path): void
    {
        foreach (File::files($path) as $file) {
            File::delete($file->getRealPath());
        }
    }
}
