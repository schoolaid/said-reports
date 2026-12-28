<?php

namespace Said\ReportHub\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class MakeReportCommand extends Command
{
    protected $signature = 'said:reports-hub:make-report {name? : Name of the report}';
    protected $description = 'Make a new report in app/Said/Reports';

    public function handle(): void
    {
        $name = $this->argument('name') ?? $this->ask('Enter name');
        $className = ucfirst($name) . 'Report';
        $path = app_path("Said/Reports/{$className}.php");

        if (File::exists($path)) {
            $this->error("The report {$className} already exists in " . $path);
            return;
        }

        $stub = File::get(__DIR__ . '/stubs/report.stub');
        $stub = str_replace(['{{ class }}', '{{ enum }}'], [$className, $this->enumExample()], $stub);

        File::ensureDirectoryExists(dirname($path));
        File::put($path, $stub);
        $this->info("Report {$className} created successfully in " . $path);
    }

    /**
     * Las líneas del docblock que explican cómo declarar el id del reporte, con el enum de
     * `reports.enum` como ejemplo si la app lo configuró.
     */
    private function enumExample(): string
    {
        $enum = config('reports.enum');
        $type = $enum ? '\\' . ltrim($enum, '\\') : 'YourReportEnum';

        return " * To give the report its own id, declare your app's backed enum, with its default\n"
            . " * value and not private (the category is read from that default value):\n"
            . " * protected {$type} \$reportEnum = {$type}::YOUR_CASE;\n"
            . " * Without it the report id is 'untitled'.";
    }
}
