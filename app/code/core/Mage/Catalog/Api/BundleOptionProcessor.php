<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

namespace Mage\Catalog\Api;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use Mage_Catalog_Model_Product_Type;
use Maho\ApiPlatform\Http\RequestInput;
use Maho\ApiPlatform\Trait\ProductLoaderTrait;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @phpstan-import-type NewSelection from \Mage_Bundle_Service_Option
 */
final class BundleOptionProcessor extends \Maho\ApiPlatform\Processor
{
    use ProductLoaderTrait;

    private const array UPDATE_FIELDS = ['title', 'type', 'required', 'position', 'selections'];

    private const array NEW_SELECTION = [
        'selection_qty' => 1.0,
        'selection_price_value' => 0.0,
        'selection_price_type' => 0,
        'selection_can_change_qty' => 1,
        'is_default' => 0,
        'position' => 0,
    ];

    public function __construct(
        Security $security,
        private readonly BundleOptionProvider $provider,
    ) {
        parent::__construct($security);
    }

    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?BundleOption
    {
        $user = $this->requireUser();
        $productId = (int) ($uriVariables['productId'] ?? 0);
        $this->assertProductWebsitesAllowed($this->loadProduct($productId), $user);
        $product = $this->loadProduct($productId, Mage_Catalog_Model_Product_Type::TYPE_BUNDLE);

        /** @var \Mage_Bundle_Service_Option $service */
        $service = \Mage::getService('bundle/option');
        /** @var \Mage_Bundle_Model_Option $option */
        $option = $operation instanceof Post ? \Mage::getModel('bundle/option') : $service->getById($product, (int) ($uriVariables['id'] ?? 0));
        if ($operation instanceof DeleteOperationInterface) {
            $service->delete($product, $option);
            return null;
        }

        $body = self::withoutUriVariables($this->parseRequestBody($context['request'] ?? null), $uriVariables);
        if (!$operation instanceof Post) {
            self::rejectUnknownFields($body, [...self::UPDATE_FIELDS, ...self::IGNORED_FIELDS]);
        }
        $input = RequestInput::of($body);
        $sent = $this->sentProperties($operation, $context);
        $isWritten = static fn(string $field): bool => $sent === null || in_array($field, $sent, true);
        if ($isWritten('title')) {
            $option->setData('title', $input->string('title') ?? '');
        }
        if ($isWritten('type')) {
            $option->setType($input->string('type') ?? 'select');
        }
        if ($isWritten('required')) {
            $option->setRequired($input->bool('required') ?? true);
        }
        if ($isWritten('position')) {
            $option->setPosition($input->int('position') ?? 0);
        }
        $selections = $isWritten('selections') ? $this->parseSelections($input, $sent !== null) : null;
        $option = $service->save($product, $option, $selections, $this->allowedWebsiteIds($user));

        return $this->provider->getBundleOption($this->loadProduct($productId, Mage_Catalog_Model_Product_Type::TYPE_BUNDLE), (int) $option->getId());
    }

    /**
     * Return the selections of the request. A field that an entry leaves out gets the value of a new selection. With
     * $isMergePatch, an entry with the ID of a selection holds only the fields that it sends.
     *
     * @return list<NewSelection>
     */
    private function parseSelections(RequestInput $input, bool $isMergePatch): array
    {
        $result = [];
        foreach ($input->rows('selections') ?? [] as $selection) {
            $priceType = $selection->string('priceType', 'price_type');
            $canChangeQty = $selection->bool('canChangeQty', 'can_change_qty');
            $isDefault = $selection->bool('isDefault', 'is_default');
            $id = $selection->int('selectionId', 'selection_id');
            $fields = array_filter([
                'selection_id' => $id,
                'product_id' => $selection->int('productId', 'product_id'),
                'selection_qty' => $selection->float('qty'),
                'selection_price_value' => $selection->float('price'),
                'selection_price_type' => $priceType === null ? null : (int) ($priceType === 'percent'),
                'selection_can_change_qty' => $canChangeQty === null ? null : (int) $canChangeQty,
                'is_default' => $isDefault === null ? null : (int) $isDefault,
                'position' => $selection->int('position'),
            ], static fn(float|int|null $value): bool => $value !== null);
            $result[] = $id !== null && $isMergePatch ? $fields : $fields + self::NEW_SELECTION;
        }
        return $result;
    }
}
