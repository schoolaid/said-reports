<?php

namespace Said\ReportHub\Builder\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Said\ReportHub\Builder\Models\CustomReport;

/**
 * Forma editable de un reporte custom (`GET custom-reports/{report}`).
 *
 * @mixin CustomReport
 */
class CustomReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'slug' => $this->slug,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type,
            'source' => $this->source,
            'definition' => $this->definition,
            'created_by' => $this->created_by,
            'active' => (bool) $this->active,
            'can_update' => (bool) $user?->can('update', $this->resource),
            'can_delete' => (bool) $user?->can('delete', $this->resource),
        ];
    }
}
