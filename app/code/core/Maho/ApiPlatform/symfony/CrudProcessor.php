<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform;

use ApiPlatform\Metadata\Operation;
use Maho\ApiPlatform\Security\ApiUser;

/**
 * Convention-based processor for CrudResource subclasses.
 *
 * Leverages parent Processor's routing (create/update/delete) and persistence.
 * Only overrides applyData() for auto-mapping and buildResponse() for auto-DTO.
 *
 * Hooks for subclasses:
 *   - validate($data, $model, $isNew), throw on invalid data
 *   - beforeSave($model, $data, $user), pre-save adjustments
 *   - afterSave($model, $data, $user), post-save actions (reindex, cache, etc.)
 */
class CrudProcessor extends Processor
{
    /** @var class-string<CrudResource>|null */
    protected ?string $resourceClass = null;

    /** @var list<string>|null */
    private ?array $sentProperties = null;

    private bool $isUpdate = false;

    /**
     * Set up modelAlias and entity labels from CrudResource metadata,
     * then delegate entirely to parent's routing.
     */
    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        $this->resourceClass = $operation->getClass();

        if (is_subclass_of($this->resourceClass, CrudResource::class)) {
            $meta = $this->resourceClass::metadata();
            $this->modelAlias = $meta->model;

            if (!$this->entityType) {
                $short = new \ReflectionClass($this->resourceClass)->getShortName();
                $this->entityType = strtolower((string) preg_replace('/[A-Z]/', '_$0', lcfirst($short)));
                $this->entityLabel = $short;
            }
        }

        $this->sentProperties = $this->sentProperties($operation, $context);
        $this->isUpdate = isset($uriVariables['id']);

        // Parent handles the auth check and create/update/delete routing
        return parent::process($data, $operation, $uriVariables, $context);
    }

    /**
     * Apply DTO data to model via convention-based mapping.
     * Called by parent's processCreate() and processUpdate().
     */
    #[\Override]
    protected function applyData(object $model, mixed $data, ApiUser $user): void
    {
        if ($data instanceof CrudResource) {
            $this->validate($data, $model, !$this->isUpdate);
            $data->applyToModel($model, $this->sentProperties, $this->isUpdate ? $this->newModel() : null);
            // Normalize the store-scope input ('all' plus store codes/IDs) to integer
            // store IDs before save; resolveStoreIds() also enforces the token's store
            // allowlist per resolved store, so codes are authorized as codes instead of
            // being (int)-cast to 0 by a raw pre-resolution check. MySQL would silently
            // coerce a stray 'all' to 0, but Postgres and SQLite reject it against the
            // smallint store_id columns, so resolution must happen here either way.
            if ($this->isStoreScoped()) {
                $stores = new \ReflectionProperty($data, 'stores')->getValue($data);
                // Null means the default of a new record, which applyToModel() applied and
                // authorizeEntity() checks after this method.
                if ($stores !== null && $this->isWritten('stores')) {
                    $model->setData('stores', $this->resolveStoreIds($stores, $user));
                }
            }
            $this->beforeSave($model, $data, $user);
        }
    }

    /**
     * Return a fresh DTO after save.
     * Called by parent's processCreate() and processUpdate().
     */
    #[\Override]
    protected function buildResponse(object $model, mixed $data): mixed
    {
        // Run afterSave hook
        if ($data instanceof CrudResource) {
            // We don't have $user here, but afterSave is for side-effects (reindex, cache clear)
            $this->afterSave($model, $data);
        }

        if ($this->resourceClass && is_subclass_of($this->resourceClass, CrudResource::class)) {
            // Reload model to get computed/default values set by the DB. Fall back
            // to the in-memory saved model if the reload comes back empty (e.g. a
            // store-scoped load() filtering it out), so the response is never a DTO
            // of nulls for a row that was just persisted.
            /** @var \Mage_Core_Model_Abstract $reloaded */
            $reloaded = \Mage::getModel($this->modelAlias);
            $reloaded->load($model->getId());
            return $this->resourceClass::fromModel($reloaded->getId() ? $reloaded : $model);
        }

        return $data;
    }

    /**
     * For store-scoped entities (DTO has a `stores` property), validate that
     * the API user can access the entity's assigned stores.
     */
    #[\Override]
    protected function authorizeEntity(object $model, ApiUser $user): void
    {
        if (!$this->isStoreScoped()) {
            return;
        }

        $storeIds = $model->getData('stores') ?? $model->getData('store_id');
        if ($storeIds !== null) {
            $this->validateEntityStoreAccess(
                is_array($storeIds) ? $storeIds : [$storeIds],
                $user,
                $this->entityLabel,
            );
        }
    }

    /** Whether the request writes $property: a PATCH writes only the fields in its body. */
    protected function isWritten(string $property): bool
    {
        return $this->sentProperties === null || in_array($property, $this->sentProperties, true);
    }

    private function isStoreScoped(): bool
    {
        return $this->resourceClass !== null && property_exists($this->resourceClass, 'stores');
    }

    /** Hook: validate incoming data before save. Throw BadRequestHttpException on errors. */
    protected function validate(CrudResource $data, object $model, bool $isNew): void {}

    /** Hook: adjust model before save (e.g. set store IDs, computed defaults). */
    protected function beforeSave(object $model, CrudResource $data, ApiUser $user): void {}

    /** Hook: post-save actions (e.g. reindex, clear cache, send notifications). */
    protected function afterSave(object $model, CrudResource $data): void {}
}
