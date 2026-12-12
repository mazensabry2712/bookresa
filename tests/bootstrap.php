<?php

// Keep SQLite as the default. MariaDB is opt-in through the dedicated
// phpunit.mariadb.xml configuration and an isolated local *_test database.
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
    'DB_SOCKET' => '',
    'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'MAIL_MAILER' => 'array',
];

if ($testDatabaseDriver === 'mariadb') {
    $host = trim((string) getenv('BOOKRESA_MARIADB_TEST_HOST'));
    $port = trim((string) (getenv('BOOKRESA_MARIADB_TEST_PORT') ?: '3307'));
    $database = trim((string) getenv('BOOKRESA_MARIADB_TEST_DATABASE'));
    $username = trim((string) getenv('BOOKRESA_MARIADB_TEST_USERNAME'));
    $password = (string) (getenv('BOOKRESA_MARIADB_TEST_PASSWORD') ?: '');
    $expectedVersion = (string) (getenv('BOOKRESA_MARIADB_EXPECTED_VERSION') ?: '12.3.4');

    if (!extension_loaded('pdo_mysql')) {
        throw new RuntimeException('The pdo_mysql PHP extension is required for the opt-in MariaDB test suite.');
    }

    if (!in_array($host, ['127.0.0.1', '::1'], true)) {
        throw new RuntimeException('MariaDB tests are restricted to loopback IPs 127.0.0.1 and ::1. Remote and production hosts are blocked.');
    }

    if (preg_match('/\Abookresa_test_[a-z0-9_]+\z/i', $database) !== 1) {
        throw new RuntimeException('MariaDB tests require a disposable database named bookresa_test_*; all other database names are blocked.');
    }

    if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
        throw new RuntimeException('BOOKRESA_MARIADB_TEST_PORT must be a valid TCP port.');
    }

    if (preg_match('/\Abookresa_test_[a-z0-9_]+\z/i', $username) !== 1) {
        throw new RuntimeException('MariaDB tests require a dedicated user named bookresa_test_*; root and application users are blocked.');
    }

    if ($password === '') {
        throw new RuntimeException('BOOKRESA_MARIADB_TEST_PASSWORD must contain a unique local test-user password.');
    }

    if (preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $expectedVersion) !== 1) {
        throw new RuntimeException('BOOKRESA_MARIADB_EXPECTED_VERSION must be a semantic server version such as 12.3.4.');
    }

    // Validate the server and disposable database before Laravel or RefreshDatabase can run migrations.
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $host,
        $port,
        $database,
    );

    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);

    $server = $pdo->query(
        'SELECT VERSION() AS server_version, @@version_comment AS server_flavor, '.
        '@@default_storage_engine AS default_storage_engine, '.
        '@@character_set_server AS server_charset, '.
        '@@collation_server AS server_collation, DATABASE() AS database_name',
    )->fetch();

    $databaseMetadata = $pdo->query(
        'SELECT DEFAULT_CHARACTER_SET_NAME AS database_charset, '.
        'DEFAULT_COLLATION_NAME AS database_collation '.
        'FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()',
    )->fetch();

    if (!is_array($server) || !is_array($databaseMetadata)) {
        throw new RuntimeException('Unable to read MariaDB server and database metadata before tests.');
    }

    if (!str_starts_with((string) $server['server_version'], $expectedVersion.'-MariaDB')) {
        throw new RuntimeException('MariaDB test server version mismatch. Expected MariaDB '.$expectedVersion.'; no migrations were run.');
    }

    if (stripos((string) $server['server_flavor'], 'MariaDB') === false) {
        throw new RuntimeException('The test endpoint is not identified as MariaDB; no migrations were run.');
    }

    if (strcasecmp((string) $server['default_storage_engine'], 'InnoDB') !== 0) {
        throw new RuntimeException('The MariaDB server default storage engine is not InnoDB; no migrations were run.');
    }

    if (
        (string) $server['server_charset'] !== 'utf8mb4'
        || (string) $server['server_collation'] !== 'utf8mb4_unicode_ci'
        || (string) $databaseMetadata['database_charset'] !== 'utf8mb4'
        || (string) $databaseMetadata['database_collation'] !== 'utf8mb4_unicode_ci'
        || (string) $server['database_name'] !== $database
    ) {
        throw new RuntimeException('The disposable MariaDB database name, character set or collation does not match the required test configuration; no migrations were run.');
    }

    // RefreshDatabase may rebuild the selected schema. Refuse any pre-existing
    // objects so a misconfigured test run cannot erase data from a reused DB.
    $existingObjects = (int) $pdo->query(
        'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()',
    )->fetchColumn();

    if ($existingObjects !== 0) {
        throw new RuntimeException(
            'The disposable MariaDB test database is not empty. Recreate the dedicated bookresa_test_* database before running tests; no migrations were run.',
        );
    }

    $pdo = null;

    $environment = array_merge($environment, [
        'DB_CONNECTION' => 'mariadb',
        'DB_HOST' => $host,
        'DB_PORT' => $port,
        'DB_DATABASE' => $database,
        'DB_USERNAME' => $username,
        'DB_PASSWORD' => $password,
        'DB_CHARSET' => 'utf8mb4',
        'DB_COLLATION' => 'utf8mb4_unicode_ci',
        // Never allow inherited URLs or sockets to redirect the test connection.
        'DB_URL' => '',
        'DB_SOCKET' => '',
    ]);
} elseif ($testDatabaseDriver === 'mysql') {
    $host = trim((string) getenv('BOOKRESA_MYSQL_TEST_HOST'));
    $port = trim((string) (getenv('BOOKRESA_MYSQL_TEST_PORT') ?: '3306'));
    $database = trim((string) getenv('BOOKRESA_MYSQL_TEST_DATABASE'));
    $username = trim((string) getenv('BOOKRESA_MYSQL_TEST_USERNAME'));
    $password = (string) (getenv('BOOKRESA_MYSQL_TEST_PASSWORD') ?: '');
    $expectedVersion = (string) (getenv('BOOKRESA_MYSQL_EXPECTED_VERSION') ?: '8.0.46');
    $expectedServerCollation = (string) (getenv('BOOKRESA_MYSQL_SERVER_COLLATION') ?: 'utf8mb4_0900_ai_ci');
    $expectedDatabaseCollation = (string) (getenv('BOOKRESA_MYSQL_TEST_COLLATION') ?: 'utf8mb4_unicode_ci');

    if (!extension_loaded('pdo_mysql')) {
        throw new RuntimeException('The pdo_mysql PHP extension is required for the opt-in MySQL test suite.');
    }

    if (!in_array($host, ['127.0.0.1', '::1'], true)) {
        throw new RuntimeException('MySQL tests are restricted to loopback IPs 127.0.0.1 and ::1. Remote and production hosts are blocked.');
    }

    if (preg_match('/\\Abookresa_test_[a-z0-9_]+\\z/i', $database) !== 1) {
        throw new RuntimeException('MySQL tests require a disposable database named bookresa_test_*; all other database names are blocked.');
    }

    if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
        throw new RuntimeException('BOOKRESA_MYSQL_TEST_PORT must be a valid TCP port.');
    }

    if (preg_match('/\\Abookresa_test_[a-z0-9_]+\\z/i', $username) !== 1) {
        throw new RuntimeException('MySQL tests require a dedicated user named bookresa_test_*; root and application users are blocked.');
    }

    if ($password === '') {
        throw new RuntimeException('BOOKRESA_MYSQL_TEST_PASSWORD must contain a unique local test-user password.');
    }

    if (preg_match('/\\A[0-9]+\\.[0-9]+\\.[0-9]+\\z/', $expectedVersion) !== 1) {
        throw new RuntimeException('BOOKRESA_MYSQL_EXPECTED_VERSION must be a semantic server version such as 8.0.46.');
    }

    if (
        $expectedServerCollation !== 'utf8mb4_0900_ai_ci'
        || $expectedDatabaseCollation !== 'utf8mb4_unicode_ci'
    ) {
        throw new RuntimeException('The MySQL compatibility test requires the observed MySQL server collation and the production-compatible utf8mb4_unicode_ci test database collation.');
    }

    // Validate server identity and the disposable database before Laravel or RefreshDatabase can run migrations.
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $host,
        $port,
        $database,
    );

    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);

    $server = $pdo->query(
        'SELECT VERSION() AS server_version, @@version_comment AS server_flavor, '.
        '@@default_storage_engine AS default_storage_engine, '.
        '@@character_set_server AS server_charset, '.
        '@@collation_server AS server_collation, DATABASE() AS database_name',
    )->fetch();

    $databaseMetadata = $pdo->query(
        'SELECT DEFAULT_CHARACTER_SET_NAME AS database_charset, '.
        'DEFAULT_COLLATION_NAME AS database_collation '.
        'FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()',
    )->fetch();

    if (!is_array($server) || !is_array($databaseMetadata)) {
        throw new RuntimeException('Unable to read MySQL server and database metadata before tests.');
    }

    if ((string) $server['server_version'] !== $expectedVersion) {
        throw new RuntimeException('MySQL test server version mismatch. Expected MySQL '.$expectedVersion.'; no migrations were run.');
    }

    if (
        stripos((string) $server['server_flavor'], 'MySQL Community Server') === false
        || stripos((string) $server['server_flavor'], 'MariaDB') !== false
    ) {
        throw new RuntimeException('The test endpoint is not identified as MySQL Community Server; no migrations were run.');
    }

    if (strcasecmp((string) $server['default_storage_engine'], 'InnoDB') !== 0) {
        throw new RuntimeException('The MySQL test server default storage engine is not InnoDB; no migrations were run.');
    }

    if (
        (string) $server['server_charset'] !== 'utf8mb4'
        || (string) $server['server_collation'] !== $expectedServerCollation
        || (string) $databaseMetadata['database_charset'] !== 'utf8mb4'
        || (string) $databaseMetadata['database_collation'] !== $expectedDatabaseCollation
        || (string) $server['database_name'] !== $database
    ) {
        throw new RuntimeException('The disposable MySQL database identity, character set or collation does not match the required test configuration; no migrations were run.');
    }

    // RefreshDatabase can rebuild this schema. Refuse every existing table or view.
    $existingObjects = (int) $pdo->query(
        'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()',
    )->fetchColumn();

    if ($existingObjects !== 0) {
        throw new RuntimeException(
            'The disposable MySQL test database is not empty. Recreate the dedicated bookresa_test_* database before running tests; no migrations were run.',
        );
    }

    $pdo = null;

    $environment = array_merge($environment, [
        'DB_CONNECTION' => 'mysql',
        'DB_HOST' => $host,
        'DB_PORT' => $port,
        'DB_DATABASE' => $database,
        'DB_USERNAME' => $username,
        'DB_PASSWORD' => $password,
        'DB_CHARSET' => 'utf8mb4',
        'DB_COLLATION' => $expectedDatabaseCollation,
        'DB_URL' => '',
        'DB_SOCKET' => '',
    ]);
} elseif ($testDatabaseDriver !== 'sqlite') {
    throw new RuntimeException('Unsupported test database driver. Use SQLite by default, or an explicit guarded MySQL/MariaDB test configuration.');
}

// Apply values to all PHP environment views before Laravel is bootstrapped.
foreach ($environment as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require dirname(__DIR__).'/vendor/autoload.php';
