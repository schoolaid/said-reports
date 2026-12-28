<?php

namespace Tests\Builder\Fixtures;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Said\ReportHub\Builder\BuilderServiceProvider;
use Said\ReportHub\Builder\Models\CustomReport;
use Said\ReportHub\Builder\Sources\SourceManager;
use Said\ReportHub\Enums\ReportRole;
use Said\ReportHub\Models\Report;
use Said\ReportHub\Services\ReportManager;
use Tests\Fixtures\Usuario;
use Tests\TestCase;

abstract class ConstructorTestCase extends TestCase
{
    /** `null` deja `reports.builder.enabled` sin tocar, para probar el valor por defecto. */
    protected ?bool $activado = true;

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), BuilderServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        // Los nombres de ruta que usa una de las apps. Una prueba puede pisarlo con `configDeLaApp`.
        $app['config']->set('reports.route_name_prefix', 'said.reports.api.');

        parent::defineEnvironment($app);

        if ($this->activado !== null) {
            $app['config']->set('reports.builder.enabled', $this->activado);
        }

        $app['config']->set('auth.providers.users.model', Usuario::class);

        // Las fuentes de prueba viven donde las pondría una app: App\Said\ReportSources.
        $app->useAppPath(__DIR__ . '/app');
        require_once __DIR__ . '/app/Said/ReportSources/FuenteDeVentas.php';
        require_once __DIR__ . '/app/Said/ReportSources/FuenteCentral.php';
    }

    protected function setUp(): void
    {
        SourceManager::clear();

        parent::setUp();

        $this->prepararBase();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['en_central']);

        parent::tearDown();
    }

    public function arrancarCon(?bool $activado): void
    {
        $this->activado = $activado;
        ReportManager::clearProviders();
        SourceManager::clear();
        $this->reloadApplication();
        $this->prepararBase();
    }

    private function prepararBase(): void
    {
        $this->artisan('migrate')->run();

        // El paquete no migra las columnas del constructor: las pone la app que lo usa.
        Schema::table('said_reports', function (Blueprint $tabla) {
            $tabla->string('type')->default('class');
            $tabla->string('source')->nullable();
            $tabla->text('definition')->nullable();
            $tabla->unsignedBigInteger('created_by')->nullable();
        });
        Schema::create('usuarios', fn (Blueprint $tabla) => $tabla->integer('usuarioid')->primary());
        Schema::create('ventas', function (Blueprint $tabla) {
            $tabla->increments('id');
            $tabla->string('concepto');
            $tabla->decimal('monto');
        });
        DB::table('usuarios')->insert([['usuarioid' => 7], ['usuarioid' => 8]]);
        Venta::query()->create(['concepto' => 'Cuaderno', 'monto' => 12]);

        Gate::policy(Report::class, Politica::class);
    }

    public function entrar(int $id = 7, bool $administra = false): Usuario
    {
        $usuario = new Usuario(['usuarioid' => $id, 'administra' => $administra]);
        $this->actingAs($usuario);

        return $usuario;
    }

    /** @param array<string, mixed> $datos */
    public function filaCustom(string $slug, array $datos = []): CustomReport
    {
        return CustomReport::query()->create($datos + [
            'slug' => $slug,
            'title' => $slug,
            'description' => '',
            'role' => ReportRole::TENANT,
            'active' => true,
            'source' => 'ventas',
            'definition' => self::definicion(),
        ]);
    }

    /** @return array<string, mixed> */
    public static function definicion(): array
    {
        return ['version' => 1, 'columns' => [['path' => 'concepto'], ['path' => 'monto']]];
    }
}
