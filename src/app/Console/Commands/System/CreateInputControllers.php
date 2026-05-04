<?php

namespace App\Console\Commands\System;

use Exception;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class CreateInputControllers extends Command
{
    protected $signature = 'make:input {model}';

    protected $description = 'Generate an Input class (ModelInput) from App\\Models\\Tenant\\Back fillable properties';

    public function handle()
    {
        $modelName = Str::studly($this->argument('model'));
        $inputClassName = $modelName.'Input';

        $modelClass = "App\\Models\\Tenant\\Back\\{$modelName}";
        $inputPath = app_path("Http/Inputs/{$inputClassName}.php");
        $inputNamespace = 'App\\Http\\Inputs';

        if (! class_exists($modelClass)) {
            $this->error("Model class {$modelClass} does not exist.");

            return 1;
        }
        // Verify it's an Eloquent model
        if (! is_subclass_of($modelClass, Model::class)) {
            $this->error("Class {$modelClass} is not an Eloquent model.");

            return 1;
        }

        if (File::exists($inputPath)) {
            $this->error("Input class already exists at {$inputPath}");

            return;
        }

        $defaultFields = ['sort_by', 'sort_order', 'per_page', 'keyword', 'tenant_name', 'user_id', 'id'];
        $properties = '';
        $assignments = '';

        try {
            $fillable = (new $modelClass)->getFillable();
        } catch (Exception $e) {
            $this->error("Failed to instantiate model {$modelClass}: ".$e->getMessage());

            return 1;
        }

        if (empty($fillable)) {
            $this->warn("Model {$modelClass} has no fillable properties. The generated Input class will be empty.");
        }

        foreach ($fillable as $field) {
            if (in_array($field, $defaultFields)) {
                continue;
            }

            // Default to string/null type
            $properties .= "    public ?string \$$field = null;\n";
            $assignments .= "        \$input->$field = \$data['$field'] ?? null;\n";
        }

        $template = <<<PHP
    <?php

    namespace {$inputNamespace};

    use App\Http\Inputs\System\BaseInput;

    class {$inputClassName} extends BaseInput
    {
    {$properties}
        public static function fromArray(array \$data): static
        {
            /** @var static \$input */
            \$input = parent::fromArray(\$data);
    {$assignments}
            return \$input;
        }
    }
    PHP;

        File::ensureDirectoryExists(dirname($inputPath));
        File::put($inputPath, $template);

        $this->info("Created: {$inputPath}");
    }
}
