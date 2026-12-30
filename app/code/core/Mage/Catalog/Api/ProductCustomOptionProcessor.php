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
use Mage_Catalog_Model_Product_Option;
use Maho\ApiPlatform\Http\RequestInput;
use Maho\ApiPlatform\Trait\ProductLoaderTrait;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Without a store view, a write changes the default values of the option. With ?store= or X-Store-Code, as for
 * PATCH /products/{id}, a write of an option saves the titles of the option and of its values in that store view.
 */
final class ProductCustomOptionProcessor extends \Maho\ApiPlatform\Processor
{
    use ProductLoaderTrait;

    private const array UPDATE_FIELDS = [
        'title', 'type', 'required', 'sortOrder', 'price', 'priceType', 'sku', 'maxCharacters', 'fileExtensions',
        'imageSizeX', 'imageSizeY', 'values', 'useDefault',
    ];

    private const array ERROR_FIELDS = [
        'is_require' => 'required',
        'file_extension' => 'fileExtensions',
    ];

    public function __construct(
        Security $security,
        private readonly ProductCustomOptionProvider $provider,
    ) {
        parent::__construct($security);
    }

    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?ProductCustomOption
    {
        $user = $this->requireUser();
        $productId = (int) ($uriVariables['productId'] ?? 0);
        $product = $this->loadProductForWrite($productId, $user);
        $this->assertProductWebsitesAllowed($product, $user);

        /** @var \Mage_Catalog_Service_Product_Option $service */
        $service = \Mage::getService('catalog/product_option');
        $isNew = $operation instanceof Post;
        /** @var Mage_Catalog_Model_Product_Option $option */
        $option = $isNew ? $service->newOption() : $service->getById($product, (int) ($uriVariables['id'] ?? 0));

        if ($operation instanceof DeleteOperationInterface) {
            $service->delete($product, $option);
            return null;
        }

        $body = self::withoutUriVariables($this->parseRequestBody($context['request'] ?? null), $uriVariables);
        if (!$isNew) {
            self::rejectUnknownFields($body, [...self::UPDATE_FIELDS, ...self::IGNORED_FIELDS]);
        }
        $this->applyBody($option, $service->newOption(), RequestInput::of($body), $this->sentProperties($operation, $context));
        try {
            $option = $service->save($product, $option);
        } catch (\Mage_Core_Exception_Input $e) {
            throw $e->withFieldNames(self::ERROR_FIELDS);
        }

        return $this->provider->mapOption($option);
    }

    /**
     * Write the fields of $input into $option. A field without a value gets the value of $newOption.
     *
     * @param list<string>|null $sent the fields to write, or null for all of them
     */
    private function applyBody(Mage_Catalog_Model_Product_Option $option, Mage_Catalog_Model_Product_Option $newOption, RequestInput $input, ?array $sent): void
    {
        $isNew = $sent === null;
        $fields = [
            'title' => ['title', $input->string('title') ?? ''],
            'type' => ['type', $input->string('type') ?? ''],
            'required' => ['is_require', $input->bool('required') ?? $newOption->getData('is_require')],
            'sortOrder' => ['sort_order', $input->int('sortOrder', 'sort_order') ?? $newOption->getData('sort_order')],
            'price' => ['price', $input->float('price') ?? $newOption->getData('price')],
            'priceType' => ['price_type', $input->string('priceType', 'price_type') ?? $newOption->getData('price_type')],
            'sku' => ['sku', $input->string('sku')],
            'maxCharacters' => ['max_characters', $input->int('maxCharacters', 'max_characters')],
            'fileExtensions' => ['file_extension', $input->string('fileExtensions', 'file_extensions')],
            'imageSizeX' => ['image_size_x', $input->int('imageSizeX', 'image_size_x')],
            'imageSizeY' => ['image_size_y', $input->int('imageSizeY', 'image_size_y')],
        ];
        foreach ($fields as $field => [$column, $value]) {
            if (self::isSent($field, $sent)) {
                $option->setData($column, $value);
            }
        }
        // As for a product, a new option does not read useDefault: a POST with ?store= saves the title as the default and the store view title
        if (!$isNew && ($useDefault = $input->stringList('useDefault', 'use_default')) !== null) {
            $option->setData('use_default', $useDefault);
        }
        $rows = $input->rows('values') ?? (self::isSent('values', $sent) ? [] : null);
        if ($rows !== null) {
            $option->setData('values', array_map(fn(RequestInput $row): array => $this->readValue($row, $isNew), array_values($rows)));
        }
    }

    /**
     * Return the fields that an entry of "values" sends.
     *
     * @return array<string, mixed>
     */
    private function readValue(RequestInput $value, bool $isNew): array
    {
        $fields = array_filter([
            'option_type_id' => $value->int('id'),
            'use_default' => $isNew ? null : $value->stringList('useDefault', 'use_default'),
        ], fn(mixed $field): bool => $field !== null);
        if ($value->has('title')) {
            $fields['title'] = $value->string('title');
        }
        if ($value->has('price')) {
            $fields['price'] = $value->float('price');
        }
        if ($value->has('priceType', 'price_type')) {
            $fields['price_type'] = $value->string('priceType', 'price_type');
        }
        if ($value->has('sku')) {
            $fields['sku'] = $value->string('sku');
        }
        if ($value->has('sortOrder', 'sort_order')) {
            $fields['sort_order'] = $value->int('sortOrder', 'sort_order');
        }
        return $fields;
    }
}
