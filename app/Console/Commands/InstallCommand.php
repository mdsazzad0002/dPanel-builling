<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\EnvFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDOException;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Sets up a new server. Only the first run asks for the address and the
 * database; with an APP_KEY in .env it uses what is there. So it can be
 * repeated after a mistake and after an update.
 */
class InstallCommand extends Command
{
    private const EXTENSIONS = ['ctype', 'curl', 'dom', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo', 'tokenizer'];

    protected $signature = 'billing:install';

    protected $description = 'Set up this system on a new server, or finish an update';

    public function handle(): int
    {
        if (! $this->serverIsReady() || (blank(config('app.key')) && ! $this->writeSettings())) {
            return self::FAILURE;
        }
        try {
            DB::connection()->getPdo();
        } catch (PDOException $e) {
            $this->error("The database does not answer: {$e->getMessage()}");
            $this->line('Correct the DB_ lines in .env and run this again.');

            return self::FAILURE;
        }

        if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }
        if (! file_exists(public_path('storage'))) {
            $this->call('storage:link');
        }
        if (! $this->hasAdmin()) {
            if (! $this->input->isInteractive()) {
                $this->warn('Nobody is an administrator yet. Run: php artisan billing:admin you@example.com');
            } elseif ($this->call('billing:admin', ['email' => text('Email address of the first administrator', required: true)]) !== self::SUCCESS) {
                return self::FAILURE;
            }
        }
        $this->finish();

        return self::SUCCESS;
    }

    private function serverIsReady(): bool
    {
        $problems = array_map(
            fn (string $name) => "PHP needs the extension {$name}.",
            array_values(array_filter(self::EXTENSIONS, fn (string $name) => ! extension_loaded($name))),
        );
        foreach ([storage_path(), storage_path('framework'), storage_path('logs'), base_path('bootstrap/cache')] as $folder) {
            if (! is_writable($folder)) {
                $problems[] = "This user cannot write to {$folder}.";
            }
        }
        if (! file_exists(public_path('build/manifest.json')) && ! file_exists(public_path('hot'))) {
            $problems[] = 'The pages are not built. Run: npm ci && npm run build';
        }
        array_walk($problems, fn (string $problem) => $this->error($problem));

        return $problems === [];
    }

    /** Asks, tries the database, and only then writes .env. */
    private function writeSettings(): bool
    {
        if (! $this->input->isInteractive()) {
            $this->error('There is no APP_KEY. Run this in a terminal, or fill in .env and run: php artisan key:generate');

            return false;
        }
        $path = $this->laravel->environmentFilePath();
        $address = rtrim(text(
            'Address of this system', placeholder: 'https://billing.example.com', required: true,
            validate: fn (string $value) => preg_match('#^https?://[^/\s]+/?$#Di', $value) === 1 ? null : 'Begin with https:// and leave out the path.',
        ), '/');
        $values = [
            'APP_NAME' => text('Name of your company', required: true),
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_URL' => $address,
            'LOG_LEVEL' => 'warning',
            ...(str_starts_with(strtolower($address), 'https:') ? ['SESSION_SECURE_COOKIE' => 'true'] : []),
            ...$this->database(),
        ];

        $driver = $values['DB_CONNECTION'];
        $before = config('database.default');
        config(['database.default' => $driver, 'app.name' => $values['APP_NAME'], 'app.url' => $address]);
        foreach (['host', 'port', 'database', 'username', 'password'] as $name) {
            if (isset($values['DB_'.strtoupper($name)])) {
                config(["database.connections.{$driver}.{$name}" => $values['DB_'.strtoupper($name)]]);
            }
        }
        DB::purge($driver);
        try {
            DB::connection()->getPdo();
        } catch (PDOException $e) {
            $this->error("The database does not answer, so nothing was saved: {$e->getMessage()}");
            config(['database.default' => $before]);

            return false;
        }

        $text = File::get(file_exists($path) ? $path : base_path('.env.example'));
        if (! file_exists($path)) {
            // Not for everybody on the server: the key and the password are in it.
            File::put($path, '');
            File::chmod($path, 0640);
        }
        File::put($path, EnvFile::with($text, [...$values, 'APP_KEY' => '']));

        return $this->call('key:generate', ['--force' => true]) === self::SUCCESS;
    }

    /** @return array<string, string> */
    private function database(): array
    {
        $driver = (string) select('Database', ['mysql' => 'MySQL or MariaDB', 'sqlite' => 'SQLite, only to try it out'], 'mysql');
        if ($driver === 'sqlite') {
            $file = database_path('database.sqlite');
            if (! file_exists($file)) {
                File::put($file, '');
            }

            return ['DB_CONNECTION' => $driver, 'DB_DATABASE' => $file];
        }

        return [
            'DB_CONNECTION' => $driver,
            'DB_HOST' => text('Database host', default: '127.0.0.1', required: true),
            'DB_PORT' => text('Database port', default: '3306', required: true),
            'DB_DATABASE' => text('Database name', hint: 'An empty database that already exists.', required: true),
            'DB_USERNAME' => text('Database user', required: true),
            'DB_PASSWORD' => password('Database password'),
        ];
    }

    private function hasAdmin(): bool
    {
        return User::query()->where('role', UserRole::Admin)->exists();
    }

    private function finish(): void
    {
        $this->newLine();
        $this->info('Ready: '.config('app.url'));
        $this->line('Add this line to the crontab of the user that runs the website. Without it nothing is renewed, checked or mailed:');
        $this->line('  * * * * * cd '.escapeshellarg(base_path()).' && '.escapeshellarg(PHP_BINARY).' artisan schedule:run >/dev/null 2>&1');
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            $this->warn('No mail is sent yet: fill in the MAIL_ lines in .env.');
        }
        $this->line('Keep a copy of .env in a safe place. Without its APP_KEY the saved passwords of servers and payment accounts cannot be read.');
    }
}
