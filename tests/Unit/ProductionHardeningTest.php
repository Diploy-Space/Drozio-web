<?php

namespace Tests\Unit;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use ReflectionMethod;
use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    private function invoke(string $method): void
    {
        (new ReflectionMethod(AppServiceProvider::class, $method))->invoke(new AppServiceProvider($this->app));
    }

    public function test_an_unwritable_file_cache_falls_back_to_the_array_store(): void
    {
        $directory = sys_get_temp_dir().'/unwritable-cache-'.uniqid();
        File::ensureDirectoryExists($directory);
        chmod($directory, 0555);

        if (is_writable($directory)) {
            File::deleteDirectory($directory);
            $this->markTestSkipped('This user or filesystem ignores directory permissions.');
        }

        Config::set('cache.default', 'file');
        Config::set('cache.stores.file.path', $directory);

        $this->invoke('useArrayCacheWhenFileCacheIsNotWritable');

        $this->assertSame('array', config('cache.default'));

        chmod($directory, 0755);
        File::deleteDirectory($directory);
    }

    public function test_a_writable_file_cache_is_left_alone(): void
    {
        Config::set('cache.default', 'file');
        Config::set('cache.stores.file.path', sys_get_temp_dir());

        $this->invoke('useArrayCacheWhenFileCacheIsNotWritable');

        $this->assertSame('file', config('cache.default'));
    }

    public function test_clearing_debugbar_files_leaves_the_application_log_intact(): void
    {
        $log = storage_path('logs/laravel.log');
        $original = File::exists($log) ? File::get($log) : null;
        File::put($log, 'keep this line');
        Cache::forget('debugbar:last_clear');

        $this->invoke('autoClearDebugBarLogs');

        $this->assertSame('keep this line', File::get($log));

        $original === null ? File::delete($log) : File::put($log, $original);
    }
}
