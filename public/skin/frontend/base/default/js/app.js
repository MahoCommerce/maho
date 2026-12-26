// SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
// SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
// SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
// SPDX-License-Identifier: AFL-3.0

// =============================================
// Primary Break Points
// =============================================

// medium and large are the mobile and tablet breakpoints in theme.xml, which the head block writes
var bp = {
    xsmall: 479,
    small: 599,
    medium: BREAKPOINTS.mobile,
    large: BREAKPOINTS.tablet,
    xlarge: 1199
};

// ==============================================
// Pointer abstraction
// ==============================================

/**
 * This class provides an easy and abstracted mechanism to determine the
 * best pointer behavior to use -- that is, is the user currently interacting
 * with their device in a touch manner, or using a mouse.
 *
 * Since devices may use either touch or mouse or both, there is no way to
 * know the user's preferred pointer type until they interact with the site.
 *
 * To accommodate this, this class provides a method and two events
 * to determine the user's preferred pointer type.
 *
 * - getPointer() returns the last used pointer type, or, if the user has
 *   not yet interacted with the site, falls back to a test.
 *
 * - The mouse-detected event is triggered on the window object when the user
 *   is using a mouse pointer input, or has switched from touch to mouse input.
 *   It can be observed in this manner: $j(window).on('mouse-detected', function(event) { // custom code });
 *
 * - The touch-detected event is triggered on the window object when the user
 *   is using touch pointer input, or has switched from mouse to touch input.
 *   It can be observed in this manner: $j(window).on('touch-detected', function(event) { // custom code });
 */
const PointerManager = {
    MOUSE_POINTER_TYPE: 'mouse',
    TOUCH_POINTER_TYPE: 'touch',
    POINTER_EVENT_TIMEOUT_MS: 500,
    standardTouch: false,
    touchDetectionEvent: null,
    lastTouchType: null,
    pointerTimeout: null,
    pointerEventLock: false,

    getPointerEventsSupported: function() {
        return this.standardTouch;
    },

    /**
     * If called before init(), get best guess of input pointer type
     * If called after init(), get current pointer in use.
     */
    getPointer: function() {
        // On iOS devices, always default to touch, as this.lastTouchType will intermittently return 'mouse' if
        // multiple touches are triggered in rapid succession in Safari on iOS
        if (/iPad|iPhone|iPod/.test(navigator.userAgent)) {
            return this.TOUCH_POINTER_TYPE;
        }

        if (this.lastTouchType) {
            return this.lastTouchType;
        }

        return ('ontouchstart' in window || navigator.maxTouchPoints > 0) ? this.TOUCH_POINTER_TYPE : this.MOUSE_POINTER_TYPE;
    },

    setPointerEventLock: function() {
        this.pointerEventLock = true;
    },

    clearPointerEventLock: function() {
        this.pointerEventLock = false;
    },

    setPointerEventLockTimeout: function() {
        var that = this;

        if (this.pointerTimeout) {
            clearTimeout(this.pointerTimeout);
        }

        this.setPointerEventLock();
        this.pointerTimeout = setTimeout(function() { that.clearPointerEventLock(); }, this.POINTER_EVENT_TIMEOUT_MS);
    },

    triggerMouseEvent: function(originalEvent) {
        if (this.lastTouchType == this.MOUSE_POINTER_TYPE) {
            return; //prevent duplicate events
        }

        this.lastTouchType = this.MOUSE_POINTER_TYPE;
        window.dispatchEvent(new CustomEvent('mouse-detected', { detail: originalEvent }));
    },

    triggerTouchEvent: function(originalEvent) {
        if (this.lastTouchType == this.TOUCH_POINTER_TYPE) {
            return; //prevent duplicate events
        }

        this.lastTouchType = this.TOUCH_POINTER_TYPE;
        window.dispatchEvent(new CustomEvent('touch-detected', { detail: originalEvent }));
    },

    initEnv: function() {
        this.standardTouch = 'PointerEvent' in window;
        this.touchDetectionEvent = 'pointerdown';
    },

    wirePointerDetection: function() {
        var that = this;

        window.addEventListener(this.touchDetectionEvent, function(e) {
            if (that.pointerEventLock) {
                return;
            }

            that.setPointerEventLockTimeout();

            if (e.pointerType === 'mouse') {
                that.triggerMouseEvent(e);
            } else if (e.pointerType === 'touch' || e.pointerType === 'pen') {
                that.triggerTouchEvent(e);
            }
        });
    },

    init: function() {
        this.initEnv();
        this.wirePointerDetection();
    }
};

/**
 * This class manages the main navigation and supports infinite nested
 * menus which support touch, mouse click, and hover correctly.
 *
 * The following is the expected behavior:
 *
 * - Hover with an actual mouse should expand the menu (at any level of nesting)
 * - Click with an actual mouse will follow the link, regardless of any children
 * - Touch will follow links without children, and toggle submenus of links with children
 *
 * Caveats:
 * - According to Mozilla's documentation (https://developer.mozilla.org/en-US/docs/Web/Guide/Events/Touch_events),
 *   Firefox has disabled Apple-style touch events on desktop, so desktop devices using Firefox will not support
 *   the desired touch behavior.
 */
const MenuManager = {
    // These variables are used to detect incorrect touch / mouse event order
    mouseEnterEventObserved: false,
    touchEventOrderIncorrect: false,
    cancelNextTouch: false,

    /**
     * This object manages touch scroll detection
     */
    TouchScroll: {
        /**
         * Touch which moves the screen vertically more than
         * this many pixels will be considered a scroll.
         */
        TOUCH_SCROLL_THRESHOLD: 20,

        touchStartPosition: null,

        /**
         * Note scroll position so that scroll action can be detected later.
         * Should probably be called on touchstart (or similar) event.
         */
        reset: function() {
            this.touchStartPosition = window.scrollY;
        },

        /**
         * Determines if touch was actually a scroll. Should probably be checked
         * on touchend (or similar) event.
         * @returns {boolean}
         */
        shouldCancelTouch: function() {
            if (this.touchStartPosition == null) {
                return false;
            }

            const scroll = window.scrollY - this.touchStartPosition;
            return Math.abs(scroll) > this.TOUCH_SCROLL_THRESHOLD;
        }
    },

    /**
     * Determines if small screen behavior should be used.
     *
     * @returns {boolean}
     */
    useSmallScreenBehavior: function() {
        return window.matchMedia("screen and (max-width:" + bp.medium + "px)").matches;
    },

    /**
     * Toggles a given menu item's visibility.
     * On large screens, also closes sibling and children of sibling menus.
     *
     * @param target
     */
    toggleMenuVisibility: function(target) {
        const li = target.closest('li');

        if (!this.useSmallScreenBehavior()) {
            // remove menu-active from siblings and children of siblings
            li.parentElement.querySelectorAll('li.menu-active').forEach(el => {
                if (el !== li) {
                    el.classList.remove('menu-active');
                }
            });
            // remove menu-active from children
            li.querySelectorAll('li.menu-active').forEach(el => el.classList.remove('menu-active'));
        }

        // toggle current item's active state
        li.classList.toggle('menu-active');
    },

    // --------------------------------------------
    // Initialization methods
    //

    /**
     * Initialize MenuManager and wire all required events.
     * Should only be called once.
     *
     */
    init: function() {
        this.wirePointerEvents();
    },

    /**
     * This method observes events to implement expected header navigation functionality.
     * It differentiates between mouse and touch inputs using the PointerEvent API.
     */
    wirePointerEvents: function() {
        const nav = document.getElementById('nav');
        if (!nav) return;
        const hoverTargets = nav.querySelectorAll('li');
        const pointerTargets = nav.querySelectorAll('a.has-children');

        hoverTargets.forEach(target => {
            target.addEventListener('pointerenter', (e) => {
                if (e.pointerType === 'mouse') {
                    this.mouseEnterAction(e, target);
                }
            });
            target.addEventListener('pointerleave', (e) => {
                if (e.pointerType === 'mouse') {
                    this.mouseLeaveAction(e, target);
                }
            });
        });

        pointerTargets.forEach(target => {
            target.addEventListener('click', (e) => {
                if (e.pointerType === 'mouse') {
                    this.mouseClickAction(e, target);
                } else {
                    this.touchAction(e, target);
                }
            });
        });

        window.addEventListener('touchstart', () => {
            this.TouchScroll.reset();
        });
    },

    /**
     * On large screens, show menu.
     * On small screens, do nothing.
     *
     * @param event
     * @param target
     */
    mouseEnterAction: function(event, target) {
        if (this.useSmallScreenBehavior()) {
            return; // don't do mouse enter functionality on smaller screens
        }

        target.classList.add('menu-active'); // show current menu
    },

    /**
     * On large screens, hide menu.
     * On small screens, do nothing.
     *
     * @param event
     * @param target
     */
    mouseLeaveAction: function(event, target) {
        if (this.useSmallScreenBehavior()) {
            return; // don't do mouse leave functionality on smaller screens
        }

        target.classList.remove('menu-active'); // hide all menus
    },

    /**
     * On large screens, don't interfere so that browser will follow link.
     * On small screens, toggle menu visibility.
     *
     * @param event
     * @param target
     */
    mouseClickAction: function(event, target) {
        if (this.useSmallScreenBehavior()) {
            event.preventDefault(); // don't follow link
            this.toggleMenuVisibility(target); // instead, toggle visibility
        }
    },

    /**
     * Toggle menu visibility, and prevent event default to avoid
     * undesired, duplicate, synthetic mouse events.
     *
     * @param event
     * @param target
     */
    touchAction: function(event, target) {
        if (this.TouchScroll.shouldCancelTouch()) {
            return; // Touch was a scroll -- don't do anything else
        }
        this.toggleMenuVisibility(target);
        event.preventDefault();
    }
};

// ==============================================
// Init
// ==============================================

document.addEventListener('DOMContentLoaded', () => {
    PointerManager.init();
    // ==============================================
    // Shared Vars
    // ==============================================

    // Document
    const w = window;
    const d = document;
    const body = document.body;

    const maxWidthLargeMediaQuery = window.matchMedia('(max-width: ' + bp.large + 'px)');
    const maxWidthMediumMediaQuery = window.matchMedia('(max-width: ' + bp.medium + 'px)');

    /* Wishlist Toggle Class */
    document.querySelectorAll('.change').forEach(element => {
        element.addEventListener('click', function(e) {
            this.classList.toggle('active');
            e.stopPropagation();
        });
    });

    document.addEventListener('click', function(e) {
        if (!e.target.classList.contains('change')) {
            document.querySelectorAll('.change.active').forEach(element => {
                element.classList.remove('active');
            });
        }
    });

    // Skip Links
    const skipLinks = document.querySelector('.skip-links');
    if (skipLinks) {
        skipLinks.addEventListener('click', (e) => {
            const skipLink = e.target.closest('.skip-link');
            if (!skipLink) return;

            const target = skipLink.getAttribute('data-target-element');
            if (!target) return;
            const elem = document.getElementById(target);
            if (!elem) return;

            e.preventDefault();

            const isSkipContentOpen = elem.classList.contains('skip-active');
            document.querySelectorAll('.skip-active').forEach(el => el.classList.remove('skip-active'));

            if (!isSkipContentOpen) {
                skipLink.classList.add('skip-active');
                elem.classList.add('skip-active');
            }

            if (target === '#header-search') {
                const searchInput = document.getElementById('search');
                if (searchInput) {
                    searchInput.focus();
                }
            }
        });
    }

    // ==============================================
    // Header Menus
    // ==============================================

    if (document.getElementById('header-nav')) {
        MenuManager.init();

        // Prevent sub menus from spilling out of the window.
        function preventMenuSpill() {
            const windowWidth = window.innerWidth;
            document.querySelectorAll('ul.level0').forEach(ul => {
                // Show it long enough to get info, then hide it.
                ul.classList.add('position-test');
                ul.classList.remove('spill');

                const width = ul.offsetWidth;
                const offset = ul.getBoundingClientRect().left;

                ul.classList.remove('position-test');

                // Add the spill class if it will spill off the page.
                if ((offset + width) > windowWidth) {
                    ul.classList.add('spill');
                }
            });
        }
        preventMenuSpill();
        window.addEventListener('delayed-resize', preventMenuSpill);
    }

    // ==============================================
    // Menu State
    // ==============================================

    if (document.querySelector('.page-header')) {
        const resetMenuState = (mq) => {
            document.querySelectorAll('.menu-active').forEach(el => el.classList.remove('menu-active'));
            document.querySelectorAll('.sub-menu-active').forEach(el => el.classList.remove('sub-menu-active'));
            document.querySelectorAll('.skip-active').forEach(el => el.classList.remove('skip-active'));

            // A layout update or a theme can remove the mini-cart or its containers
            const minicart = document.getElementById('header-cart');
            if (!minicart) return;
            if (mq.matches) {
                document.getElementById('minicart-container-mobile')?.appendChild(minicart);
            } else {
                document.querySelector('.skip-cart')?.after(minicart);
            }
        };

        maxWidthMediumMediaQuery.addEventListener('change', resetMenuState);
        resetMenuState(maxWidthMediumMediaQuery);
    }

    // ==============================================
    // UI Pattern - Media Switcher
    // ==============================================

    // Used to swap primary product photo from thumbnails.
    const mediaListLinks = document.querySelectorAll('.media-list a');
    const mediaPrimaryImage = document.querySelector('.primary-image img');
    if (mediaListLinks.length) {
        mediaListLinks.forEach(link => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                mediaPrimaryImage.src = link.href;
            });
        });
    }


    // ==============================================
    // Offcanvas - Data-attribute driven, supports both left and right positioning
    // ==============================================

    function initOffcanvas() {
        const offcanvas = document.getElementById('offcanvas');
        if (!offcanvas) return;

        const mobileMediaQuery = window.matchMedia(`(max-width: ${bp.medium}px)`);
        const movedElements = new Map(); // Store moved elements with their original parents

        function setOffcanvasTitle(title) {
            const titleElement = offcanvas.querySelector('.offcanvas-title');
            if (titleElement) titleElement.textContent = title || '';
        }

        function setOffcanvasPosition(position) {
            if (position === 'right') {
                offcanvas.classList.add('offcanvas-right');
            } else {
                offcanvas.classList.remove('offcanvas-right');
            }
        }

        function moveToOffcanvas(targetSelector) {
            const offcanvasContent = offcanvas.querySelector('.offcanvas-content');
            if (!offcanvasContent) return;

            // Clear any existing content
            offcanvasContent.innerHTML = '';

            // Find target element(s)
            const targets = document.querySelectorAll(targetSelector);
            targets.forEach(target => {
                if (target && target.parentNode !== offcanvasContent) {
                    // Store original parent for restoration
                    movedElements.set(target, target.parentNode);
                    offcanvasContent.appendChild(target);
                }
            });
        }

        function restoreElements() {
            movedElements.forEach((originalParent, element) => {
                if (originalParent && element) {
                    originalParent.appendChild(element);
                }
            });
            movedElements.clear();
        }

        function openOffcanvas() {
            offcanvas.style.transition = 'none';
            offcanvas.offsetHeight;
            offcanvas.style.transition = '';
            offcanvas.showModal();
        }

        function closeOffcanvas() {
            offcanvas.close();
        }

        // Handle trigger clicks
        document.addEventListener('click', function(e) {
            const trigger = e.target.closest('.offcanvas-trigger');
            if (!trigger) return;

            e.preventDefault();

            const targetSelector = trigger.getAttribute('data-offcanvas-target');
            const title = trigger.getAttribute('data-offcanvas-title') || trigger.textContent.trim();
            const position = trigger.getAttribute('data-offcanvas-position') || 'left';
            const allowDesktop = trigger.getAttribute('data-offcanvas-desktop') === 'true';

            if (!allowDesktop && !mobileMediaQuery.matches) return;
            if (!targetSelector) return;

            // Store trigger on offcanvas element for other event handlers
            offcanvas.currentTrigger = trigger;

            setOffcanvasTitle(title);
            setOffcanvasPosition(position);
            moveToOffcanvas(targetSelector);
            openOffcanvas();
        });

        // Handle close button
        offcanvas.querySelector('.offcanvas-close')?.addEventListener('click', closeOffcanvas);

        // Handle backdrop click
        offcanvas.addEventListener('click', function(e) {
            if (e.target === offcanvas) {
                closeOffcanvas();
            }
        });

        // Handle dialog close (ESC key or programmatic close)
        offcanvas.addEventListener('close', function() {
            restoreElements();
            offcanvas.currentTrigger = null;
        });

        // Handle window resize
        mobileMediaQuery.addEventListener('change', (mq) => {
            if (!mq.matches) {
                // Desktop: close offcanvas unless current trigger allows desktop
                const allowDesktop = offcanvas.currentTrigger && offcanvas.currentTrigger.getAttribute('data-offcanvas-desktop') === 'true';
                if (!allowDesktop) {
                    closeOffcanvas();
                }
            }
        });
    }
    initOffcanvas();

    // ==============================================
    // 3 column layout
    // ==============================================

    // Up to the tablet breakpoint, move the right column into the left column
    if (document.querySelector('.main-container.col3-layout')) {
        const reposition3rdColumn = (mq) => {
            const rightColumn = document.querySelector('.col-right');
            if (mq.matches) {
                const colWrapper = document.querySelector('.col-wrapper');
                colWrapper.appendChild(rightColumn);
            } else {
                const main = document.querySelector('.main');
                main.appendChild(rightColumn);
            }
        };

        maxWidthLargeMediaQuery.addEventListener('change', reposition3rdColumn);
        reposition3rdColumn(maxWidthLargeMediaQuery);
    }

    // ==============================================
    // Gift Registry Styles
    // ==============================================

    if (document.querySelector('.a-left')) {
        const repositionGiftRegistry = (mq) => {
            if (mq.matches) {
                document.querySelectorAll('.gift-info').forEach(giftInfo => {
                    const textarea = giftInfo.nextElementSibling.querySelector('textarea');
                    if (textarea) {
                        giftInfo.appendChild(textarea);
                    }
                });
            } else {
                document.querySelectorAll('.left-note').forEach(leftNote => {
                    const textarea = leftNote.previousElementSibling.querySelector('textarea');
                    if (textarea) {
                        leftNote.appendChild(textarea);
                    }
                });
            }
        };
        maxWidthLargeMediaQuery.addEventListener('change', repositionGiftRegistry);
        repositionGiftRegistry(maxWidthLargeMediaQuery);
    }

    // ==============================================
    // Generic, efficient window resize handler
    // ==============================================

    // Using setTimeout since Web-Kit and some other browsers call the resize function constantly upon window resizing.
    let resizeTimer;
    window.addEventListener('resize', (e) => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
            // Create and dispatch a custom event
            const event = new CustomEvent('delayed-resize', { detail: e });
            window.dispatchEvent(event);
        }, 250);
    });
});

var ProductMediaManager = {
    overlay: null,
    handlers: {},

    // The image set that the grid and the phone carousel show (see _components.css):
    // #image-main, unless an #image-N is the main image, then each #image-N. A selected swatch
    // image takes the cell of the main image
    getGalleryImages: () => {
        const images = [...document.querySelectorAll('.product-image-gallery .gallery-image')];
        // A theme copy of the old media.phtml writes no data-gallery-layout and no data-main
        if (!document.querySelector('[data-gallery-layout]')) {
            return images.length > 1 ? images.slice(1) : images;
        }
        const own = images.filter(img => /^image-\d+$/.test(img.id));
        const main = own.find(img => 'main' in img.dataset) ?? images.find(img => img.id === 'image-main');
        const set = main?.id === 'image-main' ? [main, ...own] : own;
        const swatch = images.find(img => !img.id && img.classList.contains('visible'));
        return swatch ? set.map(img => img === main ? swatch : img) : set;
    },

    openFullscreen: function(startIndex = 0) {
        const images = this.getGalleryImages();
        if (!images.length) return;

        document.body.insertAdjacentHTML('beforeend', `
            <div class="fullscreen-gallery" role="dialog" aria-modal="true">
                <button class="fg-close" aria-label="Close">&times;</button>
                <div class="fg-scroll">
                    ${images.map(() => `<div class="fg-slide"><img draggable="false"></div>`).join('')}
                </div>
            </div>
        `);

        this.overlay = document.body.lastElementChild;
        const container = this.overlay.querySelector('.fg-scroll');
        container.querySelectorAll('img').forEach((imgEl, i) => {
            imgEl.src = images[i].dataset.zoomImage || images[i].src;
            imgEl.alt = images[i].alt;
        });
        document.body.style.overflow = 'hidden';

        requestAnimationFrame(() => container.scrollLeft = startIndex * container.firstElementChild.offsetWidth);
        this.wireEvents(container);
    },

    closeFullscreen: function() {
        const self = ProductMediaManager;
        if (!self.overlay) return;
        ['keydown', 'mouseup', 'mousemove'].forEach(e => document.removeEventListener(e, self.handlers[e]));
        self.overlay.remove();
        self.overlay = null;
        document.body.style.overflow = '';
    },

    wireEvents: function(container) {
        const self = this;
        let dragging = false, dragged = false, startX = 0, scrollStart = 0;

        self.overlay.querySelector('.fg-close').addEventListener('click', self.closeFullscreen);
        self.overlay.addEventListener('click', e => {
            if (dragged) { dragged = false; return; }
            if (e.target.closest('.fg-slide') || e.target === container) self.closeFullscreen();
        });

        self.handlers.keydown = e => e.key === 'Escape' && self.closeFullscreen();
        document.addEventListener('keydown', self.handlers.keydown);

        container.addEventListener('mousedown', e => {
            dragging = true; dragged = false;
            container.classList.add('dragging');
            startX = e.clientX; scrollStart = container.scrollLeft;
        });

        self.handlers.mouseup = e => {
            if (!dragging) return;
            dragging = false;
            const dx = e.clientX - startX, w = container.firstElementChild.offsetWidth;
            const curr = Math.round(scrollStart / w), max = container.children.length - 1;
            const target = Math.max(0, Math.min(curr + (dx < -50 ? 1 : dx > 50 ? -1 : 0), max));
            container.scrollTo({ left: target * w, behavior: 'smooth' });
            container.addEventListener('scrollend', () => container.classList.remove('dragging'), { once: true });
        };
        document.addEventListener('mouseup', self.handlers.mouseup);

        self.handlers.mousemove = e => {
            if (!dragging) return;
            const dx = e.clientX - startX;
            if (Math.abs(dx) > 5) dragged = true;
            container.scrollLeft = scrollStart - dx;
        };
        document.addEventListener('mousemove', self.handlers.mousemove);
    },

    swapImage: function(target) {
        const gallery = document.querySelector('.product-image-gallery');
        const current = gallery?.querySelector('.gallery-image.visible');
        if (!gallery) return;

        // Cancel a swatch image that is still loading, so it cannot replace this image
        if (window.ConfigurableMediaImages) ConfigurableMediaImages.swapGeneration++;

        if (target === current) {
            gallery.classList.remove('loading');
            return;
        }

        target.removeAttribute('loading');

        const generation = window.ConfigurableMediaImages?.swapGeneration;
        const doSwap = () => {
            if (generation !== window.ConfigurableMediaImages?.swapGeneration) return;
            gallery.classList.remove('loading');
            if (current) current.classList.remove('visible');
            target.classList.add('gallery-image', 'visible');
        };

        if (target.complete && target.naturalWidth > 0) {
            doSwap();
        } else {
            gallery.classList.add('loading');
            target.addEventListener('load', doSwap, { once: true });
            target.addEventListener('error', doSwap, { once: true });
        }
    },

    preloadImage: function(target) {
        if (target && !target.complete) {
            target.removeAttribute('loading');
        }
    },

    capHeight: function() {
        const g = document.querySelector('.product-image-gallery');
        const t = document.querySelector('.more-views');
        if (!g) return;
        g.style.maxHeight = Math.max(200, window.innerHeight - g.getBoundingClientRect().top - (t ? t.offsetHeight : 0) - 20) + 'px';
    },

    // The phone carousel shows "2 / 5"; the CSS hides the counter on a desktop
    initCounter: function(gallery) {
        const counter = document.createElement('span');
        counter.className = 'gallery-counter';
        counter.setAttribute('aria-hidden', 'true');
        gallery.after(counter);

        const update = () => {
            const total = this.getGalleryImages().length;
            const current = Math.round(gallery.scrollLeft / (gallery.clientWidth || 1)) + 1;
            counter.hidden = total < 2;
            counter.textContent = `${Math.min(current, total)} / ${total}`;
        };
        update();
        gallery.addEventListener('scroll', update, { passive: true });
        new MutationObserver(update).observe(gallery, { childList: true, subtree: true, attributeFilter: ['class'] });
    },

    // The thumbnail of the visible image carries aria-current. The template marks the thumbnail
    // of #image-main, and a swatch image has no thumbnail
    initSelectedThumb: function(gallery) {
        const links = [...document.querySelectorAll('.product-image-thumbs .thumb-link')];
        const update = () => {
            const visible = gallery.querySelector('.gallery-image.visible');
            if (!links.length || visible?.id === 'image-main') return;
            const index = visible?.id.match(/^image-(\d+)$/)?.[1];
            links.forEach(link => link.dataset.imageIndex === index
                ? link.setAttribute('aria-current', 'true')
                : link.removeAttribute('aria-current'));
        };
        new MutationObserver(update).observe(gallery, { subtree: true, attributeFilter: ['class'] });
    },

    init: function() {
        const gallery = document.querySelector('.product-image-gallery');
        if (!gallery) return;

        this.capHeight();
        window.addEventListener('resize', () => this.capHeight());

        // A click outside an image opens the visible image
        gallery.addEventListener('click', e => {
            let target = e.target.closest('.gallery-image') ?? gallery.querySelector('.gallery-image.visible');
            if (target?.id === 'image-main') {
                target = gallery.querySelector('[data-main]') ?? target;
            }
            const index = this.getGalleryImages().indexOf(target);
            ProductMediaManager.openFullscreen(Math.max(0, index));
        });

        if (gallery.closest('[data-gallery-phone="carousel"]')) {
            this.initCounter(gallery);
        }
        this.initSelectedThumb(gallery);

        document.querySelectorAll('.product-image-thumbs .thumb-link').forEach(link => {
            link.addEventListener('click', e => {
                e.preventDefault();
                ProductMediaManager.swapImage(document.querySelector('#image-' + link.dataset.imageIndex));
            });
            link.addEventListener('mouseenter', () => {
                ProductMediaManager.preloadImage(document.querySelector('#image-' + link.dataset.imageIndex));
            });
        });

        document.dispatchEvent(new CustomEvent('product-media-loaded', { detail: this }));
    }
};

document.addEventListener('DOMContentLoaded', () => ProductMediaManager.init());

// Slideshow management
document.addEventListener('DOMContentLoaded', () => {
    for (const slideshowContainer of document.querySelectorAll('.slideshow')) {
        const slideshow = slideshowContainer.querySelector('ul');
        const slides = slideshow.querySelectorAll('li');

        const dotsContainer = document.createElement('div');
        dotsContainer.className = 'slideshow-dots';
        slides.forEach((_, index) => {
            const dot = document.createElement('span');
            dot.className = 'dot';
            dot.addEventListener('click', () => slideshowContainer.scrollLeft = index * slides[0].offsetWidth);
            dotsContainer.appendChild(dot);
        });
        slideshowContainer.insertAdjacentElement('afterend', dotsContainer);

        const updateDots = () => {
            const index = Math.round(slideshowContainer.scrollLeft / slides[0].offsetWidth);
            dotsContainer.querySelectorAll('.dot').forEach((dot, i) => dot.classList.toggle('active', i === index));
        };
        slideshowContainer.addEventListener('scroll', updateDots);
        updateDots();
    }
});

// Footer accordion: below the nav breakpoint the footer link columns collapse
// and their titles become toggles (see the matching CSS in the maho theme)
document.addEventListener('DOMContentLoaded', () => {
    const columns = document.querySelectorAll('.footer .links');
    if (!columns.length) return;

    const mobileMediaQuery = window.matchMedia(`(max-width: ${bp.medium}px)`);

    const applyMode = () => {
        columns.forEach(column => {
            const title = column.querySelector('.block-title');
            if (!title) return;
            if (mobileMediaQuery.matches) {
                title.setAttribute('role', 'button');
                title.tabIndex = 0;
                title.setAttribute('aria-expanded', column.classList.contains('open'));
            } else {
                title.removeAttribute('role');
                title.removeAttribute('tabindex');
                title.removeAttribute('aria-expanded');
                column.classList.remove('open');
            }
        });
    };

    columns.forEach(column => {
        const title = column.querySelector('.block-title');
        if (!title) return;
        const toggle = () => {
            if (!mobileMediaQuery.matches) return;
            const open = column.classList.toggle('open');
            title.setAttribute('aria-expanded', open);
        };
        title.addEventListener('click', toggle);
        title.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                toggle();
            }
        });
    });

    mobileMediaQuery.addEventListener('change', applyMode);
    applyMode();
});

/**
 * Tab groups authored in the WYSIWYG editor
 *
 * A group is saved as <details> items inside a wrapper, so it works as an accordion on its
 * own. The browser cannot lay those out as tabs (display:contents on <details> drops the
 * open/closed behaviour), so the tab strip is built here, and a group with no JS stays a
 * usable accordion.
 */
function initTabGroups(root = document) {
    for (const group of root.querySelectorAll('[data-type="maho-accordion"][data-style="tabs"]:not([data-tabs])')) {
        const items = [...group.querySelectorAll(':scope > details')];
        if (items.length === 0) {
            continue;
        }

        initTabGroups.counter ??= 0;
        const groupId = `maho-tabs-${++initTabGroups.counter}`;

        const strip = document.createElement('div');
        strip.className = 'maho-tabs-strip';
        strip.setAttribute('role', 'tablist');

        const select = (index, focus = false) => {
            items.forEach((details, i) => details.open = i === index);
            for (const [i, tab] of tabs.entries()) {
                tab.setAttribute('aria-selected', String(i === index));
                tab.tabIndex = i === index ? 0 : -1;
            }
            if (focus) {
                tabs[index].focus();
            }
        };

        const tabs = items.map((details, index) => {
            const panel = details.querySelector(':scope > [data-type="detailsContent"]');
            const tab = document.createElement('button');

            tab.type = 'button';
            tab.id = `${groupId}-tab-${index}`;
            tab.setAttribute('role', 'tab');
            tab.textContent = details.querySelector(':scope > summary')?.textContent.trim() || `${index + 1}`;

            if (panel) {
                panel.id = `${groupId}-panel-${index}`;
                panel.setAttribute('role', 'tabpanel');
                panel.setAttribute('aria-labelledby', tab.id);
                tab.setAttribute('aria-controls', panel.id);
            }

            tab.addEventListener('click', () => select(index));
            tab.addEventListener('keydown', (event) => {
                const offset = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
                if (offset) {
                    select((index + offset + items.length) % items.length, true);
                } else if (event.key === 'Home') {
                    select(0, true);
                } else if (event.key === 'End') {
                    select(items.length - 1, true);
                } else {
                    return;
                }
                event.preventDefault();
            });

            strip.append(tab);
            return tab;
        });

        group.prepend(strip);
        group.dataset.tabs = '';
        select(Math.max(items.findIndex((details) => details.open), 0));
    }
}

document.addEventListener('DOMContentLoaded', () => initTabGroups());

/**
 * Product carousels: the arrows scroll the track by its visible width, and
 * each arrow hides at its end of the track
 */
function initProductCarousels(root = document) {
    for (const carousel of root.querySelectorAll('.products-carousel')) {
        const track = carousel.querySelector('.products-grid--carousel');
        const prev = carousel.querySelector('.products-carousel-prev');
        const next = carousel.querySelector('.products-carousel-next');
        if (!track || !prev || !next) {
            continue;
        }

        const update = () => {
            prev.disabled = track.scrollLeft <= 1;
            next.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 1;
        };

        prev.addEventListener('click', () => track.scrollBy({ left: -track.clientWidth, behavior: 'smooth' }));
        next.addEventListener('click', () => track.scrollBy({ left: track.clientWidth, behavior: 'smooth' }));
        track.addEventListener('scroll', update, { passive: true });
        new ResizeObserver(update).observe(track);
        update();
    }
}

document.addEventListener('DOMContentLoaded', () => initProductCarousels());

/**
 * Cart: a qty change submits the row's own update button, so the per-row
 * button is hidden and the footer button stays as the no-JS fallback. The
 * html.js mark is set before the body renders, so the button never flashes
 */
document.documentElement.classList.add('js');

function initCartQtyAutoUpdate(root = document) {
    const table = root.querySelector('#shopping-cart-table');
    if (!table) {
        return;
    }

    for (const qty of table.querySelectorAll('tbody input.qty')) {
        qty.addEventListener('change', () => {
            const button = qty.closest('tr')?.querySelector('[data-cart-item-update]');
            if (button && qty.form) {
                qty.form.requestSubmit(button);
            }
        });
    }
}

document.addEventListener('DOMContentLoaded', () => initCartQtyAutoUpdate());
