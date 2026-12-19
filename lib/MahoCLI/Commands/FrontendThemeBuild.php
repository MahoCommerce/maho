<?php

/**
 * Compiles frontend theme CSS sources (src/) into their deployable css/ bundles.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI\Commands;

use Maho\Email\CssVariables;
use Maho\Email\Theme;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'dev:frontend:theme:build',
    description: 'Compile the CSS sources (src/*.css) of every frontend theme into their css/ bundles',
)]
class FrontendThemeBuild extends AbstractThemeBuild
{
    public function __invoke(
        InputInterface $input,
        OutputInterface $output,
        SymfonyStyle $io,
        #[Option(description: 'Limit the build to one theme instead of all, as package/theme (e.g. --theme base/pharmacy)', name: 'theme', shortcut: 't')]
        ?string $themeFilter = null,
        #[Option(description: 'Rebuild on change; output is unminified, run a plain build before committing', shortcut: 'w')]
        bool $watch = false,
        #[Option(description: 'Add an inline source map, so devtools show the src/ partials instead of the bundle', name: 'map')]
        bool $sourceMap = false,
        #[Option(description: 'Do not compile the classes of the CMS, blog and catalog content into the copy that the store serves', name: 'no-content')]
        bool $noContent = false,
        #[Option(description: 'Install the Tailwind CSS toolchain with no question when it is missing', shortcut: 'f')]
        bool $force = false,
    ): int {
        return $this->compileThemes($input, $output, $io, $themeFilter, $watch, $sourceMap, !$noContent, $force);
    }

    /**
     * Write the variables that an email reads from styles.css next to it, so that no code searches the compiled
     * bundle when the store sends an email.
     */
    #[\Override]
    protected function afterBundle(array $entry, SymfonyStyle $io): void
    {
        if ($entry['bundle'] !== 'styles.css') {
            return;
        }
        $variables = CssVariables::withReferences(
            CssVariables::ofRoot((string) file_get_contents($entry['out'])),
            Theme::VARIABLES,
        );
        ksort($variables);
        $file = dirname($entry['out']) . '/' . Theme::VARIABLES_FILE;
        file_put_contents($file, json_encode($variables, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
        $io->text(sprintf('<info>✓</info> %s → %s', $this->relativePath($entry['out']), $this->relativePath($file)));
    }
}
