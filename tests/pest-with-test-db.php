<?php

/**
 * Maho Pest Test Runner with Automatic Test Database Setup
 *
 * This script:
 * 1. Backs up current local.xml
 * 2. Creates a fresh test database with sample data
 * 3. Runs Pest tests
 * 4. Restores original local.xml
 *
 * Database credentials are resolved in this order:
 * 1. Environment variables (if set)
 * 2. local.xml (if configured for the same database type being tested)
 *
 * Environment variables:
 * - MAHO_DB_TYPE: Database type ('mysql', 'pgsql', or 'sqlite'), defaults to 'mysql'
 * - MAHO_MYSQL_HOST, MAHO_MYSQL_USER, MAHO_MYSQL_PASS, MAHO_MYSQL_DBNAME: MySQL credentials
 * - MAHO_PGSQL_HOST, MAHO_PGSQL_USER, MAHO_PGSQL_PASS, MAHO_PGSQL_DBNAME: PostgreSQL credentials
 * - MAHO_SQLITE_PATH: SQLite database file path (defaults to var/db/maho_test.sqlite)
 * - MAHO_SAMPLE_DATA_PATH: local sample data package folder (defaults to the repository branch of this version)
 * - MAHO_SAMPLE_DATA_BRANCH: sample data repository branch to download instead of the version branch
 *
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Db\HostAddress;

require_once __DIR__ . '/../vendor/autoload.php';

class PestTestRunner
{
    private const string LOCAL_XML_PATH = 'app/etc/local.xml';
    private const string LOCAL_XML_BACKUP = 'app/etc/local.xml.backup';

    private array $dbConfig = [];
    private string $testDbName;
    private string $dbType;
    private ?int $serverPid = null;

    public function __construct()
    {
        $this->dbType = getenv('MAHO_DB_TYPE') ?: 'mysql';
        $this->loadDatabaseConfig();
        $this->testDbName = $this->dbConfig['name'] . '_test';
    }

    /**
     * Canonical base URL the test store is installed with, and the one origin every suite
     * talks to: startServer() binds this exact host:port, so base_url is never rewritten at
     * runtime and all suites share one configuration. The host is `localhost`, deliberately:
     * Playwright's bundled Chromium uses Chromium's built-in DNS resolver, which ignores
     * /etc/hosts (so .test names don't resolve in-browser) and, on CI Linux runners, even
     * reports ERR_NAME_NOT_RESOLVED for the bare loopback IP `127.0.0.1`. It does resolve
     * `localhost` via its built-in RFC 6761 rule. The port must match the dev server or
     * Maho's redirect_to_base bounces the browser to an unserved origin.
     */
    public static function testBaseUrl(): string
    {
        $host = getenv('MAHO_BROWSER_HOST') ?: 'localhost';
        $port = (int) (getenv('MAHO_BROWSER_PORT') ?: 8901);
        return "http://{$host}:{$port}/";
    }

    /**
     * Read a value from the environment, falling back to a gitignored .env.testing
     * file so local runs and CI (secrets) share the same variable names.
     */
    private static function envValue(string $key): string
    {
        $value = getenv($key);
        if ($value !== false && $value !== '') {
            return $value;
        }
        $file = __DIR__ . '/../.env.testing';
        if (is_file($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                if (trim($k) === $key) {
                    return trim($v);
                }
            }
        }
        return '';
    }

    /**
     * Inject PayPal sandbox credentials into the test store right after install, so
     * every suite shares one configuration (matching how a real store is set up).
     * Skipped silently when no credentials are available. Credentials are stored
     * encrypted (--encrypt) exactly as the admin would, and never echoed to the log.
     */
    private function injectPaypalSandboxConfig(): void
    {
        $clientId = self::envValue('PAYPAL_SANDBOX_CLIENT_ID');
        $clientSecret = self::envValue('PAYPAL_SANDBOX_CLIENT_SECRET');
        if ($clientId === '' || $clientSecret === '') {
            return;
        }

        echo "Injecting PayPal sandbox configuration...\n";
        $set = function (string $path, string $value, bool $encrypt = false): void {
            $cmd = './maho config:set ' . escapeshellarg($path) . ' ' . escapeshellarg($value)
                . ' --scope default --scope-id 0 --silent' . ($encrypt ? ' --encrypt' : '');
            // shell_exec (not the echoing executeCommand) so secrets never reach the log.
            shell_exec($cmd);
        };
        $set('paypal/credentials/client_id', $clientId, true);
        $set('paypal/credentials/client_secret', $clientSecret, true);
        $set('paypal/credentials/sandbox', '1');
        $set('payment/paypal_standard_checkout/active', '1');
        $set('payment/paypal_advanced_checkout/active', '1');
        echo "✓ PayPal sandbox configured\n";
    }

    public function run(array $pestArgs = []): int
    {
        try {
            $this->backupLocalXml();
            echo "Setting up fresh test database for local testing ({$this->dbType})...\n";
            $this->setupTestDatabase();
            $this->injectPaypalSandboxConfig();
            // Mirrors CI, which also stops when the server does not answer.
            $this->startServer();
            $exitCode = $this->runPest($pestArgs);

            // Flush cache after tests complete
            echo "\nFlushing cache after tests...\n";
            $this->executeCommand('./maho cache:flush --ansi');
            echo "✓ Cache flushed\n";

            return $exitCode;
        } catch (Exception $e) {
            echo 'Error: ' . $e->getMessage() . "\n";
            return 1;
        } finally {
            $this->stopServer();
            $this->restoreLocalXml();
        }
    }

    private function loadDatabaseConfig(): void
    {
        // Check environment variables first (for MySQL, PostgreSQL, and SQLite)
        if ($this->dbType === 'sqlite') {
            // SQLite uses file path instead of host/user/password
            $this->dbConfig = [
                'path' => getenv('MAHO_SQLITE_PATH') ?: 'var/db/maho.sqlite',
                'name' => 'maho', // Used for testDbName generation
            ];
            return;
        } elseif ($this->dbType === 'pgsql') {
            if (getenv('MAHO_PGSQL_HOST') || getenv('MAHO_PGSQL_USER')) {
                $this->dbConfig = [
                    'host' => getenv('MAHO_PGSQL_HOST') ?: 'localhost',
                    'user' => getenv('MAHO_PGSQL_USER') ?: 'postgres',
                    'pass' => getenv('MAHO_PGSQL_PASS') ?: '',
                    'name' => getenv('MAHO_PGSQL_DBNAME') ?: 'maho',
                ];
                return;
            }
        } else {
            if (getenv('MAHO_MYSQL_HOST') || getenv('MAHO_MYSQL_USER')) {
                $this->dbConfig = [
                    'host' => getenv('MAHO_MYSQL_HOST') ?: 'localhost',
                    'user' => getenv('MAHO_MYSQL_USER') ?: 'root',
                    'pass' => getenv('MAHO_MYSQL_PASS') ?: '',
                    'name' => getenv('MAHO_MYSQL_DBNAME') ?: 'maho',
                ];
                return;
            }
        }

        // Fall back to reading from existing local.xml
        if (!file_exists(self::LOCAL_XML_PATH)) {
            $envPrefix = match ($this->dbType) {
                'pgsql' => 'MAHO_PGSQL_*',
                'sqlite' => 'MAHO_SQLITE_PATH',
                default => 'MAHO_MYSQL_*',
            };
            throw new Exception("local.xml not found. Please set {$envPrefix} environment variables or install Maho first.");
        }

        $xml = simplexml_load_file(self::LOCAL_XML_PATH);
        if ($xml === false) {
            throw new Exception('Could not parse local.xml');
        }

        $connection = $xml->global->resources->default_setup->connection;
        $configuredDbType = (string) $connection->model;

        // Check if local.xml matches the requested database type
        if ($this->dbType === 'pgsql' && $configuredDbType !== 'pgsql') {
            throw new Exception('local.xml is configured for MySQL. Please set MAHO_PGSQL_* environment variables for PostgreSQL testing.');
        }
        if ($this->dbType === 'mysql' && $configuredDbType === 'pgsql') {
            throw new Exception('local.xml is configured for PostgreSQL. Please set MAHO_MYSQL_* environment variables for MySQL testing.');
        }
        if ($this->dbType === 'sqlite' && $configuredDbType !== 'sqlite') {
            throw new Exception("local.xml is configured for {$configuredDbType}. Please set MAHO_SQLITE_PATH environment variable for SQLite testing.");
        }

        $this->dbConfig = [
            'host' => (string) $connection->host,
            'port' => (string) $connection->port,
            'socket' => (string) $connection->unix_socket,
            'user' => (string) $connection->username,
            'pass' => (string) $connection->password,
            'name' => (string) $connection->dbname,
        ];
    }

    private function backupLocalXml(): void
    {
        if (file_exists(self::LOCAL_XML_PATH)) {
            if (!copy(self::LOCAL_XML_PATH, self::LOCAL_XML_BACKUP)) {
                throw new Exception('Failed to backup local.xml');
            }
            echo "✓ Backed up local.xml\n";
        }
    }

    private function restoreLocalXml(): void
    {
        if (file_exists(self::LOCAL_XML_BACKUP)) {
            if (!copy(self::LOCAL_XML_BACKUP, self::LOCAL_XML_PATH)) {
                echo "Warning: Failed to restore local.xml from backup\n";
                return;
            }
            unlink(self::LOCAL_XML_BACKUP);
            echo "✓ Restored original local.xml\n";
        }
    }

    private function setupTestDatabase(): void
    {
        echo 'Creating fresh test database: ' . $this->testDbName . "\n";

        if ($this->dbType === 'sqlite') {
            $this->setupSqliteDatabase();
        } elseif ($this->dbType === 'pgsql') {
            $this->setupPostgresDatabase();
        } else {
            $this->setupMysqlDatabase();
        }
    }

    private function setupMysqlDatabase(): void
    {
        // Drop existing test database
        $this->executeCommand($this->getMysqlCommand('DROP DATABASE IF EXISTS `' . $this->testDbName . '`;'));

        // Create new test database
        $this->executeCommand($this->getMysqlCommand('CREATE DATABASE `' . $this->testDbName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;'));
        echo "✓ Created test database\n";

        $this->installMaho('mysql');
    }

    private function setupPostgresDatabase(): void
    {
        // Drop and recreate test database
        $this->executeCommand($this->getPsqlCommand("DROP DATABASE IF EXISTS \"{$this->testDbName}\";", 'postgres'));
        $this->executeCommand($this->getPsqlCommand("CREATE DATABASE \"{$this->testDbName}\";", 'postgres'));
        echo "✓ Created test database\n";

        $this->installMaho('pgsql');
    }

    private function setupSqliteDatabase(): void
    {
        // For SQLite, the test database is a file. Delete it if it exists.
        $testDbPath = $this->getSqliteTestDbPath();

        // Ensure directory exists
        $dir = dirname($testDbPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        // Delete existing database file
        if (file_exists($testDbPath)) {
            unlink($testDbPath);
            echo "✓ Removed existing test database file\n";
        }

        echo "✓ Prepared test database path: {$testDbPath}\n";

        $this->installMaho('sqlite');
    }

    private function getSqliteTestDbPath(): string
    {
        // Use the configured path but append _test to the filename
        $basePath = $this->dbConfig['path'];
        $pathInfo = pathinfo($basePath);
        $testDbName = ($pathInfo['filename'] ?? 'maho') . '_test';
        if (isset($pathInfo['extension'])) {
            $testDbName .= '.' . $pathInfo['extension'];
        } else {
            $testDbName .= '.sqlite';
        }

        // Absolute, or the SQLite adapter prefixes var/db/ again and the file lands in var/db/var/db/
        if (isset($pathInfo['dirname']) && $pathInfo['dirname'] !== '.') {
            $dir = $pathInfo['dirname'];
            return (str_starts_with($dir, '/') ? $dir : getcwd() . '/' . $dir) . DIRECTORY_SEPARATOR . $testDbName;
        }

        return getcwd() . '/var/db/' . $testDbName;
    }

    private function installMaho(string $dbEngine): void
    {
        // Temporarily move local.xml so Maho thinks it's not installed
        $tempLocalXml = self::LOCAL_XML_PATH . '.temp';
        if (file_exists(self::LOCAL_XML_PATH)) {
            rename(self::LOCAL_XML_PATH, $tempLocalXml);
        }

        try {
            // Install Maho with sample data for all database engines; MAHO_SAMPLE_DATA_PATH points at a local package checkout
            $sampleDataPath = getenv('MAHO_SAMPLE_DATA_PATH');
            $sampleData = ' --sample_data ' . escapeshellarg($sampleDataPath ?: '1');

            // Build base install command
            $installCmd = './maho install --ansi'
            . ' --license_agreement_accepted yes'
            . ' --locale en_US'
            . ' --timezone Europe/London'
            . ' --default_currency USD'
            . ' --db_engine ' . escapeshellarg($dbEngine)
            . ' --url ' . escapeshellarg(self::testBaseUrl())
            . ' --secure_base_url ' . escapeshellarg(self::testBaseUrl())
            . ' --use_secure 0'
            . ' --use_secure_admin 0'
            . ' --admin_lastname admin'
            . ' --admin_firstname admin'
            . ' --admin_email admin@test.com'
            . ' --admin_username admin'
            . ' --admin_password testpassword123'
            . $sampleData;

            // Add database-specific parameters
            if ($dbEngine === 'sqlite') {
                // SQLite uses db_name for the file path
                $installCmd .= ' --db_name ' . escapeshellarg($this->getSqliteTestDbPath());
            } else {
                // MySQL and PostgreSQL use host/user/pass/name
                $address = $this->getDbAddress();
                $host = str_contains($address->host, ':') ? "[{$address->host}]" : $address->host;
                // --db_host cannot hold a port next to a socket path or a port list, but libpq reads PGPORT.
                $usePgPort = $dbEngine === 'pgsql' && $address->port !== null
                    && ($address->isSocket || str_contains($address->port, ','));
                if ($usePgPort) {
                    putenv("PGPORT={$address->port}");
                }
                $dbHost = $address->isSocket || $usePgPort ? $address->host : $host . ($address->port !== null ? ":{$address->port}" : '');

                $installCmd .= ' --db_host ' . escapeshellarg($dbHost)
                    . ' --db_name ' . escapeshellarg($this->testDbName)
                    . ' --db_user ' . escapeshellarg($this->dbConfig['user'])
                    . ' --db_pass ' . escapeshellarg($this->dbConfig['pass']);
            }

            echo 'Installing Maho' . ($sampleData ? ' with sample data' : '') . "...\n";
            $this->executeCommand($installCmd);
            echo "✓ Installed Maho\n";

            // Reindex and flush cache
            echo "Reindexing and flushing cache...\n";
            $this->executeCommand('./maho index:reindex:all --ansi');
            $this->executeCommand('./maho cache:flush --ansi');
            echo "✓ Completed setup\n";

        } finally {
            // Clean up temp file
            if (file_exists($tempLocalXml)) {
                unlink($tempLocalXml);
            }
        }
    }

    private function getDbAddress(): HostAddress
    {
        return HostAddress::parse($this->dbConfig['host'], $this->dbConfig['port'] ?? '', $this->dbConfig['socket'] ?? '');
    }

    private function getMysqlCommand(string $sql): string
    {
        $address = $this->getDbAddress();
        // Without -h and --protocol, a host in ~/.my.cnf wins over the socket.
        $server = ($address->isSocket ? '-h localhost --protocol=socket --socket=' : '-h ') . escapeshellarg($address->host);
        // Without this, "protocol=tcp" in ~/.my.cnf moves "localhost" to the network.
        if (!$address->isSocket && $address->host === 'localhost' && PHP_OS_FAMILY !== 'Windows') {
            $server .= ' --protocol=socket';
        }
        if (!$address->isSocket && $address->host !== 'localhost' && $address->port !== null) {
            $server .= ' -P ' . escapeshellarg($address->port);
        }
        $cmd = 'mysql ' . $server . ' -u ' . escapeshellarg($this->dbConfig['user']);

        if (!empty($this->dbConfig['pass'])) {
            $cmd .= ' -p' . escapeshellarg($this->dbConfig['pass']);
        }

        return $cmd . ' -e ' . escapeshellarg($sql);
    }

    private function getPsqlBinary(): string
    {
        // Try common psql binary names
        $binaries = ['psql', 'psql-18', 'psql-17', 'psql-16', 'psql-15'];
        foreach ($binaries as $binary) {
            $path = trim(shell_exec("which $binary 2>/dev/null") ?? '');
            if (!empty($path) && is_executable($path)) {
                return $binary;
            }
        }

        // Check common Homebrew paths
        $brewPaths = [
            '/opt/homebrew/bin/psql',
            '/opt/homebrew/bin/psql-18',
            '/usr/local/bin/psql',
        ];
        foreach ($brewPaths as $path) {
            if (is_executable($path)) {
                return $path;
            }
        }

        return 'psql'; // Default, will fail with clear error if not found
    }

    private function getPsqlCommand(string $sql, ?string $database = null): string
    {
        $db = $database ?? $this->testDbName;
        $psql = $this->getPsqlBinary();
        $address = $this->getDbAddress();
        $cmd = 'PGPASSWORD=' . escapeshellarg($this->dbConfig['pass'])
               . ' ' . $psql . ' -h ' . escapeshellarg($address->host)
               . ($address->port !== null ? ' -p ' . escapeshellarg($address->port) : '')
               . ' -U ' . escapeshellarg($this->dbConfig['user'])
               . ' -d ' . escapeshellarg($db);

        return $cmd . ' -c ' . escapeshellarg($sql);
    }

    private function executeCommand(string $command): void
    {
        echo "Running: $command\n";
        flush();

        passthru($command, $returnVar);

        if ($returnVar !== 0) {
            throw new Exception("Command failed: $command");
        }
    }

    /**
     * Serve the freshly-installed app for the Api and Browser suites, on the host:port it
     * was installed with so base_url needs no rewrite (see Tests\Browser\MahoServer).
     * Sets API_BASE_URL for the Pest subprocess (inherited via passthru).
     */
    private function startServer(): void
    {
        $baseUrl = rtrim(self::testBaseUrl(), '/');
        // Bind 127.0.0.1 where the browser navigates `localhost` (see MahoServer).
        $envHost = getenv('MAHO_BROWSER_HOST') ?: '';
        $bindHost = $envHost !== '' ? $envHost : '127.0.0.1';
        $port = (int) (getenv('MAHO_BROWSER_PORT') ?: 8901);

        // Pre-seed a deterministic JWT signing secret. Otherwise the Pest process
        // (signing tokens via the helper) and the server process each lazily
        // generate their own random secret — with separate config caches they can
        // diverge, so every authenticated request 401s. Seeding it once, encrypted,
        // makes both processes read the same persisted secret.
        $this->executeCommand(sprintf(
            './maho config:set apiplatform/oauth2/secret %s --encrypt --scope default --scope-id 0 --silent',
            escapeshellarg(str_repeat('0123456789abcdef', 4)),
        ));
        $this->executeCommand('./maho cache:flush --ansi');

        // The API Platform container (routes, resource metadata) is compiled once
        // into var/cache/api_platform and never invalidated by cache:flush, so a
        // change to any Api resource would otherwise be served stale.
        $this->executeCommand('rm -rf var/cache/api_platform');

        putenv("API_BASE_URL={$baseUrl}");

        $router = escapeshellarg(__DIR__ . '/router.php');
        // Introspection is off in production but the schema tests need it. OPcache is off
        // in the CLI SAPI, so without -d every request recompiles the bootstrap.
        $cmd = sprintf(
            'MAHO_GRAPHQL_INTROSPECTION=1 PHP_CLI_SERVER_WORKERS=%d'
            . ' php -d opcache.enable_cli=1 -d opcache.validate_timestamps=1'
            . ' -d opcache.revalidate_freq=0 -S %s:%d -t public %s > /tmp/maho-test-server.log 2>&1 & echo $!',
            (int) (getenv('MAHO_BROWSER_WORKERS') ?: 8),
            $bindHost,
            $port,
            $router,
        );
        $pid = (int) trim((string) shell_exec($cmd));
        if ($pid <= 0) {
            throw new Exception('Could not start the test server');
        }
        $this->serverPid = $pid;

        for ($i = 0; $i < 40; $i++) {
            // Before the probe: the shell reports a pid even for a process that then
            // exits, so a stale server on the port would answer and the whole run would
            // silently test that server's database instead of ours.
            if (!$this->isServerAlive()) {
                $this->serverPid = null;
                echo "✗ Test server exited instead of binding {$bindHost}:{$port}:\n";
                echo trim((string) shell_exec('tail -5 /tmp/maho-test-server.log 2>/dev/null')) . "\n";
                throw new Exception("Test server could not bind {$bindHost}:{$port}");
            }
            $probe = shell_exec(sprintf(
                'curl -s -o /dev/null -w "%%{http_code}" %s/api/rest/v2/store-config 2>/dev/null',
                escapeshellarg($baseUrl),
            ));
            if ((int) trim((string) $probe) > 0) {
                echo "✓ Test server up at {$baseUrl}\n";
                return;
            }
            usleep(250000);
        }
        echo trim((string) shell_exec('tail -5 /tmp/maho-test-server.log 2>/dev/null')) . "\n";
        throw new Exception("Test server at {$baseUrl} did not become ready");
    }

    private function isServerAlive(): bool
    {
        return $this->serverPid !== null
            && trim((string) shell_exec('kill -0 ' . $this->serverPid . ' 2>&1')) === '';
    }

    private function stopServer(): void
    {
        if ($this->serverPid !== null) {
            // Workers too: an orphan keeps the port and poisons the next run.
            shell_exec('pkill -P ' . $this->serverPid . ' 2>/dev/null');
            shell_exec('kill ' . $this->serverPid . ' 2>/dev/null');
            $this->serverPid = null;
        }
    }

    private function runPest(array $args): int
    {
        $pestCmd = './vendor/bin/pest --colors=always';
        if (!empty($args)) {
            $pestCmd .= ' ' . implode(' ', array_map(escapeshellarg(...), $args));
        }

        // The Browser suite needs Playwright; the plugin aborts the whole run when it isn't
        // installed, even just from loading the browser test files. So when Playwright is
        // absent and the caller didn't pick a suite explicitly, run only the non-browser
        // suites, keeping the default run working for contributors without the toolchain.
        $explicitSuite = false;
        foreach ($args as $arg) {
            if (str_contains($arg, 'testsuite')) {
                $explicitSuite = true;
                break;
            }
        }
        if (!$explicitSuite && !is_file(__DIR__ . '/../node_modules/.bin/playwright')) {
            $pestCmd .= ' --testsuite ' . escapeshellarg('Install,Backend,Frontend');
        }

        echo "\nRunning Pest tests...\n";
        echo "Command: $pestCmd\n\n";

        // Use the same executeCommand method to get colors
        try {
            $this->executeCommand($pestCmd);
            return 0;
        } catch (Exception $e) {
            // Extract exit code from the exception or return 1
            return 1;
        }
    }
}

// Run the test runner
$args = array_slice($argv, 1); // Remove script name from arguments
$runner = new PestTestRunner();
exit($runner->run($args));
