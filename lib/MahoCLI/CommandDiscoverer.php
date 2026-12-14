<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI;

use Symfony\Component\Console\Command\Command;

class CommandDiscoverer
{
    private string $baseDir;
    private string $namespace;

    /**
     * @return list<Command>
     */
    public function discover(string $baseDir, string $namespace = 'MahoCLI\\Commands\\'): array
    {
        $this->namespace = $namespace;

        $commands = [];
        $baseDirs = glob($baseDir) ?: [$baseDir];

        foreach ($baseDirs as $dir) {
            $this->baseDir = $dir;
            $commandsDir = "{$dir}/lib/MahoCLI/Commands";

            if (!is_dir($commandsDir)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($commandsDir, \FilesystemIterator::SKIP_DOTS),
            );

            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $path = $file->getPathname();

                if (str_contains($path, 'vendor/mahocommerce/maho')) {
                    continue;
                }

                $className = $this->getFullyQualifiedClassName($path);
                if (!class_exists($className)) {
                    // A Composer project has no PSR-4 entry for its own lib/MahoCLI
                    require_once $path;
                }
                if (is_subclass_of($className, Command::class) && !new \ReflectionClass($className)->isAbstract()) {
                    $commands[] = new $className();
                }
            }
        }

        return $commands;
    }

    private function getFullyQualifiedClassName(string $file): string
    {
        $className = str_replace(
            [$this->baseDir, '.php', '/'],
            ['', '', '\\'],
            realpath($file),
        );

        $parts = explode('lib\\MahoCLI\\Commands\\', $className);
        $className = array_last($parts);

        return $this->namespace . $className;
    }
}
