<?php

namespace App\Services\Cotizador;

use App\Models\Product\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CotizadorProductService
{
    private const PRODUCT_CONNECTION = 'core';

    public function available(): Collection
    {
        return $this->mapAvailableProducts($this->availableQuery());
    }

    public function availableForIds(array|Collection $productIds): Collection
    {
        $productIds = collect($productIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($productIds->isEmpty()) {
            return collect();
        }

        return $this->mapAvailableProducts($this->availableQuery()->whereIn('id', $productIds));
    }

    private function mapAvailableProducts(Builder $query): Collection
    {
        $configuration = $this->loadConfiguration();
        $configurations = (array) ($configuration['products'] ?? []);

        return $query
            ->orderBy('name')
            ->get(['id', 'identifier', 'name'])
            ->map(function (Product $product) use ($configurations): array {
                $productConfiguration = $configurations[$product->identifier] ?? null;
                $configured = is_array($productConfiguration) && ! empty($productConfiguration['tabs']);

                return [
                    'id'         => $product->id,
                    'identifier' => $product->identifier,
                    'name'       => $product->name,
                    'icon'       => $productConfiguration['icon'] ?? 'clipboard-list',
                    'configured' => $configured,
                    'message'    => $configured ? null : 'Configuración pendiente',
                    'route'      => $configured
                        ? route('cotizadores.product.index', [$product->identifier])
                        : null,
                ];
            });
    }

    public function configuration(Product $product): ?array
    {
        $configuration = $this->loadConfiguration()['products'][$product->identifier] ?? null;

        return is_array($configuration) && ! empty($configuration['tabs']) ? $configuration : null;
    }

    public function goalOptions(): Collection
    {
        return $this->availableQuery()
            ->orderBy('name')
            ->get(['id', 'identifier', 'name'])
            ->map(fn (Product $product): array => [
                'id'         => (int) $product->id,
                'identifier' => $product->identifier,
                'name'       => $product->name,
            ]);
    }

    public function isAvailable(Product $product): bool
    {
        return $this->availableQuery()->whereKey($product->getKey())->exists();
    }

    private function availableQuery(): Builder
    {
        $configuration = $this->loadConfiguration();
        $sponsorSlug = trim((string) ($configuration['app_sponsor_slug'] ?? ''));
        $channelSlugs = array_values(array_filter(
            (array) ($configuration['channel_slugs'] ?? []),
            fn (mixed $slug): bool => is_string($slug) && trim($slug) !== '',
        ));

        $query = Product::on(self::PRODUCT_CONNECTION)
            ->where('status', true)
            ->whereDate('valid_from', '<=', now())
            ->whereDate('valid_to', '>=', now())
            ->whereHas('channelNodes', function (Builder $query) use ($channelSlugs): void {
                $query->whereIn('pro_channel_nodes.slug', $channelSlugs)
                    ->where('pro_channel_nodes.status', true)
                    ->where('pro_product_channel.status', true);
            });

        if ($sponsorSlug === '') {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('gen_sponsor_id', function ($sponsors) use ($sponsorSlug): void {
            $sponsors->select('id')
                ->from('gen_sponsors')
                ->where('slug', $sponsorSlug)
                ->where('status', true);
        });
    }

    private function loadConfiguration(): array
    {
        return (array) config('cotizador', []);
    }
}
