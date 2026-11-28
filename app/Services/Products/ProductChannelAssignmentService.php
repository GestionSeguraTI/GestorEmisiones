<?php

namespace App\Services\Products;

use App\Models\Product\ChannelNode;
use App\Models\Product\Product;
use Illuminate\Support\Facades\DB;

class ProductChannelAssignmentService
{
    public function __construct(private readonly ?string $connectionName = null)
    {
    }

    private function connection(): string
    {
        return $this->connectionName ?? config('database.default');
    }

    public function tree(): array
    {
        $nodes = ChannelNode::on($this->connection())->where('status', true)->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'parent_id', 'name', 'slug', 'sort_order', 'status']);
        $byParent = $nodes->groupBy(fn (ChannelNode $node) => $node->parent_id ?? 0);
        $serialize = function (int $parentId) use (&$serialize, $byParent): array {
            return $byParent->get($parentId, collect())->map(function (ChannelNode $node) use (&$serialize) {
                return [
                    'id' => $node->id, 'parent_id' => $node->parent_id, 'name' => $node->name,
                    'slug' => $node->slug, 'status' => (bool) $node->status,
                    'children' => $serialize($node->id),
                ];
            })->values()->all();
        };
        return $serialize(0);
    }

    public function selectedIds(Product $product): array
    {
        return $product->channelNodes()->wherePivot('status', true)->pluck('pro_channel_nodes.id')
            ->map(fn ($id) => (int) $id)->values()->all();
    }

    public function sync(Product $product, array $nodeIds): void
    {
        $nodeIds = array_values(array_unique(array_map('intval', $nodeIds)));
        DB::connection($this->connection())->transaction(function () use ($product, $nodeIds): void {
            $validIds = ChannelNode::on($this->connection())->where('status', true)->whereIn('id', $nodeIds)
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
            $product->channelNodes()->syncWithPivotValues($validIds, ['status' => true]);
        });
    }
}
