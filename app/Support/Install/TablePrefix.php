<?php

namespace App\Support\Install;

use App\Support\Schema\Tables;
use App\Support\System\EnvFile;
use Closure;
use Illuminate\Support\Env;
use RuntimeException;

/**
 * The prefix of the tables in the web installer (96A).
 *
 * The set-up script and the Docker example write DB_PREFIX themselves (kasmin_ unless another one was chosen); then /install
 * only shows it. Where nobody set it – a .env written by hand, an installation of the files without the script – /install
 * proposes kasmin_ and writes the chosen prefix to .env before it creates the first table. It cannot be chosen where the
 * variable comes from the environment of the server (a container), where .env cannot be written, or where the configuration
 * is cached: there it is changed where it is set.
 *
 * Installations made before 0.66 have no DB_PREFIX and stay without a prefix: Laravel's default is ''.
 */
final class TablePrefix
{
    /** Tests: the value of DB_PREFIX in the environment and .env (null: not set). */
    public static ?Closure $environmentUsing = null;

    /** Whether DB_PREFIX is set somewhere (environment of the server or .env) – also to an empty value. */
    public static function given(): bool
    {
        $value = self::$environmentUsing !== null ? (self::$environmentUsing)() : Env::get('DB_PREFIX');

        return $value !== null;
    }

    /** Whether the web installer may choose the prefix (and write it to .env). */
    public static function choosable(?EnvFile $env = null): bool
    {
        if (self::given() || app()->configurationIsCached() || ! self::usesPrefix()) {
            return false;
        }
        $env ??= EnvFile::ofInstallation();
        $path = $env->path();

        return $env->exists() && is_writable($path);
    }

    /** What the form shows: the proposal for a new installation, or the prefix that is set. */
    public static function proposed(?EnvFile $env = null): string
    {
        return self::choosable($env) ? Tables::PROPOSED_PREFIX : Tables::prefix();
    }

    /**
     * Writes the chosen prefix to .env and lets this request use it – before the first table is created.
     *
     * @throws RuntimeException when the prefix is not valid or .env cannot be written
     */
    public static function choose(string $prefix, ?EnvFile $env = null): void
    {
        if (! Tables::validPrefix($prefix)) {
            throw new RuntimeException((string) __('install.prefix.invalid', ['max' => Tables::MAX_PREFIX]));
        }
        if ($prefix === Tables::prefix()) {
            return;
        }
        $env ??= EnvFile::ofInstallation();
        if (! $env->set('DB_PREFIX', $prefix)) {
            throw new RuntimeException((string) __('install.prefix.not_written'));
        }
        $connection = config('database.default');
        $connection = is_string($connection) ? $connection : 'mariadb';
        config(['database.connections.'.$connection.'.prefix' => $prefix]);
        app('db')->purge($connection);
    }

    /**
     * N10 (20): where a prefix that cannot be chosen here is set – "env_file" (DB_PREFIX in the file .env) or "environment" (a
     * variable of the server, e.g. of a container).
     */
    public static function source(?EnvFile $env = null): string
    {
        return ($env ?? EnvFile::ofInstallation())->has('DB_PREFIX') ? 'env_file' : 'environment';
    }

    /** Whether the database of the installation takes a prefix at all (SQLite does not: its file belongs to Kasmin alone). */
    public static function usesPrefix(): bool
    {
        $connection = config('database.default');

        return is_string($connection) && in_array(config('database.connections.'.$connection.'.driver'), ['mysql', 'mariadb'], true);
    }
}
