<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

use Mage\Sales\Api\GraphQL\OrderMutationHandler;
use Mage\Sales\Api\OrderProvider;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

uses(Tests\MahoBackendTestCase::class);

/**
 * The role editor allows each ticked resource and all its parents, so a role with one leaf also has
 * the parent of its sibling leaves. Each admin action must check its own leaf, not only the parent.
 */

/**
 * Log in an admin user whose role allows the given resources, as the role editor saves it.
 *
 * @param list<string> $resources
 */
function actionAclLogin(array $resources): void
{
    $acl = Mage::getModel('admin/acl');
    Mage::getSingleton('admin/config')->loadAclResources($acl);

    $allowed = [];
    foreach ($resources as $resource) {
        $path = 'admin';
        $allowed[$path] = true;
        foreach (explode('/', $resource) as $part) {
            $path .= '/' . $part;
            if (!$acl->hasResource($path)) {
                throw new RuntimeException("Unknown ACL resource $path");
            }
            $allowed[$path] = true;
        }
    }

    $rules = [];
    foreach ($acl->getResources() as $resourceId) {
        $rules[] = [
            'role_type' => 'G',
            'role_id' => 900001,
            'resource_id' => $resourceId,
            'privileges' => '',
            'assert_id' => 0,
            'permission' => isset($allowed[$resourceId]) ? 'allow' : 'deny',
        ];
    }

    $resource = Mage::getResourceModel('admin/acl');
    $resource->loadRoles($acl, [
        ['role_id' => 900001, 'parent_id' => 0, 'role_type' => 'G', 'user_id' => 0],
        ['role_id' => 900002, 'parent_id' => 900001, 'role_type' => 'U', 'user_id' => 900003],
    ]);
    $resource->loadRules($acl, $rules);

    $session = Mage::getSingleton('admin/session');
    $session->setUser(Mage::getModel('admin/user')->setUserId(900003));
    $session->setAcl($acl);
}

function actionAclRequest(string $action, array $params = [], ?array $post = null): Mage_Core_Controller_Request_Http
{
    $request = $post === null
        ? new Mage_Core_Controller_Request_Http()
        : new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/index.php/admin/acl/test', 'POST', $post));

    return $request->setActionName($action)->setParams($params);
}

function actionAclIsAllowed(Mage_Adminhtml_Controller_Action $controller): bool
{
    return (bool) (fn(): bool => $this->_isAllowed())->call($controller);
}

afterEach(function (): void {
    $session = Mage::getSingleton('admin/session');
    $session->setUser(null);
    $session->setAcl(null);
    // The actions that the tests run add messages, which a later test file must not read
    Mage::getSingleton('adminhtml/session')->getMessages(true);
});

it('checks the leaf of each action', function (string $class, string $action, array $params, array $granted, bool $expected): void {
    actionAclLogin($granted);
    $controller = new $class(actionAclRequest($action, $params), new Mage_Core_Controller_Response_Http());

    expect(actionAclIsAllowed($controller))->toBe($expected);
})->with(function (): Generator {
    $order = Mage_Adminhtml_Sales_OrderController::class;
    $view = ['sales/order/actions/view'];

    foreach (['massCancel' => 'cancel', 'massHold' => 'hold', 'massUnhold' => 'unhold'] as $action => $leaf) {
        yield "order $action denied without $leaf" => [$order, $action, [], $view, false];
        yield "order $action allowed with $leaf" => [$order, $action, [], ["sales/order/actions/$leaf"], true];
    }
    yield 'order voidPayment denied without invoice' => [$order, 'voidPayment', [], $view, false];
    yield 'order voidPayment allowed with invoice' => [$order, 'voidPayment', [], ['sales/order/actions/invoice'], true];
    foreach (['address', 'addressSave', 'guestOrderEmailChange'] as $action) {
        yield "order $action denied without edit" => [$order, $action, [], $view, false];
        yield "order $action allowed with edit" => [$order, $action, [], ['sales/order/actions/edit'], true];
    }
    yield 'order pdfcreditmemos denied without credit memos' => [$order, 'pdfcreditmemos', [], $view, false];
    yield 'order pdfcreditmemos denied to order credit memos without view' => [$order, 'pdfcreditmemos', [], ['sales/order/actions/creditmemo'], false];
    yield 'order pdfcreditmemos allowed with view and order credit memos' => [$order, 'pdfcreditmemos', [], [...$view, 'sales/order/actions/creditmemo'], true];
    yield 'order pdfcreditmemos allowed with view and credit memo grid' => [$order, 'pdfcreditmemos', [], [...$view, 'sales/creditmemo'], true];
    yield 'order pdfinvoices denied without invoices' => [$order, 'pdfinvoices', [], $view, false];
    yield 'order pdfinvoices denied to invoice grid without view' => [$order, 'pdfinvoices', [], ['sales/order', 'sales/invoice'], false];
    yield 'order pdfinvoices allowed with view and invoice grid' => [$order, 'pdfinvoices', [], [...$view, 'sales/invoice'], true];
    yield 'order pdfshipments denied without shipments' => [$order, 'pdfshipments', [], $view, false];
    yield 'order pdfshipments denied to order ship without view' => [$order, 'pdfshipments', [], ['sales/order/actions/ship'], false];
    yield 'order pdfshipments allowed with view and order ship' => [$order, 'pdfshipments', [], [...$view, 'sales/order/actions/ship'], true];
    yield 'order pdfdocs allowed to order viewers' => [$order, 'pdfdocs', [], $view, true];
    yield 'order pdfdocs denied without view' => [$order, 'pdfdocs', [], ['sales/order/actions/hold'], false];
    yield 'order commentsHistory denied without view' => [$order, 'commentsHistory', [], ['sales/order/actions/hold'], false];
    yield 'order commentsHistory allowed with view' => [$order, 'commentsHistory', [], $view, true];
    yield 'order addComment denied to comment without view' => [$order, 'addComment', [], ['sales/order/actions/comment'], false];
    yield 'order addComment denied to view without comment' => [$order, 'addComment', [], $view, false];
    yield 'order addComment allowed with view and comment' => [$order, 'addComment', [], [...$view, 'sales/order/actions/comment'], true];
    foreach (['invoices' => 'sales/invoice', 'shipments' => 'sales/shipment', 'creditmemos' => 'sales/creditmemo', 'transactions' => 'sales/transactions'] as $action => $grid) {
        yield "order $action denied to view without $grid" => [$order, $action, [], $view, false];
        yield "order $action denied to $grid without view" => [$order, $action, [], ['sales/order/actions/hold', $grid], false];
        yield "order $action allowed with view and $grid" => [$order, $action, [], [...$view, $grid], true];
    }
    yield 'order creditmemos denied to order credit memos without the grid' => [$order, 'creditmemos', [], [...$view, 'sales/order/actions/creditmemo'], false];

    $customer = Mage_Adminhtml_CustomerController::class;
    $manage = ['customer/manage'];
    yield 'customer edit allowed with manage' => [$customer, 'edit', [], $manage, true];
    foreach (['orders', 'lastOrders'] as $action) {
        yield "customer $action denied without order view" => [$customer, $action, [], [...$manage, 'sales/order/actions/hold'], false];
        yield "customer $action allowed with order view" => [$customer, $action, [], [...$manage, 'sales/order/actions/view'], true];
        yield "customer $action denied to order view without manage" => [$customer, $action, [], ['sales/order/actions/view'], false];
    }
    yield 'customer newsletter denied without subscribers' => [$customer, 'newsletter', [], $manage, false];
    yield 'customer newsletter allowed with subscribers' => [$customer, 'newsletter', [], [...$manage, 'newsletter/subscriber'], true];
    foreach (['massSubscribe', 'massUnsubscribe'] as $action) {
        yield "customer $action denied without subscribers" => [$customer, $action, [], $manage, false];
        yield "customer $action allowed with subscribers" => [$customer, $action, [], [...$manage, 'newsletter/subscriber'], true];
    }
    yield 'customer productReviews denied to pending reviews' => [$customer, 'productReviews', [], [...$manage, 'catalog/reviews_ratings/reviews/pending'], false];
    yield 'customer productReviews allowed with all reviews' => [$customer, 'productReviews', [], [...$manage, 'catalog/reviews_ratings/reviews/all'], true];
    foreach (['productTags', 'tagGrid'] as $action) {
        yield "customer $action denied to pending tags" => [$customer, $action, [], [...$manage, 'catalog/tag/pending'], false];
        yield "customer $action allowed with all tags" => [$customer, $action, [], [...$manage, 'catalog/tag/all'], true];
    }

    $product = Mage_Adminhtml_Catalog_ProductController::class;
    $products = ['catalog/products'];
    yield 'product edit allowed with products' => [$product, 'edit', [], $products, true];
    yield 'product reviews denied to pending reviews' => [$product, 'reviews', [], [...$products, 'catalog/reviews_ratings/reviews/pending'], false];
    yield 'product reviews allowed with all reviews' => [$product, 'reviews', [], [...$products, 'catalog/reviews_ratings/reviews/all'], true];
    foreach (['tagGrid', 'tagCustomerGrid'] as $action) {
        yield "product $action denied to pending tags" => [$product, $action, [], [...$products, 'catalog/tag/pending'], false];
        yield "product $action allowed with all tags" => [$product, $action, [], [...$products, 'catalog/tag/all'], true];
    }

    $giftmessage = Mage_Adminhtml_Sales_Order_View_GiftmessageController::class;
    yield 'order gift message save denied without view' => [$giftmessage, 'save', [], ['sales/order/actions/hold'], false];
    yield 'order gift message save allowed with view' => [$giftmessage, 'save', [], $view, true];
    yield 'order grid allowed to order viewers' => [$order, 'index', [], $view, true];
    yield 'order export allowed to order viewers' => [$order, 'exportCsv', [], $view, true];
    yield 'order cancel denied without cancel' => [$order, 'cancel', [], $view, false];

    // The order actions are needed in addition to the document permission, never instead of it
    $invoice = Mage_Adminhtml_Sales_Order_InvoiceController::class;
    $newDoc = ['order_id' => '5'];
    $existingInvoice = ['invoice_id' => '7'];
    $invoiceGrid = ['sales/invoice'];
    foreach (['start', 'new', 'updateQty', 'save'] as $action) {
        yield "invoice $action denied to invoice grid" => [$invoice, $action, $newDoc, $invoiceGrid, false];
        yield "invoice $action denied to order invoice alone" => [$invoice, $action, $newDoc, ['sales/order/actions/invoice'], false];
        yield "invoice $action allowed with order invoice" => [$invoice, $action, $newDoc, [...$invoiceGrid, 'sales/order/actions/invoice'], true];
    }
    yield 'invoice capture denied to invoice grid' => [$invoice, 'capture', $existingInvoice, $invoiceGrid, false];
    yield 'invoice capture denied to capture alone' => [$invoice, 'capture', $existingInvoice, ['sales/order/actions/capture'], false];
    yield 'invoice capture allowed with capture' => [$invoice, 'capture', $existingInvoice, [...$invoiceGrid, 'sales/order/actions/capture'], true];
    yield 'invoice capture of a new invoice denied without order invoice' => [$invoice, 'capture', $newDoc, [...$invoiceGrid, 'sales/order/actions/capture'], false];
    yield 'invoice capture of a new invoice allowed with capture and invoice' => [$invoice, 'capture', $newDoc, [...$invoiceGrid, 'sales/order/actions/capture', 'sales/order/actions/invoice'], true];
    foreach (['cancel', 'void'] as $action) {
        yield "invoice $action denied to invoice grid" => [$invoice, $action, $existingInvoice, $invoiceGrid, false];
        yield "invoice $action denied to order invoice" => [$invoice, $action, $existingInvoice, [...$invoiceGrid, 'sales/order/actions/invoice'], false];
        yield "invoice $action denied to cancel alone" => [$invoice, $action, $existingInvoice, ['sales/order/actions/cancel'], false];
        yield "invoice $action allowed with cancel" => [$invoice, $action, $existingInvoice, [...$invoiceGrid, 'sales/order/actions/cancel'], true];
    }
    yield 'invoice view allowed to invoice grid' => [$invoice, 'view', $existingInvoice, $invoiceGrid, true];
    yield 'invoice print allowed to invoice grid' => [$invoice, 'print', $existingInvoice, $invoiceGrid, true];
    yield 'invoice comment allowed to invoice grid' => [$invoice, 'addComment', ['id' => '7', 'order_id' => '5'], $invoiceGrid, true];
    yield 'invoice comment without an invoice id denied to invoice grid' => [$invoice, 'addComment', [...$existingInvoice, ...$newDoc], $invoiceGrid, false];
    yield 'invoice view of a new invoice denied to invoice grid' => [$invoice, 'view', $newDoc, $invoiceGrid, false];

    $shipment = Mage_Adminhtml_Sales_Order_ShipmentController::class;
    $existingShipment = ['shipment_id' => '7'];
    $shipmentGrid = ['sales/shipment'];
    foreach (['start', 'new', 'save'] as $action) {
        yield "shipment $action denied to shipment grid" => [$shipment, $action, $newDoc, $shipmentGrid, false];
        yield "shipment $action denied to ship alone" => [$shipment, $action, $newDoc, ['sales/order/actions/ship'], false];
        yield "shipment $action allowed with ship" => [$shipment, $action, $newDoc, [...$shipmentGrid, 'sales/order/actions/ship'], true];
    }
    foreach (['addTrack', 'removeTrack', 'createLabel', 'printLabel', 'email'] as $action) {
        yield "shipment $action allowed to shipment grid" => [$shipment, $action, $existingShipment, $shipmentGrid, true];
        yield "shipment $action on a new shipment denied to shipment grid" => [$shipment, $action, $newDoc, $shipmentGrid, false];
        yield "shipment $action on a new shipment allowed with ship" => [$shipment, $action, $newDoc, [...$shipmentGrid, 'sales/order/actions/ship'], true];
    }
    yield 'shipment cancel denied to shipment grid' => [$shipment, 'cancel', $existingShipment, $shipmentGrid, false];
    yield 'shipment cancel allowed with ship' => [$shipment, 'cancel', $existingShipment, [...$shipmentGrid, 'sales/order/actions/ship'], true];
    yield 'shipment comment allowed to shipment grid' => [$shipment, 'addComment', ['id' => '7', 'order_id' => '5'], $shipmentGrid, true];
    yield 'shipment comment without a shipment id denied to shipment grid' => [$shipment, 'addComment', [...$existingShipment, ...$newDoc], $shipmentGrid, false];

    $creditmemo = Mage_Adminhtml_Sales_Order_CreditmemoController::class;
    $existingCreditmemo = ['creditmemo_id' => '7'];
    $creditmemoGrid = ['sales/creditmemo'];
    foreach (['start', 'new', 'updateQty', 'save'] as $action) {
        yield "credit memo $action denied to credit memo grid" => [$creditmemo, $action, $newDoc, $creditmemoGrid, false];
        yield "credit memo $action denied to order credit memos alone" => [$creditmemo, $action, $newDoc, ['sales/order/actions/creditmemo'], false];
        yield "credit memo $action allowed with order credit memos" => [$creditmemo, $action, $newDoc, [...$creditmemoGrid, 'sales/order/actions/creditmemo'], true];
    }
    foreach (['cancel', 'void'] as $action) {
        yield "credit memo $action denied to credit memo grid" => [$creditmemo, $action, $existingCreditmemo, $creditmemoGrid, false];
        yield "credit memo $action allowed with order credit memos" => [$creditmemo, $action, $existingCreditmemo, [...$creditmemoGrid, 'sales/order/actions/creditmemo'], true];
    }
    yield 'credit memo from an invoice denied to credit memo grid' => [$creditmemo, 'new', ['order_id' => '5', 'invoice_id' => '6'], [...$creditmemoGrid, 'sales/invoice'], false];
    yield 'credit memo view allowed to credit memo grid' => [$creditmemo, 'view', $existingCreditmemo, $creditmemoGrid, true];
    yield 'credit memo comment allowed to credit memo grid' => [$creditmemo, 'addComment', ['id' => '7', 'order_id' => '5'], $creditmemoGrid, true];
    yield 'credit memo comment without a credit memo id denied to credit memo grid' => [$creditmemo, 'addComment', [...$existingCreditmemo, ...$newDoc], $creditmemoGrid, false];
    yield 'credit memo view denied to order credit memos alone' => [$creditmemo, 'view', $existingCreditmemo, ['sales/order/actions/creditmemo'], false];

    $shopcart = Mage_Adminhtml_Report_ShopcartController::class;
    yield 'abandoned cart export denied to products in cart' => [$shopcart, 'exportAbandonedCsv', [], ['report/shopcart/product'], false];
    yield 'abandoned cart export allowed with abandoned' => [$shopcart, 'exportAbandonedExcel', [], ['report/shopcart/abandoned'], true];
    yield 'customer cart export denied to products in cart' => [$shopcart, 'exportCustomerCsv', [], ['report/shopcart/product'], false];
    yield 'products in cart export allowed with product' => [$shopcart, 'exportProductCsv', [], ['report/shopcart/product'], true];

    $tagReport = Mage_Adminhtml_Report_TagController::class;
    yield 'tag customer detail denied to popular' => [$tagReport, 'customerDetail', [], ['report/tags/popular'], false];
    yield 'tag customer detail export denied to popular' => [$tagReport, 'exportCustomerDetailCsv', [], ['report/tags/popular'], false];
    yield 'tag customer detail allowed with customer' => [$tagReport, 'customerDetail', [], ['report/tags/customer'], true];
    yield 'tag detail allowed with popular' => [$tagReport, 'tagDetail', [], ['report/tags/popular'], true];
    yield 'tag product detail denied to popular' => [$tagReport, 'productDetail', [], ['report/tags/popular'], false];
    yield 'tag popular export denied to customer' => [$tagReport, 'exportPopularExcel', [], ['report/tags/customer'], false];

    $productReport = Mage_Adminhtml_Report_ProductController::class;
    yield 'downloads report denied to low stock' => [$productReport, 'downloads', [], ['report/products/lowstock'], false];
    yield 'downloads export denied to low stock' => [$productReport, 'exportDownloadsCsv', [], ['report/products/lowstock'], false];
    yield 'downloads report allowed with downloads' => [$productReport, 'downloads', [], ['report/products/downloads'], true];
    yield 'downloads export allowed with downloads' => [$productReport, 'exportDownloadsExcel', [], ['report/products/downloads'], true];
    yield 'viewed export denied to sold' => [$productReport, 'exportViewedCsv', [], ['report/products/sold'], false];
    yield 'sold export allowed with sold' => [$productReport, 'exportSoldExcel', [], ['report/products/sold'], true];

    $reviewReport = Mage_Adminhtml_Report_ReviewController::class;
    yield 'review product detail denied to customer reviews' => [$reviewReport, 'productDetail', [], ['report/review/customer'], false];
    yield 'review product detail export allowed with product reviews' => [$reviewReport, 'exportProductDetailCsv', [], ['report/review/product'], true];
    yield 'review customer export denied to product reviews' => [$reviewReport, 'exportCustomerExcel', [], ['report/review/product'], false];

    $salesReport = Mage_Adminhtml_Report_SalesController::class;
    yield 'bestsellers export denied to sales report' => [$salesReport, 'exportBestsellersCsv', [], ['report/salesroot/sales'], false];
    yield 'bestsellers export allowed with bestsellers' => [$salesReport, 'exportBestsellersCsv', [], ['report/products/bestsellers'], true];
    yield 'tax report export denied to sales report' => [$salesReport, 'exportTaxCsv', [], ['report/salesroot/sales'], false];
    yield 'coupons report export denied to sales report' => [$salesReport, 'exportCouponsExcel', [], ['report/salesroot/sales'], false];
    yield 'sales report export allowed with sales' => [$salesReport, 'exportSalesExcel', [], ['report/salesroot/sales'], true];

    $customerReport = Mage_Adminhtml_Report_CustomerController::class;
    yield 'customer orders export denied to new accounts' => [$customerReport, 'exportOrdersCsv', [], ['report/customers/accounts'], false];
    yield 'customer orders export allowed with orders' => [$customerReport, 'exportOrdersCsv', [], ['report/customers/orders'], true];
    yield 'customer totals export denied to new accounts' => [$customerReport, 'exportTotalsExcel', [], ['report/customers/accounts'], false];

    $report = Mage_Adminhtml_ReportController::class;
    yield 'search terms export denied to other reports' => [$report, 'exportSearchCsv', [], ['report/customers/accounts'], false];
    yield 'search terms export allowed with search' => [$report, 'exportSearchExcel', [], ['report/search'], true];

    $restRoles = Mage_Api2_Adminhtml_Api2_RoleController::class;
    yield 'rest role new denied to delete' => [$restRoles, 'new', [], ['system/api/rest_roles/delete'], false];
    yield 'rest role new allowed with add' => [$restRoles, 'new', [], ['system/api/rest_roles/add'], true];
    yield 'rest role create denied to edit' => [$restRoles, 'save', [], ['system/api/rest_roles/edit'], false];
    yield 'rest role create allowed with add' => [$restRoles, 'save', [], ['system/api/rest_roles/add'], true];
    yield 'rest role update denied to add' => [$restRoles, 'save', ['id' => '3'], ['system/api/rest_roles/add'], false];
    yield 'rest role update allowed with edit' => [$restRoles, 'save', ['id' => '3'], ['system/api/rest_roles/edit'], true];
    yield 'rest role delete denied to add' => [$restRoles, 'delete', ['id' => '3'], ['system/api/rest_roles/add'], false];
    yield 'rest role delete allowed with delete' => [$restRoles, 'delete', ['id' => '3'], ['system/api/rest_roles/delete'], true];
    yield 'rest role edit page allowed to any rest role leaf' => [$restRoles, 'edit', ['id' => '3'], ['system/api/rest_roles/add'], true];

    $restAttributes = Mage_Api2_Adminhtml_Api2_AttributeController::class;
    yield 'rest attributes denied to rest roles' => [$restAttributes, 'index', [], ['system/api/rest_roles/add'], false];
    yield 'rest attributes save denied to rest roles' => [$restAttributes, 'save', [], ['system/api/rest_roles/add'], false];
    yield 'rest attributes save denied without edit' => [$restAttributes, 'save', [], ['system/api/rest_attributes'], false];
    yield 'rest attributes save allowed with edit' => [$restAttributes, 'save', [], ['system/api/rest_attributes/edit'], true];
    yield 'rest attributes page allowed with attributes' => [$restAttributes, 'edit', [], ['system/api/rest_attributes'], true];

    $config = Mage_Adminhtml_System_ConfigController::class;
    yield 'table rates export denied to design section' => [$config, 'exportTablerates', [], ['system/config/design'], false];
    yield 'table rates export allowed with shipping methods' => [$config, 'exportTablerates', [], ['system/config/carriers'], true];
    yield 'config edit allowed with design section' => [$config, 'edit', [], ['system/config/design'], true];

    $testEmail = Mage_Adminhtml_System_Config_TestEmailController::class;
    yield 'test email denied to design section' => [$testEmail, 'send', [], ['system/config/design'], false];
    yield 'test email allowed with system section' => [$testEmail, 'send', [], ['system/config/system'], true];

    $ai = Maho_Ai_Adminhtml_AiController::class;
    yield 'ai model fetch denied to design section' => [$ai, 'fetchModels', [], ['system/config/design'], false];
    yield 'ai model fetch allowed with ai section' => [$ai, 'fetchModels', [], ['system/config/ai'], true];

    $taxRate = Mage_Adminhtml_Tax_RateController::class;
    yield 'tax rate import denied without import export' => [$taxRate, 'importPost', [], ['sales/tax/rates'], false];
    yield 'tax rate export denied without import export' => [$taxRate, 'exportPost', [], ['sales/tax/rates'], false];
    yield 'tax rate import allowed with import export' => [$taxRate, 'importPost', [], ['sales/tax/import_export'], true];
    yield 'tax rate grid export allowed with rates' => [$taxRate, 'exportCsv', [], ['sales/tax/rates'], true];
});

it('checks Create, or Reorder during a reorder, for the steps of order creation', function (string $action, bool $reordering, array $granted, bool $expected): void {
    actionAclLogin($granted);
    Mage::getSingleton('adminhtml/session_quote')->setReordered($reordering ? 12 : null)->setOrderId(null);
    $controller = new Mage_Adminhtml_Sales_Order_CreateController(actionAclRequest($action), new Mage_Core_Controller_Response_Http());

    expect(actionAclIsAllowed($controller))->toBe($expected);
})->with(function (): Generator {
    foreach (['loadBlock', 'processData', 'addConfigured', 'configureProductToAdd', 'configureQuoteItems'] as $action) {
        yield "$action denied to order viewer" => [$action, false, ['sales/order/actions/view'], false];
        yield "$action allowed with create" => [$action, false, ['sales/order/actions/create'], true];
        yield "$action allowed with reorder during a reorder" => [$action, true, ['sales/order/actions/reorder'], true];
        yield "$action denied with reorder outside a reorder" => [$action, false, ['sales/order/actions/reorder'], false];
    }
    yield 'start denied to order viewer' => ['start', false, ['sales/order/actions/view'], false];
    yield 'start allowed with create' => ['start', false, ['sales/order/actions/create'], true];
    yield 'index allowed with create' => ['index', false, ['sales/order/actions/create'], true];
    yield 'save during a reorder denied to create' => ['save', true, ['sales/order/actions/create'], false];
});

it('checks Edit for the create steps that the order edit page calls', function (string $action, array $granted, bool $expected): void {
    actionAclLogin($granted);
    Mage::getSingleton('adminhtml/session_quote')->setReordered(null)->setOrderId(7);
    $controller = new Mage_Adminhtml_Sales_Order_CreateController(actionAclRequest($action), new Mage_Core_Controller_Response_Http());

    try {
        expect(actionAclIsAllowed($controller))->toBe($expected);
    } finally {
        Mage::getSingleton('adminhtml/session_quote')->setOrderId(null);
    }
})->with(function (): Generator {
    foreach (['addConfigured', 'configureProductToAdd', 'configureQuoteItems'] as $action) {
        yield "$action allowed with edit" => [$action, ['sales/order/actions/edit'], true];
        yield "$action denied to create" => [$action, ['sales/order/actions/create'], false];
    }
});

/**
 * Put $data into the quote session of order creation, run $check, then clear the session again.
 *
 * @param array{order_id?: int, reordered?: int, customer_id?: int, store_id?: int} $data
 */
function actionAclWithQuoteSession(array $data, Closure $check): void
{
    Mage::getSingleton('adminhtml/session_quote')
        ->setOrderId($data['order_id'] ?? null)
        ->setReordered($data['reordered'] ?? null)
        ->setCustomerId($data['customer_id'] ?? null)
        ->setStoreId($data['store_id'] ?? null);
    try {
        $check();
    } finally {
        Mage::getSingleton('adminhtml/session_quote')->setOrderId(null)->setReordered(null)->setCustomerId(null)->setStoreId(null);
    }
}

it('checks Edit and an edit in progress for the customer and the store of the edit, for the steps of an order edit', function (string $action, array $session, array $params, array $granted, bool $expected): void {
    actionAclLogin($granted);
    $controller = new Mage_Adminhtml_Sales_Order_EditController(actionAclRequest($action, $params), new Mage_Core_Controller_Response_Http());

    actionAclWithQuoteSession($session, fn() => expect(actionAclIsAllowed($controller))->toBe($expected));
})->with(function (): Generator {
    $edit = ['sales/order/actions/edit'];
    $create = ['sales/order/actions/create'];
    $editing = ['order_id' => 12, 'customer_id' => 3, 'store_id' => 1];
    $reordering = ['reordered' => 12, 'customer_id' => 3, 'store_id' => 1];
    $sameOrder = ['customer_id' => '3', 'store_id' => '1'];

    foreach (['start', 'cancel'] as $action) {
        yield "$action denied to create" => [$action, [], [], $create, false];
        yield "$action allowed with edit" => [$action, [], [], $edit, true];
    }
    foreach (['index', 'loadBlock', 'processData', 'addConfigured', 'configureProductToAdd', 'configureQuoteItems', 'save'] as $action) {
        yield "$action during an edit allowed with edit" => [$action, $editing, $sameOrder, $edit, true];
        yield "$action during an edit denied to create" => [$action, $editing, $sameOrder, $create, false];
        yield "$action without an edit denied to edit" => [$action, [], [], $edit, false];
        yield "$action without an edit denied to create" => [$action, [], [], $create, false];
        yield "$action during a reorder denied to edit" => [$action, $reordering, [], $edit, false];
    }
    yield 'reorder denied to edit' => ['reorder', $editing, ['order_id' => '12'], $edit, false];
    yield 'reorder denied to edit and reorder' => ['reorder', $editing, ['order_id' => '12'], [...$edit, 'sales/order/actions/reorder'], false];
    yield 'edit of a guest order allowed with edit' => ['loadBlock', ['order_id' => 12, 'store_id' => 1], ['customer_id' => 'false', 'store_id' => '1'], $edit, true];
    yield 'edit without customer and store params allowed with edit' => ['index', $editing, [], $edit, true];
    yield 'switching the customer of an edit denied to edit' => ['index', $editing, ['customer_id' => '4'], $edit, false];
    yield 'switching the store of an edit denied to edit' => ['loadBlock', $editing, ['customer_id' => '3', 'store_id' => '2'], $edit, false];
    yield 'switching the customer of an edit denied to edit and create' => ['save', $editing, ['customer_id' => '4'], [...$edit, ...$create], false];
});

it('refuses a create step of an order edit for another customer or store', function (string $action, array $params, bool $expected): void {
    actionAclLogin(['sales/order/actions/edit', 'sales/order/actions/create']);
    $controller = new Mage_Adminhtml_Sales_Order_CreateController(actionAclRequest($action, $params), new Mage_Core_Controller_Response_Http());

    actionAclWithQuoteSession(
        ['order_id' => 12, 'customer_id' => 3, 'store_id' => 1],
        fn() => expect(actionAclIsAllowed($controller))->toBe($expected),
    );
})->with([
    'save for the same customer allowed' => ['save', ['customer_id' => '3', 'store_id' => '1'], true],
    'save for another customer denied' => ['save', ['customer_id' => '4'], false],
    'block load for another store denied' => ['loadBlock', ['store_id' => '2'], false],
    'start of a new order allowed' => ['start', ['customer_id' => '4'], true],
]);

it('refuses an order edit step whose order[comment] names another customer or store', function (array $comment, bool $expected): void {
    actionAclLogin(['sales/order/actions/edit']);
    $request = actionAclRequest('save', [], ['order' => ['comment' => $comment]]);
    $controller = new Mage_Adminhtml_Sales_Order_EditController($request, new Mage_Core_Controller_Response_Http());

    actionAclWithQuoteSession(
        ['order_id' => 12, 'customer_id' => 3, 'store_id' => 1],
        fn() => expect(actionAclIsAllowed($controller))->toBe($expected),
    );
})->with([
    'a customer note allowed' => [['customer_note' => 'Leave at the door'], true],
    'the store of the edit allowed' => [['store_id' => '1'], true],
    'another store denied' => [['store_id' => '2'], false],
    'another customer denied' => [['customer_id' => '4'], false],
    'a store that is not a scalar denied' => [['store_id' => ['1']], false],
    'an empty store denied' => [['store_id' => ''], false],
    'an empty customer denied' => [['customer_id' => ''], false],
]);

it('keeps a reorder to the customer and the store of the reordered order, unless the admin may create orders', function (string $action, array $params, array $granted, bool $expected): void {
    actionAclLogin($granted);
    $controller = new Mage_Adminhtml_Sales_Order_CreateController(actionAclRequest($action, $params), new Mage_Core_Controller_Response_Http());

    actionAclWithQuoteSession(
        ['reordered' => 12, 'customer_id' => 3, 'store_id' => 1],
        fn() => expect(actionAclIsAllowed($controller))->toBe($expected),
    );
})->with(function (): Generator {
    $reorder = ['sales/order/actions/reorder'];
    $create = ['sales/order/actions/create'];
    $sameOrder = ['customer_id' => '3', 'store_id' => '1'];

    foreach (['index', 'loadBlock', 'processData', 'save'] as $action) {
        yield "$action for the same customer and store allowed with reorder" => [$action, $sameOrder, $reorder, true];
        yield "$action for another customer denied to reorder" => [$action, ['customer_id' => '4'], $reorder, false];
        yield "$action for another store denied to reorder" => [$action, ['store_id' => '2'], $reorder, false];
        yield "$action for another customer allowed with reorder and create" => [$action, ['customer_id' => '4'], [...$reorder, ...$create], true];
    }
});

it('loads the customer grid of order creation only with the Create permission', function (string $class, array $session, array $granted, bool $expected): void {
    actionAclLogin($granted);
    $controller = new $class(actionAclRequest('loadBlock', ['block' => 'search, customer_grid']), new Mage_Core_Controller_Response_Http());

    actionAclWithQuoteSession($session, fn() => expect(actionAclIsAllowed($controller))->toBe($expected));
})->with(function (): Generator {
    $create = Mage_Adminhtml_Sales_Order_CreateController::class;
    $edit = Mage_Adminhtml_Sales_Order_EditController::class;
    $reordering = ['reordered' => 12, 'customer_id' => 3, 'store_id' => 1];
    $editing = ['order_id' => 12, 'customer_id' => 3, 'store_id' => 1];

    yield 'new order allowed with create' => [$create, [], ['sales/order/actions/create'], true];
    yield 'reorder denied to reorder' => [$create, $reordering, ['sales/order/actions/reorder'], false];
    yield 'reorder allowed with reorder and create' => [$create, $reordering, ['sales/order/actions/reorder', 'sales/order/actions/create'], true];
    yield 'order edit denied to edit' => [$edit, $editing, ['sales/order/actions/edit'], false];
    yield 'order edit allowed with edit and create' => [$edit, $editing, ['sales/order/actions/edit', 'sales/order/actions/create'], true];
});

it('refuses a loadBlock request whose block parameter is not a string', function (): void {
    actionAclLogin(['sales/order/actions/create']);
    $controller = new Mage_Adminhtml_Sales_Order_CreateController(
        actionAclRequest('loadBlock', ['block' => ['customer_grid']]),
        new Mage_Core_Controller_Response_Http(),
    );

    actionAclWithQuoteSession([], fn() => expect(actionAclIsAllowed($controller))->toBeFalse());
});

it('has no product gridOnly action that builds a block from the request', function (): void {
    expect(method_exists(Mage_Adminhtml_Catalog_ProductController::class, 'gridOnlyAction'))->toBeFalse();
});

it('saves only the gift messages of the order that the request names, with only the message fields', function (): void {
    $controller = new Mage_Adminhtml_Sales_Order_View_GiftmessageController(
        actionAclRequest('save'),
        new Mage_Core_Controller_Response_Http(),
    );
    $filter = fn(array $messages, ?array $order): ?array => (fn(): ?array => $this->_filterGiftmessages($messages, $order))->call($controller);
    $order = ['order_id' => 12, 'item_ids' => [21, 22]];
    $message = ['sender' => 'A', 'recipient' => 'B', 'message' => 'Hi'];

    expect($filter([12 => ['type' => 'order', ...$message, 'gift_message_id' => '99']], $order))
        ->toBe([12 => ['type' => 'order', ...$message]])
        ->and($filter([22 => ['type' => 'order_item', ...$message]], $order))->toBe([22 => ['type' => 'order_item', ...$message]])
        ->and($filter([13 => ['type' => 'order', ...$message]], $order))->toBeNull()
        ->and($filter([23 => ['type' => 'order_item', ...$message]], $order))->toBeNull()
        ->and($filter([12 => ['type' => 'order_item', ...$message]], $order))->toBeNull()
        ->and($filter([12 => ['type' => 'main', ...$message]], $order))->toBeNull()
        ->and($filter([21 => ['type' => 'item', ...$message]], $order))->toBeNull()
        ->and($filter(['12abc' => ['type' => 'order', ...$message]], $order))->toBeNull()
        ->and($filter([12 => 'text'], $order))->toBeNull()
        ->and($filter([12 => ['type' => 'order', ...$message]], null))->toBeNull();
});

it('shows the Recent Orders of the customer view only with the order View permission', function (array $granted, bool $expected): void {
    actionAclLogin($granted);
    Mage::unregister('current_customer');
    Mage::register('current_customer', Mage::getModel('customer/customer')->setData('shared_website_ids', []));
    try {
        $accordion = Mage::app()->getLayout()->createBlock('adminhtml/customer_edit_tab_view_accordion');
        expect(array_key_exists('lastOrders', $accordion->getItems()))->toBe($expected);
    } finally {
        Mage::unregister('current_customer');
    }
})->with([
    'hidden without order view' => [['customer/manage'], false],
    'shown with order view' => [['customer/manage', 'sales/order/actions/view'], true],
]);

it('shows the print mass actions of the order grid only with the permissions of their actions', function (array $granted, array $expectedKeys): void {
    actionAclLogin($granted);
    $layout = Mage::app()->getLayout();
    $grid = $layout->createBlock('adminhtml/sales_order_grid');
    $grid->setChild('massaction', $layout->createBlock($grid->getMassactionBlockName()));
    (fn() => $this->_prepareMassaction())->call($grid);
    $printKeys = array_values(array_filter(
        array_keys($grid->getMassactionBlock()->getItems()),
        static fn(string $key): bool => str_starts_with($key, 'pdf') || str_contains($key, 'print'),
    ));

    expect($printKeys)->toBe($expectedKeys);
})->with(function (): Generator {
    $all = ['pdfinvoices_order', 'pdfshipments_order', 'pdfcreditmemos_order', 'pdfdocs_order'];
    yield 'nothing without view' => [['sales/order/actions/hold'], []];
    yield 'nothing to view without a document permission' => [['sales/order/actions/view'], []];
    yield 'invoices with view and invoice grid' => [['sales/order/actions/view', 'sales/invoice'], ['pdfinvoices_order', 'pdfdocs_order']];
    yield 'every document with view and each document action' => [
        ['sales/order/actions/view', 'sales/order/actions/invoice', 'sales/order/actions/ship', 'sales/order/actions/creditmemo'],
        $all,
    ];
    yield 'packing slips and labels with view and shipment grid' => [
        ['sales/order/actions/view', 'sales/shipment'],
        ['pdfshipments_order', 'pdfdocs_order', 'print_shipping_label'],
    ];
});

it('opens the order after the cancel of an order edit', function (): void {
    $request = actionAclRequest('cancel');
    $request->setRouteName('adminhtml')->setControllerName('sales_order_edit');
    $response = new Mage_Core_Controller_Response_Http();
    $controller = new Mage_Adminhtml_Sales_Order_EditController($request, $response);
    // The admin URL model resolves "*" from the request of the app
    $appRequest = Mage::app()->getRequest();
    Mage::app()->setRequest($request);

    try {
        actionAclWithQuoteSession(['order_id' => 12, 'customer_id' => 3, 'store_id' => 1], function () use ($controller, $response): void {
            $controller->cancelAction();

            expect($response->getSymfonyResponse()->headers->get('Location'))->toContain('/sales_order/view/order_id/12/')
                ->and(Mage::getSingleton('adminhtml/session_quote')->getOrderId())->toBeNull();
        });
    } finally {
        Mage::app()->setRequest($appRequest);
    }
});

it('allows the Profiles permission only for the profiles of the profile wizard and their batches', function (string $action, array $params, ?array $post, array $granted, bool $expected): void {
    actionAclLogin($granted);
    // Profile 1 is a profile of the wizard, profile 2 is an Advanced Profile, profile 3 does not exist.
    // Batch N ran profile N with the adapter of the wizard. Batch 4 ran profile 1 with another adapter.
    // Batch 5 ran profile 1 and has no adapter.
    $controller = new class (actionAclRequest($action, $params, $post), new Mage_Core_Controller_Response_Http()) extends Mage_Adminhtml_System_Convert_GuiController {
        #[\Override]
        protected function _getGuiEntityType(int $profileId): ?string
        {
            return $profileId === 1 ? 'product' : null;
        }

        #[\Override]
        protected function _loadBatch(int $batchId): Mage_Dataflow_Model_Batch
        {
            return Mage::getModel('dataflow/batch')->setData([
                'batch_id' => $batchId,
                'profile_id' => in_array($batchId, [4, 5], true) ? 1 : $batchId,
                'adapter' => match ($batchId) {
                    4 => 'catalog/product',
                    5 => null,
                    default => 'catalog/convert_adapter_product',
                },
            ]);
        }
    };

    expect(actionAclIsAllowed($controller))->toBe($expected);
})->with(function (): Generator {
    $gui = ['system/convert/gui'];

    foreach (['edit', 'run', 'delete', 'history', 'upload', 'download'] as $action) {
        yield "$action of a wizard profile allowed with profiles" => [$action, ['id' => '1'], null, $gui, true];
        yield "$action of an advanced profile denied to profiles" => [$action, ['id' => '2'], null, $gui, false];
    }
    yield 'save of a wizard profile allowed with profiles' => ['save', ['profile_id' => '1'], null, $gui, true];
    yield 'save of an advanced profile denied to profiles' => ['save', ['profile_id' => '2'], null, $gui, false];
    yield 'save of an advanced profile by posted id denied to profiles' => ['save', [], ['profile_id' => '2'], $gui, false];
    yield 'edit with a wizard id and an advanced profile_id denied to profiles' => ['edit', ['id' => '1', 'profile_id' => '2'], null, $gui, false];
    yield 'save of a new profile allowed with profiles' => ['save', [], null, $gui, true];
    yield 'new profile allowed with profiles' => ['new', [], null, $gui, true];
    yield 'edit of a missing profile denied to profiles' => ['edit', ['id' => '3'], null, $gui, false];
    yield 'batch run of a wizard profile allowed with profiles' => ['batchRun', [], ['batch_id' => '1'], $gui, true];
    yield 'batch run of an advanced profile denied to profiles' => ['batchRun', [], ['batch_id' => '2'], $gui, false];
    yield 'batch run of a missing profile denied to profiles' => ['batchRun', [], ['batch_id' => '3'], $gui, false];
    yield 'batch run with another adapter denied to profiles' => ['batchRun', [], ['batch_id' => '4'], $gui, false];
    yield 'batch run of a wizard profile without an adapter allowed with profiles' => ['batchRun', [], ['batch_id' => '5'], $gui, true];
    yield 'batch finish of a wizard profile allowed with profiles' => ['batchFinish', ['id' => '1'], null, $gui, true];
    yield 'batch finish of an advanced profile denied to profiles' => ['batchFinish', ['id' => '2'], null, $gui, false];
    yield 'batch finish of a missing profile denied to profiles' => ['batchFinish', ['id' => '3'], null, $gui, false];
    yield 'wizard profiles denied to advanced profiles' => ['edit', ['id' => '1'], null, ['system/convert/profiles'], false];
});

it('shows the results of a global search source only with the permission that opens its grid', function (string $source, array $granted, bool $expected): void {
    actionAclLogin(['global_search', ...$granted]);
    $acl = (string) Mage::getConfig()->getNode(Mage_Adminhtml_Service_GlobalSearch::XML_PATH_SOURCES . "/$source/acl");

    expect($acl)->not->toBe('')
        ->and(Mage::getSingleton('admin/session')->isAllowed($acl))->toBe($expected);
})->with([
    'products denied to url rewrites' => ['products', ['catalog/urlrewrite'], false],
    'products allowed with manage products' => ['products', ['catalog/products'], true],
    'customers denied to customer groups' => ['customers', ['customer/group'], false],
    'customers allowed with manage customers' => ['customers', ['customer/manage'], true],
    'orders denied to tax rules' => ['sales', ['sales/tax/rules'], false],
    'orders denied to order create' => ['sales', ['sales/order/actions/create'], false],
    'orders allowed with order view' => ['sales', ['sales/order/actions/view'], true],
]);

it('keeps the capture and shipment options of a new invoice only with their permission', function (array $granted, array $expectedKeys): void {
    actionAclLogin($granted);
    $controller = new Mage_Adminhtml_Sales_Order_InvoiceController(actionAclRequest('save'), new Mage_Core_Controller_Response_Http());
    $data = ['capture_case' => 'online', 'do_shipment' => '1', 'comment_text' => 'note'];

    $filtered = (fn(): array => $this->_filterInvoiceData($data))->call($controller);

    expect(array_keys($filtered))->toBe($expectedKeys);
})->with(function (): Generator {
    $invoice = ['sales/order/actions/invoice'];

    yield 'invoice alone drops capture and shipment' => [$invoice, ['comment_text']];
    yield 'capture keeps the capture choice' => [[...$invoice, 'sales/order/actions/capture'], ['capture_case', 'comment_text']];
    yield 'ship keeps the shipment option' => [[...$invoice, 'sales/order/actions/ship'], ['do_shipment', 'comment_text']];
    yield 'all three keep both' => [[...$invoice, 'sales/order/actions/capture', 'sales/order/actions/ship'], ['capture_case', 'do_shipment', 'comment_text']];
});

it('allows Pending Tags to act only on tags that are still pending', function (string $action, array $params, array $statuses, array $granted, bool $expected): void {
    actionAclLogin($granted);
    $controller = new class (actionAclRequest($action, $params), new Mage_Core_Controller_Response_Http(), $statuses) extends Mage_Adminhtml_TagController {
        /**
         * @param array<int, int> $statuses
         */
        public function __construct(
            Mage_Core_Controller_Request_Http $request,
            Mage_Core_Controller_Response_Http $response,
            private readonly array $statuses,
        ) {
            parent::__construct($request, $response);
        }

        #[\Override]
        protected function _getTagStatuses(array $tagIds): array
        {
            return array_intersect_key($this->statuses, array_flip($tagIds));
        }
    };

    expect(actionAclIsAllowed($controller))->toBe($expected);
})->with(function (): Generator {
    $pendingOnly = ['catalog/tag/pending'];
    $all = ['catalog/tag/all'];
    $pending = Mage_Tag_Model_Tag::STATUS_PENDING;
    $approved = Mage_Tag_Model_Tag::STATUS_APPROVED;

    yield 'all tags grid denied to pending' => ['index', [], [], $pendingOnly, false];
    yield 'all tags ajax grid denied to pending' => ['ajaxGrid', [], [], $pendingOnly, false];
    yield 'all tags grid allowed with all' => ['index', [], [], $all, true];
    yield 'pending grid denied to all' => ['pending', [], [], $all, false];
    yield 'pending ajax grid allowed with pending' => ['ajaxPendingGrid', [], [], $pendingOnly, true];
    yield 'new tag denied to pending' => ['new', [], [], $pendingOnly, false];
    yield 'edit approved tag denied to pending' => ['edit', ['tag_id' => '5'], [5 => $approved], $pendingOnly, false];
    yield 'edit pending tag allowed with pending' => ['edit', ['tag_id' => '5'], [5 => $pending], $pendingOnly, true];
    yield 'save pending tag allowed with pending' => ['save', ['tag_id' => '5'], [5 => $pending], $pendingOnly, true];
    yield 'delete approved tag denied to pending' => ['delete', ['tag_id' => '5'], [5 => $approved], $pendingOnly, false];
    yield 'delete missing tag denied to pending' => ['delete', ['tag_id' => '5'], [], $pendingOnly, false];
    yield 'delete approved tag_id with a pending tag denied to pending' => ['delete', ['tag' => ['5'], 'tag_id' => '6'], [5 => $pending, 6 => $approved], $pendingOnly, false];
    yield 'delete pending tag and pending tag_id allowed with pending' => ['delete', ['tag' => ['5'], 'tag_id' => '6'], [5 => $pending, 6 => $pending], $pendingOnly, true];
    yield 'mass delete with an approved tag denied to pending' => ['massDelete', ['tag' => ['5', '6']], [5 => $pending, 6 => $approved], $pendingOnly, false];
    yield 'mass delete with an invalid id denied to pending' => ['massDelete', ['tag' => ['5', '6abc']], [5 => $pending, 6 => $approved], $pendingOnly, false];
    yield 'mass status of pending tags allowed with pending' => ['massStatus', ['tag' => ['5', '6']], [5 => $pending, 6 => $pending], $pendingOnly, true];
    yield 'delete approved tag allowed with all' => ['delete', ['tag_id' => '5'], [5 => $approved], $all, true];
});

it('checks the posted type and the saved type of a tax class', function (array $post, ?string $savedType, array $granted, bool $expected): void {
    actionAclLogin($granted);
    $controller = new class (actionAclRequest('save', [], $post), new Mage_Core_Controller_Response_Http(), $savedType) extends Mage_Adminhtml_Tax_ClassController {
        public function __construct(
            Mage_Core_Controller_Request_Http $request,
            Mage_Core_Controller_Response_Http $response,
            private readonly ?string $savedType,
        ) {
            parent::__construct($request, $response);
        }

        #[\Override]
        protected function _getClassType(int $classId): ?string
        {
            return $this->savedType;
        }
    };

    expect(actionAclIsAllowed($controller))->toBe($expected);
})->with(function (): Generator {
    $customer = ['sales/tax/classes_customer'];
    $product = ['sales/tax/classes_product'];

    yield 'new product class denied to customer classes' => [['class_type' => 'PRODUCT'], null, $customer, false];
    yield 'new customer class allowed with customer classes' => [['class_type' => 'CUSTOMER'], null, $customer, true];
    yield 'new product class allowed with product classes' => [['class_type' => 'PRODUCT'], null, $product, true];
    yield 'product class changed to customer denied to customer classes' => [['class_type' => 'CUSTOMER', 'class_id' => '2'], 'PRODUCT', $customer, false];
    yield 'product class renamed denied to customer classes' => [['class_name' => 'X', 'class_id' => '2'], 'PRODUCT', $customer, false];
    yield 'missing class denied to customer classes' => [['class_type' => 'CUSTOMER', 'class_id' => '99'], null, $customer, false];
    yield 'customer class edited with customer classes' => [['class_type' => 'CUSTOMER', 'class_id' => '3'], 'CUSTOMER', $customer, true];
    yield 'class type changed allowed with both' => [['class_type' => 'PRODUCT', 'class_id' => '3'], 'CUSTOMER', [...$customer, ...$product], true];
    yield 'post without type or id denied' => [['class_name' => 'X'], null, [...$customer, ...$product], false];
});

it('hides the Edit controls of the order view without the Edit permission', function (): void {
    $block = Mage::app()->getLayout()->createBlock('adminhtml/sales_order_view_info');

    actionAclLogin(['sales/order/actions/view']);
    expect($block->canEditOrder())->toBeFalse()
        ->and($block->getAddressEditLink(Mage::getModel('sales/order_address')->setId(5)))->toBe('');

    actionAclLogin(['sales/order/actions/edit']);
    expect($block->canEditOrder())->toBeTrue();
});

it('shows the REST role buttons only with their permission', function (): void {
    actionAclLogin(['system/api/rest_roles/add']);
    $buttons = Mage::app()->getLayout()->createBlock('api2/adminhtml_roles_buttons');
    expect($buttons->getSaveButtonHtml())->not->toBe('');

    $buttons->setRole(Mage::getModel('api2/acl_global_role')->setId(900));
    expect($buttons->getSaveButtonHtml())->toBe('')
        ->and($buttons->getDeleteButtonHtml())->toBe('');

    actionAclLogin(['system/api/rest_roles/edit']);
    expect($buttons->getSaveButtonHtml())->not->toBe('');
});

it('shows the Add button of the REST roles grid only with the Add permission', function (array $granted, bool $expected): void {
    actionAclLogin($granted);
    $container = new Mage_Api2_Block_Adminhtml_Roles();
    $buttons = (fn(): array => $this->_buttons)->call($container);

    expect(isset($buttons[0]['add']))->toBe($expected);
})->with([
    'denied to edit' => [['system/api/rest_roles/edit'], false],
    'allowed with add' => [['system/api/rest_roles/add'], true],
]);

it('shows the Save button of the REST attributes only with the Edit permission', function (): void {
    actionAclLogin(['system/api/rest_attributes']);
    $buttons = Mage::app()->getLayout()->createBlock('api2/adminhtml_attribute_buttons');
    expect($buttons->getSaveButtonHtml())->toBe('');

    actionAclLogin(['system/api/rest_attributes/edit']);
    expect($buttons->getSaveButtonHtml())->not->toBe('');
});

it('puts in the all-documents PDF only the document types that the admin can see', function (): void {
    $uniqueId = strtoupper(bin2hex(random_bytes(8)));
    $order = Mage::getModel('sales/order')
        ->setStoreId(1)
        ->setState(Mage_Sales_Model_Order::STATE_NEW)
        ->setStatus('pending')
        ->setCustomerIsGuest()
        ->setCustomerEmail("pdfdocs.{$uniqueId}@example.com")
        ->setOrderCurrencyCode('USD')
        ->setBaseCurrencyCode('USD')
        ->setGlobalCurrencyCode('USD')
        ->setStoreCurrencyCode('USD')
        ->setGrandTotal(100.00)
        ->setBaseGrandTotal(100.00)
        ->setSubtotal(100.00)
        ->setBaseSubtotal(100.00)
        ->setIncrementId('TSTO' . $uniqueId)
        ->setBillingAddress(Mage::getModel('sales/order_address')->setData([
            'address_type' => 'billing', 'firstname' => 'Test', 'lastname' => 'Customer', 'street' => '1 Main St',
            'city' => 'Testville', 'postcode' => '12345', 'country_id' => 'US', 'telephone' => '5551234567',
        ]))
        ->addItem(Mage::getModel('sales/order_item')->setData([
            'sku' => 'TEST-SKU', 'name' => 'Test Product', 'qty_ordered' => 1, 'price' => 100.00,
            'base_price' => 100.00, 'row_total' => 100.00, 'base_row_total' => 100.00, 'product_type' => 'simple',
        ]));
    $order->save();

    try {
        $payment = Mage::getModel('sales/order_payment')->setMethod('checkmo');
        $order->setPayment($payment);
        $payment->setParentId($order->getId())->save();
        $invoice = $order->prepareInvoice()->register();
        $invoice->setIncrementId('TSTI' . $uniqueId);
        $order->save();
        $invoice->save();

        $printDocs = function (array $granted) use ($order): ?string {
            actionAclLogin($granted);
            $request = actionAclRequest('pdfdocs', [], ['order_ids' => [$order->getId()]]);
            $controller = new class ($request, new Mage_Core_Controller_Response_Http()) extends Mage_Adminhtml_Sales_OrderController {
                public ?string $pdf = null;

                #[\Override]
                protected function _prepareDownloadResponse($fileName, $content, $contentType = 'application/octet-stream', $contentLength = null): static
                {
                    $this->pdf = (string) $content;
                    return $this;
                }

                #[\Override]
                protected function _redirect($path, $arguments = []): static
                {
                    return $this;
                }
            };
            $controller->pdfdocsAction();

            return $controller->pdf;
        };

        expect($printDocs(['sales/order/actions/view']))->toBeNull()
            ->and(substr((string) $printDocs(['sales/order/actions/view', 'sales/invoice']), 0, 5))->toBe('%PDF-');
    } finally {
        $order->delete();
    }
});

it('saves the tag that the check reads, not a tag_id of the POST body', function (): void {
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_write');
    $table = $resource->getTableName('tag/tag');
    $tagIds = [];
    foreach ([Mage_Tag_Model_Tag::STATUS_PENDING, Mage_Tag_Model_Tag::STATUS_APPROVED] as $status) {
        $adapter->insert($table, ['name' => 'action-acl-tag-' . uniqid(), 'status' => $status, 'first_store_id' => 0]);
        $tagIds[] = (int) $adapter->lastInsertId($table);
    }
    [$pendingId, $approvedId] = $tagIds;
    $approvedName = (string) $adapter->fetchOne($adapter->select()->from($table, 'name')->where('tag_id = ?', $approvedId));

    try {
        actionAclLogin(['catalog/tag/pending']);
        $request = actionAclRequest('save', ['tag_id' => (string) $pendingId], [
            'tag_id' => (string) $approvedId, 'tag_name' => 'changed', 'tag_status' => Mage_Tag_Model_Tag::STATUS_PENDING, 'store_id' => '0',
        ]);
        $controller = new class ($request, new Mage_Core_Controller_Response_Http()) extends Mage_Adminhtml_TagController {
            #[\Override]
            protected function _redirect($path, $arguments = []): static
            {
                return $this;
            }
        };

        expect(actionAclIsAllowed($controller))->toBeTrue();
        $controller->saveAction();

        expect($adapter->fetchOne($adapter->select()->from($table, 'name')->where('tag_id = ?', $approvedId)))->toBe($approvedName)
            ->and($adapter->fetchOne($adapter->select()->from($table, 'name')->where('tag_id = ?', $pendingId)))->toBe('changed');
    } finally {
        Mage::unregister('current_tag');
        $adapter->delete($table, ['tag_id IN (?)' => $tagIds]);
    }
});

it('refuses the admin GraphQL place order and credit memo mutations without the order action', function (string $granted, string $mutation, string $aclPath): void {
    actionAclLogin([$granted]);
    $handler = new OrderMutationHandler(new OrderProvider($this->createMock(Security::class)));
    $call = $mutation === 'place'
        ? fn(): array => $handler->handlePlaceOrder(['cartId' => 1])
        : fn(): array => $handler->handleCreateCreditMemo(['orderId' => 1], []);

    expect($call)->toThrow(AccessDeniedHttpException::class, $aclPath);
})->with([
    'place order' => ['sales/order', 'place', 'sales/order/actions/create'],
    'credit memo' => ['sales/creditmemo', 'creditmemo', 'sales/order/actions/creditmemo'],
]);
