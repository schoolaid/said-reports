<?php

namespace Said\ReportHub\Traits;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Contracts\ReportAction;

trait AuthorizableTrait
{
    /**
     * Callback opcional que responde can(). El paquete solo lo consulta para ocultar: el reporte
     * de la lista ('view-report') y la acción del detalle ('execute-action'). No protege el
     * detalle, los datos, la exportación ni la ejecución de la acción.
     *
     * The callback should accept (Request $request, string $ability, ...$arguments) and return bool.
     *
     * @var callable|null
     */
    protected $authorizationCallback = null;

    /**
     * Clases de las que ya se avisó en este proceso: el aviso sale una vez por clase y no en
     * cada pregunta, porque la lista pregunta a todos los reportes.
     *
     * @var array<class-string, true>
     */
    private static array $warnedWithoutCallback = [];

    /**
     * Set a custom authorization callback.
     *
     * @param callable $callback
     * @return AuthorizableTrait|Report|ReportAction
     */
    public function setAuthorizationCallback(callable $callback): self
    {
        $this->authorizationCallback = $callback;
        return $this;
    }

    /**
     * Lo que responde el callback de setAuthorizationCallback(). Sin él devuelve `true` y queda
     * un aviso en el log, con el nivel de `reports.missing_callback_log_level`. Quien lo llama
     * decide qué hacer con la respuesta; para impedir el acceso usa Access\ReportAccess o
     * comprueba dentro de execute().
     *
     * @param Request $request La petición actual.
     * @param string $ability El nombre del permiso.
     * @param mixed ...$arguments Argumentos adicionales para el permiso.
     * @return bool
     */
    public function can(Request $request, string $ability, ...$arguments): bool
    {
        if (is_callable($this->authorizationCallback)) {
            return call_user_func($this->authorizationCallback, $request, $ability, ...$arguments);
        }

        if (! isset(self::$warnedWithoutCallback[static::class])) {
            self::$warnedWithoutCallback[static::class] = true;
            $level = config('reports.missing_callback_log_level', 'warning');
            Log::{$level}('ReportHub: No authorization callback set for ' . static::class . '. Defaulting to allow.');
        }

        return true;
    }
}
