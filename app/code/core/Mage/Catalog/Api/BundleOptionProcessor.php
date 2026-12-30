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
 * @phpstan-import-type SelectionInput from \Mage_Bundle_Service_Option
 */
final class BundleOptionProcessor extends \Maho\ApiPlatform\Processor
{
    use ProductLoaderTrait;

    private const array UPDATE_FIELDS = ['title', 'type', 'required', 'position', 'selections'];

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
        $option = $operation instanceof Post ? $service->newOption() : $service->getById($product, (int) ($uriVariables['id'] ?? 0));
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
        $newOption = $service->newOption();
        if (self::isSent('title', $sent)) {
            $option->setData('title', $input->string('title') ?? '');
        }
        if (self::isSent('type', $sent)) {
            $option->setType($input->string('type') ?? $newOption->getType());
        }
        if (self::isSent('required', $sent)) {
            $option->setRequired($input->bool('required') ?? $newOption->getRequired());
        }
        if (self::isSent('position', $sent)) {
            $option->setPosition($input->int('position') ?? $newOption->getPosition());
        }
        $selections = self::isSent('selections', $sent) ? $this->parseSelections($input) : null;
        $option = $service->save($product, $option, $selections, $this->allowedWebsiteIds($user));

        return $this->provider->getBundleOption($this->loadProduct($productId, Mage_Catalog_Model_Product_Type::TYPE_BUNDLE), (int) $option->getId());
    }

    /**
     * Return the selections of the request, each with the fields that it sends.
     *
     * @return list<SelectionInput>
     */
    private function parseSelections(RequestInput $input): array
    {
        $result = [];
        foreach ($input->rows('selections') ?? [] as $selection) {
            $fields = [];
            $id = $selection->int('selectionId', 'selection_id');
            if ($id !== null) {
                $fields['selection_id'] = $id;
            }
            if ($selection->has('productId', 'product_id')) {
                $fields['product_id'] = $selection->int('productId', 'product_id');
            }
            if ($selection->has('qty')) {
                $fields['selection_qty'] = $selection->float('qty');
            }
            if ($selection->has('price')) {
                $fields['selection_price_value'] = $selection->float('price');
            }
            if ($selection->has('priceType', 'price_type')) {
                $priceType = $selection->string('priceType', 'price_type');
                $fields['selection_price_type'] = $priceType === null ? null : (int) ($priceType === 'percent');
            }
            if ($selection->has('canChangeQty', 'can_change_qty')) {
                $canChangeQty = $selection->bool('canChangeQty', 'can_change_qty');
                $fields['selection_can_change_qty'] = $canChangeQty === null ? null : (int) $canChangeQty;
            }
            if ($selection->has('isDefault', 'is_default')) {
                $isDefault = $selection->bool('isDefault', 'is_default');
                $fields['is_default'] = $isDefault === null ? null : (int) $isDefault;
            }
            if ($selection->has('position')) {
                $fields['position'] = $selection->int('position');
            }
            $result[] = $fields;
        }
        return $result;
    }
}
