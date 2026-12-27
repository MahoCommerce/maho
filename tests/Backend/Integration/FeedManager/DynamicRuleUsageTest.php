<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoBackendTestCase::class);

function createUsageRule(string $code): Maho_FeedManager_Model_DynamicRule
{
    $rule = Mage::getModel('feedmanager/dynamicRule')
        ->setName("Rule $code")
        ->setCode($code)
        ->setIsEnabled(1)
        ->setCases([[
            'conditions' => null,
            'output_type' => 'static',
            'output_value' => 'yes',
            'output_attribute' => null,
            'combined_position' => 'prefix',
            'is_default' => true,
        ]]);
    $rule->save();

    return Mage::getModel('feedmanager/dynamicRule')->load($rule->getId());
}

function createUsageFeed(string $ruleCode, string $sku = 'no-product-has-this-sku'): Maho_FeedManager_Model_Feed
{
    $feed = Mage::getModel('feedmanager/feed')
        ->setName('Usage feed')
        ->setFilename('usage-' . uniqid())
        ->setPlatform('custom')
        ->setStoreId(1)
        ->setIsEnabled(1)
        ->setFileFormat('csv')
        ->setCsvColumns(Mage::helper('core')->jsonEncode([
            ['name' => 'id', 'source_type' => 'attribute', 'source_value' => 'sku'],
            ['name' => 'label', 'source_type' => 'rule', 'source_value' => $ruleCode],
        ]));
    $feed->getConditions()->setConditions([])->loadArray([
        'type' => 'feedmanager/rule_condition_combine',
        'aggregator' => 'all',
        'value' => '1',
        'conditions' => [[
            'type' => 'feedmanager/rule_condition_product',
            'attribute' => 'sku',
            'operator' => '==',
            'value' => $sku,
        ]],
    ]);

    return $feed->save();
}

function usageRuleAction(string $action, array $params): Mage_Core_Model_Message_Collection
{
    Mage::getSingleton('adminhtml/session')->getMessages(true);
    $request = new Mage_Core_Controller_Request_Http(
        SymfonyRequest::create('/admin/feedmanager_dynamicrule/' . $action, 'POST', $params),
    );
    new Maho_FeedManager_Adminhtml_Feedmanager_DynamicruleController($request, new Mage_Core_Controller_Response_Http())
        ->{$action . 'Action'}();

    return Mage::getSingleton('adminhtml/session')->getMessages(true);
}

/** The rule that the edit form shows, without the layout of the page */
function showUsageRuleForm(int $id): Maho_FeedManager_Model_DynamicRule
{
    Mage::unregister('current_dynamic_rule');
    $request = new Mage_Core_Controller_Request_Http(
        SymfonyRequest::create('/admin/feedmanager_dynamicrule/edit', 'GET', ['id' => $id]),
    );
    $controller = new class ($request, new Mage_Core_Controller_Response_Http()) extends Maho_FeedManager_Adminhtml_Feedmanager_DynamicruleController {
        #[\Override]
        protected function _initAction(): self
        {
            return $this;
        }

        #[\Override]
        protected function _addBreadcrumb(string $label, ?string $title, ?string $link = null): static
        {
            return $this;
        }

        #[\Override]
        public function renderLayout(string $output = ''): ?static
        {
            return null;
        }
    };
    $controller->editAction();

    return Mage::registry('current_dynamic_rule');
}

beforeEach(function (): void {
    Mage::app()->setCurrentStore(Mage_Core_Model_App::ADMIN_STORE_ID);
    Mage::register('isSecureArea', true, true);
    $this->used = createUsageRule('usage_used');
    $this->free = createUsageRule('usage_free');
    $this->feed = createUsageFeed('usage_used');
});

afterEach(function (): void {
    $this->feed->delete();
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->delete(
        $resource->getTableName('feedmanager/dynamic_rule'),
        ['code LIKE ?' => 'usage_%'],
    );
    Mage::unregister('isSecureArea');
});

describe('A dynamic rule that a feed uses', function (): void {
    it('refuses a change that breaks the feed, and names the feed', function (Closure $change): void {
        expect(fn() => $change($this->used))->toThrow(Mage_Core_Exception::class, 'Usage feed');

        $rule = Mage::getModel('feedmanager/dynamicRule')->load($this->used->getId());
        expect($rule->getCode())->toBe('usage_used')
            ->and($rule->isEnabled())->toBeTrue();
    })->with([
        'delete' => [fn(Maho_FeedManager_Model_DynamicRule $rule): Maho_FeedManager_Model_DynamicRule => $rule->delete()],
        'disable' => [fn(Maho_FeedManager_Model_DynamicRule $rule): Maho_FeedManager_Model_DynamicRule => $rule->setIsEnabled(0)->save()],
        'another code' => [fn(Maho_FeedManager_Model_DynamicRule $rule): Maho_FeedManager_Model_DynamicRule => $rule->setCode('usage_renamed')->save()],
    ]);

    it('is also found in the attribute mapping of a feed', function (): void {
        $this->feed->setFileFormat('jsonl')->setCsvColumns(null)->save();
        Mage::getModel('feedmanager/attributeMapping')
            ->setFeedId((int) $this->feed->getId())
            ->setPlatformAttribute('label')
            ->setSourceType('rule')
            ->setSourceValue('usage_used')
            ->save();

        expect(fn() => $this->used->delete())->toThrow(Mage_Core_Exception::class, 'Usage feed');
    });

    it('accepts another name', function (): void {
        $this->used->setName('New name')->save();

        expect(Mage::getModel('feedmanager/dynamicRule')->load($this->used->getId())->getName())->toBe('New name');
    });

    it('can be deleted when no feed uses it any more', function (): void {
        $this->feed->setCsvColumns('[{"name":"id","source_type":"attribute","source_value":"sku"}]')->save();
        $this->used->delete();

        expect(Mage::getModel('feedmanager/dynamicRule')->load($this->used->getId())->getId())->toBeNull();
    });

    it('stays when the grid deletes or disables more rules, and the other rules change', function (string $action, array $params): void {
        $messages = usageRuleAction($action, $params + ['rule_ids' => [$this->used->getId(), $this->free->getId()]]);

        expect($messages->getErrors())->toHaveCount(1)
            ->and($messages->getErrors()[0]->getText())->toContain('Usage feed')
            ->and(Mage::getModel('feedmanager/dynamicRule')->load($this->used->getId())->isEnabled())->toBeTrue()
            ->and(Mage::getModel('feedmanager/dynamicRule')->load($this->free->getId())->isEnabled())->toBeFalse();
    })->with([
        'delete' => ['massDelete', []],
        'disable' => ['massStatus', ['status' => 0]],
    ]);
});

describe('The generation of a feed whose dynamic rule is gone', function (): void {
    beforeEach(function (): void {
        $resource = Mage::getSingleton('core/resource');
        $this->setRule = fn(?array $data) => $data === null
            ? $resource->getConnection('core_write')->delete($resource->getTableName('feedmanager/dynamic_rule'), ['code = ?' => 'usage_used'])
            : $resource->getConnection('core_write')->update($resource->getTableName('feedmanager/dynamic_rule'), $data, ['code = ?' => 'usage_used']);
    });

    it('fails and names the rule', function (): void {
        ($this->setRule)(null);
        $log = Mage::getService('feedmanager/feed')->generate($this->feed);

        expect($log->getStatus())->toBe(Maho_FeedManager_Model_Log::STATUS_FAILED)
            ->and(implode(' ', $log->getErrorMessagesArray()))->toContain('usage_used');
    });

    it('starts no batch', function (): void {
        ($this->setRule)(null);

        expect(fn() => Mage::getService('feedmanager/feed')->startBatch($this->feed))
            ->toThrow(Mage_Core_Exception_Conflict::class, "Feed 'Usage feed' uses dynamic rules that do not exist: usage_used");
        expect(Maho_FeedManager_Model_Generator::isGenerating((int) $this->feed->getId()))->toBeFalse();
    });

    it('continues with a message when the rule is disabled', function (): void {
        ($this->setRule)(['is_enabled' => 0]);
        // A CSV file without a product is empty, and an empty file fails
        $product = Mage::getResourceModel('catalog/product_collection')
            ->addAttributeToFilter('type_id', 'simple')
            ->addAttributeToFilter('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
            ->addAttributeToFilter('visibility', ['neq' => Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE])
            ->addWebsiteFilter(1)
            ->setPageSize(1)
            ->getFirstItem();
        $this->feed->delete();
        $this->feed = createUsageFeed('usage_used', $product->getSku());
        $log = Mage::getService('feedmanager/feed')->generate($this->feed);

        expect($log->getStatus())->toBe(Maho_FeedManager_Model_Log::STATUS_COMPLETED);
        expect(implode(' ', $log->getErrorMessagesArray()))->toContain('are disabled: usage_used');
    });
});

describe('The form of a dynamic rule', function (): void {
    it('shows the values of a refused save again, and only one time', function (): void {
        usageRuleAction('save', [
            'id' => $this->free->getId(),
            'name' => 'Edited name',
            'code' => 'usage_used',
            'is_enabled' => '1',
            'cases' => [['is_default' => '1', 'output_type' => 'static', 'output_value' => 'edited']],
        ]);

        $shown = showUsageRuleForm((int) $this->free->getId());
        expect($shown->getName())->toBe('Edited name')
            ->and($shown->getCode())->toBe('usage_used')
            ->and($shown->getData('cases'))->toContain('edited')
            ->and(showUsageRuleForm((int) $this->free->getId())->getName())->toBe('Rule usage_free');
        Mage::unregister('current_dynamic_rule');
    });

    it('does not show the values of a refused save in the form of another rule', function (): void {
        usageRuleAction('save', [
            'id' => $this->free->getId(),
            'name' => 'Edited name',
            'code' => 'usage_used',
            'is_enabled' => '1',
        ]);

        expect(showUsageRuleForm((int) $this->used->getId())->getName())->toBe('Rule usage_used')
            ->and(showUsageRuleForm((int) $this->free->getId())->getName())->toBe('Edited name');
        Mage::unregister('current_dynamic_rule');
    });

    it('offers a new rule as enabled', function (): void {
        Mage::getDesign()->setArea('adminhtml')->setPackageName('default')->setTheme('default');
        Mage::unregister('current_dynamic_rule');
        $html = Mage::app()->getLayout()->createBlock('feedmanager/adminhtml_dynamicrule_edit_tab_general')->toHtml();
        $select = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector('select[name=is_enabled]');

        expect($select->querySelector('option[selected]')?->getAttribute('value'))->toBe('1');
    });
});
