<?php

/**
 * Give the writes of attribute sets, their groups and their attributes to the attribute set service.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

namespace Mage\Eav\Api;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use Maho\ApiPlatform\Http\RequestInput;
use Maho\DataObject;
use Symfony\Bundle\SecurityBundle\Security;

final class AttributeSetProcessor extends \Maho\ApiPlatform\Processor
{
    use BodyFieldsTrait;
    use EntityTypeAccessTrait;

    /** The request body has shorter names for some fields of the models, so an error gives the name of the body */
    private const array ERROR_FIELDS = ['attribute_set_name' => 'name', 'attribute_group_name' => 'name', 'store_labels' => 'labels'];

    public function __construct(
        Security $security,
        private readonly AttributeSetProvider $provider,
    ) {
        parent::__construct($security);
    }

    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?AttributeSet
    {
        $this->requireUser();
        $id = (int) ($uriVariables['id'] ?? 0);
        $name = (string) $operation->getName();

        if ($operation instanceof DeleteOperationInterface) {
            $isPart = in_array($name, ['attribute_set_attribute_unassign', 'attribute_set_group_delete'], true);
            $set = $this->load($id, $isPart ? 'write' : 'delete');
            $oldData = $this->snapshot($set);
            if ($isPart) {
                $name === 'attribute_set_group_delete'
                    ? $this->setService()->deleteGroup($set, (int) ($uriVariables['groupId'] ?? 0))
                    : $this->setService()->unassignAttribute($set, (int) ($uriVariables['attributeId'] ?? 0));
                $this->logUpdate($set, $oldData);
            } else {
                $this->setService()->delete($set);
                $this->logApiActivity('attribute_set', 'delete', $oldData, null, $id);
            }
            return null;
        }

        $body = self::withoutUriVariables($this->parseRequestBody($context['request'] ?? null), $uriVariables);

        try {
            return match ($name) {
                'attribute_set_group_create' => $this->saveGroup($id, null, $body),
                'attribute_set_group_update' => $this->saveGroup($id, (int) ($uriVariables['groupId'] ?? 0), $body),
                'attribute_set_attribute_assign' => $this->assignAttribute($id, $body),
                default => isset($uriVariables['id']) ? $this->rename($id, $body) : $this->create($body),
            };
        } catch (\Mage_Core_Exception_Input $e) {
            throw $e->withFieldNames(self::ERROR_FIELDS);
        }
    }

    /**
     * @param array<string, mixed> $body
     */
    private function create(array $body): AttributeSet
    {
        self::rejectUnknownFields($body, ['entityType', 'name', 'skeletonId', ...self::IGNORED_FIELDS]);
        $input = RequestInput::of($body);
        $entityType = $this->readEntityType($input, withSets: true);
        $this->checkEntityTypeAccess(AttributeSet::class, $entityType, 'write');
        $set = $this->setService()->newSet($entityType)
            ->setAttributeSetName($input->string('name'));
        $this->setService()->save($set, $input->int('skeletonId'));
        $this->logApiActivity('attribute_set', 'create', null, new DataObject($this->snapshot($set)), (int) $set->getId());

        return $this->toDto((int) $set->getId());
    }

    /**
     * @param array<string, mixed> $body
     */
    private function rename(int $id, array $body): AttributeSet
    {
        self::rejectUnknownFields($body, ['name', ...self::IGNORED_FIELDS]);
        $set = $this->load($id, 'write');
        $oldData = $this->snapshot($set);
        if (array_key_exists('name', $body)) {
            $set->setAttributeSetName(RequestInput::of($body)->string('name'));
        }
        $this->setService()->save($set);
        $this->logUpdate($set, $oldData);

        return $this->toDto($id);
    }

    /**
     * Add a group to the set $id, or change its group $groupId. A field that the body leaves out does not change.
     *
     * @param array<string, mixed> $body
     */
    private function saveGroup(int $id, ?int $groupId, array $body): AttributeSet
    {
        self::rejectUnknownFields($body, ['name', 'sortOrder', 'labels', ...self::IGNORED_FIELDS]);
        $set = $this->load($id, 'write');
        /** @var \Mage_Eav_Model_Entity_Attribute_Group $group */
        $group = $groupId === null ? \Mage::getModel('eav/entity_attribute_group') : $this->setService()->getGroup($set, $groupId);
        $input = RequestInput::of($body);
        if (array_key_exists('name', $body)) {
            $group->setAttributeGroupName(\Mage_Eav_Model_Entity_Attribute_Group::encodeName($input->string('name') ?? ''));
        }
        if (array_key_exists('sortOrder', $body)) {
            // The save puts a group without a sort order last
            $group->setSortOrder($input->int('sortOrder'));
        }
        if (array_key_exists('labels', $body)) {
            $labels = $group->getStoreLabels();
            $group->setStoreLabels(($this->readIdMap($body, 'labels') ?? array_fill_keys(array_keys($labels), '')) + $labels);
        }
        $oldData = $this->snapshot($set);
        $this->setService()->saveGroup($set, $group);
        $this->logUpdate($set, $oldData);

        return $this->toDto($id);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function assignAttribute(int $id, array $body): AttributeSet
    {
        self::rejectUnknownFields($body, ['attributeId', 'attributeCode', 'groupId', 'groupName', 'sortOrder', ...self::IGNORED_FIELDS]);
        $input = RequestInput::of($body);
        $set = $this->load($id, 'write');
        $oldData = $this->snapshot($set);
        $this->setService()->assignAttribute(
            $set,
            $input->int('attributeId') ?? $input->string('attributeCode'),
            $input->int('groupId') ?? $input->string('groupName'),
            $input->int('sortOrder') ?? 0,
        );
        $this->logUpdate($set, $oldData);

        return $this->toDto($id);
    }

    /**
     * @param 'write'|'delete' $operation
     */
    private function load(int $id, string $operation): \Mage_Eav_Model_Entity_Attribute_Set
    {
        $set = $this->setService()->getManagedById($id);
        $this->checkEntityTypeAccess(AttributeSet::class, $this->setService()->getEntityTypeCode($set), $operation);
        return $set;
    }

    /**
     * Return the fields of $set for the activity log. The groups are text with one group or attribute on each line,
     * so that the log marks the lines that change. The text is short, because the log column holds 64 KB.
     *
     * @return array<string, mixed>
     */
    private function snapshot(\Mage_Eav_Model_Entity_Attribute_Set $set): array
    {
        $dto = $this->provider->setDto($set);
        $lines = [];
        foreach ($dto->groups as $group) {
            // JSON keeps a line break of the name on the same line
            $lines[] = json_encode(array_diff_key($group, ['attributes' => true]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            foreach ($group['attributes'] as $attribute) {
                $lines[] = "  {$attribute['code']} {$attribute['sortOrder']}";
            }
        }
        return [
            'attribute_set_id' => $dto->id,
            'entity_type' => $dto->entityType,
            'attribute_set_name' => $dto->attributeSetName,
            'groups' => implode("\n", $lines),
        ];
    }

    /**
     * @param array<string, mixed> $oldData the snapshot of $set before the change
     */
    private function logUpdate(\Mage_Eav_Model_Entity_Attribute_Set $set, array $oldData): void
    {
        $newData = $this->snapshot($set);
        if ($newData['groups'] === $oldData['groups']) {
            unset($newData['groups'], $oldData['groups']);
        }
        $this->logApiActivity('attribute_set', 'update', $oldData, new DataObject($newData), (int) $set->getId());
    }

    private function toDto(int $id): AttributeSet
    {
        return $this->provider->setDto($this->setService()->getManagedById($id));
    }

    private function setService(): \Mage_Eav_Service_Attribute_Set
    {
        /** @var \Mage_Eav_Service_Attribute_Set */
        return \Mage::getService('eav/attribute_set');
    }
}
