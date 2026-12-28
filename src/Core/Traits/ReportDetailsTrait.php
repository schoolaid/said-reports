<?php

namespace Said\ReportHub\Traits;

use Illuminate\Http\Request;

trait ReportDetailsTrait
{
    /**
     * Get report details including metadata, headers, actions, etc.
     */
    public function getReportDetails(Request $request): array
    {
        // Preparar información de acciones
        $actions = [];
        if (method_exists($this, 'getActions')) {
            foreach ($this->getActions() as $actionKey => $action) {
                if (method_exists($action, 'can') && ! $action->can($request, 'execute-action', $this)) {
                    continue;
                }
                $actions[] = [
                    'id' => $actionKey,
                    'type' => method_exists($action, 'getType') ? $action->getType() : 'unknown',
                    'label' => method_exists($action, 'getLabel') ? $action->getLabel() : $actionKey,
                    'confirmation' => method_exists($action, 'getConfirmation') && $action->getConfirmation(),
                    'confirmation_message' => method_exists($action, 'getConfirmationMessage') ? $action->getConfirmationMessage() : '',
                ];
            }
        }

        // Preparar información de encabezados
        $headers = array_map(function ($header) {
            return [
                'title' => $header->getTitle(),
                'field' => $header->getField(),
                'type' => $header->getType(),
                'alignment' => $header->getAlignment(),
                'color' => method_exists($header, 'getColor') ? $header->getColor() : null,
                'options' => method_exists($header, 'getOptions') ? $header->getOptions() : [],
                'statuses' => method_exists($header, 'getStatusMap') ? $header->getStatusMap() : [],
                'component' => method_exists($header, 'getComponent') ? $header->getComponent() : null,
                'route' => method_exists($header, 'getRoute') ? $header->getRoute() : null,
            ];
        }, $this->headers());

        // Retornar detalles completos del reporte
        return [
            'id' => $this->getReportId(),
            'slug' => $this->slug(),
            'type' => $this->type(),
            'can_update' => $this->canManage($request, 'update'),
            'can_delete' => $this->canManage($request, 'delete'),
            'title' => $this->getReportTitle(),
            'description' => $this->getReportDescription(),
            'description_html' => static::getDescriptionHtml(),
            // `category` es la clave estable (clave de traducción, igual en todos los
            // idiomas) para agrupar/filtrar; `category_label` es su texto en el idioma
            // de la petición. Sin categoría ambos van en null (el cliente lo pone en «Otros»).
            'category' => static::getReportCategory(),
            'category_label' => static::getReportCategory() === null ? null : __(static::getReportCategory()),
            'order' => static::getReportOrder(),
            'possibly_unused' => static::isReportPossiblyUnused(),
            'icon' => $this->icon(),
            'searchable' => $this->isSearchEnabled(),
            'pagination_enabled' => $this->paginationEnabled(),
            'default_pagination' => $this->defaultPagination(),
            'per_page_options' => $this->perPageOptions(),
            'filters' => method_exists($this, 'getAutoFiltersInfo') ? $this->getAutoFiltersInfo() : [],
            'actions' => $actions,
            'headers' => $headers,
            'exports' => method_exists($this, 'exports') ? $this->exports() : [],
            'render_type' => method_exists($this, 'getRenderType') ? $this->getRenderType() : 'table',
            'chart_config' => method_exists($this, 'getChartConfig') ? $this->getChartConfig() : null,
            'show_component' => static::getShowComponent(),
            'report_ref' => static::getReportRef(),
            'report_ready' => static::isReportReady(),
        ];
    }

    /**
     * Solo un reporte respaldado por una fila (`model()`) puede editarse; la
     * decisión la toma la policy del modelo con el usuario de la request.
     */
    protected function canManage(Request $request, string $ability): bool
    {
        $model = $this->model();
        $user = $request->user();

        if ($model === null || $user === null) {
            return false;
        }

        return $user->can($ability, $model);
    }
}
