<?php

/**
 * The person whose data an exporter or an eraser reads: a customer account, or a guest known only by an email.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

final readonly class Maho_PrivacyCenter_Model_Subject
{
    public function __construct(
        public ?int $customerId,
        #[\SensitiveParameter]
        public string $email,
        public ?int $storeId = null,
    ) {}

    public static function fromRequest(Maho_PrivacyCenter_Model_Request $request): self
    {
        return new self($request->getCustomerId(), (string) $request->getEmail(), $request->getStoreId());
    }

    public function isGuest(): bool
    {
        return $this->customerId === null;
    }

    /**
     * The SQL condition that selects the rows of this subject: the rows of its customer, and the guest rows of its
     * email. $guestCustomerIds are the values of $customerColumn on a guest row. The condition has one ? for the email.
     *
     * @param list<int|null> $guestCustomerIds
     */
    public function getRowsCondition(
        \Maho\Db\Adapter\AdapterInterface $adapter,
        string $customerColumn,
        string $emailColumn,
        array $guestCustomerIds = [null],
    ): string {
        $guest = implode(' OR ', array_map(
            fn(?int $id): string => $id === null ? "{$customerColumn} IS NULL" : "{$customerColumn} = {$id}",
            $guestCustomerIds,
        ));
        $condition = "({$guest}) AND " . $adapter->getCaseInsensitiveEqualsSql($emailColumn, '?');
        return $this->isGuest() ? $condition : "{$customerColumn} = {$this->customerId} OR ({$condition})";
    }

    /**
     * The orders of the customer, and the guest orders of the email.
     *
     * @return list<int>
     */
    public function getOrderIds(): array
    {
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        return array_map(intval(...), $adapter->fetchCol(
            $adapter->select()
                ->from($resource->getTableName('sales/order'), ['entity_id'])
                ->where($this->getRowsCondition($adapter, 'customer_id', 'customer_email'), $this->email),
        ));
    }

    /**
     * The logged emails that have the email of this subject in the To, Cc or Bcc field. The log writes each field as
     * a list of "address" or "Name <address>", with a comma between two recipients.
     *
     * @return list<int>
     */
    public function getEmailLogIds(): array
    {
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $email = mb_strtolower($this->email);
        $like = Mage::getResourceHelper('core')->addLikeEscape($email, ['position' => 'any']);
        $columns = ['email_to', 'email_cc', 'email_bcc'];
        $select = $adapter->select()->from($resource->getTableName('core/email_log'), ['log_id', ...$columns]);
        foreach ($columns as $column) {
            $select->orWhere("LOWER({$column}) LIKE ?", $like);
        }

        $logIds = [];
        foreach ($adapter->fetchAll($select) as $row) {
            foreach ($columns as $column) {
                foreach (explode(',', (string) $row[$column]) as $recipient) {
                    $address = preg_match('/<([^>]*)>\s*$/', $recipient, $match) ? $match[1] : $recipient;
                    if (mb_strtolower(trim($address)) === $email) {
                        $logIds[] = (int) $row['log_id'];
                        continue 3;
                    }
                }
            }
        }
        return $logIds;
    }
}
