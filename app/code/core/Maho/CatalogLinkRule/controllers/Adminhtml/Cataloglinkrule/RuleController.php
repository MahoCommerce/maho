<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_CatalogLinkRule
 */

declare(strict_types=1);

class Maho_CatalogLinkRule_Adminhtml_Cataloglinkrule_RuleController extends Mage_Adminhtml_Controller_Action
{
    public const string ADMIN_RESOURCE = 'catalog/linkrules';

    /** The link of a notice from the message queue has no secret key: the grid only reads. */
    #[\Override]
    protected array $_publicActions = ['index'];

    #[Maho\Config\Route('/admin/cataloglinkrule_rule/index')]
    public function indexAction(): void
    {
        $this->loadLayout()
            ->_setActiveMenu('catalog/linkrules')
            ->_title(Mage::helper('cataloglinkrule')->__('Catalog'))
            ->_title(Mage::helper('cataloglinkrule')->__('Product Relationship Rules'))
            ->renderLayout();
    }

    #[Maho\Config\Route('/admin/cataloglinkrule_rule/grid')]
    public function gridAction(): void
    {
        $this->loadLayout();
        $this->renderLayout();
    }

    #[Maho\Config\Route('/admin/cataloglinkrule_rule/new')]
    public function newAction(): void
    {
        $this->_forward('edit');
    }

    #[Maho\Config\Route('/admin/cataloglinkrule_rule/edit')]
    public function editAction(): void
    {
        $id = $this->getRequest()->getParam('id');
        $model = Mage::getModel('cataloglinkrule/rule');

        if ($id) {
            $model->load($id);
            if (!$model->getId()) {
                Mage::getSingleton('adminhtml/session')->addError(
                    Mage::helper('cataloglinkrule')->__('This rule no longer exists.'),
                );
                $this->_redirect('*/*/');
                return;
            }
        }

        $model->getConditions()->setJsFormObject('rule_conditions_fieldset');
        $model->getActions()->setJsFormObject('rule_actions_fieldset');

        // Register the current rule for use in blocks
        Mage::register('current_linkrule', $model);

        $this->loadLayout()
            ->_setActiveMenu('catalog/linkrules')
            ->_title(Mage::helper('cataloglinkrule')->__('Catalog'))
            ->_title(Mage::helper('cataloglinkrule')->__('Product Relationship Rules'))
            ->_title($id ? $model->getName() : Mage::helper('cataloglinkrule')->__('New Rule'))
            ->renderLayout();
    }

    #[Maho\Config\Route('/admin/cataloglinkrule_rule/save')]
    public function saveAction(): void
    {
        if ($this->getRequest()->getPost()) {
            $data = $this->getRequest()->getPost();

            try {
                $id = $this->getRequest()->getParam('id');
                $model = Mage::getModel('cataloglinkrule/rule');

                if ($id) {
                    $model->load($id);
                }

                // Merge rule conditions/actions into root level for loadPost
                if (isset($data['rule'])) {
                    if (isset($data['rule']['conditions'])) {
                        $data['conditions'] = $data['rule']['conditions'];
                    }
                    if (isset($data['rule']['actions'])) {
                        $data['actions'] = $data['rule']['actions'];
                    }
                }

                $model->loadPost($data);
                $model->save();

                Mage::getSingleton('adminhtml/session')->addSuccess(
                    Mage::helper('cataloglinkrule')->__('The rule has been saved.'),
                );

                // The other rules of the same link type compete for the same products by priority
                if ($this->getRequest()->getParam('apply')) {
                    $this->_applyRules((int) $model->getLinkTypeId());
                }

                if ($this->getRequest()->getParam('back')) {
                    $this->_redirect('*/*/edit', ['id' => $model->getId()]);
                    return;
                }

                $this->_redirect('*/*/');
                return;
            } catch (Exception $e) {
                Mage::getSingleton('adminhtml/session')->addError($e->getMessage());
                Mage::logException($e);

                if ($id = $this->getRequest()->getParam('id')) {
                    $this->_redirect('*/*/edit', ['id' => $id]);
                } else {
                    $this->_redirect('*/*/new');
                }
                return;
            }
        }
        $this->_redirect('*/*/');
    }

    #[Maho\Config\Route('/admin/cataloglinkrule_rule/applyRules')]
    public function applyRulesAction(): void
    {
        $this->_applyRules();
        $this->_redirect('*/*/');
    }

    private function _applyRules(?int $linkTypeId = null): void
    {
        $session = Mage::getSingleton('adminhtml/session');
        try {
            Mage::getModel('cataloglinkrule/processor')
                ->queueApplyRules($linkTypeId, Mage::helper('adminnotification')->getCurrentAdminUserId());
            $session->addSuccess(Mage::helper('cataloglinkrule')->__('The rules will be applied in the background. A message in the notifications tells you when they are applied.'));
        } catch (Exception $e) {
            Mage::logException($e);
            $session->addError(Mage::helper('cataloglinkrule')->__('Unable to apply rules.'));
        }
    }

    #[Maho\Config\Route('/admin/cataloglinkrule_rule/delete')]
    public function deleteAction(): void
    {
        if ($id = $this->getRequest()->getParam('id')) {
            try {
                $model = Mage::getModel('cataloglinkrule/rule')->load($id);
                $model->delete();

                Mage::getSingleton('adminhtml/session')->addSuccess(
                    Mage::helper('cataloglinkrule')->__('The rule has been deleted.'),
                );
            } catch (Exception $e) {
                Mage::getSingleton('adminhtml/session')->addError($e->getMessage());
                Mage::logException($e);
            }
        }
        $this->_redirect('*/*/');
    }

    #[Maho\Config\Route('/admin/cataloglinkrule_rule/massDelete')]
    public function massDeleteAction(): void
    {
        $ruleIds = $this->getRequest()->getParam('rule_ids');
        if (!is_array($ruleIds)) {
            Mage::getSingleton('adminhtml/session')->addError(
                Mage::helper('cataloglinkrule')->__('Please select rule(s).'),
            );
        } else {
            try {
                foreach ($ruleIds as $ruleId) {
                    $model = Mage::getModel('cataloglinkrule/rule')->load($ruleId);
                    $model->delete();
                }
                Mage::getSingleton('adminhtml/session')->addSuccess(
                    Mage::helper('cataloglinkrule')->__('Total of %d record(s) were deleted.', count($ruleIds)),
                );
            } catch (Exception $e) {
                Mage::getSingleton('adminhtml/session')->addError($e->getMessage());
                Mage::logException($e);
            }
        }
        $this->_redirect('*/*/index');
    }

    #[Maho\Config\Route('/admin/cataloglinkrule_rule/massStatus')]
    public function massStatusAction(): void
    {
        $ruleIds = $this->getRequest()->getParam('rule_ids');
        $status = (int) $this->getRequest()->getParam('status');

        if (!is_array($ruleIds)) {
            Mage::getSingleton('adminhtml/session')->addError(
                Mage::helper('cataloglinkrule')->__('Please select rule(s).'),
            );
        } else {
            try {
                foreach ($ruleIds as $ruleId) {
                    $model = Mage::getModel('cataloglinkrule/rule')->load($ruleId);
                    $model->setIsActive($status)->save();
                }
                Mage::getSingleton('adminhtml/session')->addSuccess(
                    Mage::helper('cataloglinkrule')->__('Total of %d record(s) were updated.', count($ruleIds)),
                );
            } catch (Exception $e) {
                Mage::getSingleton('adminhtml/session')->addError($e->getMessage());
                Mage::logException($e);
            }
        }
        $this->_redirect('*/*/index');
    }

    #[Maho\Config\Route('/admin/cataloglinkrule_rule/newConditionHtml')]
    public function newConditionHtmlAction(): void
    {
        $this->_renderRuleHtml('conditions');
    }

    #[Maho\Config\Route('/admin/cataloglinkrule_rule/newActionHtml')]
    public function newActionHtmlAction(): void
    {
        $this->_renderRuleHtml('actions');
    }

    private function _renderRuleHtml(string $prefix): void
    {
        $id = $this->getRequest()->getParam('id');
        $typeParam = $this->getRequest()->getParam('type');
        $formParam = $this->getRequest()->getParam('form');

        // Type format from JS: "model-class-name" or "model-class-name|attribute"
        // Convert dashes back to slashes and split model from attribute
        $type = str_replace('-', '/', (string) $typeParam);
        $typeArr = explode('|', $type);
        $type = $typeArr[0];

        $model = Mage::getModel($type);
        if (!$model || !$model instanceof Mage_Rule_Model_Condition_Abstract) {
            $this->getResponse()->setBody('');
            return;
        }

        $model->setId($id)
            ->setType($type)
            ->setRule(Mage::getModel('cataloglinkrule/rule'))
            ->setPrefix($prefix)
            ->setJsFormObject($formParam);

        if (!empty($typeArr[1])) {
            $model->setAttribute($typeArr[1]);
        }

        $this->getResponse()->setBody($model->asHtmlRecursive());
    }
}
