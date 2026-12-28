<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

namespace Mage\Catalog\Api;

use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use Mage_Catalog_Model_Product_Option;
use Maho\ApiPlatform\Http\RequestInput;
use Maho\ApiPlatform\Trait\ProductLoaderTrait;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Without a store view, a write changes the default values of the option. With ?store= or X-Store-Code, as for
 * PUT /products/{id}, a write of an option saves the titles of the option and of its values in that store view.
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
        $option = $isNew ? \Mage::getModel('catalog/product_option') : $service->getById($product, (int) ($uriVariables['id'] ?? 0));

        if ($operation instanceof DeleteOperationInterface) {
            $service->delete($product, $option);
            return null;
        }

        $body = self::withoutUriVariables($this->parseRequestBody($context['request'] ?? null), $uriVariables);
        if (!$isNew) {
            self::rejectUnknownFields($body, [...self::UPDATE_FIELDS, ...self::IGNORED_FIELDS]);
        }
        $isStoreView = !$isNew && (int) $product->getStoreId() !== \Mage_Core_Model_App::ADMIN_STORE_ID;
        if ($isStoreView && !$operation instanceof Patch) {
            $body = $this->replaceStoreTitles($option, $body);
        }
        // A store view has only titles of its own, so a PUT in a store view leaves the other fields as they are
        $this->applyBody($option, RequestInput::of($body), $isNew, $isStoreView || $operation instanceof Patch ? array_map(strval(...), array_keys($body)) : null);
        try {
            $option = $service->save($product, $option);
        } catch (\Mage_Core_Exception_Input $e) {
            throw $e->withFieldNames(self::ERROR_FIELDS);
        }

        return $this->provider->mapOption($option);
    }

    /**
     * Return the body of a PUT in a store view with "useDefault" for each title that it leaves out, so that the store
     * view shows the default title.
     *
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function replaceStoreTitles(Mage_Catalog_Model_Product_Option $option, array $body): array
    {
        if (!isset($body['title'])) {
            $body['useDefault'] ??= ['title'];
        }
        if ($option->getGroupByType() !== Mage_Catalog_Model_Product_Option::OPTION_GROUP_SELECT || !is_array($body['values'] ?? [])) {
            return $body;
        }
        $ids = [];
        foreach ($body['values'] ??= [] as $index => $value) {
            if (is_array($value)) {
                $ids[] = $value['id'] ?? null;
                if (!isset($value['title'])) {
                    $body['values'][$index]['useDefault'] ??= ['title'];
                }
            }
        }
        foreach ($option->getValuesCollection()->getAllIds() as $id) {
            if (!in_array((int) $id, $ids, true)) {
                $body['values'][] = ['id' => (int) $id, 'useDefault' => ['title']];
            }
        }
        return $body;
    }

    /**
     * Write the fields of $input into $option. A field without a value gets the value of a new option.
     *
     * @param list<string>|null $sent the fields to write, or null for all of them
     */
    private function applyBody(Mage_Catalog_Model_Product_Option $option, RequestInput $input, bool $isNew, ?array $sent): void
    {
        $fields = [
            'title' => ['title', $input->string('title') ?? ''],
            'type' => ['type', $input->string('type') ?? ''],
            'required' => ['is_require', $input->bool('required') ?? false],
            'sortOrder' => ['sort_order', $input->int('sortOrder', 'sort_order') ?? 0],
            'price' => ['price', $input->float('price') ?? 0.0],
            'priceType' => ['price_type', $input->string('priceType', 'price_type') ?? 'fixed'],
            'sku' => ['sku', $input->string('sku')],
            'maxCharacters' => ['max_characters', $input->int('maxCharacters', 'max_characters')],
            'fileExtensions' => ['file_extension', $input->string('fileExtensions', 'file_extensions')],
            'imageSizeX' => ['image_size_x', $input->int('imageSizeX', 'image_size_x')],
            'imageSizeY' => ['image_size_y', $input->int('imageSizeY', 'image_size_y')],
        ];
        foreach ($fields as $field => [$column, $value]) {
            if ($sent === null || in_array($field, $sent, true)) {
                $option->setData($column, $value);
            }
        }
        // As for a product, a new option does not read useDefault: a POST with ?store= saves the title as the default and the store view title
        if (!$isNew && ($useDefault = $input->stringList('useDefault', 'use_default')) !== null) {
            $option->setData('use_default', $useDefault);
        }
        $rows = $input->rows('values') ?? ($sent === null || in_array('values', $sent, true) ? [] : null);
        if ($rows !== null) {
            $option->setData('values', array_map(
                fn(RequestInput $row, int $index): array => $this->readValue($row, $isNew, $sent === null ? $index : null),
                array_values($rows),
                array_keys(array_values($rows)),
            ));
        }
    }

    /**
     * Return the fields of an entry of "values". With $newIndex, the position of the entry in the list, a field that the
     * entry leaves out gets the value of a new entry.
     *
     * @return array<string, mixed>
     */
    private function readValue(RequestInput $value, bool $isNew, ?int $newIndex): array
    {
        $fields = array_filter([
            'option_type_id' => $value->int('id'),
            'title' => $value->string('title'),
            'price' => $value->float('price'),
            'price_type' => $value->string('priceType', 'price_type'),
            'sku' => $value->string('sku'),
            'sort_order' => $value->int('sortOrder', 'sort_order'),
            'use_default' => $isNew ? null : $value->stringList('useDefault', 'use_default'),
        ], fn(mixed $field): bool => $field !== null);
        return $newIndex === null ? $fields : $fields + ['title' => '', 'price' => 0.0, 'price_type' => 'fixed', 'sku' => '', 'sort_order' => $newIndex];
    }
}
