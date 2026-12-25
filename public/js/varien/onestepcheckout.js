// SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
// SPDX-License-Identifier: AFL-3.0

/**
 * Mock Accordion class for one-step checkout
 * The existing checkout templates expect an accordion, but we don't use one
 */
class OneStepAccordion {
    constructor() {
        this.sections = [];
    }

    openSection(sectionId) {
        // In one-step, all sections are always visible - no-op
    }

    closeSection(sectionId) {
        // In one-step, all sections are always visible - no-op
    }
}

/**
 * One-Step Checkout Controller
 * Works alongside the existing Billing, Shipping, ShippingMethod, Payment, Review classes
 */
class OneStepCheckout {
    constructor(config) {
        this.config = config;
        this.urls = {
            progress: config.progress,
            review: config.review,
            saveBilling: config.saveBilling,
            saveShipping: config.saveShipping,
            saveShippingMethod: config.saveShippingMethod,
            savePayment: config.savePayment,
            saveOrder: config.saveOrder,
            successUrl: config.successUrl,
            failure: config.failure,
            estimateBilling: config.estimateBilling,
            applyCoupon: config.applyCoupon
        };
        this.formKey = config.formKey;
        this.isVirtual = config.isVirtual;
        this.isLoggedIn = config.isLoggedIn;
        this.currentStep = 'billing';
        this.loadWaiting = false;

        // Create mock accordion for compatibility
        this.accordion = new OneStepAccordion();

        // Make this instance available globally as 'checkout' for compatibility
        window.checkout = this;
        window.accordion = this.accordion;

        this.billingForm = null;
        this.shippingForm = null;
        this.shippingMethodForm = null;
        this.paymentForm = null;

        // Queue for serializing checkout requests to prevent race conditions
        this.requestQueue = Promise.resolve();

        // True from a save of an address until the page loads the payment methods again
        this.paymentMethodsOutdated = false;

        this.init();
    }

    init() {
        // Wait for DOM to be ready
        document.addEventListener('DOMContentLoaded', () => {
            this.initForms();
            this.initBillingShippingToggle();
            this.initAutoSave();
            this.initPlaceholders();
            this.loadReview();
            // Check if billing form is pre-filled and load shipping methods
            // Use setTimeout to allow dynamic region dropdowns to populate
            setTimeout(() => this.checkPrefilledBilling(), 100);
        });
    }

    /**
     * Check if billing form has pre-filled data and trigger shipping method load.
     * Payment methods are loaded automatically via autoSelectSingleShippingMethod()
     * when saveBilling() populates the shipping methods and one is pre-checked.
     */
    checkPrefilledBilling() {
        if (!this.billingForm) return;

        if (this.isVirtual || this.hasMinimumAddressData('billing')) {
            this.saveBilling();
        }

        // saveBilling only posts the billing payload. For a separate shipping
        // address, seed the shipping side too so rates load on initial render
        // instead of waiting for the customer to touch it. saveShippingEstimate
        // self-guards on use_for_shipping and minimum address data.
        this.saveShippingEstimate();
    }

    initPlaceholders() {
        // Hide shipping method placeholder if methods already loaded
        const shippingMethodLoad = document.getElementById('checkout-shipping-method-load');
        const shippingPlaceholder = document.getElementById('shipping-method-placeholder');
        if (shippingMethodLoad && shippingPlaceholder && shippingMethodLoad.children.length > 0) {
            shippingPlaceholder.style.display = 'none';
        }

        // Hide payment method placeholder if methods already loaded (not showing "No Payment Methods")
        const paymentForm = document.getElementById('co-payment-form');
        const paymentPlaceholder = document.getElementById('payment-method-placeholder');
        if (paymentForm && paymentPlaceholder) {
            const hasPaymentMethods = paymentForm.querySelector('input[name="payment[method]"]');
            if (hasPaymentMethods) {
                paymentPlaceholder.style.display = 'none';
            }
        }
    }

    initForms() {
        this.billingForm = document.getElementById('co-billing-form');
        this.shippingForm = document.getElementById('co-shipping-form');
        this.shippingMethodForm = document.getElementById('co-shipping-method-form');
        this.paymentForm = document.getElementById('co-payment-form');
    }

    initBillingShippingToggle() {
        // Handle "Ship to this address" / "Ship to different address" toggle
        const useForShippingYes = document.getElementById('billing:use_for_shipping_yes');
        const useForShippingNo = document.getElementById('billing:use_for_shipping_no');
        const shippingSection = document.getElementById('onestep-shipping');

        if (!shippingSection) return; // Virtual product, no shipping

        const toggleShipping = () => {
            if (useForShippingNo && useForShippingNo.checked) {
                shippingSection.style.display = 'block';
            } else {
                shippingSection.style.display = 'none';
            }
        };

        if (useForShippingYes) {
            useForShippingYes.addEventListener('change', toggleShipping);
        }
        if (useForShippingNo) {
            useForShippingNo.addEventListener('change', toggleShipping);
        }

        // Initial state
        toggleShipping();
    }

    initAutoSave() {
        // Auto-save billing address on field change (change event only fires when value changes)
        if (this.billingForm) {
            this.billingForm.addEventListener('change', (e) => {
                if (e.target.matches('input, select, textarea')) {
                    this.debouncedSaveBilling();
                }
            });
        }

        // Auto-save shipping address on field change (when using different shipping address)
        if (this.shippingForm) {
            this.shippingForm.addEventListener('change', (e) => {
                if (e.target.matches('input, select, textarea')) {
                    this.debouncedSaveShipping();
                }
            });
        }

        // Auto-save shipping method on change
        this.initShippingMethodAutoSave();

        // Auto-save payment method on change
        this.initPaymentMethodAutoSave();
    }


    debouncedSaveBilling = this.debounce(() => {
        this.saveBilling();
    }, 500);

    debouncedSaveShipping = this.debounce(() => {
        this.saveShippingEstimate();
    }, 500);

    debounce(func, wait) {
        let timeout;
        const executedFunction = (...args) => {
            // The order saves the addresses itself, and an auto-save can reach the server after the order. The lock
            // of the forms moves the focus out of a field, which sends a change event.
            if (this.loadWaiting) return;

            clearTimeout(timeout);
            timeout = setTimeout(() => {
                timeout = null;
                this.paymentMethodsOutdated = true;
                func(...args);
            }, wait);
        };
        executedFunction.cancel = () => {
            if (timeout) this.paymentMethodsOutdated = true;
            clearTimeout(timeout);
            timeout = null;
        };
        return executedFunction;
    }

    /**
     * Check if address fields have minimum data for shipping estimation
     * @param {string} prefix - 'billing' or 'shipping'
     * @returns {boolean}
     */
    hasMinimumAddressData(prefix) {
        // Address-book selections post `<prefix>_address_id` instead of the
        // explicit address fields; the server loads the address from that id.
        const addressBook = document.getElementById(`${prefix}-address-select`);
        if (addressBook && addressBook.value) {
            return true;
        }

        const country = document.getElementById(`${prefix}:country_id`)?.value;
        const postcode = document.getElementById(`${prefix}:postcode`);
        const city = document.getElementById(`${prefix}:city`)?.value;

        // ZipUpdater removes `required-entry` for a country with an optional postcode
        const postcodeMissing = !postcode?.value && postcode?.classList.contains('required-entry');
        if (!country || !city || postcodeMissing) {
            return false;
        }

        // Only require a region when the country actually demands one.
        // RegionUpdater toggles `required-entry` on the region field per the
        // directory/general/region/state_required config: countries like DE
        // have regions in the table but are not state-required, so options
        // alone aren't a reliable signal.
        const regionSelect = document.getElementById(`${prefix}:region_id`);
        const regionText = document.getElementById(`${prefix}:region`);
        const regionRequired = regionSelect?.classList.contains('required-entry')
            || regionText?.classList.contains('required-entry');
        if (regionRequired && !(regionSelect?.value || regionText?.value)) {
            return false;
        }

        return true;
    }

    /**
     * Queue a request to serialize checkout operations.
     * Prevents race conditions and ensures requests complete in order.
     * @param {Function} requestFn - Async function that performs the request
     * @returns {Promise} Rejects when requestFn fails. The queue itself continues.
     */
    queueRequest(requestFn) {
        // Chain this request after any pending ones
        const request = this.requestQueue.then(() => requestFn());
        this.requestQueue = request.catch(() => {}); // Ignore errors to keep queue alive
        return request;
    }

    validateForms(withAddresses = true) {
        const forms = [this.shippingMethodForm];
        if (withAddresses) {
            forms.push(this.billingForm);
        }
        if (withAddresses && document.getElementById('billing:use_for_shipping_no')?.checked) {
            forms.push(this.shippingForm);
        }
        // Validate each form, so that each one shows its errors
        return forms.filter((form) => form && !new Validation(form).validate()).length === 0;
    }

    /**
     * Save the addresses and the shipping method form, with its gift message, after the requests that are already in
     * the queue.
     * An auto-save can be pending, can fail, or can miss a change, so the order does not depend on it.
     * @param {boolean} withAddresses - False when the order takes the address from PayPal
     * @returns {Promise} Rejects with the message for the customer when the order must stop.
     */
    saveForms(withAddresses = true) {
        if (withAddresses) {
            this.debouncedSaveBilling.cancel();
            this.debouncedSaveShipping.cancel();
        }

        const messages = this.config.messages;
        const saves = [];
        if (withAddresses && this.billingForm) {
            // estimateBilling copies only the address. This save gives the quote the customer fields
            // (email, date of birth, custom fields) and checks them.
            saves.push([this.urls.saveBilling, new FormData(this.billingForm), messages.saveBillingError]);
        }
        if (withAddresses && this.shippingForm && document.getElementById('billing:use_for_shipping_no')?.checked) {
            saves.push([this.urls.saveShipping, new FormData(this.shippingForm), messages.saveShippingError]);
        }
        const shippingMethod = document.querySelector('input[name="shipping_method"]:checked')?.value;
        const shippingMethodData = shippingMethod && new FormData(this.shippingMethodForm);

        return this.queueRequest(async () => {
            const save = async (url, body, errorMessage) => {
                let result;
                try {
                    result = await mahoFetch(url, { method: 'POST', body, loaderArea: false, rejectOnError: false });
                } catch {
                    throw new Error(errorMessage);
                }
                if (result.error) {
                    throw new Error([result.message || errorMessage].flat().join('\n'));
                }
                return result;
            };

            let shippingMethodsHtml = null;
            for (const [url, body, errorMessage] of saves) {
                const result = await save(url, body, errorMessage);
                if (result.update_section?.name === 'shipping-method') {
                    shippingMethodsHtml = result.update_section.html;
                }
            }

            if (shippingMethodsHtml !== null) {
                this.updateShippingMethods(shippingMethodsHtml, false);
                // The server drops the shipping method when the saved address has no rate for it
                if (document.querySelector('input[name="shipping_method"]:checked')?.value !== shippingMethod) {
                    this.autoSelectSingleShippingMethod();
                    throw new Error(messages.selectShippingMethodError);
                }
            }
            if (shippingMethod) {
                await save(this.urls.saveShippingMethod, shippingMethodData, messages.genericError);
            }
        });
    }

    saveBilling() {
        if (!this.billingForm) return;

        if (!this.isVirtual) {
            // Check if using billing address for shipping or separate shipping address
            const useForShippingYes = document.getElementById('billing:use_for_shipping_yes');
            const useForShipping = useForShippingYes ? useForShippingYes.checked : true;

            // Determine which form to check for shipping fields
            let fieldPrefix;
            if (useForShipping) {
                fieldPrefix = 'billing';
            } else {
                // Using separate shipping address - don't save billing for shipping estimate
                fieldPrefix = 'shipping';
                if (!this.shippingForm) return;
            }

            if (!this.hasMinimumAddressData(fieldPrefix)) {
                return;
            }
        }

        const formData = new FormData(this.billingForm);

        // Show loading immediately on the section that the save updates
        this.setLoading(this.isVirtual ? 'onestep-review' : 'onestep-shipping-method', true);

        this.queueRequest(async () => {
            let outdated = true;
            try {
                const result = await mahoFetch(this.urls.estimateBilling, {
                    method: 'POST',
                    body: formData,
                    loaderArea: false
                });

                if (result.update_section?.name === 'shipping-method') {
                    this.updateShippingMethods(result.update_section.html);
                } else if (result.update_section?.name === 'payment-method' && !this.loadWaiting) {
                    this.updateChangedPaymentMethods(result.update_section.html);
                    outdated = false;
                }
            } catch (error) {
                // Silently handle errors during auto-save
            } finally {
                this.paymentMethodsOutdated = outdated;
                if (!this.isVirtual) {
                    this.setLoading('onestep-shipping-method', false);
                }
            }
        });

        // Without a shipping method, no other save loads the new total
        if (this.isVirtual) {
            this.loadReview();
        }
    }

    saveShipping() {
        if (!this.shippingForm || this.isVirtual) return;

        const formData = new FormData(this.shippingForm);

        // Show review loading immediately since that's what gets updated
        this.setLoading('onestep-review', true);

        this.queueRequest(async () => {
            try {
                await mahoFetch(this.urls.saveShipping, {
                    method: 'POST',
                    body: formData,
                    loaderArea: false
                });
            } catch (error) {
                // Silently handle errors
            }
        });
        // Refresh review (will be queued after the above)
        this.loadReview();
    }

    /**
     * Save shipping address estimate when using different shipping address
     */
    saveShippingEstimate() {
        if (!this.shippingForm || this.isVirtual) return;

        // Only run if using different shipping address
        const useForShippingNo = document.getElementById('billing:use_for_shipping_no');
        if (!useForShippingNo || !useForShippingNo.checked) {
            return;
        }

        if (!this.hasMinimumAddressData('shipping')) {
            return;
        }

        const formData = new FormData(this.shippingForm);

        // Show loading immediately for better UX
        this.setLoading('onestep-shipping-method', true);

        this.queueRequest(async () => {
            try {
                const result = await mahoFetch(this.urls.saveShipping, {
                    method: 'POST',
                    body: formData,
                    loaderArea: false
                });

                if (result.update_section && result.update_section.name === 'shipping-method') {
                    this.updateShippingMethods(result.update_section.html);
                }
            } catch (error) {
                // Silently handle errors during auto-save
            } finally {
                this.paymentMethodsOutdated = true;
                this.setLoading('onestep-shipping-method', false);
            }
        });
    }

    initShippingMethodAutoSave() {
        // Listen for shipping method selection changes
        const container = document.getElementById('checkout-shipping-method-load');
        if (!container) return;

        container.addEventListener('change', (e) => {
            if (e.target.name === 'shipping_method') {
                this.saveShippingMethod();
            }
        });
    }

    saveShippingMethod() {
        const selected = document.querySelector('input[name="shipping_method"]:checked');
        if (!selected) return;

        const shippingMethodForm = document.getElementById('co-shipping-method-form');
        if (!shippingMethodForm) return;

        const formData = new FormData(shippingMethodForm);
        this.paymentMethodsOutdated = false;

        // Show loading on both sections that will be updated
        this.setLoading('onestep-payment', true);
        this.setLoading('onestep-review', true);

        this.queueRequest(async () => {
            try {
                const result = await mahoFetch(this.urls.saveShippingMethod, {
                    method: 'POST',
                    body: formData,
                    loaderArea: false
                });

                if (result.update_section && result.update_section.name === 'payment-method') {
                    this.updatePaymentMethods(result.update_section.html);
                }
            } catch (error) {
                // Silently handle errors
                this.paymentMethodsOutdated = true;
            } finally {
                this.setLoading('onestep-payment', false);
            }
        });
        // Refresh review (queued after the above, turns off review loading in its finally)
        this.loadReview();
    }

    initPaymentMethodAutoSave() {
        // Listen for payment method selection changes
        const container = document.getElementById('checkout-payment-method-load');
        if (!container) return;

        container.addEventListener('change', (e) => {
            if (e.target.name === 'payment[method]') {
                this.savePayment();
            }
        });
    }

    savePayment() {
        const paymentForm = document.getElementById('co-payment-form');
        if (!paymentForm) return;

        const selectedMethod = paymentForm.querySelector('input[name="payment[method]"]:checked');
        if (!selectedMethod) return;

        // Only send the payment method selection, not CC details.
        // Full payment data (CC number, expiration, etc.) is validated during saveOrder.
        // Sending incomplete CC fields here would trigger server-side validation errors.
        const formData = new FormData();
        formData.set('payment[method]', selectedMethod.value);
        formData.set('method_only', '1');

        // Show review loading immediately since that's what gets updated
        this.setLoading('onestep-review', true);

        this.queueRequest(async () => {
            try {
                await mahoFetch(this.urls.savePayment, {
                    method: 'POST',
                    body: formData,
                    loaderArea: false
                });
            } catch (error) {
                // Silently handle validation errors during auto-save
            }
        });
        // Refresh review (queued after the above)
        this.loadReview();
    }

    updateShippingMethods(html, autoSave = true) {
        const container = document.getElementById('checkout-shipping-method-load');
        const placeholder = document.getElementById('shipping-method-placeholder');

        if (container && html) {
            container.innerHTML = html;
            // Hide placeholder when content is loaded
            if (placeholder) {
                placeholder.style.display = 'none';
            }
            // If only one shipping method, trigger save to load payment methods
            if (autoSave) {
                this.autoSelectSingleShippingMethod();
            }
        }
    }

    /**
     * If a shipping method is already checked, trigger save to load payment methods
     */
    autoSelectSingleShippingMethod() {
        const selected = document.querySelector('input[name="shipping_method"]:checked');
        if (selected) {
            setTimeout(() => this.loadWaiting || this.saveShippingMethod(), 50);
        }
    }

    updatePaymentMethods(html) {
        const container = document.getElementById('checkout-payment-method-load');
        const placeholder = document.getElementById('payment-method-placeholder');

        if (container && html) {
            container.innerHTML = html;
            // Hide placeholder when content is loaded
            if (placeholder) {
                placeholder.style.display = 'none';
            }

            // Call payment.init() since innerHTML doesn't execute <script> tags
            // Server already marks the selected method as checked, and init() will
            // find it and call switchMethod() to show the form
            if (typeof payment !== 'undefined' && payment.init) {
                payment.init();
            }

            // If only one payment method, trigger save to update review
            this.autoSelectSinglePaymentMethod();
        }
    }

    /**
     * Show the payment methods of html only when they are not the ones of the page, so that typed card data stays
     */
    updateChangedPaymentMethods(html) {
        const codes = (root) => [...root.querySelectorAll('input[name="payment[method]"]')].map((input) => input.value).join();
        if (codes(new DOMParser().parseFromString(html, 'text/html')) !== codes(document)) {
            this.updatePaymentMethods(html);
        }
    }

    /**
     * Auto-select payment method if only one is available and trigger save
     */
    autoSelectSinglePaymentMethod() {
        const paymentMethods = document.querySelectorAll('input[name="payment[method]"]');
        if (paymentMethods.length === 1 && paymentMethods[0].checked) {
            // payment.init() already showed the form, just trigger save to update review
            setTimeout(() => this.loadWaiting || this.savePayment(), 50);
        }
    }

    /**
     * Refresh shipping methods, payment methods, and review after discount changes
     */
    refreshAfterDiscount() {
        // Save billing to recalculate totals
        this.saveBilling();

        // saveBilling already refreshes the review of a virtual cart
        if (this.isVirtual) return;

        // Then refresh payment and review (saveShippingMethod includes loadReview)
        const selectedShipping = document.querySelector('input[name="shipping_method"]:checked');
        if (selectedShipping) {
            this.saveShippingMethod();
        } else {
            // No shipping selected, just refresh review for totals
            this.loadReview();
        }
    }

    loadReview() {
        const container = document.getElementById('checkout-review-load');
        if (!container) return;

        this.queueRequest(async () => {
            try {
                this.setLoading('onestep-review', true);

                // mahoFetch returns text/html directly for non-JSON responses
                const html = await mahoFetch(this.urls.review, {
                    method: 'POST',
                    loaderArea: false
                });

                // Insert HTML and execute any inline scripts
                // This allows the Review object from opcheckout.js to be created
                if (typeof updateElementHtmlAndExecuteScripts === 'function') {
                    updateElementHtmlAndExecuteScripts(container, html);
                } else {
                    container.innerHTML = html;
                    this.executeScripts(container);
                }

                // Wrap review.save() to add billing form validation
                this.wrapReviewSave();
            } catch (error) {
                // Silently handle errors - review will load when checkout state is valid
            } finally {
                this.setLoading('onestep-review', false);
            }
        });
    }

    /**
     * Wrap review.save() to add billing/shipping form validation
     * @param {number} retries - Number of retry attempts remaining
     */
    wrapReviewSave(retries = 50) {
        // If review object doesn't exist yet, retry after a short delay
        if (typeof review === 'undefined' || !review.save) {
            if (retries > 0) {
                setTimeout(() => this.wrapReviewSave(retries - 1), 100);
            }
            return;
        }

        // Don't wrap twice
        if (review._onestepWrapped) return;
        review._onestepWrapped = true;

        const wrappedReview = review;
        const originalSave = review.save.bind(review);
        const self = this;

        review.save = function() {
            if (self.loadWaiting) return;

            // Clear previous error messages
            self.clearErrors();

            let isValid = self.validateForms();

            // Validate shipping method is selected (for non-virtual orders)
            if (!self.isVirtual) {
                const shippingMethodSelected = document.querySelector('input[name="shipping_method"]:checked');
                if (!shippingMethodSelected) {
                    alert(self.config.messages.selectShippingMethodError);
                    isValid = false;
                }
            }

            // Validate payment method is selected
            const paymentMethods = document.querySelectorAll('input[name="payment[method]"]');
            if (paymentMethods.length === 0) {
                alert(self.config.messages.noPaymentMethodsError);
                isValid = false;
            } else if (![...paymentMethods].some(method => method.checked)) {
                alert(self.config.messages.selectPaymentMethodError);
                isValid = false;
            }

            // Validate payment form (for credit card fields, etc.)
            if (self.paymentForm) {
                const paymentValidator = new Validation(self.paymentForm);
                if (!paymentValidator.validate()) {
                    isValid = false;
                }
            }

            // Validate agreements (terms and conditions)
            const agreements = document.querySelectorAll('.checkout-agreements input[type="checkbox"]');
            for (const agreement of agreements) {
                if (!agreement.checked) {
                    self.showError(self.config.messages.agreementsError, agreement);
                    isValid = false;
                }
            }

            // Only proceed if all validations passed
            if (!isValid) {
                return false;
            }

            const shownTotal = document.getElementById('checkout-review-total')?.value;
            self.setLoadWaiting('review');
            self.saveForms().then(async () => {
                // A review that loaded during the saves can hold a total that the customer did not see
                const totalField = document.getElementById('checkout-review-total');
                if (totalField && shownTotal !== undefined) {
                    totalField.value = shownTotal;
                }
                // The original save() returns at once while loadWaiting is set, and sets it itself
                self.setLoadWaiting(false);
                await originalSave();
                // A refused order can replace the review section, which creates a new review object
                self.wrapReviewSave();
                // The click stopped the auto-save that loads the payment methods of the new address
                if (self.paymentMethodsOutdated && !self.loadWaiting && !wrappedReview.isSuccess) {
                    self.isVirtual ? self.saveBilling() : self.saveShippingMethod();
                }
            }, (error) => {
                self.setLoadWaiting(false);
                alert(error.message);
            });
        };
    }

    /**
     * Execute script tags within a container (since innerHTML doesn't run them)
     */
    executeScripts(container) {
        const scripts = container.querySelectorAll('script');
        scripts.forEach(oldScript => {
            const newScript = document.createElement('script');
            if (oldScript.src) {
                newScript.src = oldScript.src;
            } else {
                newScript.textContent = oldScript.textContent;
            }
            oldScript.parentNode.replaceChild(newScript, oldScript);
        });
    }
    setLoading(sectionId, loading) {
        const section = document.getElementById(sectionId);
        if (section) {
            if (loading) {
                section.classList.add('loading');
            } else {
                section.classList.remove('loading');
            }
        }
    }

    /**
     * Compatibility method: disable/enable all form elements in a container
     */
    _disableEnableAll(element, isDisabled) {
        if (!element) return;
        element.querySelectorAll('button, input, select, textarea').forEach(el => {
            el.disabled = isDisabled;
        });
    }

    /**
     * Clear all custom error messages
     */
    clearErrors() {
        document.querySelectorAll('.onestep-checkout .validation-advice.custom-error').forEach(el => el.remove());
        document.querySelectorAll('.onestep-checkout .validation-failed.custom-error').forEach(el => el.classList.remove('validation-failed', 'custom-error'));
    }

    showError(message, element = null) {
        if (Array.isArray(message)) {
            message = message.join('<br>');
        }

        if (!element) {
            alert(message);
            return;
        }

        const errorDiv = document.createElement('div');
        errorDiv.className = 'validation-advice custom-error';
        errorDiv.innerHTML = message;

        element.classList.add('validation-failed', 'custom-error');
        const parent = element.closest('li') || element.closest('.checkbox') || element.closest('label')?.parentElement || element.parentElement;
        if (parent) {
            parent.insertAdjacentElement('afterend', errorDiv);
        }
    }

    // =============================================
    // Compatibility methods for existing checkout scripts
    // These methods are called by Billing, Shipping, etc. classes
    // =============================================

    /**
     * Called by step classes to navigate to next section
     * In one-step, we don't navigate - all sections visible
     */
    gotoSection(section, reloadProgressBlock) {
        this.currentStep = section;
        // In one-step, don't hide/show sections - just refresh data
        if (section === 'review' || section === 'payment') {
            this.loadReview();
        }
    }

    /**
     * Handle AJAX response from step save methods
     */
    setStepResponse(response) {
        if (response.error) {
            alert(response.message || response.error);
            return false;
        }

        let reviewUpdated = false;

        // Update section content if provided
        if (response.update_section) {
            const sectionName = response.update_section.name;
            const html = response.update_section.html;

            if (sectionName === 'shipping-method') {
                this.updateShippingMethods(html);
            } else if (sectionName === 'payment-method') {
                this.updatePaymentMethods(html);
            } else if (sectionName === 'review') {
                const container = document.getElementById('checkout-review-load');
                if (container) container.innerHTML = html;
                reviewUpdated = true;
            }
        }

        // Handle section navigation (gotoSection may call loadReview for review/payment)
        if (response.goto_section) {
            this.gotoSection(response.goto_section, true);
            if (response.goto_section === 'review' || response.goto_section === 'payment') {
                reviewUpdated = true;
            }
        }

        // Only refresh review if it wasn't already updated
        if (!reviewUpdated) {
            this.loadReview();
        }

        return true;
    }

    /**
     * Show/hide loading indicator for a step
     * Compatible with original Checkout.setLoadWaiting
     */
    setLoadWaiting(step, keepDisabled) {
        // Map step names to our section IDs
        const sectionMap = {
            'billing': 'onestep-billing',
            'shipping': 'onestep-shipping',
            'shipping_method': 'onestep-shipping-method',
            'payment': 'onestep-payment',
            'review': 'onestep-review'
        };

        if (step) {
            // If already loading something, clear it first
            if (this.loadWaiting) {
                this.setLoadWaiting(false);
            }

            const sectionId = sectionMap[step];
            if (sectionId) {
                this.setLoading(sectionId, true);
            }

            // Handle original checkout's buttons-container and please-wait elements
            const container = document.getElementById(`${step}-buttons-container`);
            if (container) {
                container.classList.add('disabled');
                container.style.opacity = '0.5';
                this._disableEnableAll(container, true);
            }
            const pleaseWait = document.getElementById(`${step}-please-wait`);
            if (pleaseWait) {
                pleaseWait.style.display = 'block';
            }
        } else {
            // Clear loading state
            if (this.loadWaiting) {
                const sectionId = sectionMap[this.loadWaiting];
                if (sectionId) {
                    this.setLoading(sectionId, false);
                }

                // Handle original checkout's buttons-container and please-wait elements
                const container = document.getElementById(`${this.loadWaiting}-buttons-container`);
                if (container) {
                    if (!keepDisabled) {
                        container.classList.remove('disabled');
                        container.style.opacity = '1';
                    }
                    this._disableEnableAll(container, !!keepDisabled);
                }
                const pleaseWait = document.getElementById(`${this.loadWaiting}-please-wait`);
                if (pleaseWait) {
                    pleaseWait.style.display = 'none';
                }
            }
        }

        this.loadWaiting = step;

        // The order uses the addresses and the shipping method of the click, so an edit after it must not be possible
        for (const form of [this.billingForm, this.shippingForm, this.shippingMethodForm]) {
            form?.toggleAttribute('inert', Boolean(step));
        }
    }

    /**
     * Reload the progress block (sidebar in regular checkout)
     * In one-step, we just refresh the review
     */
    reloadProgressBlock(toStep) {
        this.loadReview();
    }

    /**
     * Reload specific step content
     */
    reloadStep(step) {
        // In one-step, we typically don't need to reload individual steps
        // But we can refresh the review
        this.loadReview();
    }

    /**
     * Reload the review block
     */
    reloadReviewBlock() {
        this.loadReview();
    }

    /**
     * Mirrors Checkout.ajaxFailure() for the shared `window.checkout` global.
     */
    ajaxFailure(error) {
        alert(error);
        location.href = encodeURI(this.urls.failure);
    }

    /**
     * Get URLs object (for compatibility)
     */
    get progressUrl() { return this.urls.progress; }
    get reviewUrl() { return this.urls.review; }
    get failureUrl() { return this.urls.failure; }
}

// Make it globally available
window.OneStepCheckout = OneStepCheckout;
