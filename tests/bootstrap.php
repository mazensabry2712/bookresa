<?php

// Keep SQLite as the safe default. MySQL is available only through the
// dedicated phpunit.mysql.xml configuration and a local *_test database.
$testDatabaseDriver = getenv('BOOKRESA_TEST_DB_DRIVER');

if ($testDatabaseDriver === false || $testDatabaseDriver === '') {
    $testDatabaseDriver = 'sqlite';
}

$environment = [
    // A deterministic test-only key; never reuse the local or production APP_KEY.
    'APP_KEY' => 'BookResaTestsOnlyKey0123456789AB',
    'APP_ENV' => 'testing',
    'APP_CONFIG_CACHE' => 'bootstrap/cache/config-testing.php',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => ':memory:',
    'DB_URL' => '',
    'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'MAIL_MAILER' => 'array',
];

if ($testDatabaseDriver === 'mysql') {
    $host = strtolower(trim((string) getenv('BOOKRESA_MYSQL_TEST_HOST')));
    $port = trim((string) (getenv('BOOKRESA_MYSQL_TEST_PORT') ?: '3306'));
    $database = trim((string) getenv('BOOKRESA_MYSQL_TEST_DATABASE'));
    $username = trim((string) getenv('BOOKRESA_MYSQL_TEST_USERNAME'));
    $password = (string) (getenv('BOOKRESA_MYSQL_TEST_PASSWORD') ?: '');

    if (! extension_loaded('pdo_mysql')) {
        throw new RuntimeException('The pdo_mysql PHP extension is required for the opt-in MySQL test suite.');
    }

    if (! in_array($host, ['127.0.0.1', '::1'], true)) {
        throw new RuntimeException('MySQL tests are restricted to a local database host. Remote and production hosts are blocked.');
    }

    if (preg_match('/\Abookresa_test_[a-z0-9_]+\z/i', $database) !== 1) {
        throw new RuntimeException('MySQL tests require a dedicated database named bookresa_test_*; all other database names are blocked.');
    }

    if (! ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
        throw new RuntimeException('BOOKRESA_MYSQL_TEST_PORT must be a valid TCP port.');
    }

    if (preg_match('/\\Abookresa_test_[a-z0-9_]+\\z/i', $username) !== 1) {
        throw new RuntimeException('MySQL tests require a dedicated user named bookresa_test_*; root and application users are blocked.');
    }

    if ($password === '') {
        throw new RuntimeException('BOOKRESA_MYSQL_TEST_PASSWORD must contain a unique local test-user password.');
    }

    $environment = array_merge($environment, [
        'DB_CONNECTION' => 'mysql',
        'DB_HOST' => $host,
        'DB_PORT' => $port,
        'DB_DATABASE' => $database,
        'DB_USERNAME' => $username,
        'DB_PASSWORD' => $password,
        'DB_CHARSET' => 'utf8mb4',
        'DB_COLLATION' => 'utf8mb4_unicode_ci',
        // Never allow a DB_URL inherited from a shell or .env file to redirect tests.
        'DB_URL' => '',
    ]);
} elseif ($testDatabaseDriver !== 'sqlite') {
    throw new RuntimeException('Unsupported test database driver. Use SQLite by default or the explicit MySQL test configuration.');
}

// Apply values to all PHP environment views before Laravel is bootstrapped.
foreach ($environment as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require dirname(__DIR__).'/vendor/autoload.php';
