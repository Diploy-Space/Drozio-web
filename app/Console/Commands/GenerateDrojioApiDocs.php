<?php

namespace App\Console\Commands;

use App\Services\New\Platform\ApiDocsGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class GenerateDrojioApiDocs extends Command
{
    protected $signature = 'drojio:api-docs {--path=docs/postman-collection : Output directory relative to the project root}';

    protected $description = 'Generate the DROJIO v6 Postman collection and API reference from the live routes';

    public function handle(ApiDocsGenerator $generator): int
    {
        $directory = base_path((string) $this->option('path'));
        File::ensureDirectoryExists($directory);

        $endpoints = $generator->endpoints();

        File::put($directory.'/drojio-v6.postman_collection.json', json_encode($generator->postmanCollection($endpoints), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        File::put($directory.'/DROJIO-API.md', $generator->markdown($endpoints));

        $this->info('Documented '.count($endpoints).' endpoint(s) in '.$directory);

        return self::SUCCESS;
    }
}
