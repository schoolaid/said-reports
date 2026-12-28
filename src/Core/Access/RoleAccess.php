<?php

namespace Said\ReportHub\Access;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Enums\ReportRole;
use Said\ReportHub\Models;

/**
 * Acceso según la fila de `said_reports`: activo, y rol TENANT, USER o ADMIN.
 *
 * Una app que tenga más reglas la extiende y pisa `record()`, `seesInList()` y `deny()`.
 */
class RoleAccess implements ReportAccess
{
    /** Los reportes asignados al usuario, leídos una vez por cada `visible()` o `check()`. */
    private ?Collection $assigned = null;

    public function visible(Collection $entries, Request $request): Collection
    {
        if (! $this->filtersByRecord()) {
            return $entries;
        }

        $this->assigned = null;
        $records = $this->records();

        return $entries->filter(function (array $entry, string $slug) use ($records, $request) {
            $record = $records->get($slug);

            return $record !== null && $record->active && $this->seesInList($record, $request);
        });
    }

    public function check(Report $report, Request $request): ?AccessDenied
    {
        if (! $this->filtersByRecord()) {
            return null;
        }

        $this->assigned = null;
        $record = $this->record($report->slug());

        if ($record === null) {
            return new AccessDenied('Report not found.', 404);
        }

        if (! $record->active) {
            return new AccessDenied('Report is not active.');
        }

        $denied = $this->deny($record, $request);

        if ($denied === null) {
            $request->attributes->set('reportRecord', $record);
        }

        return $denied;
    }

    /** Filas por slug. */
    protected function records(): Collection
    {
        return Models\Report::all()->keyBy('slug');
    }

    /** La fila de un slug. */
    protected function record(string $slug): ?Models\Report
    {
        return $this->records()->get($slug);
    }

    /** Para la lista. Sin el punto de «activo», que ya pasó. */
    protected function seesInList(Models\Report $record, Request $request): bool
    {
        return $this->denyByRole($record, $request) === null;
    }

    /** Para abrir. Sin el punto de «activo», que ya pasó. */
    protected function deny(Models\Report $record, Request $request): ?AccessDenied
    {
        return $this->denyByRole($record, $request);
    }

    /**
     * La regla del rol, la misma para listar y para abrir. Es privada para que pisar `deny()`
     * no cambie la lista: quien cambie una regla pisa también `seesInList()`.
     */
    private function denyByRole(Models\Report $record, Request $request): ?AccessDenied
    {
        $user = $request->user();

        return match ($record->role) {
            ReportRole::TENANT => null,
            ReportRole::USER => match (true) {
                $user === null => new AccessDenied('Unauthorized.', 401),
                ! $this->isAssigned($record, $user) => new AccessDenied('Access denied for this report.'),
                default => null,
            },
            ReportRole::ADMIN => $user !== null && method_exists($user, 'isAdmin') && $user->isAdmin()
                ? null
                : new AccessDenied('Admin access required.'),
            default => new AccessDenied('Access denied for this report.'),
        };
    }

    /**
     * La tabla de asignaciones se consulta solo desde aquí, es decir, solo cuando hay un
     * reporte de rol USER en juego: no todas las bases la tienen.
     */
    private function isAssigned(Models\Report $record, Authenticatable $user): bool
    {
        // Por la relación y no por la tabla pivote sola: así valen los scopes globales del modelo
        // de usuario y la consulta va por su conexión. Sin la restricción a un reporte, para
        // traer de una vez todos los suyos.
        $this->assigned ??= Relation::noConstraints(fn () => $record->users())
            ->whereKey($user->getKey())
            ->pluck('said_report_users.report_id');

        return $this->assigned->contains($record->getKey());
    }

    private function filtersByRecord(): bool
    {
        // Solo un `false` explícito apaga el filtro: que la clave falte o venga vacía no puede
        // abrir todos los reportes.
        return config('reports.use_database_filtering', true) !== false;
    }
}
