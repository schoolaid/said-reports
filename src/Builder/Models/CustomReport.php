<?php

namespace Said\ReportHub\Builder\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Said\ReportHub\Models\Report;

/**
 * Una fila de `said_reports` armada con el constructor. Misma tabla que Report; las columnas
 * `type`, `source`, `definition` y `created_by` las agrega la app que usa el constructor.
 */
class CustomReport extends Report
{
    public const TYPE_CUSTOM = 'custom';

    protected $attributes = [
        'type' => self::TYPE_CUSTOM,
    ];

    protected $fillable = [
        'slug',
        'title',
        'description',
        'role',
        'active',
        'type',
        'source',
        'definition',
        'created_by',
    ];

    /** Se suman a los del modelo del núcleo. */
    protected function casts(): array
    {
        return ['definition' => 'array'];
    }

    /**
     * El mismo tipo polimórfico que Report: lo que la app guarda por reporte (p. ej. su
     * historial) no se parte según con qué modelo se cargó la fila.
     */
    public function getMorphClass(): string
    {
        return Report::class;
    }

    public function isCustom(): bool
    {
        return $this->type === self::TYPE_CUSTOM;
    }

    public function scopeCustom(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_CUSTOM);
    }

    /**
     * `custom-` + 8 caracteres aleatorios, único en la base activa. No cambia al
     * renombrar el reporte: es lo que la SPA lleva en la URL.
     */
    public static function generateCustomSlug(): string
    {
        do {
            $slug = 'custom-' . Str::lower(Str::random(8));
        } while (static::query()->where('slug', $slug)->exists());

        return $slug;
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'created_by');
    }
}
