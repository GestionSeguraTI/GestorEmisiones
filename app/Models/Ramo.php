<?php

// app/Models/Ramo.php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * Jerarquía de ramos (máximo 2 niveles):
 * - parent_id NULL  => ramo principal (raíz)
 * - parent_id != NULL => subramo (hijo de una raíz)
 *
 * Reglas a validar cuando exista CRUD de Ramos:
 * - parent_id no puede ser el propio id (sin autorreferencia)
 * - un hijo no puede ser padre de otro (sin nietos)
 * - no permitir ciclos en la cadena parent_id
 * - al asignar parent_id, el padre debe ser una raíz (parent_id NULL)
 */
class Ramo extends Model
{
    use HasPublicId;

    protected $fillable = ['name', 'slug', 'parent_id'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    public static function slugToId(string $slug): ?int
    {
        $slug = mb_strtolower($slug);

        return Cache::remember("ramo_id_{$slug}", 60, function () use ($slug) {
            return static::where('slug', $slug)->value('id');
        });
    }

    public static function ensureIdOrFallback(?string $slug): ?int
    {
        $id = $slug ? static::slugToId($slug) : null;

        return $id ?? static::slugToId('otros');
    }
}
