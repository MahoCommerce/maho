<?php

/**
 * Snapshot of every readable API field carrying no property-level security gate.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

/*
 * PropertyAuthorizationTest compares the live surface against this file. A
 * property with no `#[ApiProperty(security: ...)]` is visible to every caller
 * the operation-level gates let through (for publicly readable resources, that
 * is anyone), so adding one to a DTO widens the exposed surface by default;
 * this snapshot turns that into a failing test until someone either gates the
 * property or records it here on purpose.
 *
 * Regenerate deliberately, never to silence a failure you have not read.
 */

return [
    'Address' => [
        'addressType', 'city', 'company', 'countryId', 'createdAt', 'customAttributeLabels', 'customAttributes',
        'customerAddressId', 'customerId', 'email', 'extensions', 'fax', 'firstname', 'id', 'isDefaultBilling', 'isDefaultShipping',
        'lastname', 'middlename', 'postcode', 'prefix', 'region', 'regionId', 'street', 'suffix',
        'telephone', 'updatedAt', 'vatId',
    ],
    'AdminRole' => [
        'extensions', 'id', 'resources', 'roleName', 'userCount',
    ],
    'AdminUser' => [
        'email', 'extensions', 'firstname', 'id', 'isActive', 'lastname', 'logdate', 'roleId',
        'roleName', 'username',
    ],
    'AgreementAcceptance' => [
        'agreementId', 'agreementName', 'agreementVersion', 'context', 'createdAt', 'extensions', 'id', 'orderId',
    ],
    'AnalyticsDataset' => [
        'code', 'extensions',
    ],
    'AnalyticsExplanation' => [
        'dataset', 'extensions',
    ],
    'AnalyticsRecords' => [
        'dataset', 'extensions',
    ],
    'AnalyticsReport' => [
        'dataset', 'extensions',
    ],
    'Attribute' => [
        'applyTo', 'attributeCode', 'attributeSets', 'backendType', 'defaultValue', 'dependsOn',
        'entityType', 'extensions', 'filterOperation', 'filterSort', 'frontendClass', 'frontendInput',
        'frontendLabel', 'id', 'inputFilter', 'isComparable', 'isConfigurable', 'isFilterable',
        'isFilterableInSearch', 'isFilterableMultiple', 'isGlobal', 'isHtmlAllowedOnFront', 'isRequired',
        'isSearchable', 'isUnique', 'isUsedForPriceRules', 'isUsedForPromoRules', 'isUserDefined',
        'isVisible', 'isVisibleInAdvancedSearch', 'isVisibleOnFront', 'isWysiwygEnabled',
        'multilineCount', 'note', 'options', 'position', 'requiredWhen', 'scope', 'sortOrder',
        'storeLabels', 'usedForSortBy', 'usedInForms', 'usedInProductListing', 'validateRules',
        'websiteModes',
    ],
    'AttributeSet' => [
        'attributeCodes', 'attributeSetName', 'entityType', 'extensions', 'groups', 'id',
    ],
    'AuthToken' => [
        'apiUser', 'cartId', 'cartItemsQty', 'cartMaskedId', 'customer', 'expiresIn', 'extensions',
        'id', 'message', 'permissions', 'success', 'token', 'tokenType',
    ],
    'BestsellersReport' => [
        'extensions', 'report',
    ],
    'BlogCategory' => [
        'createdAt', 'extensions', 'id', 'isActive', 'level', 'metaDescription', 'metaKeywords',
        'metaRobots', 'metaTitle', 'name', 'parentId', 'path', 'position', 'stores', 'updatedAt',
        'urlKey',
    ],
    'BlogPost' => [
        'categoryIds', 'content', 'createdAt', 'excerpt', 'extensions', 'id', 'image', 'imageUrl',
        'isActive', 'metaDescription', 'metaKeywords', 'metaRobots', 'metaTitle', 'publishDate',
        'shortContent', 'status', 'stores', 'title', 'updatedAt', 'urlKey',
    ],
    'BuildInfo' => [
        'build', 'extensions', 'version',
    ],
    'BundleOption' => [
        'extensions', 'id', 'position', 'required', 'selections', 'title', 'type',
    ],
    'CacheType' => [
        'code', 'description', 'enabled', 'extensions', 'invalidated', 'label', 'tags',
    ],
    'Cart' => [
        'appliedCoupon', 'appliedGiftcards', 'availablePaymentMethods', 'availableShippingMethods',
        'billingAddress', 'cartRecreated', 'createdAt', 'currency', 'customerEmail', 'customerId',
        'customerNote', 'extensions', 'giftMessage', 'id', 'isActive', 'items', 'itemsCount',
        'itemsQty', 'maskedId', 'prices', 'reservedOrderId', 'selectedPaymentMethod',
        'selectedShippingMethod', 'shippingAddress', 'storeId', 'updatedAt',
    ],
    'CartPriceRule' => [
        'actions', 'applyToShipping', 'conditions', 'couponCode', 'couponCount', 'couponType',
        'customerGroupIds', 'description', 'discountAmount', 'discountQty', 'discountStep',
        'extensions', 'fromDate', 'id', 'isActive', 'isRss', 'name', 'primaryCouponId', 'simpleAction',
        'simpleFreeShipping', 'sortOrder', 'stopRulesProcessing', 'storeLabels', 'timesUsed', 'toDate',
        'usesPerCoupon', 'usesPerCustomer', 'websiteIds',
    ],
    'CartPriceRuleConditionMetadata' => [
        'extensions', 'locale', 'roots', 'rule', 'scope', 'types', 'unchanged', 'version',
    ],
    'CartPriceRuleConditionValueOption' => [
        'attribute', 'extensions', 'items', 'itemsPerPage', 'page', 'totalItems', 'type',
    ],
    'CartPriceRuleCoupon' => [
        'code', 'createdAt', 'expirationDate', 'extensions', 'id', 'isPrimary', 'timesUsed', 'type',
        'usageLimit', 'usagePerCustomer',
    ],
    'CartsAbandonedReport' => [
        'extensions', 'report',
    ],
    'CartsProductsReport' => [
        'extensions', 'report',
    ],
    'CatalogPriceRule' => [
        'conditions', 'customerGroupIds', 'description', 'discountAmount', 'extensions', 'fromDate',
        'id', 'isActive', 'name', 'simpleAction', 'sortOrder', 'stopRulesProcessing',
        'subDiscountAmount', 'subIsEnable', 'subSimpleAction', 'toDate', 'websiteIds',
    ],
    'Category' => [
        'availableSortBy', 'children', 'childrenCount', 'childrenIds', 'cmsBlock', 'createdAt',
        'customApplyToProducts', 'customDesign', 'customDesignFrom', 'customDesignTo',
        'customLayoutUpdate', 'customUseParentSettings', 'defaultSortBy', 'description', 'displayMode',
        'extensions', 'filterPriceRange', 'id', 'image', 'includeInMenu', 'isActive', 'isAnchor',
        'landingPageId', 'level', 'metaDescription', 'metaKeywords', 'metaRobots', 'metaTitle', 'name',
        'pageLayout', 'parentId', 'path', 'position', 'productCount', 'updatedAt', 'urlKey', 'urlPath',
    ],
    'CheckoutAgreement' => [
        'checkboxText', 'content', 'contentHeight', 'extensions', 'id', 'isHtml', 'name', 'position', 'version',
    ],
    'CmsBlock' => [
        'content', 'createdAt', 'extensions', 'id', 'identifier', 'isActive', 'status', 'stores',
        'title', 'updatedAt',
    ],
    'CmsPage' => [
        'content', 'contentHeading', 'createdAt', 'extensions', 'id', 'identifier', 'isActive',
        'metaDescription', 'metaKeywords', 'metaRobots', 'pageLayout', 'sortOrder', 'status', 'stores',
        'title', 'updatedAt',
    ],
    'ConfigSetting' => [
        'comment', 'extensions', 'frontendType', 'groupLabel', 'inherited', 'isSensitive', 'label',
        'options', 'path', 'scope', 'scopeCode', 'sectionLabel', 'value',
    ],
    'ConfigurableSetup' => [
        'childProductIds', 'extensions', 'id', 'superAttributes',
    ],
    'ContactForm' => [
        'captchaChallengeUrl', 'captchaProvider', 'captchaSiteKey', 'enabled', 'extensions', 'honeypotField', 'id',
        'message', 'success',
    ],
    'Country' => [
        'availableRegions', 'extensions', 'id', 'iso2Code', 'iso3Code', 'name',
    ],
    'Coupon' => [
        'applyToShipping', 'code', 'createdAt', 'customerGroupIds', 'description', 'discountAmount',
        'discountPreview', 'discountQty', 'discountStep', 'discountType', 'expirationDate',
        'extensions', 'fromDate', 'id', 'isActive', 'isPrimary', 'isValid', 'minimumSubtotal', 'ruleId',
        'ruleName', 'simpleFreeShipping', 'sortOrder', 'stopRulesProcessing', 'timesUsed', 'toDate',
        'type', 'usageLimit', 'usagePerCustomer', 'validationMessage', 'websiteIds',
    ],
    'CreditMemo' => [
        'adjustment', 'adjustmentNegative', 'adjustmentPositive', 'baseAdjustment', 'baseCurrencyCode',
        'baseDiscountAmount', 'baseGrandTotal', 'baseShippingAmount', 'baseSubtotal', 'baseTaxAmount',
        'billingName', 'comment', 'comments', 'createdAt', 'creditmemoStatus', 'currency',
        'discountAmount', 'discountDescription', 'emailSent', 'extensions', 'grandTotal',
        'hiddenTaxAmount', 'id', 'incrementId', 'invoiceId', 'items', 'orderCurrencyCode', 'orderId',
        'orderIncrementId', 'shippingAmount', 'shippingInclTax', 'shippingTaxAmount', 'state',
        'storeId', 'subtotal', 'subtotalInclTax', 'taxAmount', 'transactionId', 'updatedAt',
    ],
    'Currency' => [
        'code', 'exchangeRate', 'extensions', 'symbol',
    ],
    'Customer' => [
        'addresses', 'createdAt', 'createdIn', 'customAttributes', 'defaultBillingAddress', 'defaultShippingAddress',
        'disableAutoGroupChange', 'dob', 'email', 'extensions', 'firstname', 'fullName', 'gender',
        'groupId', 'id', 'isActive', 'isConfirmed', 'isSubscribed', 'lastname', 'middlename', 'prefix',
        'storeId', 'suffix', 'taxvat', 'updatedAt', 'websiteId',
    ],
    'CustomerForm' => [
        'entityType', 'extensions', 'groups', 'id',
    ],
    'CustomerGroup' => [
        'code', 'customerAddressAttributeSetId', 'customerAttributeSetId', 'extensions', 'id', 'taxClassId',
        'taxClassName',
    ],
    'CustomerSegment' => [
        'allowOverlappingSequences', 'autoEmailActive', 'conditions', 'customerGroupIds', 'description',
        'extensions', 'id', 'isActive', 'lastRefreshAt', 'matchedCustomersCount', 'name', 'priority',
        'refreshMode', 'refreshStatus', 'websiteIds',
    ],
    'CustomerSegmentConditionMetadata' => [
        'extensions', 'locale', 'roots', 'scope', 'types', 'unchanged', 'version',
    ],
    'CustomerSegmentConditionValueOption' => [
        'attribute', 'extensions', 'items', 'itemsPerPage', 'page', 'totalItems', 'type',
    ],
    'CustomerSegmentCustomer' => [
        'addedAt', 'email', 'extensions', 'firstname', 'groupId', 'id', 'lastname', 'websiteId',
    ],
    'CustomersByOrdersCountReport' => [
        'extensions', 'report',
    ],
    'CustomersByOrdersTotalReport' => [
        'extensions', 'report',
    ],
    'CustomersNewAccountsReport' => [
        'extensions', 'report',
    ],
    'Dashboard' => [
        'extensions', 'period',
    ],
    'DashboardVisitors' => [
        'days', 'extensions',
    ],
    'DesignChange' => [
        'dateFrom', 'dateTo', 'design', 'extensions', 'id', 'storeId',
    ],
    'DownloadableLink' => [
        'extensions', 'id', 'isShareable', 'linkType', 'linkUrl', 'numberOfDownloads', 'price',
        'sampleType', 'sampleUrl', 'sortOrder', 'title',
    ],
    'EmailTemplate' => [
        'addedAt', 'extensions', 'id', 'modifiedAt', 'origTemplateCode', 'origTemplateVariables',
        'templateCode', 'templateSenderEmail', 'templateSenderName', 'templateStyles',
        'templateSubject', 'templateText', 'templateType',
    ],
    'GiftCard' => [
        'balance', 'code', 'createdAt', 'currencyCode', 'emailScheduledAt', 'emailSentAt', 'expiresAt',
        'extensions', 'history', 'id', 'initialBalance', 'message', 'purchaseOrderId',
        'purchaseOrderItemId', 'recipientEmail', 'recipientName', 'senderEmail', 'senderName', 'status',
        'updatedAt', 'websiteIds',
    ],
    'GlobalSearch' => [
        'extensions', 'query',
    ],
    'GroupedProductLink' => [
        'childProductId', 'childProductName', 'childProductSku', 'extensions', 'id', 'position', 'qty',
    ],
    'IndexProcess' => [
        'description', 'endedAt', 'extensions', 'id', 'indexerCode', 'mode', 'name', 'startedAt',
        'status', 'updateRequired',
    ],
    'Invoice' => [
        'baseDiscountAmount', 'baseGrandTotal', 'baseShippingAmount', 'baseSubtotal', 'baseTaxAmount',
        'billingName', 'canVoidFlag', 'comments', 'createdAt', 'currency', 'discountAmount',
        'discountDescription', 'emailSent', 'extensions', 'grandTotal', 'id', 'incrementId',
        'isUsedForRefund', 'items', 'orderId', 'orderIncrementId', 'pdfUrl', 'shippingAmount',
        'shippingInclTax', 'state', 'stateName', 'storeId', 'subtotal', 'subtotalInclTax', 'taxAmount',
        'totalQty', 'transactionId', 'updatedAt',
    ],
    'LayeredFilter' => [
        'code', 'extensions', 'label', 'multiple', 'operation', 'options', 'position', 'type',
    ],
    'Media' => [
        'dimensions', 'directive', 'extensions', 'filename', 'path', 'size', 'url',
    ],
    'NewsletterSubscription' => [
        'changeStatusAt', 'confirmationRequired', 'customerId', 'email', 'extensions', 'isSubscribed',
        'message', 'status', 'storeId', 'subscriberId',
    ],
    'NonCompliantProduct' => [
        'computedAt', 'customerGroupId', 'difference', 'extensions', 'finalPrice', 'lowestPrice', 'name', 'price',
        'productId', 'reductionStartedAt', 'referencePrice', 'sku', 'websiteId',
    ],
    'Order' => [
        'accessToken', 'accountToken', 'appliedRuleIds', 'baseCurrencyCode', 'billingAddress',
        'couponCode', 'couponRuleName', 'createdAt', 'currency',
        'customerCustomAttributeLabels', 'customerCustomAttributes', 'customerDob', 'customerEmail', 'customerFirstname', 'customerGender', 'customerGroupId', 'customerId',
        'customerIsGuest', 'customerLastname', 'customerMiddlename', 'customerNote', 'customerPrefix',
        'customerSuffix', 'customerTaxvat', 'discountDescription', 'emailSent', 'extCustomerId',
        'extOrderId', 'extensions', 'giftcardCodes', 'globalCurrencyCode', 'holdBeforeState',
        'holdBeforeStatus', 'id', 'incrementId', 'isVirtual', 'items', 'paymentMethod',
        'paymentMethodTitle', 'prices', 'quoteId', 'shipments', 'shippingAddress',
        'shippingDescription', 'shippingMethod', 'state', 'status', 'statusHistory', 'storeId',
        'storeName', 'totalItemCount', 'totalQtyOrdered', 'updatedAt', 'weight',
    ],
    'PriceHistoryEntry' => [
        'customerGroupId', 'extensions', 'finalPrice', 'id', 'minPrice', 'price', 'productId', 'recordedAt', 'websiteId',
    ],
    'PrivacyRequest' => [
        'approvedAt', 'confirmedAt', 'createdAt', 'email', 'extensions', 'id', 'processedAt', 'scheduledAt', 'status',
        'storeId', 'type',
    ],
    'Product' => [
        'additionalAttributes', 'attributeSetId', 'averageRating', 'barcode', 'bundleOptions',
        'categoryIds', 'configurableOptions', 'countryOfManufacture', 'createdAt', 'crosssellProducts',
        'currency', 'customOptions', 'description', 'discountPercent', 'downloadableLinks', 'extensions', 'finalPrice',
        'giftMessageAvailable', 'giftcardAmountCurrency', 'giftcardAmounts', 'giftcardIsMessageAllowed',
        'giftcardMaxAmount', 'giftcardMinAmount', 'giftcardType', 'groupedProducts', 'gtin',
        'hasRequiredOptions', 'id', 'imageLabel', 'imageUrl', 'isActive', 'linksPurchasedSeparately',
        'linksTitle', 'lowestPrice', 'lowestPricePeriodDays', 'mediaGallery', 'metaDescription', 'metaKeywords',
        'metaRobots', 'metaTitle', 'minimalPrice', 'mpn', 'msrp', 'msrpDisplayActualPriceType', 'msrpEnabled', 'name',
        'newsFromDate', 'newsToDate', 'optionsContainer', 'pageLayout', 'price', 'priceType',
        'priceView', 'referencePrice', 'relatedProducts', 'reviewCount', 'samplesTitle', 'shipmentType',
        'shortDescription', 'sku', 'skuType', 'smallImageLabel', 'smallImageUrl', 'specialFromDate',
        'specialPrice', 'specialToDate', 'status', 'stockItem', 'stockQty', 'stockStatus', 'taxClassId',
        'thumbnailLabel', 'thumbnailUrl', 'tierPrices', 'type', 'updatedAt', 'upsellProducts', 'urlKey',
        'urlPath', 'variants', 'visibility', 'websiteIds', 'weight', 'weightType',
    ],
    'ProductAlert' => [
        'addedAt', 'extensions', 'id', 'price', 'productId', 'type',
    ],
    'ProductCustomOption' => [
        'extensions', 'fileExtensions', 'id', 'imageSizeX', 'imageSizeY', 'maxCharacters', 'price',
        'priceType', 'required', 'sku', 'sortOrder', 'title', 'type', 'values',
    ],
    'ProductGroupPrice' => [
        'customerGroupId', 'extensions', 'id', 'price', 'websiteId',
    ],
    'ProductLink' => [
        'extensions', 'id', 'linkedProductId', 'linkedProductName', 'linkedProductSku', 'position',
    ],
    'ProductMedia' => [
        'disabled', 'extensions', 'file', 'id', 'label', 'position', 'types', 'url',
    ],
    'ProductTierPrice' => [
        'customerGroupId', 'extensions', 'id', 'price', 'qty', 'websiteId',
    ],
    'ProductsLowStockReport' => [
        'extensions', 'report',
    ],
    'ProductsOrderedReport' => [
        'extensions', 'report',
    ],
    'ProductsViewedReport' => [
        'extensions', 'report',
    ],
    'ReportAnnotation' => [
        'adminUserId', 'date', 'extensions', 'id', 'title',
    ],
    'ReportStatistic' => [
        'code', 'description', 'extensions', 'label', 'updatedAt',
    ],
    'ReportTarget' => [
        'dataset', 'extensions', 'id', 'metric', 'month', 'storeId', 'value',
    ],
    'ReportsPermission' => [
        'extensions',
    ],
    'Review' => [
        'createdAt', 'detail', 'extensions', 'id', 'nickname', 'productId', 'productName', 'rating',
        'ratings', 'status', 'stores', 'title',
    ],
    'RevocationRequest' => [
        'customerName', 'email', 'extensions', 'id', 'orderId', 'orderReference', 'processedAt',
        'processedStatus', 'reason', 'receivedAt', 'storeId', 'suppressedAt', 'suppressedReason',
        'verified',
    ],
    'SalesCouponsReport' => [
        'extensions', 'report',
    ],
    'SalesInvoicedReport' => [
        'extensions', 'report',
    ],
    'SalesOrdersReport' => [
        'extensions', 'report',
    ],
    'SalesRefundedReport' => [
        'extensions', 'report',
    ],
    'SalesShippingReport' => [
        'extensions', 'report',
    ],
    'SalesTaxReport' => [
        'extensions', 'report',
    ],
    'SavedReport' => [
        'adminUserId', 'createdAt', 'extensions', 'id', 'isPinned', 'isShared', 'name', 'request', 'updatedAt',
    ],
    'ScheduledTask' => [
        'adminUserId', 'cronExpr', 'extensions', 'id', 'instruction', 'isActive', 'lastRunAt', 'nextRunAt', 'notify',
        'title',
    ],
    'SearchTermsReport' => [
        'extensions', 'report',
    ],
    'Shipment' => [
        'comments', 'createdAt', 'emailSent', 'extensions', 'id', 'incrementId', 'items', 'orderId',
        'orderIncrementId', 'packages', 'shipmentStatus', 'shippingName', 'storeId', 'totalQty',
        'totalWeight', 'tracks', 'updatedAt',
    ],
    'SocialAuth' => [
        'cartId', 'cartItemsQty', 'cartMaskedId', 'customer', 'expiresIn', 'extensions', 'id',
        'isNewCustomer', 'profileIncomplete', 'provider', 'token', 'tokenType',
    ],
    'StockUpdate' => [
        'backorders', 'enableQtyIncrements', 'extensions', 'isInStock', 'isQtyDecimal', 'manageStock',
        'maxSaleQty', 'minQty', 'minSaleQty', 'notifyStockQty', 'previousQty', 'qty', 'qtyIncrements',
        'results', 'sku', 'success', 'useConfigBackorders', 'useConfigEnableQtyInc',
        'useConfigManageStock', 'useConfigMaxSaleQty', 'useConfigMinQty', 'useConfigMinSaleQty',
        'useConfigNotifyStockQty', 'useConfigQtyIncrements',
    ],
    'Store' => [
        'baseLinkUrl', 'baseMediaUrl', 'baseUrl', 'code', 'currency', 'extensions', 'groupId',
        'groupName', 'id', 'isActive', 'locale', 'name', 'rootCategoryId', 'success', 'websiteId',
    ],
    'StoreConfig' => [
        'allowedCountries', 'baseCurrencyCode', 'baseMediaUrl', 'baseUrl', 'cmsHomePage',
        'defaultDescription', 'defaultDisplayCurrencyCode', 'defaultTitle', 'extensions', 'id',
        'isGuestCheckoutAllowed', 'locale', 'logoAlt', 'logoUrl', 'newsletterEnabled', 'reviewsEnabled',
        'storeCode', 'storeName', 'timezone', 'weightUnit', 'wishlistEnabled',
    ],
    'TaxClass' => [
        'className', 'classType', 'extensions', 'id',
    ],
    'TaxRate' => [
        'code', 'extensions', 'id', 'rate', 'taxCountryId', 'taxPostcode', 'taxRegionId', 'titles',
        'zipFrom', 'zipIsRange', 'zipTo',
    ],
    'TaxRule' => [
        'calculateSubtotal', 'code', 'customerTaxClassIds', 'extensions', 'id', 'position', 'priority',
        'productTaxClassIds', 'taxRateIds',
    ],
    'Theme' => [
        'area', 'extensions', 'id', 'isDefault', 'package', 'theme',
    ],
    'UrlResolveResult' => [
        'extensions', 'id', 'identifier', 'redirectType', 'redirectUrl', 'type',
    ],
    'UrlRewrite' => [
        'categoryId', 'description', 'extensions', 'id', 'idPath', 'isSystem', 'options', 'productId',
        'requestPath', 'storeId', 'targetPath',
    ],
    'WidgetType' => [
        'description', 'directive', 'extensions', 'id', 'isEmailCompatible', 'name', 'parameters', 'type',
    ],
    'WishlistItem' => [
        'addedAt', 'description', 'extensions', 'id', 'inStock', 'productFinalPrice', 'productId',
        'productImageUrl', 'productName', 'productPrice', 'productSku', 'productType', 'productUrl',
        'qty',
    ],
];
