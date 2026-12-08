<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\EnvFile;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class InstallTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/billing-install-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->folder.'/public/build', recursive: true);
        File::makeDirectory($this->folder.'/public/storage');
        File::put($this->folder.'/public/build/manifest.json', '{}');
        $this->app?->usePublicPath($this->folder.'/public');
        $this->app?->useEnvironmentPath($this->folder);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    public function test_values_survive_the_env_file(): void
    {
        $values = ['APP_NAME' => 'Rahim & "Sons" #1', 'DB_PASSWORD' => 'a$b\\c\'d ${APP_NAME}=', 'DB_HOST' => '127.0.0.1', 'NEW_ONE' => 'x y'];
        $text = EnvFile::with("APP_NAME=Laravel\nAPP_ENV=local\n# DB_HOST=old\n# DB_PASSWORD=\n", $values);

        $this->assertSame([...$values, 'APP_ENV' => 'local'], array_merge($values, Dotenv::parse($text)));
        $this->assertStringNotContainsString('# DB_', $text);
    }

    public function test_a_wrong_database_saves_nothing(): void
    {
        config(['app.key' => '']);
        $this->artisan('billing:install')
            ->expectsQuestion('Address of this system', 'https://billing.example.com')
            ->expectsQuestion('Name of your company', 'Acme')
            ->expectsQuestion('Database', 'mysql')
            ->expectsQuestion('Database host', '127.0.0.1')
            ->expectsQuestion('Database port', '1')
            ->expectsQuestion('Database name', 'billing')
            ->expectsQuestion('Database user', 'billing')
            ->expectsQuestion('Database password', 'secret')
            ->expectsOutputToContain('nothing was saved')
            ->assertFailed();

        $this->assertFileDoesNotExist($this->folder.'/.env');
    }

    public function test_an_installed_system_is_only_updated(): void
    {
        User::factory()->admin()->create();
        $this->artisan('billing:install')->expectsOutputToContain('schedule:run')->assertSuccessful();
        $this->assertFileDoesNotExist($this->folder.'/.env');
    }

    public function test_pages_that_are_not_built_are_told(): void
    {
        File::delete($this->folder.'/public/build/manifest.json');
        $this->artisan('billing:install')->expectsOutputToContain('npm ci')->assertFailed();
    }
}
