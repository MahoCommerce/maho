<?php

/**
 * Give a tax rule write to the tax rule service.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

declare(strict_types=1);

namespace Mage\Tax\Api;

use Maho\ApiPlatform\CrudProcessor;
use Maho\ApiPlatform\CrudResource;
use Maho\ApiPlatform\Security\ApiUser;

final class TaxRuleProcessor extends CrudProcessor
{
    #[\Override]
    protected function loadModel(int $id): \Mage_Tax_Model_Calculation_Rule
    {
        return $this->service()->getById($id);
    }

    /**
     * The rule saves its rates and its classes together, so a PATCH of one list needs the stored values of the others.
     */
    #[\Override]
    protected function beforeSave(object $model, CrudResource $data, ApiUser $user): void
    {
        /** @var \Mage_Tax_Model_Calculation_Rule $model */
        if (!$model->hasCalculationData()) {
            return;
        }
        foreach ([
            'customerTaxClassIds' => ['tax_customer_class', $model->getCustomerTaxClasses(...)],
            'productTaxClassIds' => ['tax_product_class', $model->getProductTaxClasses(...)],
            'taxRateIds' => ['tax_rate', $model->getRates(...)],
        ] as $property => [$field, $storedIds]) {
            if (!$this->isWritten($property)) {
                $model->setData($field, array_values(array_unique($storedIds())));
            }
        }
    }

    #[\Override]
    protected function saveModel(\Mage_Core_Model_Abstract $model): void
    {
        /** @var \Mage_Tax_Model_Calculation_Rule $model */
        try {
            $this->service()->save($model);
        } catch (\Mage_Core_Exception_Input $e) {
            throw $e->withFieldNames(['tax_customer_class' => 'customerTaxClassIds', 'tax_product_class' => 'productTaxClassIds', 'tax_rate' => 'taxRateIds']);
        }
    }

    #[\Override]
    protected function deleteModel(\Mage_Core_Model_Abstract $model): void
    {
        /** @var \Mage_Tax_Model_Calculation_Rule $model */
        $this->service()->delete($model);
    }

    private function service(): \Mage_Tax_Service_Rule
    {
        /** @var \Mage_Tax_Service_Rule */
        return \Mage::getService('tax/rule');
    }
}
