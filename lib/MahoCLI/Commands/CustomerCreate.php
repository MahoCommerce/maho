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
use Symfony\Component\Console\Attribute\Interact;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'customer:create',
    description: 'Create a customer',
)]
class CustomerCreate extends BaseMahoCommand
{
    use CustomerFormTrait;

    private const string FORM_CODE = 'adminhtml_customer';

    /**
     * @param list<string> $attribute
     */
    public function __invoke(
        InputInterface $input,
        SymfonyStyle $io,
        #[Argument(description: 'The email of the customer')]
        #[Ask('Email:')]
        #[\SensitiveParameter]
        string $email,
        #[Argument(description: 'The password of the customer')]
        #[Ask('Password:', hidden: true)]
        #[\SensitiveParameter]
        string $password,
        #[Argument(description: 'The first name of the customer')]
        #[Ask('Firstname:')]
        string $firstname,
        #[Argument(description: 'The last name of the customer')]
        #[Ask('Lastname:')]
        string $lastname,
        #[Argument(description: 'The code of the website (default: the default website)')]
        ?string $website = null,
        #[Argument(description: 'The ID of the customer group (default: the default group of the website)')]
        ?int $group = null,
        #[Option(description: 'The value of another customer attribute, as code=value. Give the option once for each attribute')]
        array $attribute = [],
    ): int {
        $this->initMaho();

        $email = trim($email);
        if (!strlen($email)) {
            $io->writeln('<error>Email cannot be empty</error>');
            return Command::INVALID;
        }

        $password = trim($password);
        if (!strlen($password)) {
            $io->writeln('<error>Password cannot be empty</error>');
            return Command::INVALID;
        }

        $firstname = trim($firstname);
        if (!strlen($firstname)) {
            $io->writeln('<error>Firstname cannot be empty</error>');
            return Command::INVALID;
        }

        $lastname = trim($lastname);
        if (!strlen($lastname)) {
            $io->writeln('<error>Lastname cannot be empty</error>');
            return Command::INVALID;
        }

        $websiteModel = Mage::getModel('core/website')->load($website ?? $this->getDefaultWebsiteCode(), 'code');
        if (!$websiteModel->getId()) {
            $io->writeln('<error>Website not found</error>');
            return Command::INVALID;
        }

        $group ??= $this->getDefaultGroupId($websiteModel->getCode());

        $customer = Mage::getModel('customer/customer');
        $form = $this->getCustomerForm(self::FORM_CODE, $customer);
        try {
            $data = $this->parseAttributeValues($attribute, $form, ['email', 'firstname', 'lastname', 'website_id', 'group_id']);
        } catch (\InvalidArgumentException $e) {
            $io->writeln("<error>{$e->getMessage()}</error>");
            return Command::INVALID;
        }

        $errors = $this->validateAndCompactData($form, $this->askMissingAttributes($input, $io, $form, [
            ...$data,
            'email' => $email,
            'firstname' => $firstname,
            'lastname' => $lastname,
            'website_id' => (int) $websiteModel->getId(),
            'group_id' => $group,
        ]));
        if ($errors === []) {
            try {
                Mage::getService('customer/customer')->create($customer->setPassword($password), \Mage_Core_Model_App::ADMIN_STORE_ID);
            } catch (\Mage_Core_Exception_Input $e) {
                $errors = array_column($e->getErrors(), 'message');
            } catch (\Mage_Core_Exception $e) {
                $errors = [$e->getMessage()];
            }
        }
        if ($errors !== []) {
            foreach ($errors as $error) {
                $io->writeln("<error>$error</error>");
            }
            return Command::INVALID;
        }

        $io->writeln("<info>Customer $email created successfully.</info>");
        return Command::SUCCESS;
    }

    #[Interact]
    public function askWebsiteAndGroup(InputInterface $input, SymfonyStyle $io): void
    {
        $this->initMaho();

        if ($input->getArgument('website') === null) {
            $websites = [];
            foreach (Mage::getResourceModel('core/website_collection') as $website) {
                $websites[$website->getCode()] = $website->getName();
            }
            $input->setArgument('website', (string) $io->choice('Website:', $websites, $this->getDefaultWebsiteCode()));
        }

        if ($input->getArgument('group') === null) {
            $groups = $this->getGroups();
            $answer = $io->choice('Customer group:', $groups, $this->getDefaultGroupId((string) $input->getArgument('website')));
            $input->setArgument('group', (string) array_search($answer, $groups, true));
        }
    }

    private function getDefaultWebsiteCode(): string
    {
        return (string) Mage::app()->getDefaultStoreView()->getWebsite()->getCode();
    }

    private function getDefaultGroupId(string $websiteCode): int
    {
        $website = Mage::getModel('core/website')->load($websiteCode, 'code');
        return Mage::helper('customer')->getDefaultCustomerGroupId($website->getDefaultStore());
    }

    /**
     * @return array<int, string>
     */
    private function getGroups(): array
    {
        return Mage::getResourceModel('customer/group_collection')->setRealGroupsFilter()->toOptionHash();
    }
}
