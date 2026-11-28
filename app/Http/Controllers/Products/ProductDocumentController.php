<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\File;
use App\Models\Product\Product;
use App\Models\Product\ProductFile;
use App\Services\FileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ProductDocumentController extends Controller
{
    public function store(Request $request, string $product, FileService $fileService)
    {
        $connection = $this->connection($request);
        $product = Product::on($connection)->findOrFail($product);
        $types = collect(config('products.document_types', []))->pluck('slug')->filter()->values()->all();
        $data = $request->validate([
            'document' => ['required', 'file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg'],
            'document_type' => ['required', 'string', Rule::in($types)],
        ]);

        $type = $data['document_type'];
        $typeConfig = collect(config('products.document_types', []))->firstWhere('slug', $type) ?? [];
        $replaceExisting = ! ($typeConfig['multiple'] ?? false);

        $oldFile = null;
        if ($replaceExisting) {
            $oldFile = $product->documents()
                ->where('document_type', $type)
                ->with('file')
                ->first()?->file;
        }

        $newFile = $fileService->store('products', $product, $data['document'], metadata: [
            'document_type' => $type,
        ]);

        try {
            DB::connection($connection)->transaction(function () use ($connection, $product, $newFile, $request, $type, $replaceExisting) {
                if ($replaceExisting) {
                    $documentData = [
                        'file_id' => $newFile->id,
                        'document_type' => $type,
                        'created_by' => $connection === 'mysql' ? null : $request->user()->id,
                    ];
                    if (Schema::connection($connection)->hasColumn('pro_product_files', 'created_by_user_uuid')) {
                        $documentData['created_by_user_uuid'] = $connection === 'mysql' ? $request->user()->uuid : null;
                    }
                    $product->documents()->where('document_type', $type)->updateOrCreate([], $documentData);

                    return;
                }

                $documentData = [
                    'file_id' => $newFile->id,
                    'document_type' => $type,
                    'created_by' => $connection === 'mysql' ? null : $request->user()->id,
                ];
                if (Schema::connection($connection)->hasColumn('pro_product_files', 'created_by_user_uuid')) {
                    $documentData['created_by_user_uuid'] = $connection === 'mysql' ? $request->user()->uuid : null;
                }
                $product->documents()->create($documentData);
            });
        } catch (\Throwable $exception) {
            $fileService->delete($newFile);
            throw $exception;
        }

        if ($oldFile && $oldFile->id !== $newFile->id) {
            $fileService->delete($oldFile);
        }

        return back()->with('success', 'Documento del producto actualizado correctamente.');
    }

    public function show(Request $request, string $file, FileService $fileService)
    {
        $record = File::query()
            ->where('public_id', $file)
            ->where('domain_slug', 'products')
            ->firstOrFail();

        abort_unless(Product::on($this->connection($request))
            ->where('public_id', $record->owner_uuid)
            ->whereHas('documents', fn ($query) => $query->where('file_id', $record->id))
            ->exists(), 404);

        return $fileService->view($record, $request->boolean('download'));
    }

    public function destroy(Request $request, string $product, string $file, FileService $fileService)
    {
        $connection = $this->connection($request);
        $product = Product::on($connection)->findOrFail($product);
        $stored = File::query()->where('public_id', $file)->where('domain_slug', 'products')->firstOrFail();
        $document = ProductFile::on($connection)
            ->where('pro_product_id', $product->id)
            ->where('file_id', $stored->id)
            ->firstOrFail();

        $fileService->delete($stored);
        $document->delete();

        return back()->with('success', 'Documento eliminado correctamente.');
    }

    private function connection(Request $request): string
    {
        $connection = $request->query('connection', $request->input('connection', config('database.default')));
        abort_if(! in_array($connection, ['mysql', 'core'], true), 404);
        return $connection;
    }
}
