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
use Maho\ApiPlatform\Http\RequestInput;
use Maho\ApiPlatform\Trait\ProductLoaderTrait;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class ProductMediaProcessor extends \Maho\ApiPlatform\Processor
{
    use ProductLoaderTrait;

    private const array UPDATE_FIELDS = ['label', 'position', 'disabled', 'types'];

    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?ProductMedia
    {
        $user = $this->requireUser();
        $productId = (int) ($uriVariables['productId'] ?? 0);
        $this->assertProductWebsitesAllowed($this->loadProduct($productId), $user);
        $product = $this->loadProductForWrite($productId, $user);

        $body = $this->parseRequestBody($context['request'] ?? null);
        $input = RequestInput::of($body);
        $valueId = (int) ($uriVariables['id'] ?? 0);
        $label = $input->string('label');
        $position = $input->int('position');
        $disabled = $input->bool('disabled');
        /** @var \Mage_Catalog_Service_Product_Media $service */
        $service = \Mage::getService('catalog/product_media');

        if ($operation instanceof DeleteOperationInterface) {
            $service->removeImage($product, $valueId);
            return null;
        }

        if (!$operation instanceof Post) {
            $body = self::withoutUriVariables($body, $uriVariables);
            self::rejectUnknownFields($body, [...self::UPDATE_FIELDS, ...self::IGNORED_FIELDS]);
            $changes = ['label' => $label, 'position' => $position, 'disabled' => $disabled, 'types' => self::roles($body)];
            // A PATCH changes the fields in the body, and a PUT changes all of them
            $service->updateImage($product, $valueId, $operation instanceof Patch ? array_intersect_key($changes, $body) : $changes);
            return $this->mapGalleryImage($this->loadProductForWrite($productId, $user), $valueId);
        }

        $types = self::roles($body) ?? [];
        $base64 = $input->string('base64', 'imageData', 'image_data');
        $imageUrl = $input->string('imageUrl', 'image_url');
        if ($base64 !== null) {
            $imageData = base64_decode($base64, true);
            if ($imageData === false) {
                throw new BadRequestHttpException('Invalid base64 image data');
            }
            $service->addImageFromData($product, $imageData, $input->string('filename') ?? 'upload.jpg', $types, $label, $position, $disabled);
        } elseif ($imageUrl !== null) {
            $service->addImageFromUrl($product, $imageUrl, $types, $label, $position, $disabled);
        } else {
            throw new \Mage_Core_Exception_Input()->addError('base64', \Mage::helper('catalog')->__('Either base64, imageData, or imageUrl is required'));
        }
        return $this->mapGalleryImage($this->loadProduct($productId));
    }

    /**
     * The image roles of the request: a list, or a single role as a string.
     *
     * @param array<array-key, mixed> $body
     * @return list<string>|null
     */
    private static function roles(array $body): ?array
    {
        $role = $body['types'] ?? null;
        return is_string($role) ? [$role] : RequestInput::of($body)->stringList('types');
    }

    /**
     * Map the gallery image $valueId, or the newest one without an ID. Unlike the gallery of a GET, this finds a
     * disabled image too.
     */
    private function mapGalleryImage(\Mage_Catalog_Model_Product $product, ?int $valueId = null): ProductMedia
    {
        $rows = array_column($product->getData('media_gallery')['images'] ?? [], null, 'value_id');
        $image = $rows === [] ? null : $rows[$valueId ?? max(array_keys($rows))] ?? null;

        $dto = new ProductMedia();
        $dto->id = (int) ($image['value_id'] ?? 0);
        if ($image === null) {
            return $dto;
        }
        $file = (string) ($image['file'] ?? '');
        $dto->file = $file;
        $dto->url = $file !== '' ? $product->getMediaConfig()->getMediaUrl($file) : null;
        $dto->label = ($image['label'] ?? null) ?: null;
        $dto->position = (int) ($image['position'] ?? 0);
        $dto->disabled = (bool) ($image['disabled'] ?? false);
        $dto->types = $product->getImage() === $file ? ['image'] : [];
        return $dto;
    }
}
