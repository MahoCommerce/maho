<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI\Commands;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Ask;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'admin:user:enable',
    description: 'Enable an admin user',
)]
class AdminUserEnable extends BaseMahoCommand
{
    use AdminUserCommandTrait;

    public function __invoke(
        OutputInterface $output,
        #[Argument(description: 'The username of the admin user')]
        #[Ask('Username:')]
        #[\SensitiveParameter]
        string $username,
    ): int {
        $this->initMaho();

        return $this->runUserAction(
            $output,
            function (\Mage_Admin_Service_User $service) use ($username): void {
                $service->enable($service->getByUsername(trim($username)));
            },
            "User {$username} enabled",
        );
    }
}
