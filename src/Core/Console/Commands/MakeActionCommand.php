<?php

namespace Said\ReportHub\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class MakeActionCommand extends Command
{
    protected $signature = 'said:reports-hub:make-action {name? : Name} {--type=table : Tipo de acción (table o row)}';
    protected $description = 'Crea una nueva acción para reportes en app/Said/Reports/Actions';

    public function handle(): void
    {
        $name = $this->argument('name') ?? $this->ask('Enter name');
        $type = $this->option('type');
        $className = ucfirst($name) . 'Action';
        $path = app_path("Said/Reports/Actions/{$className}.php");

        if (File::exists($path)) {
            $this->error("The action {$className} already exists in " . $path);
            return;
        }

        $stub = File::get(__DIR__ . '/stubs/action.stub');
        $stub = str_replace(['{{ class }}', '{{ type }}'], [$className, $type], $stub);

        File::ensureDirectoryExists(dirname($path));
        File::put($path, $stub);
        $this->info("Action {$className} created successfully in " . $path);
    }
}
