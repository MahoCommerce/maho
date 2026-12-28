<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI\Commands;

use Mage;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Ask;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'customer:change-password',
    description: 'Change password of a customers',
)]
class CustomerChangepassword extends BaseMahoCommand
{
    use CustomerLookupTrait;

    public function __invoke(
        InputInterface $input,
        SymfonyStyle $io,
        #[Argument(description: 'The email of the customer')]
        #[Ask('Email:')]
        #[\SensitiveParameter]
        string $email,
        #[Argument(description: 'The new password')]
        #[Ask('New password:', hidden: true)]
        #[\SensitiveParameter]
        string $password,
        #[Option(description: 'The code of the website, when customers of more websites have the email')]
        ?string $website = null,
        #[Option(description: 'Email the customer that the password changed')]
        bool $notify = false,
    ): int {
        $this->initMaho();

        $email = trim($email);
        if (!strlen($email)) {
            $io->writeln('<error>Email cannot be empty</error>');
            return Command::INVALID;
        }

        $customers = $this->findCustomersByEmail($email, $website);
        if ($customers === []) {
            $io->writeln('<error>Customer not found.</error>');
            return Command::FAILURE;
        }

        $customer = $this->pickCustomers($input, $io, $customers)[0] ?? null;
        if ($customer === null) {
            return Command::FAILURE;
        }

        try {
            // The search loads a few attributes only, and a save writes only the attributes that the model loaded
            /** @var \Mage_Customer_Service_Customer $service */
            $service = Mage::getService('customer/customer');
            $service->setPassword($service->getById((int) $customer->getId()), trim($password), $notify);
        } catch (\Mage_Core_Exception_Input $e) {
            foreach ($e->getErrors() as $error) {
                $io->writeln("<error>{$error['message']}</error>");
            }
            return Command::INVALID;
        }
        $io->writeln("<info>Password changed for customer $email.</info>");
        return Command::SUCCESS;
    }
}
