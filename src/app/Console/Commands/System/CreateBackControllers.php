<?php

namespace App\Console\Commands\System;

use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Class CreateBackControllers
 *
 * Laravel Artisan Command to generate backend structure for a model:
 * - Request
 * - Service
 * - Interface
 * - Controller
 * - Converter
 */
class CreateBackControllers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'make:back_controllers {name? : The name of the model}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create CRUD structure files (Request, Service, Interface, Controller, Converter)';

    /**
     * {@inheritdoc}
     */
    public function handle()
    {
        $name = $this->argument('name');

        // Validate name
        if (! $this->validateName($name)) {
            return Command::FAILURE; // Return error code
        }

        try {
            // Create Request
            $this->createRequest($name);

            // Create Service
            $this->createService($name);

            // Create Interface
            $this->createInterface($name);

            // Create Controller
            $this->createController($name);

            // Create Converter
            $this->createConverter($name);

            $this->info('Backend structure files created successfully!');

            return Command::SUCCESS; // Success
        } catch (Exception $e) {
            $this->error('An error occurred: '.$e->getMessage());

            return Command::FAILURE; // Error
        }
    }

    /**
     * Validate the given name argument.
     *
     * @param  string|null  $name
     * @return bool
     */
    private function validateName($name)
    {
        if (empty($name)) {
            $this->error('Error: Name parameter is required!');
            $this->info('Usage: php artisan make:back_controllers {name}');
            $this->info('Example: php artisan make:back_controllers User');

            return false;
        }

        // Check if name contains only alphanumeric characters and underscores
        if (! preg_match('/^[a-zA-Z_\-0-9]+$/', $name)) {
            $this->error('Error: Name must contain only letters, numbers, underscores, and hyphens!');

            return false;
        }

        // Check if name starts with a letter
        if (! preg_match('/^[a-zA-Z]/', $name)) {
            $this->error('Error: Name must start with a letter!');

            return false;
        }

        return true;
    }

    /**
     * Create a Form Request class for the given name.
     *
     * @param  string  $name
     *
     * @throws Exception
     */
    private function createRequest($name)
    {
        try {
            $this->call('make:request', [
                'name' => "Tenant/Back/Json/{$name}Request",
            ]);
        } catch (Exception $e) {
            throw new Exception('Failed to create Request: '.$e->getMessage());
        }
    }

    /**
     * Create a Service class for the given name.
     *
     * @param  string  $name
     *
     * @throws Exception
     */
    private function createService($name)
    {
        try {
            $path = app_path('Http/Services/Tenant/Back/Json');
            if (! File::isDirectory($path)) {
                File::makeDirectory($path, 0755, true);
            }

            $content = $this->getServiceTemplate($name);
            File::put("{$path}/{$name}Service.php", $content);

            $this->info('Service created successfully!');
        } catch (Exception $e) {
            throw new Exception('Failed to create Service: '.$e->getMessage());
        }
    }

    /**
     * Create an Interface class for the given name.
     *
     * @param  string  $name
     *
     * @throws Exception
     */
    private function createInterface($name)
    {
        try {
            $path = app_path('Http/Interfaces/Tenant/Back/Json');
            if (! File::isDirectory($path)) {
                File::makeDirectory($path, 0755, true);
            }

            $content = $this->getInterfaceTemplate($name);
            File::put("{$path}/{$name}Interface.php", $content);

            $this->info('Interface created successfully!');
        } catch (Exception $e) {
            throw new Exception('Failed to create Interface: '.$e->getMessage());
        }
    }

    /**
     * Create a Controller class for the given name.
     *
     * @param  string  $name
     *
     * @throws Exception
     */
    private function createController($name)
    {
        try {
            $this->call('make:controller', [
                'name' => "Tenant/Back/Json/{$name}Controller",
                '--resource' => true,
            ]);
        } catch (Exception $e) {
            throw new Exception('Failed to create Controller: '.$e->getMessage());
        }
    }

    /**
     * Create a Converter class for the given name.
     *
     * @param  string  $name
     *
     * @throws Exception
     */
    private function createConverter($name)
    {
        try {
            $path = app_path('Http/Converters/Tenant/Back/Json');
            if (! File::isDirectory($path)) {
                File::makeDirectory($path, 0755, true);
            }

            $content = $this->getConverterTemplate($name);
            File::put("{$path}/{$name}Converter.php", $content);

            $this->info('Converter created successfully!');
        } catch (Exception $e) {
            throw new Exception('Failed to create Converter: '.$e->getMessage());
        }
    }

    /**
     * Get the content of the Service class template.
     *
     * @param  string  $name
     * @return string
     */
    private function getServiceTemplate($name)
    {
        return <<<PHP
    <?php

    namespace App\Http\Services\Tenant\Back\Json;

    class {$name}Service
    {
        /**
         * Constructor
         */
        public function __construct()
        {
            //
        }

        // Add your service logic here
    }
    PHP;
    }

    /**
     * Get the content of the Interface class template.
     *
     * @param  string  $name
     * @return string
     */
    private function getInterfaceTemplate($name)
    {
        return <<<PHP
    <?php

    namespace App\Http\Interfaces\Tenant\Back\Json;

    interface {$name}Interface
    {
        /**
         * Define your interface methods here
         */
    }
    PHP;
    }

    /**
     * Get the content of the Converter class template.
     *
     * @param  string  $name
     * @return string
     */
    private function getConverterTemplate($name)
    {
        return <<<PHP
    <?php

    namespace App\Http\Converters\Tenant\Back\Json;

    class {$name}Converter
    {
        /**
         * Constructor
         */
        public function __construct()
        {
            //
        }

        // Add your Converter logic here
    }
    PHP;
    }
}
