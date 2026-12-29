<?php

use Illuminate\Support\Str;
use Pdo\Mysql;

// With DB_SSL=tls PDO must get a CA file – asked only to verify the certificate, it connected unencrypted. The file of
// MYSQL_ATTR_SSL_CA, else the one of the system (openssl.cafile, SSL_CERT_FILE, the file OpenSSL was built with – as
// ks_default_ca() of the set-up script), else a file in storage that is not there: then the connection fails instead of running
// unencrypted (docs/installation/technical/requirements.md).
$kasminDatabaseCa = env('MYSQL_ATTR_SSL_CA');
if (($kasminDatabaseCa === null || $kasminDatabaseCa === '') && env('DB_SSL') === 'tls') {
    $kasminDatabaseCa = storage_path('app/private/database-ca.pem');
    $kasminCaLocations = function_exists('openssl_get_cert_locations') ? openssl_get_cert_locations() : [];
    foreach ([ini_get('openssl.cafile'), getenv('SSL_CERT_FILE'), $kasminCaLocations['default_cert_file'] ?? null] as $kasminCaFile) {
        if (is_string($kasminCaFile) && $kasminCaFile !== '' && is_file($kasminCaFile) && is_readable($kasminCaFile)) {
            $kasminDatabaseCa = $kasminCaFile;
            break;
        }
    }
}

// What every connection to MariaDB or MySQL sets for itself, whatever the server says:
// - 0.46.2: TIMESTAMP columns as the migrations define them. Before MariaDB 10.10 (and where a hoster sets it)
//   explicit_defaults_for_timestamp is off: the first NOT NULL TIMESTAMP of a table then silently gets DEFAULT CURRENT_TIMESTAMP ON
//   UPDATE CURRENT_TIMESTAMP and changes on every update.
// - A read under a lock (lockForUpdate) gives the row as it is now. Kasmin counts on that wherever it gives out numbers and
//   places or books money, and so it is on MySQL and MariaDB before 11.6.2. Since then innodb_snapshot_isolation is on by default:
//   who had to wait for somebody else's lock gets error 1020 ("Record has changed since last read") instead of the row. Only these
//   servers read what is in the comment.
$kasminSession = 'SET SESSION explicit_defaults_for_timestamp = 1 /*M!110602 , innodb_snapshot_isolation = OFF */';

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env('DB_CONNECTION', 'sqlite'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            // Never a prefix – a SQLite database is a file of Kasmin alone (and Laravel's SQLite grammar does not
            // apply a prefix everywhere, e.g. not in whereJsonContains). DB_PREFIX is for MariaDB and MySQL.
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            // One request writes to the file at a time. A transaction takes its turn when it begins (IMMEDIATE) and waits
            // for it up to busy_timeout (milliseconds). With SQLite's own way (DEFERRED) a transaction that had read and
            // then wrote failed at once with "database is locked" whenever another request was writing – its own page that
            // books documents in the background was enough. Ten seconds: a booking or a block of an import holds the file
            // for well under a second, a backup of a small database for a few; and a request that has to wait twice still
            // answers within the 30 seconds of a web hoster. A transaction that only reads waits for its turn as well.
            'busy_timeout' => 10000,
            'journal_mode' => null,
            'synchronous' => null,
            'transaction_mode' => 'IMMEDIATE',
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            // The prefix of every table (e.g. kasmin_), so that Kasmin can share a database with other applications;
            // new installations propose kasmin_, existing ones stay without (docs/installation/technical/database.md).
            'prefix' => env('DB_PREFIX', ''),
            'prefix_indexes' => true,
            'strict' => true,
            // Always InnoDB: transactions and row locks (numbers, payments, bookings) and foreign keys need it.
            'engine' => 'InnoDB',
            // The session works in UTC, like PHP – times are stored in UTC, whatever zone the server has.
            'timezone' => '+00:00',
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                // DB_SSL=tls – an encrypted connection with the certificate of the server checked (the CA file of
                // MYSQL_ATTR_SSL_CA, else the certificates of the system); the set-up script writes both.
                Mysql::ATTR_SSL_CA => $kasminDatabaseCa,
                Mysql::ATTR_INIT_COMMAND => $kasminSession,
            ]) + (env('DB_SSL') === 'tls' && is_int($verify = constant(Mysql::class.'::ATTR_SSL_VERIFY_SERVER_CERT')) ? [$verify => true] : []) : [],
        ],

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            // The prefix of every table (e.g. kasmin_), so that Kasmin can share a database with other applications;
            // new installations propose kasmin_, existing ones stay without (docs/installation/technical/database.md).
            'prefix' => env('DB_PREFIX', ''),
            'prefix_indexes' => true,
            'strict' => true,
            // Always InnoDB: transactions and row locks (numbers, payments, bookings) and foreign keys need it.
            'engine' => 'InnoDB',
            // The session works in UTC, like PHP – times are stored in UTC, whatever zone the server has.
            'timezone' => '+00:00',
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                // DB_SSL=tls – an encrypted connection with the certificate of the server checked (the CA file of
                // MYSQL_ATTR_SSL_CA, else the certificates of the system); the set-up script writes both.
                Mysql::ATTR_SSL_CA => $kasminDatabaseCa,
                Mysql::ATTR_INIT_COMMAND => $kasminSession,
            ]) + (env('DB_SSL') === 'tls' && is_int($verify = constant(Mysql::class.'::ATTR_SSL_VERIFY_SERVER_CERT')) ? [$verify => true] : []) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

    ],

];
