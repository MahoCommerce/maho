<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI\Commands;

use Maho\Db\HostAddress;
use Maho\Simplexml\Element;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

trait DatabaseCliTrait
{
    private function getEngine(\Maho\Simplexml\Element|false $connConfig): string
    {
        if (!empty($connConfig->engine)) {
            return (string) $connConfig->engine;
        }

        if (!empty($connConfig->type)) {
            $type = (string) $connConfig->type;
            if (str_starts_with($type, 'pdo_')) {
                return substr($type, 4);
            }
            return $type;
        }

        if (!empty($connConfig->model)) {
            return (string) $connConfig->model;
        }

        return 'mysql';
    }

    /**
     * Candidate CLI client binary names for a database engine, in preference order.
     * The 'mysql' engine covers MariaDB too: MariaDB 10.5+ ships the client as "mariadb"
     * and only keeps "mysql" as a back-compat symlink that newer versions deprecate and
     * some slim images omit, so both names are accepted.
     *
     * @return list<string>
     */
    private function clientBinaryCandidatesForEngine(string $engine): array
    {
        return match ($engine) {
            'mysql' => ['mysql', 'mariadb'],
            'pgsql' => ['psql'],
            'sqlite' => ['sqlite3'],
            default => [],
        };
    }

    /**
     * Canonical client binary name for an engine, for diagnostics. Returns an empty string
     * for engines that have no known client.
     */
    private function clientBinaryForEngine(string $engine): string
    {
        return $this->clientBinaryCandidatesForEngine($engine)[0] ?? '';
    }

    /**
     * Resolve the first client binary that is actually available on PATH, or null if none is.
     */
    private function resolveClientBinary(string $engine): ?string
    {
        foreach ($this->clientBinaryCandidatesForEngine($engine) as $candidate) {
            if (\Mage::findExecutable($candidate) !== null) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Whether a native CLI client for the given engine is available on PATH.
     */
    private function isClientBinaryAvailable(string $engine): bool
    {
        return $this->resolveClientBinary($engine) !== null;
    }

    /**
     * Whether the SQL string contains more than one statement. $sqlMode is the MySQL session sql_mode.
     */
    private function containsMultipleStatements(string $sql, string $engine, string $sqlMode = ''): bool
    {
        return count(\Maho\Db\Sql\StatementSplitter::split($sql, $engine, $sqlMode)) > 1;
    }

    /**
     * The native MySQL client with the address, the credentials and the database of the connection.
     */
    private function mysqlClientCommand(Element|false $connConfig): string
    {
        $configFile = $this->createTempMySQLConfig((string) $connConfig->username, (string) $connConfig->password);

        // Prefer whichever client is installed: "mariadb" on modern MariaDB, "mysql" elsewhere
        // (and as the MariaDB compat symlink). Both accept the same flags.
        $binary = $this->resolveClientBinary('mysql') ?? 'mysql';

        return implode(' ', [
            escapeshellarg($binary),
            '--defaults-extra-file=' . escapeshellarg($configFile),
            // The address is on the command line, so that ~/.my.cnf cannot change the server.
            ...$this->mysqlConnectionArguments(
                HostAddress::parse((string) $connConfig->host, (string) $connConfig->port, (string) $connConfig->unix_socket),
                // The user stays in the option file: a password in ~/.my.cnf wins, so its user must win too.
                '',
            ),
            escapeshellarg((string) $connConfig->dbname),
        ]);
    }

    /**
     * The native PostgreSQL client with the address, the credentials and the database of the connection.
     */
    private function pgsqlClientCommand(Element|false $connConfig): string
    {
        $environment = $this->pgsqlEnvironment((string) $connConfig->gssencmode);
        $environment['PGPASSFILE'] = $this->createTempPgpassFile((string) $connConfig->password);

        $command = [];
        foreach ($environment as $name => $value) {
            $command[] = $name . '=' . escapeshellarg($value);
        }

        return implode(' ', [
            ...$command,
            'psql',
            ...$this->pgsqlConnectionArguments(
                HostAddress::parse((string) $connConfig->host, (string) $connConfig->port),
                (string) $connConfig->username,
            ),
            '-d',
            $this->pgsqlDatabaseArgument((string) $connConfig->dbname, (string) $connConfig->sslmode),
        ]);
    }

    /**
     * @return list<string>
     */
    private function mysqlConnectionArguments(HostAddress $address, string $user): array
    {
        $arguments = [];
        // Except on Windows, the application uses the socket for "localhost".
        if ($address->isSocket || ($address->host === 'localhost' && PHP_OS_FAMILY !== 'Windows')) {
            // Without these, a host or a protocol in ~/.my.cnf moves the client to the network.
            $arguments[] = '-h';
            $arguments[] = escapeshellarg('localhost');
            $arguments[] = '--protocol=socket';
            if ($address->isSocket) {
                $arguments[] = '--socket=' . escapeshellarg($address->host);
            }
        } elseif ($address->host !== '') {
            $arguments[] = '-h';
            $arguments[] = escapeshellarg($address->host);
            $arguments[] = '-P';
            $arguments[] = escapeshellarg($address->port ?? '3306');
            // Without this, "protocol=socket" in ~/.my.cnf stops the connection.
            $arguments[] = '--protocol=tcp';
        }
        if ($user !== '') {
            $arguments[] = '-u' . escapeshellarg($user);
        }

        return $arguments;
    }

    /**
     * Without a port, the client uses PGPORT or its default port, as the application does.
     *
     * @return list<string>
     */
    private function pgsqlConnectionArguments(HostAddress $address, string $user): array
    {
        $arguments = [];
        if ($address->host !== '') {
            $arguments[] = '-h';
            $arguments[] = escapeshellarg($address->host);
        }
        if ($address->port !== null) {
            $arguments[] = '-p';
            $arguments[] = escapeshellarg($address->port);
        }
        if ($user !== '') {
            $arguments[] = '-U';
            $arguments[] = escapeshellarg($user);
        }

        return $arguments;
    }

    /**
     * The GSS setting of the PostgreSQL adapter, as the environment variable of libpq.
     *
     * @return array<string, string>
     */
    private function pgsqlEnvironment(string $gssencmode): array
    {
        return ['PGGSSENCMODE' => $gssencmode ?: 'disable'];
    }

    /**
     * The database argument of psql and pg_dump, with the sslmode of the connection.
     */
    private function pgsqlDatabaseArgument(string $dbname, string $sslmode): string
    {
        // In a connection string, sslmode wins over a PGSERVICE file. PGSSLMODE does not.
        if ($sslmode !== '') {
            $dbname = sprintf("dbname='%s' sslmode='%s'", addcslashes($dbname, "'\\"), addcslashes($sslmode, "'\\"));
        }

        return escapeshellarg($dbname);
    }

    private function createTempMySQLConfig(
        #[\SensitiveParameter]
        string $user,
        #[\SensitiveParameter]
        string $password,
    ): string {
        // The client reads "\s" as a space, and a quote can end the value.
        $configContent = "[client]\n";
        $configContent .= 'user="' . addcslashes($user, '\\"') . "\"\n";
        $configContent .= 'password="' . addcslashes($password, '\\"') . "\"\n";
        $configFile = tempnam(sys_get_temp_dir(), '.maho_temp_config_');
        chmod($configFile, 0600);
        file_put_contents($configFile, $configContent);

        $this->scheduleFileDeletion($configFile);

        return $configFile;
    }

    private function createTempPgpassFile(
        #[\SensitiveParameter]
        string $password,
    ): string {
        // The file serves one connection, so it matches any address. A colon in an IPv6 address would
        // end the host field, and libpq looks for the default socket directory under "localhost".
        $configContent = '*:*:*:*:' . addcslashes($password, '\\:') . "\n";
        $configFile = tempnam(sys_get_temp_dir(), '.maho_pgpass_');
        chmod($configFile, 0600);
        file_put_contents($configFile, $configContent);

        $this->scheduleFileDeletion($configFile);

        return $configFile;
    }

    /**
     * Write $message to STDERR. Use OUTPUT_RAW, so that the console does not read "<...>" in the message as a tag.
     */
    private function writeError(OutputInterface $output, string $message): void
    {
        $stream = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $stream->writeln($message, OutputInterface::OUTPUT_RAW);
    }

    private function scheduleFileDeletion(string $filename): void
    {
        exec(sprintf(
            '(sleep 1 && rm -f %s) > /dev/null 2>&1 &',
            escapeshellarg($filename),
        ));
    }

    private function runInteractiveCommand(string $command): int
    {
        $descriptorspec = [
            0 => STDIN,
            1 => STDOUT,
            2 => STDERR,
        ];

        $process = proc_open($command, $descriptorspec, $pipes);
        if (is_resource($process)) {
            $exitCode = proc_close($process);
            return $exitCode >= 0 ? $exitCode : Command::FAILURE;
        }

        return Command::FAILURE;
    }
}
