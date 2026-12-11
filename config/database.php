<?php

use Illuminate\Support\Str;

$sqlsrvOptions = static function (string $prefix): array {
    // On some Linux pdo_sqlsrv versions, PDO::SQLSRV_ATTR_QUERY_TIMEOUT shares the same
    // integer value as PDO::ATTR_STRINGIFY_FETCHES (17). When Laravel's SqlServerConnector
    // passes [17 => false] as a PDO option, the driver interprets key 17 as QUERY_TIMEOUT,
    // converts PHP false to 1, and rejects it as an invalid value.
    //
    // Explicitly setting PDO::SQLSRV_ATTR_QUERY_TIMEOUT => 0 here causes getOptions() to
    // replace the conflicting default key with value 0 (no timeout), which is always valid.
    // On builds where the constants do NOT collide, this simply disables the query timeout.
    $options = [];

    // Keep PDO option key 17 at a safe falsy value in all runtimes.
    // If 17 is ATTR_STRINGIFY_FETCHES, this keeps native types.
    // If some runtime maps 17 to SQLSRV query timeout, value 0 is valid.
    $options[17] = 0;

    // Defensive fallback for environments where config is cached from a PHP runtime
    // that does not have pdo_sqlsrv loaded. In that case the SQLSRV constant is not
    // defined while caching, so we force integer key 17 to avoid invalid value "1".
    // If 17 maps to ATTR_STRINGIFY_FETCHES, value 0 is also safe.
    $timeoutOption = defined('PDO::SQLSRV_ATTR_QUERY_TIMEOUT')
        ? PDO::SQLSRV_ATTR_QUERY_TIMEOUT
        : 17;

    $options[$timeoutOption] = (int) env("DB_{$prefix}_QUERY_TIMEOUT", 30);

    return $options;
};

/**
 * Obtiene las credenciales SQL Server según el modo de autenticación configurado.
 *
 * En modo Windows se omiten usuario y contraseña para que ODBC utilice
 * la identidad del proceso PHP. En modo SQL se cargan desde el entorno.
 *
 * @return array{username: ?string, password: ?string}
 */
$sqlsrvCredentials = static function (string $prefix): array {
    $authenticationMode = strtolower((string) env("DB_{$prefix}_AUTH_MODE", 'windows'));

    if ($authenticationMode === 'windows') {
        return [
            'username' => null,
            'password' => null,
        ];
    }

    if ($authenticationMode !== 'sql') {
        throw new InvalidArgumentException("Modo de autenticación SQL Server no válido para DB_{$prefix}_AUTH_MODE.");
    }

    return [
        'username' => env("DB_USERNAME_{$prefix}"),
        'password' => env("DB_PASSWORD_{$prefix}"),
    ];
};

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

    'default' => env('DB_CONNECTION_OB', 'Obras'),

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
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
        ],

        'Planes' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST_PL', '127.0.0.1'),
            'port' => env('DB_PORT_PL', '3306'),
            'database' => env('DB_DATABASE_PL', 'laravel'),
            'username' => env('DB_USERNAME_PL', 'root'),
            'password' => env('DB_PASSWORD_PL', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => false,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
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
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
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
            'sslmode' => 'prefer',
        ],

        // Las credenciales SQL Server se obtienen exclusivamente del entorno y no se versionan.
        'Obras' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST_OB', 'NAYADE.DIPUTACION.LOCAL'),
            'port' => env('DB_PORT_OB', '1433'),
            'database' => env('DB_DATABASE_OB', 'Obras'),
            ...$sqlsrvCredentials('OB'),
            'schema' => 'Obras_test',
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'encrypt' => env('DB_ENCRYPT_OB', 'yes'),
            'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE_OB', 'true'),
            'options' => $sqlsrvOptions('OB'),

        ],
        'Tablas' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL_TB'),
            'host' => env('DB_HOST_TB', 'NAYADE.DIPUTACION.LOCAL'),
            'port' => env('DB_PORT_TB', '1433'),
            'database' => env('DB_DATABASE_TB', 'Tablas_test2'),
            ...$sqlsrvCredentials('TB'),
            'schema' => 'Tablas_test2',
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'encrypt' => env('DB_ENCRYPT_TB', 'yes'),
            'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE_TB', 'false'),
            'options' => $sqlsrvOptions('TB'),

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
            'prefix' => env('REDIS_PREFIX', Str::slug(env('APP_NAME', 'laravel'), '_').'_database_'),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
        ],

    ],

];
