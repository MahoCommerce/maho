<?php

/**
 * Give a write of an attribute or of its options to the attribute service.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

namespace Mage\Eav\Api;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use Mage;
use Mage_Eav_Model_Entity_Attribute as AttributeModel;
use Mage_Eav_Service_Attribute;
use Maho\ApiPlatform\CrudResource;
use Maho\ApiPlatform\Http\RequestInput;
use Maho\ApiPlatform\Service\CustomAttributes;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

/**
 * The processor reads the raw body, because the entity type of the attribute decides which fields a client can write.
 */
final class AttributeProcessor extends \Maho\ApiPlatform\Processor
{
    use BodyFieldsTrait;
    use EntityTypeAccessTrait;

    /** The fields that only a create sets. An update can repeat the stored value. */
    private const array CREATE_FIELDS = ['entityType', 'attributeCode', 'frontendInput'];

    /** A client can send back an attribute that it read, so the stored value of these fields does not cause an error. */
    private const array READ_ONLY_FIELDS = ['id', 'backendType', 'isUserDefined', 'options', 'attributeSets'];

    private const array OPTION_FIELDS = ['label', 'sortOrder', 'isDefault', 'storeLabels'];

    public function __construct(
        Security $security,
        private readonly AttributeProvider $provider,
    ) {
        parent::__construct($security);
    }

    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?Attribute
    {
        $this->requireUser();
        $service = self::service();
        $id = (int) ($uriVariables['id'] ?? 0);
        $optionId = (int) ($uriVariables['optionId'] ?? 0);
        $name = (string) $operation->getName();

        if ($operation instanceof DeleteOperationInterface) {
            $isOption = $name === 'attribute_option_delete';
            $attribute = $this->load($id, $isOption ? 'write' : 'delete');
            $oldData = $attribute->getData();
            if ($isOption) {
                $service->saveOptions($attribute, [$optionId => ['delete' => true]]);
                $this->logApiActivity('attribute', 'update', $oldData, $attribute);
            } else {
                $service->delete($attribute);
                $this->logApiActivity('attribute', 'delete', $oldData, null, $id);
            }
            return null;
        }

        $body = self::withoutUriVariables($this->parseRequestBody($context['request'] ?? null), $uriVariables);

        if ($name === 'attribute_option_create' || $name === 'attribute_option_update') {
            $attribute = $this->load($id, 'write');
            $oldData = $attribute->getData();
            $key = $name === 'attribute_option_create' ? 'option_new' : $optionId;
            $service->saveOptions($attribute, [$key => $this->readOption($body, $service->getOptions($attribute)[$optionId]['labels'] ?? [])]);
            $this->logApiActivity('attribute', 'update', $oldData, $attribute);
            return $this->provider->attributeDto($service->getManagedById($id));
        }

        $attribute = isset($uriVariables['id']) ? $this->load($id, 'write') : null;
        self::rejectUnknownFields($body, [
            ...self::CREATE_FIELDS, ...array_keys(Attribute::SETTINGS), 'scope', ...self::IGNORED_FIELDS,
            ...self::unchangedReadOnlyFields($body, $attribute === null ? new Attribute() : $this->provider->attributeDto($attribute)),
        ]);
        if ($attribute !== null) {
            $oldData = $attribute->getData();
        } else {
            $entityType = $this->readEntityType(RequestInput::of($body));
            $this->checkEntityTypeAccess(Attribute::class, $entityType, 'write');
            $attribute = self::newAttribute($entityType);
            $body = array_filter($body, static fn(mixed $value): bool => $value !== null);
            $oldData = null;
        }

        $this->applyFields($attribute, $body);
        $service->save($attribute);
        $this->logApiActivity('attribute', $oldData === null ? 'create' : 'update', $oldData, $attribute);

        return $this->provider->attributeDto($service->getManagedById((int) $attribute->getId()));
    }

    /**
     * Return the read-only fields of $body that have the value of $current. The order of the keys of a JSON object
     * does not matter.
     *
     * @param array<string, mixed> $body
     * @return list<string>
     */
    private static function unchangedReadOnlyFields(array $body, Attribute $current): array
    {
        $sortKeys = static function (mixed $row): mixed {
            if (is_array($row)) {
                ksort($row);
            }
            return $row;
        };
        $normalize = static fn(mixed $value): mixed => is_array($value) ? array_map($sortKeys, $value) : $value;
        return array_values(array_filter(
            self::READ_ONLY_FIELDS,
            static fn(string $field): bool => array_key_exists($field, $body) && $normalize($body[$field]) === $normalize($current->{$field}),
        ));
    }

    private static function newAttribute(string $entityType): AttributeModel
    {
        $attribute = self::service()->newAttribute($entityType)->setData('frontend_input', 'text');
        if ($entityType === \Mage_Catalog_Model_Product::ENTITY) {
            $attribute->setData('is_configurable', 0);
        }
        return $attribute;
    }

    private static function service(): Mage_Eav_Service_Attribute
    {
        /** @var Mage_Eav_Service_Attribute */
        return Mage::getService('eav/attribute');
    }

    /**
     * @param 'write'|'delete' $operation
     */
    private function load(int $id, string $operation): AttributeModel
    {
        $attribute = self::service()->getManagedById($id);
        $this->checkEntityTypeAccess(Attribute::class, (string) $attribute->getEntityType()->getEntityTypeCode(), $operation);
        return $attribute;
    }

    /**
     * Put the fields of $body into $attribute. The service checks the values.
     *
     * @param array<string, mixed> $body
     * @throws NotNormalizableValueException|BadRequestHttpException for a value of a wrong type
     * @throws \Mage_Core_Exception_Input for a field that the entity type does not have, for an unknown scope, and for a
     *                                    default value of a select attribute
     */
    private function applyFields(AttributeModel $attribute, array $body): void
    {
        $input = RequestInput::of($body);
        $entityType = (string) $attribute->getEntityType()->getEntityTypeCode();
        $errors = new \Mage_Core_Exception_Input();
        if (array_key_exists('entityType', $body) && $input->string('entityType') !== $entityType) {
            $errors->addError('entity_type', Mage::helper('eav')->__('The entity type cannot change after the attribute is created.'));
        }
        foreach (['attributeCode' => 'attribute_code', 'frontendInput' => 'frontend_input'] as $field => $column) {
            if (array_key_exists($field, $body)) {
                $attribute->setData($column, $input->string($field) ?? '');
            }
        }

        $editable = $attribute->getEditableFields();
        foreach (array_keys(['scope' => true] + Attribute::SETTINGS) as $field) {
            $column = $field === 'scope' ? 'is_global' : CrudResource::camelToSnake($field);
            if (isset($body[$field]) && !in_array($column, $editable, true)) {
                $errors->addError($field, Mage::helper('eav')->__('The attributes of the entity type %s do not have the field %s.', $entityType, $field));
                unset($body[$field]);
            }
        }
        $errors->throwIfErrors();

        foreach (Attribute::SETTINGS as $field => $type) {
            $column = CrudResource::camelToSnake($field);
            if ($field !== 'isGlobal' && array_key_exists($field, $body) && in_array($column, $editable, true)) {
                $this->applyField($attribute, $body, $field, $column, $type);
            }
        }
        if ((array_key_exists('scope', $body) || array_key_exists('isGlobal', $body)) && in_array('is_global', $editable, true)) {
            $attribute->setData('is_global', self::readScope($input) ?? self::defaultSetting($attribute, 'is_global'));
        }
    }

    /**
     * Return the value of $column in a new attribute of the same entity type.
     */
    private static function defaultSetting(AttributeModel $attribute, string $column): mixed
    {
        $new = self::newAttribute((string) $attribute->getEntityType()->getEntityTypeCode());
        return $new->getData($column) ?? self::service()->getColumnDefault($new, $column);
    }

    /**
     * Put the value of $field into $attribute. A null gives the value of a new attribute.
     *
     * @param array<string, mixed> $body
     */
    private function applyField(AttributeModel $attribute, array $body, string $field, string $column, string $type): void
    {
        $input = RequestInput::of($body);
        switch ($type) {
            case 'bool':
            case 'int':
            case 'string':
                $value = match ($type) {
                    'bool' => ($flag = $input->bool($field)) === null ? null : (int) $flag,
                    'int' => $input->int($field),
                    default => $input->string($field),
                };
                $attribute->setData($column, $value ?? self::defaultSetting($attribute, $column));
                break;
            case 'text':
                $value = $input->string($field);
                $attribute->setData($column, $value === '' ? null : $value);
                break;
            case 'list':
                $attribute->setData($column, array_values(array_unique($input->stringList($field) ?? self::defaultSetting($attribute, $column) ?? [])));
                break;
            case 'condition':
                $attribute->setData($column, $input->array($field) ?: null);
                break;
            case 'storeLabels':
                // An empty text stays in the list: the save then deletes the label of the store view
                $labels = $attribute->getStoreLabels() ?? [];
                $attribute->setData($column, ($this->readIdMap($body, $field) ?? array_fill_keys(array_diff(array_keys($labels), [0]), '')) + $labels);
                break;
            case 'websiteModes':
                $attribute->setData($column, $this->readIdMap($body, $field) ?? []);
                break;
            case 'validateRules':
                $attribute->setValidateRules(self::readValidateRules($attribute, $input->array($field)));
                break;
            case 'defaultValue':
                $this->applyDefaultValue($attribute, $body[$field]);
                break;
        }
    }

    private function applyDefaultValue(AttributeModel $attribute, mixed $value): void
    {
        $isList = is_array($value) && array_is_list($value) && array_all($value, is_scalar(...));
        if ($value !== null && !is_scalar($value) && !$isList) {
            throw new BadRequestHttpException('defaultValue must be a text, a number, a boolean, a list of them or null');
        }
        if (in_array($attribute->getFrontendInput(), Mage_Eav_Service_Attribute::OPTION_INPUT_TYPES, true)) {
            $stored = (string) $attribute->getData('default_value');
            $current = $stored === '' ? null : CustomAttributes::toApiValue($attribute, $stored);
            // A client can send back the value that it read
            if (($value === '' || $value === [] ? null : $value) !== $current) {
                throw new \Mage_Core_Exception_Input()->addError('default_value', 'The default of a select or multiselect attribute is set with isDefault on an option');
            }
            return;
        }
        if (is_array($value)) {
            if ($attribute->getFrontendInput() !== 'multiline') {
                throw new BadRequestHttpException('defaultValue can be a list only for a multiline attribute');
            }
            $value = implode("\n", array_map(strval(...), $value));
        }
        $attribute->setData('default_value', match (true) {
            $value === null => null,
            is_bool($value) => (string) (int) $value,
            default => (string) $value,
        });
    }

    /**
     * Return the input rules of $attribute with the changes of $changes. null removes a rule, or all of them.
     *
     * @param array<array-key, mixed>|null $changes
     * @return array<string, int|string>
     */
    private static function readValidateRules(AttributeModel $attribute, ?array $changes): array
    {
        if ($changes === null) {
            return [];
        }
        $rules = $attribute->getValidateRules();
        $input = RequestInput::of($changes, 'validateRules');
        foreach (array_keys($changes) as $rule) {
            $rule = (string) $rule;
            $value = in_array($rule, ['min_text_length', 'max_text_length'], true) ? $input->int($rule) : $input->string($rule);
            if ($value === null || $value === '') {
                unset($rules[$rule]);
            } else {
                $rules[$rule] = $value;
            }
        }
        return $rules;
    }

    /**
     * Return the is_global value of the scope and isGlobal fields: two forms of the same value. The body may give
     * one or both, but they must agree.
     *
     * @throws \Mage_Core_Exception_Input
     */
    private static function readScope(RequestInput $input): ?int
    {
        $fromScope = null;
        $scope = $input->string('scope');
        if ($scope !== null) {
            $fromScope = Attribute::SCOPES[$scope]
                ?? throw new \Mage_Core_Exception_Input()->addError('scope', 'scope must be one of: ' . implode(', ', array_keys(Attribute::SCOPES)));
        }
        $fromFlag = $input->int('isGlobal');
        if ($fromScope !== null && $fromFlag !== null && $fromScope !== $fromFlag) {
            throw new \Mage_Core_Exception_Input()->addError('scope', 'scope and isGlobal give two different scopes');
        }
        return $fromScope ?? $fromFlag;
    }

    /**
     * Return the change of one option for Mage_Eav_Service_Attribute::saveOptions().
     *
     * @param array<string, mixed> $body
     * @param array<int, string> $storedLabels
     * @return array{labels?: array<int, string>, order?: int|null, default?: bool}
     */
    private function readOption(array $body, array $storedLabels): array
    {
        self::rejectUnknownFields($body, self::OPTION_FIELDS);
        $input = RequestInput::of($body);
        $change = [];
        if (array_key_exists('storeLabels', $body)) {
            $change['labels'] = $this->readIdMap($body, 'storeLabels') ?? array_fill_keys(array_keys($storedLabels), '');
        }
        if (array_key_exists('label', $body)) {
            $change['labels'][0] = $input->string('label') ?? '';
        } else {
            unset($change['labels'][0]);
        }
        if (array_key_exists('sortOrder', $body)) {
            $change['order'] = $input->int('sortOrder');
        }
        if (array_key_exists('isDefault', $body)) {
            $change['default'] = $input->bool('isDefault') ?? false;
        }
        return $change;
    }
}
