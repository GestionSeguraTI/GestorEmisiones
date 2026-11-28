<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\Product\Product;
use App\Services\Products\ProductChannelAssignmentService;
use Illuminate\Http\Request;

class ProductChannelController extends Controller
{
    private function connection(Request $request): string
    {
        $connection = $request->query('connection', $request->input('connection', config('database.default')));
        abort_if(! in_array($connection, ['mysql', 'core'], true), 404);
        return $connection;
    }

    public function show(Request $request, string $product)
    {
        $connection = $this->connection($request);
        $product = Product::on($connection)->findOrFail($product);
        $service = new ProductChannelAssignmentService($connection);
        return response()->json([
            'product' => ['id' => $product->id, 'name' => $product->name],
            'tree' => $service->tree(),
            'selected_ids' => $service->selectedIds($product),
        ]);
    }

    public function update(Request $request, string $product)
    {
        $connection = $this->connection($request);
        $product = Product::on($connection)->findOrFail($product);
        $data = $request->validate([
            'channel_node_ids' => ['present', 'array'],
            'channel_node_ids.*' => ['integer', 'distinct', 'exists:'.$connection.'.pro_channel_nodes,id'],
        ]);
        $service = new ProductChannelAssignmentService($connection);
        $service->sync($product, $data['channel_node_ids']);
        return response()->json([
            'message' => 'Canales del producto actualizados correctamente.',
            'selected_ids' => $service->selectedIds($product->fresh()),
        ]);
    }
}
