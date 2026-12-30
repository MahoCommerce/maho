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
use Mage_Downloadable_Model_Link;
use Mage_Downloadable_Model_Product_Type;
use Maho\ApiPlatform\Http\RequestInput;
use Maho\ApiPlatform\Trait\ProductLoaderTrait;

final class DownloadableLinkProcessor extends \Maho\ApiPlatform\Processor
{
    use ProductLoaderTrait;

    private const array UPDATE_FIELDS = [
        'title', 'price', 'sortOrder', 'numberOfDownloads', 'isShareable', 'linkType', 'linkUrl', 'sampleUrl', 'sampleType',
    ];

    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?DownloadableLink
    {
        $user = $this->requireUser();
        $productId = (int) ($uriVariables['productId'] ?? 0);
        $this->assertProductWebsitesAllowed($this->loadProduct($productId), $user);
        $product = $this->loadProduct($productId, Mage_Downloadable_Model_Product_Type::TYPE_DOWNLOADABLE);

        /** @var \Mage_Downloadable_Service_Link $service */
        $service = \Mage::getService('downloadable/link');
        /** @var Mage_Downloadable_Model_Link $link */
        $link = $operation instanceof Post ? $service->newLink() : $service->getById($product, (int) ($uriVariables['id'] ?? 0));
        if ($operation instanceof DeleteOperationInterface) {
            $service->delete($product, $link);
            return null;
        }

        $body = self::withoutUriVariables($this->parseRequestBody($context['request'] ?? null), $uriVariables);
        if (!$operation instanceof Post) {
            self::rejectUnknownFields($body, [...self::UPDATE_FIELDS, ...self::IGNORED_FIELDS]);
        }
        $this->applyBody($link, $service->newLink(), RequestInput::of($body), $this->sentProperties($operation, $context));
        return $this->mapToDto($service->save($product, $link));
    }

    /**
     * Write the fields of $input into $link. A field without a value gets the value of $newLink.
     *
     * @param list<string>|null $sent the fields to write, or null for all of them
     */
    private function applyBody(Mage_Downloadable_Model_Link $link, Mage_Downloadable_Model_Link $newLink, RequestInput $input, ?array $sent): void
    {
        if (self::isSent('title', $sent)) {
            $link->setData('title', $input->string('title') ?? '');
        }
        if (self::isSent('price', $sent)) {
            $link->setPrice($input->float('price') ?? $newLink->getPrice());
        }
        if (self::isSent('sortOrder', $sent)) {
            $link->setSortOrder($input->int('sortOrder', 'sort_order') ?? $newLink->getSortOrder());
        }
        if (self::isSent('numberOfDownloads', $sent)) {
            $link->setNumberOfDownloads($input->int('numberOfDownloads', 'number_of_downloads') ?? $newLink->getNumberOfDownloads());
        }
        if (self::isSent('isShareable', $sent)) {
            $link->setData('is_shareable', $input->int('isShareable', 'is_shareable') ?? $newLink->getIsShareable());
        }
        if (self::isSent('linkType', $sent)) {
            $link->setLinkType($input->string('linkType', 'link_type') ?? $newLink->getLinkType());
        }
        if (self::isSent('linkUrl', $sent) && $link->getLinkType() === 'url') {
            $link->setLinkUrl($input->string('linkUrl', 'link_url') ?? '');
        }
        if (self::isSent('sampleType', $sent) || self::isSent('sampleUrl', $sent)) {
            $this->applySample($link, $input, $sent);
        }
    }

    /**
     * A sample URL makes the sample a URL. Without a URL and without a type, the link has no sample.
     *
     * @param list<string>|null $sent
     */
    private function applySample(Mage_Downloadable_Model_Link $link, RequestInput $input, ?array $sent): void
    {
        $isUrlWritten = self::isSent('sampleUrl', $sent);
        $url = $isUrlWritten ? (string) $input->string('sampleUrl', 'sample_url') : (string) $link->getSampleUrl();
        if ($url === '' && !self::isSent('sampleType', $sent) && $link->getSampleType() === 'file') {
            return;
        }
        $type = $input->string('sampleType', 'sample_type') ?: ($isUrlWritten && $url !== '' ? 'url' : null);
        $link->setSampleType($type);
        $link->setSampleUrl($type === 'url' ? $url : null);
    }

    private function mapToDto(Mage_Downloadable_Model_Link $link): DownloadableLink
    {
        $dto = new DownloadableLink();
        $dto->id = (int) $link->getId();
        $dto->title = (string) $link->getTitle();
        $dto->price = (float) $link->getPrice();
        $dto->sortOrder = (int) $link->getSortOrder();
        $dto->numberOfDownloads = (int) $link->getNumberOfDownloads();
        $dto->isShareable = (int) $link->getIsShareable();
        $dto->linkType = (string) $link->getLinkType();
        $dto->linkUrl = $link->getLinkUrl();
        $dto->sampleUrl = $link->getSampleUrl();
        $dto->sampleType = $link->getSampleType();
        return $dto;
    }
}
