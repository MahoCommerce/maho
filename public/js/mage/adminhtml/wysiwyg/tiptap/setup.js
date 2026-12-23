// SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
// SPDX-License-Identifier: AFL-3.0

import * as TiptapModules from './extensions.js';
import { blockButtons, blockDropdown } from './blocks.js';
import { MahoElementSource, openElementSource } from './element-source.js';
import { html_beautify } from '../../../../tiptap.js';

class tiptapWysiwygSetup {

    constructor() {
        this.initialize(...arguments);
    }

    initialize(htmlId, config) {
        this.id = htmlId;
        this.config = config;
        this.editor = null;
        this.wrapper = null;
        this.textarea = document.getElementById(this.id);
        this.storeId = config.store_id ?? 0;
        this.invalidContent = null;
        this.sourceMode = false;
        this.codeEditor = null;
        this.codeEditorLoad = null;
        this.notice = null;
        this.sanitizePreview = null;

        window.tiptapEditors ??= new Map();
        window.tiptapEditors.set(this.id, this);

        this.setup();

        // The field opens in the source view when the setting hides the editor, or when the
        // rich text editor cannot keep the content
        if (config.hidden || this.invalidContent !== null) {
            this.placeSource(true);
            this.showPluginButtons(true);
        } else {
            this.showRichText(false);
        }
        this.updateContentNotice();

        // Only a field that the save path sanitizes carries this url
        if (config.sanitize_preview_url) {
            this.sanitizePreview = new mahoSanitizePreview(this.id, config.sanitize_preview_url);
        }
    }

    /**
     * The variable groups of the fields named in the config, read on every call so that a template
     * loaded after the editor starts has its own variables. Null when the editor uses variable_window_url.
     */
    getVariableGroups() {
        const fields = this.config.variable_groups_fields;
        if (!Array.isArray(fields) || fields.length === 0) {
            return null;
        }
        const variables = [];
        const addGroups = (value) => {
            if (Array.isArray(value)) {
                for (const group of value) {
                    addGroups(group);
                }
            } else if (value && typeof value === 'object' && Array.isArray(value.value)) {
                variables.push(value);
            }
        };
        for (const id of fields) {
            try {
                addGroups(JSON.parse(document.getElementById(id)?.value ?? 'null'));
            } catch (error) {
                console.error(`Failed to parse ${id}:`, error);
            }
        }
        return variables;
    }

    bindEventListeners() {
        this.syncHandler = () => {
            if (this.isTiptapActive()) {
                this.syncWysiwygToPlain();
            }
        }
        this.syncHandlerDebounced = debounce(this.syncHandler, 200);

        window.varienGlobalEvents?.attachEventHandler('formValidate', this.syncHandler.bind(this));
        window.varienGlobalEvents?.attachEventHandler('formSubmit', this.syncHandler.bind(this));

        const formEl = this.textarea.closest('form');
        formEl?.addEventListener('formdata', this.syncHandler.bind(this));
        formEl?.addEventListener('submit', this.syncHandler.bind(this));
    }

    unbindEventListeners() {
        window.varienGlobalEvents?.removeEventHandler('formValidate', this.syncHandler.bind(this));
        window.varienGlobalEvents?.removeEventHandler('formSubmit', this.syncHandler.bind(this));

        const formEl = this.textarea.closest('form');
        formEl?.removeEventListener('formdata', this.syncHandler.bind(this));
        formEl?.removeEventListener('submit', this.syncHandler.bind(this));
    }

    convertFromPlain(content) {
        // Find all directives, then search backwards for an angle bracket followed by a letter
        // If found, we are in an attribute. Then:
        //
        // Escape directives contained in attributes since this is not valid HTML. For example:
        // <a href="mailto:{{config path="trans_email/ident_sales/email"}}"> into
        // <a href="mailto:{{config path=&quot;trans_email/ident_sales/email&quot;}}">
        //
        // Convert all other directives into MahoWidget nodes since tiptap cannot recognize text nodes. For example:
        // {{widget type="cms/some_type"}} into
        // <span data-type="widget" data-directive="{{widget type=&quot;cms/some_type&quot;}}"></span>

        content = content.replace(/{{(.*?)}}/gi, (match, directive, offset, string) => {
            const escapedDirective = escapeHtml('{{' + directive.trim() + '}}', true);

            let inAttribute = false;
            while (offset-- > 0) {
                const char = string[offset];
                if (char === '<' && string[offset + 1].match(/[a-z]/i)) {
                    inAttribute = true;
                    break;
                }
                if (['\n', '\r', '<', '>'].includes(char)) {
                    break;
                }
            }
            if (inAttribute) {
                return escapedDirective;
            }
            return `<span data-type="maho-widget" data-directive="${escapedDirective}"></span>`;
        });

        // Convert any <span> widget into <div> if they only have other <div> parents
        const blockTags = ['DIV'];
        // The parser makes a separate document, so an id such as "location" cannot clobber the admin page.
        // The save keeps the SVG animation elements, so the editor keeps them too.
        const doc = new DOMParser().parseFromString(xssFilter(content, { SANITIZE_DOM: false, ADD_TAGS: ['animate', 'set'] }), 'text/html');

        for (const widget of doc.body.querySelectorAll('span[data-type=maho-widget]')) {
            let ref = widget.parentElement;
            while (blockTags.includes(ref.tagName)) {
                ref = ref.parentElement;
            }
            if (ref.tagName !== 'BODY') {
                continue;
            }
            const newWidget = document.createElement('div');
            newWidget.dataset.type = widget.dataset.type;
            newWidget.dataset.directive = widget.dataset.directive;
            newWidget.innerHTML = widget.innerHTML;
            widget.replaceWith(newWidget);
        }

        return doc.body.innerHTML;
    }

    convertToPlain(content) {
        return tiptapWysiwygSetup.toPlainHtml(content);
    }

    static toPlainHtml(content) {
        // ProseMirror's schema requires the cursor to live inside a block node, so
        // editor.getHTML() emits a trailing empty <p></p> that's just "where the
        // cursor is parked" — not content. Strip a single trailing empty paragraph
        // so it doesn't leak into saved content. User-authored blank lines (a
        // second Enter beyond the cursor's home paragraph) survive.
        const doc = new DOMParser().parseFromString(content, 'text/html');
        TiptapModules.restoreIds(doc.body);
        if (doc.body.lastElementChild?.tagName === 'P'
            && doc.body.lastElementChild.innerHTML.trim() === '') {
            doc.body.lastElementChild.remove();
        }
        content = doc.body.innerHTML;

        // TipTap generates minified HTML, so when switching to the plain editor beautify it
        content = html_beautify(content, { indent_size: 4 });

        // Extract directives from MahoWidget nodes
        content = content.replace(/<(div|span) data-type="maho-widget" data-directive="(.*?)"><\/\1>/gi, (match, tagName, directive) => {
            return directive;
        });

        // Unescape all directives both in attributes and as text nodes
        content = content.replace(/{{(.*?)}}/gi, (match, directive) => {
            return unescapeHtml('{{' + directive.trim() + '}}');
        });

        return content;
    }

    /**
     * The HTML this editor writes for each of its layouts, as the plain textarea holds it.
     * The assistant reads it before it writes page content, so a layout it produces stays
     * editable here. A headless editor inserts every preset and serializes the result.
     */
    static contentGuide() {
        const editor = new TiptapModules.Editor({
            wysiwygSetup: { translate: (string) => string },
            element: document.createElement('div'),
            content: '',
            extensions: [
                TiptapModules.GlobalAttributes,
                TiptapModules.StarterKit.configure({ heading: { levels: [1, 2, 3, 4, 5, 6] } }),
                TiptapModules.MahoImage.configure({ inline: true }),
                TiptapModules.MahoWidgetBlock,
                TiptapModules.MahoWidgetInline,
                TiptapModules.MahoSpan,
                TiptapModules.MahoSlideshow,
                TiptapModules.Table,
                TiptapModules.TableRow,
                TiptapModules.TableCell,
                TiptapModules.TableHeader,
                TiptapModules.TextAlign.configure({ types: ['heading', 'paragraph', 'tableCell', 'tableHeader'] }),
                TiptapModules.VerticalAlign,
                TiptapModules.MahoColumns,
                TiptapModules.MahoColumn,
                TiptapModules.MahoBentoGrid,
                TiptapModules.MahoBentoCell,
                TiptapModules.MahoAccordion,
                TiptapModules.MahoDetails.configure({ persist: false }),
                TiptapModules.DetailsSummary,
                TiptapModules.DetailsContent,
                TiptapModules.MahoDiv,
            ],
        });
        const snapshot = (title, run) => {
            editor.commands.clearContent();
            run();
            return `## ${title}\n${tiptapWysiwygSetup.toPlainHtml(editor.getHTML()).trim()}`;
        };
        const sections = [
            'The content editor of this admin is TipTap with Maho layouts. Page, block and template content is HTML; the layouts below are the exact HTML the editor writes, with the attributes it reads back. Use the same structure so the administrator can keep editing the layout in the editor. Any text block, image, widget or variable can go inside a cell or a section.',
            '## Standard HTML the editor keeps\np, h1 to h6, ul, ol, li, blockquote, a href, strong, em, u, s, table/thead/tbody/tr/th/td, style="text-align: left|center|right" on headings, paragraphs and table cells, div with id and class, span with class. Other HTML that a save keeps, such as section, figure, label, small or video, stays as written, but has no toolbar button.',
            [
                '## Directives, as the plain HTML holds them',
                '<p><img src="{{media url="wysiwyg/photo.jpg"}}" alt="A photo"></p>',
                '{{widget type="catalog/product_widget_new" products_count="4" template="catalog/product/widget/new/content/new_grid.phtml"}}',
                '<p>Write to {{config path="trans_email/ident_general/email"}} or visit {{store url="contacts"}}.</p>',
                '{{block id="footer_links"}}',
            ].join('\n'),
        ];
        for (const [key, preset] of Object.entries(TiptapModules.COLUMN_PRESETS)) {
            sections.push(snapshot(`Columns: ${preset.label}`, () => editor.commands.insertColumns(key)));
        }
        for (const [key, preset] of Object.entries(TiptapModules.BENTO_PRESETS)) {
            sections.push(snapshot(`Bento grid: ${preset.label}`, () => editor.commands.insertBentoGrid(key)));
        }
        for (const [key, style] of Object.entries(TiptapModules.ACCORDION_STYLES)) {
            sections.push(snapshot(style.label, () => editor.commands.insertAccordion(key)));
        }
        sections.push(snapshot('Slideshow', () => editor.commands.insertContent({
            type: 'mahoSlideshow',
            attrs: { slides: [
                {
                    src: '{{media url="wysiwyg/slide-1.jpg"}}',
                    alt: 'First slide',
                    href: '{{store url="sale"}}',
                    // Alternatives in a <picture>: one for a breakpoint preset of the store, one for a custom max-width
                    sources: [
                        { srcset: '{{media url="wysiwyg/slide-1-mobile.jpg"}}', preset: 'mobile', breakpoint: null },
                        { srcset: '{{media url="wysiwyg/slide-1-tablet.jpg"}}', preset: null, breakpoint: 1100 },
                    ],
                },
                { src: '{{media url="wysiwyg/slide-2.jpg"}}', alt: 'Second slide' },
            ] },
        })));
        sections.push(snapshot('Table', () => editor.commands.insertTable({ rows: 2, cols: 2, withHeaderRow: true })));
        editor.destroy();

        return sections.join('\n\n');
    }

    syncPlainToWysiwyg() {
        if (!this.textarea || !this.editor) {
            return;
        }
        this.editor.commands.setContent(this.convertFromPlain(this.textarea.value));
        this.invalidContent = this.findDroppedContent(this.textarea.value);
        this.plainValue = this.convertToPlain(this.editor.getHTML());
        this.codeEditor?.load();
    }

    /**
     * Write the content of the editor to the textarea. Each transaction syncs, also one that only
     * moves the selection or opens Fullscreen. Without $force, a sync of the value that the editor
     * loaded or wrote last leaves the textarea, and the change mark of its tab, as they are.
     */
    syncWysiwygToPlain(force = false) {
        if (!this.textarea || !this.editor) {
            return;
        }
        const value = this.convertToPlain(this.editor.getHTML());
        if (value === this.plainValue && !force) {
            return;
        }
        this.plainValue = value;
        this.textarea.value = value;
        this.textarea.dispatchEvent(new Event('change', { bubbles: false, cancelable: true }));
    }

    /** False in the source view: the textarea then holds the content. */
    isTiptapActive() {
        return !this.sourceMode && this.editor !== null;
    }

    /**
     * syncPlainToWysiwyg() cleans the content and reports nothing. Every path that gives the
     * result back must call this first. A false result keeps the source unchanged.
     */
    confirmContentLoss() {
        if (this.invalidContent === null) {
            return true;
        }
        if (!confirm(this.translate('The rich text editor cannot keep this HTML: %s. Continue and remove it?', this.describeDroppedContent()))) {
            return false;
        }
        this.invalidContent = null;
        return true;
    }

    /** TipTap renders these tags with a different name and keeps the formatting. */
    static tagAliases = {
        b: 'strong',
        i: 'em',
        del: 's',
        strike: 's',
    };

    /** Attributes that the editor removes on purpose, written as `tag attribute`. */
    static normalizedAttributes = [
        // The editor opens a section only to edit it. It never writes `open` back.
        'details open',
    ];

    /** The editor does not write a default value, because the browser uses the same value. */
    static isDefaultAttributeValue(name, value) {
        return (name === 'colspan' || name === 'rowspan') && value.trim() === '1';
    }

    /**
     * List what the editor removes from `rawValue`, or null. `html` is what the editor made of
     * it, by default the content of the editor.
     *
     * TipTap `enableContentCheck` finds the missing elements but not the missing attributes.
     * This compares the two documents instead. TipTap also adds markup, which is not a loss.
     */
    findDroppedContent(rawValue, html = null) {
        if (!this.editor) {
            return null;
        }

        const before = this.indexContent(this.convertFromPlain(rawValue));
        const after = this.indexContent(html ?? this.editor.getHTML(), true);

        const removedTags = new Set();
        for (const [tag, count] of before.tags) {
            if ((after.tags.get(tag) ?? 0) < count) {
                removedTags.add(tag);
            }
        }

        const dropped = new Set();
        for (const element of before.body.querySelectorAll('*')) {
            // A removed <svg> also removes its <path>. Report only the outermost element.
            if (this.hasRemovedAncestor(element, removedTags)) {
                continue;
            }
            const tag = tiptapWysiwygSetup.tagName(element);
            if (removedTags.has(tag)) {
                dropped.add(`<${tag}>`);
                continue;
            }
            for (const { name } of element.attributes) {
                const key = `${tag} ${name}`;
                if (tiptapWysiwygSetup.normalizedAttributes.includes(key)) {
                    continue;
                }
                if ((after.attributes.get(key) ?? 0) < before.attributes.get(key)) {
                    dropped.add(`${name} on <${tag}>`);
                }
            }
        }

        return dropped.size > 0 ? [...dropped] : null;
    }

    hasRemovedAncestor(element, removedTags) {
        for (let parent = element.parentElement; parent && parent.tagName !== 'BODY'; parent = parent.parentElement) {
            if (removedTags.has(tiptapWysiwygSetup.tagName(parent))) {
                return true;
            }
        }
        return false;
    }

    indexContent(html, fromEditor = false) {
        const body = new DOMParser().parseFromString(html, 'text/html').body;
        if (fromEditor) {
            TiptapModules.restoreIds(body);
        }
        const tags = new Map();
        const attributes = new Map();

        for (const element of body.querySelectorAll('*')) {
            const tag = tiptapWysiwygSetup.tagName(element);
            tags.set(tag, (tags.get(tag) ?? 0) + 1);
            for (const { name, value } of element.attributes) {
                if (tiptapWysiwygSetup.isDefaultAttributeValue(name, value)) {
                    continue;
                }
                const key = `${tag} ${name}`;
                attributes.set(key, (attributes.get(key) ?? 0) + 1);
            }
        }

        return { body, tags, attributes };
    }

    static tagName(element) {
        return tiptapWysiwygSetup.tagAliases[element.localName] ?? element.localName;
    }

    describeDroppedContent(limit = 6, dropped = this.invalidContent ?? []) {
        if (dropped.length <= limit) {
            return dropped.join(', ');
        }
        return dropped.slice(0, limit).join(', ')
            + ' ' + this.translate('and %s more', String(dropped.length - limit));
    }

    /**
     * Tell the admin why the plain HTML editor is in front. When the editor is on, the
     * unsupported content is already out of the field.
     */
    updateContentNotice() {
        if (this.invalidContent === null || this.isTiptapActive()) {
            this.notice?.remove();
            this.notice = null;
            return;
        }

        this.notice ??= document.createElement('div');
        this.notice.className = 'notice-msg tiptap-content-notice';
        this.notice.textContent = this.translate(
            'The rich text editor cannot keep this HTML: %s. Maho keeps the plain HTML editor open so that nothing is lost.',
            this.describeDroppedContent(),
        );
        (document.getElementById('buttons' + this.textarea.id) ?? this.textarea).before(this.notice);
    }

    /**
     * Switch between the rich text editor and the source view, which shows the code editor in
     * its place, also in fullscreen. Return true when the rich text editor is on.
     */
    toggle() {
        return this.sourceMode ? this.showRichText() : this.showSource();
    }

    showSource() {
        this.syncWysiwygToPlain();
        this.placeSource(true);
        this.showPluginButtons(true);
        this.updateContentNotice();
        this.sanitizePreview?.check();
        return false;
    }

    /**
     * The way back asks before it removes HTML that the rich text editor cannot keep. With `write`,
     * the textarea gets the HTML that the editor cleaned. The page load leaves the textarea as it is.
     */
    showRichText(write = true) {
        this.syncPlainToWysiwyg();
        if (!this.confirmContentLoss()) {
            this.updateContentNotice();
            return false;
        }
        this.placeSource(false);
        this.showPluginButtons(false);
        this.updateContentNotice();
        if (write) {
            // The editor cleaned the content. The old answer of the sanitizer is out of date.
            this.syncWysiwygToPlain(true);
        }
        this.sanitizePreview?.check();
        return true;
    }

    /** The insert and Validate HTML buttons under the field write into the source view. */
    showPluginButtons(visible) {
        for (const button of this.getPluginButtons()) {
            toggleVis(button, visible);
        }
    }

    /** Hide the Source button, so a field that takes plain text only stays in the source view. */
    lockSource(locked) {
        const button = document.getElementById(`${this.id}_toolbar`)?.querySelector('button[data-source]');
        if (button) {
            toggleVis(button, !locked);
        }
    }

    /** Show the code editor in place of the content of the rich text editor, or the other way. */
    placeSource(on) {
        this.sourceMode = on;
        this.wrapper.classList.toggle('is-source', on);
        const content = this.wrapper.querySelector('.tiptap-content');
        if (this.codeEditor) {
            this.codeEditor.show(on);
        } else if (on) {
            this.loadCodeEditor();
        }
        toggleVis(content, !on);
        // The controls before the spacer change the rich text, so they wait for the way back
        const toolbar = document.getElementById(`${this.id}_toolbar`);
        for (const control of toolbar.querySelectorAll('button, select')) {
            if (!control.closest('.toolbar-spacer ~ .toolbar-group')) {
                control.disabled = on;
            }
        }
        toolbar.querySelector('button[data-source]')?.classList.toggle('is-active', on);
    }

    /**
     * Load the code editor of the source view at its first use, because CodeMirror is large.
     * Resolve with the code editor, or with null when the field is gone.
     */
    loadCodeEditor() {
        this.codeEditorLoad ??= import('./code-editor.js').then(({ MahoCodeEditor, createHtmlView }) => {
            if (!this.wrapper.isConnected) {
                return null;
            }
            const content = this.wrapper.querySelector('.tiptap-content');
            this.codeEditor = new MahoCodeEditor(this.textarea, content, (parent, doc, extensions) => createHtmlView(this, parent, doc, extensions));
            this.codeEditor.show(this.sourceMode);
            return this.codeEditor;
        }, (error) => {
            this.codeEditorLoad = null;
            throw error;
        });
        return this.codeEditorLoad;
    }

    /**
     * Open the HTML of the element of the popup menu `menu`: the node that its badge names in
     * `data-pos`, else the innermost node of a type in `types` around the cursor.
     */
    editElementSource(menu, types) {
        const { state } = this.editor;
        let pos = menu?.dataset.pos === undefined ? null : Number(menu.dataset.pos);
        if (pos === null || !types.includes(state.doc.nodeAt(pos)?.type.name)) {
            pos = null;
            const { $from } = state.selection;
            for (let depth = $from.depth; depth > 0 && pos === null; depth--) {
                if (types.includes($from.node(depth).type.name)) {
                    pos = $from.before(depth);
                }
            }
        }
        if (pos !== null) {
            menu?.style.setProperty('display', 'none');
            openElementSource(this, pos);
        }
    }

    turnOn() {
        if (this.sourceMode) {
            this.showRichText();
        }
    }

    turnOff() {
        if (!this.sourceMode) {
            this.showSource();
        }
    }

    setup() {
        // Create wrapper for Tiptap editor
        this.wrapper = document.createElement('div');
        this.wrapper.id = `${this.id}_wrapper`;
        this.wrapper.className = 'tiptap-wrapper';

        // Create main toolbar
        const toolbar = this.createMainToolbar();
        this.wrapper.appendChild(toolbar);

        // Create table bubble menu
        const tableBubbleMenu = this.createTableBubbleMenu();
        this.wrapper.appendChild(tableBubbleMenu);

        // Create columns bubble menu
        const columnsBubbleMenu = this.createColumnsBubbleMenu();
        this.wrapper.appendChild(columnsBubbleMenu);

        // Create bento grid bubble menu
        const bentoBubbleMenu = this.createBentoBubbleMenu();
        this.wrapper.appendChild(bentoBubbleMenu);

        // One menu serves both cell kinds (column and bento cell)
        const cellBubbleMenu = this.createCellBubbleMenu();
        this.wrapper.appendChild(cellBubbleMenu);

        // Create accordion bubble menu
        const accordionBubbleMenu = this.createAccordionBubbleMenu();
        this.wrapper.appendChild(accordionBubbleMenu);

        // Create container for Tiptap editor content
        const container = document.createElement('div');
        container.id = `${this.id}_editor`;
        container.className = 'tiptap-content';
        this.wrapper.appendChild(container);

        // Insert wrapper after textarea
        this.textarea.after(this.wrapper);

        // The source view takes the place of the content, inside the editor. placeSource() loads it.
        toggleVis(this.textarea, false);

        // Initialize Tiptap
        this.editor = new TiptapModules.Editor({
            wysiwygSetup: this,
            element: container,
            content: this.convertFromPlain(this.textarea.value),
            extensions: [
                TiptapModules.GlobalAttributes,
                TiptapModules.StarterKit.configure({
                    heading: {
                        levels: [1, 2, 3, 4, 5, 6]
                    },
                    link: {
                        openOnClick: false,
                        HTMLAttributes: {
                            rel: null,
                            target: null
                        }
                    }
                }),
                TiptapModules.MahoImage.configure({
                    inline: true,
                    title: this.translate('Insert Image...'),
                    directivesUrl: this.config.directives_url,
                    browserUrl: setRouteParams(this.config.files_browser_window_url, {
                        target_element_id: this.id,
                        store: this.storeId,
                        filetype: 'image',
                    }),
                }),
                TiptapModules.MahoWidgetBlock.configure({
                    widgetUrl: setRouteParams(this.config.widget_window_url, {
                        widget_target_id: this.id,
                    }),
                    variableUrl: setRouteParams(this.config.variable_window_url, {
                        variable_target_id: this.id,
                    }),
                    getVariables: () => this.getVariableGroups(),
                }),
                TiptapModules.MahoWidgetInline.configure({
                    widgetUrl: setRouteParams(this.config.widget_window_url, {
                        widget_target_id: this.id,
                    }),
                    variableUrl: setRouteParams(this.config.variable_window_url, {
                        variable_target_id: this.id,
                    }),
                    getVariables: () => this.getVariableGroups(),
                }),
                TiptapModules.MahoSvgBlock.configure({
                    allowlist: this.config.svg_allowlist ?? {},
                }),
                TiptapModules.MahoSvgInline.configure({
                    allowlist: this.config.svg_allowlist ?? {},
                }),
                TiptapModules.MahoSpan,
                ...(this.config.add_slideshows !== false ? [TiptapModules.MahoSlideshow.configure({
                    directivesUrl: this.config.directives_url,
                    breakpoints: this.config.breakpoints ?? [],
                    browserUrl: setRouteParams(this.config.files_browser_window_url, {
                        store: this.storeId,
                        filetype: 'image',
                    }),
                })] : []),
                TiptapModules.Table.configure({
                    resizable: true
                }),
                TiptapModules.TableRow,
                TiptapModules.TableCell,
                TiptapModules.TableHeader,
                TiptapModules.TextAlign.configure({
                    types: ['heading', 'paragraph', 'tableCell', 'tableHeader'],
                }),
                TiptapModules.VerticalAlign,
                TiptapModules.BubbleMenu.configure({
                    element: tableBubbleMenu,
                    shouldShow: ({ editor, view, state, oldState }) => {
                        const isInTable = editor.isActive('table');
                        const isInCell = editor.isActive('tableCell') || editor.isActive('tableHeader');
                        // Require focus: TipTap only positions the menu while the editor is focused,
                        // so without this the menu shows unpositioned (top-left) whenever the initial
                        // selection happens to land in a table cell (e.g. a doc ending with a table).
                        const shouldShow = editor.isFocused && isInTable && isInCell;
                        tableBubbleMenu.style.display = shouldShow ? 'flex' : 'none';
                        return shouldShow;
                    },
                }),
                TiptapModules.MahoColumns.configure({
                    // Store bubble menu reference for NodeView to access
                    bubbleMenu: columnsBubbleMenu,
                }),
                TiptapModules.MahoColumn.configure({
                    bubbleMenu: cellBubbleMenu,
                }),
                TiptapModules.MahoBentoGrid.configure({
                    bubbleMenu: bentoBubbleMenu,
                }),
                TiptapModules.MahoBentoCell.configure({
                    bubbleMenu: cellBubbleMenu,
                }),
                TiptapModules.MahoAccordion.configure({
                    bubbleMenu: accordionBubbleMenu,
                }),
                // Without persist, `open` is outside the schema: the toggle only expands an item
                // for editing, so opening sections to type in them never publishes them expanded
                TiptapModules.MahoDetails.configure({
                    persist: false,
                    renderToggleButton: ({ element, isOpen }) => {
                        const label = this.translate(isOpen ? 'Collapse' : 'Expand');
                        element.innerHTML = this.getIcon('chevron-down');
                        element.title = label;
                        element.setAttribute('aria-label', label);
                    },
                }),
                TiptapModules.DetailsSummary,
                TiptapModules.DetailsContent,
                // Generic div fallback: registered last so every specific div node rule is tried first
                TiptapModules.MahoDiv,
                TiptapModules.MahoHtml.configure({
                    allowlist: this.config.html_allowlist ?? null,
                    svgAllowlist: this.config.svg_allowlist ?? {},
                }),
                TiptapModules.MahoFullscreen,
                TiptapModules.MahoBlockMove,
                TiptapModules.MahoButton,
                MahoElementSource,
                TiptapModules.DragHandle.configure({
                    nested: {
                        rules: [{
                            id: 'mahoStructure',
                            evaluate: ({ node }) => TiptapModules.STRUCTURAL_NODES.includes(node.type.name) ? 1000 : 0,
                        }],
                    },
                    render: () => {
                        const el = document.createElement('div');
                        el.classList.add('tiptap-drag-handle');
                        el.innerHTML = this.getIcon('drag-handle');
                        // The extension only positions and reveals the handle on the first hover
                        el.style.visibility = 'hidden';
                        return el;
                    },
                }),
            ],
            onTransaction: ({ editor }) => {
                if (editor.isInitialized) {
                    this.syncHandlerDebounced();
                    this.updateToolbarState();
                }
            },
        });

        this.invalidContent = this.findDroppedContent(this.textarea.value);
        this.plainValue = this.convertToPlain(this.editor.getHTML());

        // Update toolbar state initially
        this.updateToolbarState();

        this.bindEventListeners();

        // Fire initialization event
        window.varienGlobalEvents?.fireEvent('wysiwygEditorInitialized', this.editor);
    }

    /**
     * Fullscreen is the page builder. Its panes load on the first use only, so a
     * page with an editor that never goes fullscreen does not download them.
     */
    async openPageBuilder() {
        if (this.textarea.closest('dialog')) {
            return;
        }
        const { MahoPageBuilder } = await import('./page-builder.js');
        this.pageBuilder ??= new MahoPageBuilder(this);
        if (this.wrapper.classList.contains('tiptap-fullscreen')) {
            this.pageBuilder.open();
        }
    }

    closePageBuilder() {
        this.pageBuilder?.close();
    }

    destroy() {
        this.pageBuilder?.destroy();
        this.pageBuilder = null;
        if (this.editor) {
            // Save content before destroying
            this.syncWysiwygToPlain();

            // Destroy the Tiptap instance
            this.editor.destroy();
            this.editor = null;
        }

        // Remove the wrapper which contains everything
        document.getElementById(`${this.id}_wrapper`)?.remove();
        this.notice?.remove();
        this.notice = null;
        this.sanitizePreview?.destroy();
        this.sanitizePreview = null;
        if (this.codeEditor) {
            this.codeEditor.destroy();
        } else {
            toggleVis(this.textarea, this.sourceMode);
        }
        this.codeEditor = null;

        this.unbindEventListeners();
    }

    linkHandler() {
        const previousUrl = this.editor.getAttributes('link').href;
        const url = window.prompt('URL', previousUrl);

        if (url === null) {
            return;
        }

        if (url === '') {
            this.editor.chain().focus().extendMarkRange('link').unsetLink().run();
            return;
        }

        this.editor.chain().focus().extendMarkRange('link').setLink({ href: url }).run();
    }

    headingHandler(event) {
        const level = parseInt(event.target.value);
        if (level) {
            this.editor.chain().focus().toggleHeading({ level }).run();
        } else {
            this.editor.chain().focus().setParagraph().run();
        }
    }

    createMainToolbar() {
        const toolbar = this.createToolbar([
            { type: 'select', options: [['','Paragraph'], [1,'Heading 1'], [2,'Heading 2'], [3,'Heading 3'], [4,'Heading 4'], [5,'Heading 5'], [6,'Heading 6']], onChange: this.headingHandler.bind(this) },
            { type: 'separator'},
            { type: 'button', title: 'Bold', icon: 'bold', command: 'toggleMark', args: ['bold'] },
            { type: 'button', title: 'Italic', icon: 'italic', command: 'toggleMark', args: ['italic'] },
            { type: 'button', title: 'Underline', icon: 'underline', command: 'toggleMark', args: ['underline'] },
            { type: 'button', title: 'Strike', icon: 'strike', command: 'toggleMark', args: ['strike'] },
            { type: 'button', title: 'Block Quote', icon: 'blockquote', command: 'toggleBlockquote' },
            { type: 'separator'},
            { type: 'button', title: 'Bullet List', icon: 'bullet-list', command: 'toggleBulletList' },
            { type: 'button', title: 'Ordered List', icon: 'ordered-list', command: 'toggleOrderedList' },
            { type: 'separator'},
            {
                type: 'dropdown',
                title: 'Alignment',
                icon: 'align-left',
                showTitle: false,
                showChevron: false,
                showActive: true,
                items: [
                    { title: 'Align Left', icon: 'align-left', command: 'setTextAlign', args: ['left'] },
                    { title: 'Align Center', icon: 'align-center', command: 'setTextAlign', args: ['center'] },
                    { title: 'Align Right', icon: 'align-right', command: 'setTextAlign', args: ['right'] },
                ],
            },
            { type: 'separator'},
            { type: 'button', title: 'Link', icon: 'link', onClick: this.linkHandler.bind(this) },
            ...blockButtons(this, ['Button', 'Insert Table']),
            blockDropdown(this, 'columns'),
            blockDropdown(this, 'bento'),
            blockDropdown(this, 'accordion'),
            ...blockButtons(this, ['Insert Image', 'Insert Slideshow', 'Insert Widget', 'Insert Variable']),
            { type: 'spacer' },
            // Source and Fullscreen share the last group, which CSS pins to the end of the first row
            { type: 'button', title: 'Source', icon: 'source', onClick: () => this.toggle() || this.loadCodeEditor().then((codeEditor) => codeEditor?.view.focus()), data: { source: '' } },
            // The command focuses the editor without a scroll. The focus() of a toolbar chain scrolls to the selection
            { type: 'button', title: 'Fullscreen Page Builder', icon: 'fullscreen-maximize', onClick: () => this.editor.commands.toggleFullscreen(), data: { command: 'toggleFullscreen', args: '[]' }, enabled: !this.textarea.closest('dialog') },
        ]);

        toolbar.id = `${this.id}_toolbar`;
        toolbar.className = 'tiptap-toolbar';
        return toolbar;
    }

    createTableBubbleMenu() {
        const bubbleMenu = this.createToolbar([
            {
                type: 'dropdown',
                title: 'Columns',
                icon: 'columns',
                items: [
                    { title: 'Add Column Before', command: 'addColumnBefore', icon: 'column-insert-left' },
                    { title: 'Add Column After', command: 'addColumnAfter', icon: 'column-insert-right' },
                    { title: 'Delete Column', command: 'deleteColumn', icon: 'column-remove' },
                ],
            },
            {
                type: 'dropdown',
                title: 'Rows',
                icon: 'rows',
                items: [
                    { title: 'Add Row Before', command: 'addRowBefore', icon: 'row-insert-top' },
                    { title: 'Add Row After', command: 'addRowAfter', icon: 'row-insert-bottom' },
                    { title: 'Delete Row', command: 'deleteRow', icon: 'row-remove' },
                ],
            },
            {
                type: 'dropdown',
                title: 'Alignment',
                icon: 'align-center',
                items: [
                    { title: 'Align Left', command: 'setTextAlign', args: ['left'], icon: 'align-left' },
                    { title: 'Align Center', command: 'setTextAlign', args: ['center'], icon: 'align-center' },
                    { title: 'Align Right', command: 'setTextAlign', args: ['right'], icon: 'align-right' },
                    { title: 'Align Top', command: 'setVerticalAlign', args: ['top'], icon: 'valign-top' },
                    { title: 'Align Middle', command: 'setVerticalAlign', args: ['middle'], icon: 'valign-middle' },
                    { title: 'Align Bottom', command: 'setVerticalAlign', args: ['bottom'], icon: 'valign-bottom' },
                ],
            },
            {
                type: 'dropdown',
                title: 'Cells',
                icon: 'cells',
                items: [
                    { title: 'Merge Cells', command: 'mergeCells', icon: 'arrows-join' },
                    { title: 'Split Cell', command: 'splitCell', icon: 'arrows-split' },
                    { title: 'Toggle Header Column', command: 'toggleHeaderColumn', icon: 'table-column' },
                    { title: 'Toggle Header Row', command: 'toggleHeaderRow', icon: 'table-row' },
                ],
            },
            { type: 'button', title: 'Edit HTML', icon: 'source', onClick: (event) => this.editElementSource(event.currentTarget.closest('.tiptap-bubble-menu'), ['table']) },
            { type: 'button', title: 'Delete Table', command: 'deleteTable', icon: 'trash' },
        ]);

        bubbleMenu.id = `${this.id}_table_bubble_menu`;
        bubbleMenu.className = 'tiptap-bubble-menu';
        bubbleMenu.style.display = 'none';
        return bubbleMenu;
    }

    createColumnsBubbleMenu() {
        const bubbleMenu = this.createToolbar([
            { type: 'label', text: 'Gap:' },
            { type: 'button', title: 'No Gap', icon: 'gap-none', command: 'setColumnsGap', args: ['none'], data: { gap: 'none' } },
            { type: 'button', title: 'Small', icon: 'gap-small', command: 'setColumnsGap', args: ['small'], data: { gap: 'small' } },
            { type: 'button', title: 'Medium', icon: 'gap-medium', command: 'setColumnsGap', args: ['medium'], data: { gap: 'medium' } },
            { type: 'button', title: 'Large', icon: 'gap-large', command: 'setColumnsGap', args: ['large'], data: { gap: 'large' } },
            { type: 'separator' },
            { type: 'label', text: 'Style:' },
            { type: 'button', title: 'None', icon: 'style-none', command: 'setColumnsStyle', args: ['none'], data: { gridStyle: 'none' } },
            { type: 'button', title: 'Cards', icon: 'style-cards', command: 'setColumnsStyle', args: ['cards'], data: { gridStyle: 'cards' } },
            { type: 'button', title: 'Separated', icon: 'style-separated', command: 'setColumnsStyle', args: ['separated'], data: { gridStyle: 'separated' } },
            { type: 'separator' },
            { type: 'label', text: 'Background:' },
            { type: 'select', options: [['none', 'None'], ['muted', 'Muted'], ['primary', 'Primary'], ['neutral', 'Neutral'], ['accent', 'Accent']], data: { backgroundSelect: '' }, onChange: (e) => this.editor.chain().focus().setColumnsBackground(e.target.value).run() },
            { type: 'separator' },
            { type: 'label', text: 'Width:' },
            { type: 'button', title: 'Boxed', icon: 'bleed-boxed', command: 'setColumnsBleed', args: ['boxed'], data: { bleed: 'boxed' } },
            { type: 'button', title: 'Full width', icon: 'bleed-full', command: 'setColumnsBleed', args: ['full'], data: { bleed: 'full' } },
        ]);

        bubbleMenu.id = `${this.id}_columns_bubble_menu`;
        bubbleMenu.className = 'tiptap-bubble-menu';
        bubbleMenu.style.display = 'none';
        return bubbleMenu;
    }

    createBentoBubbleMenu() {
        const bubbleMenu = this.createToolbar([
            { type: 'label', text: 'Gap:' },
            { type: 'button', title: 'No Gap', icon: 'gap-none', command: 'setBentoGap', args: ['none'], data: { gap: 'none' } },
            { type: 'button', title: 'Small', icon: 'gap-small', command: 'setBentoGap', args: ['small'], data: { gap: 'small' } },
            { type: 'button', title: 'Medium', icon: 'gap-medium', command: 'setBentoGap', args: ['medium'], data: { gap: 'medium' } },
            { type: 'button', title: 'Large', icon: 'gap-large', command: 'setBentoGap', args: ['large'], data: { gap: 'large' } },
            { type: 'separator' },
            { type: 'label', text: 'Style:' },
            { type: 'button', title: 'None', icon: 'style-none', command: 'setBentoStyle', args: ['none'], data: { gridStyle: 'none' } },
            { type: 'button', title: 'Cards', icon: 'style-cards', command: 'setBentoStyle', args: ['cards'], data: { gridStyle: 'cards' } },
            { type: 'separator' },
            { type: 'label', text: 'Background:' },
            { type: 'select', options: [['none', 'None'], ['muted', 'Muted'], ['primary', 'Primary'], ['neutral', 'Neutral'], ['accent', 'Accent']], data: { backgroundSelect: '' }, onChange: (e) => this.editor.chain().focus().setBentoBackground(e.target.value).run() },
            { type: 'separator' },
            { type: 'label', text: 'Width:' },
            { type: 'button', title: 'Boxed', icon: 'bleed-boxed', command: 'setBentoBleed', args: ['boxed'], data: { bleed: 'boxed' } },
            { type: 'button', title: 'Full width', icon: 'bleed-full', command: 'setBentoBleed', args: ['full'], data: { bleed: 'full' } },
        ]);

        bubbleMenu.id = `${this.id}_bento_bubble_menu`;
        bubbleMenu.className = 'tiptap-bubble-menu';
        bubbleMenu.style.display = 'none';
        return bubbleMenu;
    }

    createCellBubbleMenu() {
        const bubbleMenu = this.createToolbar([
            { type: 'label', text: 'Background:' },
            { type: 'select', options: [['none', 'None'], ['muted', 'Muted'], ['primary', 'Primary'], ['neutral', 'Neutral'], ['accent', 'Accent']], data: { backgroundSelect: '' }, onChange: (e) => this.editor.chain().focus().setCellBackground(e.target.value).run() },
        ]);

        bubbleMenu.id = `${this.id}_cell_bubble_menu`;
        bubbleMenu.className = 'tiptap-bubble-menu';
        bubbleMenu.style.display = 'none';
        return bubbleMenu;
    }

    createAccordionBubbleMenu() {
        const bubbleMenu = this.createToolbar([
            { type: 'label', text: 'Style:' },
            { type: 'button', title: 'Accordion', icon: 'accordion', command: 'setAccordionStyle', args: ['accordion'], data: { accordionStyle: 'accordion' } },
            { type: 'button', title: 'Tabs', icon: 'tabs', command: 'setAccordionStyle', args: ['tabs'], data: { accordionStyle: 'tabs' } },
            { type: 'separator' },
            { type: 'button', title: 'Add Item', icon: 'plus', command: 'addAccordionItem' },
            { type: 'button', title: 'Delete Item', icon: 'row-remove', command: 'deleteAccordionItem' },
        ]);

        bubbleMenu.id = `${this.id}_accordion_bubble_menu`;
        bubbleMenu.className = 'tiptap-bubble-menu';
        bubbleMenu.style.display = 'none';
        return bubbleMenu;
    }

    createToolbar(items) {
        const toolbar = document.createElement('div');
        const addGroup = () => {
            const group = document.createElement('div');
            group.className = 'toolbar-group';
            return toolbar.appendChild(group);
        }
        let group = addGroup();
        for (const item of items) {
            if (!(item.enabled ?? true)) {
                continue;
            }
            if (item.type === 'separator') {
                const separator = document.createElement('div');
                separator.className = 'toolbar-separator';
                toolbar.append(separator);
                group = addGroup();
            }
            else if (item.type === 'group') {
                group = addGroup();
            }
            else if (item.type === 'spacer') {
                const spacer = document.createElement('div');
                spacer.className = 'toolbar-spacer';
                toolbar.append(spacer);
                group = addGroup();
            }
            else if (item.type === 'label') {
                const label = document.createElement('span');
                label.className = 'toolbar-label';
                label.textContent = this.translate(item.text);
                group.append(label);
            }
            else if (item.type === 'select') {
                const select = document.createElement('select');
                for (const option of item.options) {
                    const [ value, label ] = option;
                    select.add(new Option(this.translate(label), value));
                }
                if (typeof item.onChange === 'function') {
                    select.addEventListener('change', item.onChange);
                }
                for (const [key, value] of Object.entries(item.data ?? {})) {
                    select.dataset[key] = value;
                }
                group.append(select);
            }
            else if (item.type === 'dropdown') {
                const dropdown = document.createElement('div');
                dropdown.className = 'toolbar-dropdown';

                const toggle = document.createElement('button');
                toggle.type = 'button';
                const isIconOnly = item.showTitle === false && item.showChevron === false;
                toggle.className = 'toolbar-dropdown-toggle' + (isIconOnly ? ' icon-only' : '');
                toggle.title = this.translate(item.title ?? '');
                const titleHtml = item.showTitle !== false ? `<span>${this.translate(item.title ?? '')}</span>` : '';
                const chevronHtml = item.showChevron !== false ? this.getIcon('chevron-down') : '';
                toggle.innerHTML = this.getIcon(item.icon) + titleHtml + chevronHtml;
                dropdown.append(toggle);
                if (item.showActive) {
                    dropdown.dataset.showActive = item.icon;
                }

                const menu = document.createElement('div');
                menu.className = 'toolbar-dropdown-menu';

                for (const menuItem of item.items) {
                    const menuButton = document.createElement('button');
                    menuButton.type = 'button';
                    menuButton.innerHTML = this.getIcon(menuItem.icon) + `<span>${this.translate(menuItem.title)}</span>`;

                    if (typeof menuItem.onClick === 'function') {
                        menuButton.addEventListener('click', () => {
                            menuItem.onClick();
                            dropdown.classList.remove('is-open');
                        });
                    } else if (menuItem.command) {
                        const args = Array.isArray(menuItem.args) ? menuItem.args : [];
                        menuButton.addEventListener('click', () => {
                            this.editor.chain().focus()[menuItem.command](...args).run();
                            dropdown.classList.remove('is-open');
                        });
                        if (item.showActive) {
                            menuButton.dataset.command = menuItem.command;
                            menuButton.dataset.args = JSON.stringify(args);
                            menuButton.dataset.icon = menuItem.icon;
                        }
                    }
                    menu.append(menuButton);
                }

                dropdown.append(menu);

                // Toggle dropdown on click
                toggle.addEventListener('click', (e) => {
                    e.stopPropagation();
                    // Close other open dropdowns
                    for (const other of toolbar.querySelectorAll('.toolbar-dropdown.is-open')) {
                        if (other !== dropdown) {
                            other.classList.remove('is-open');
                        }
                    }
                    dropdown.classList.toggle('is-open');
                });

                // Close dropdown when clicking outside
                document.addEventListener('click', () => {
                    dropdown.classList.remove('is-open');
                });

                group.append(dropdown);
            }
            else if (item.type === 'button') {
                const button = document.createElement('button');
                button.type = 'button';
                button.title = this.translate(item.title ?? '');
                button.innerHTML = this.getIcon(item.icon);

                if (typeof item.onClick === 'function') {
                    button.addEventListener('click', item.onClick);
                }
                else if (item.command) {
                    item.args = Array.isArray(item.args) ? item.args : [];
                    button.addEventListener('click', () => {
                        this.editor.chain().focus()[item.command](...item.args).run();
                    });
                    button.dataset.command = item.command;
                    button.dataset.args = JSON.stringify(item.args);
                }
                for (const [key, value] of Object.entries(item.data ?? {})) {
                    button.dataset[key] = value;
                }
                group.append(button);
            }
            else if (item instanceof HTMLElement) {
                group.append(item);
            }
        }
        return toolbar;
    }

    updateToolbarState() {
        if (!this.editor) {
            return;
        }

        // Update heading dropdown
        const level = this.editor.getAttributes('heading').level ?? '';
        document.querySelector(`#${this.id}_toolbar select`).value = level;

        // Update button states
        for (const button of document.querySelectorAll(`#${this.id}_toolbar button[data-command]`)) {
            const command = button.dataset.command;
            const args = JSON.parse(button.dataset.args);
            let isActive = false;
            switch (command) {
            case 'toggleMark':
                isActive = this.editor.isActive(args[0]);
                break;
            case 'setTextAlign':
                isActive = this.editor.isActive({ textAlign: args[0] });
                break;
            case 'toggleBlockquote':
                isActive = this.editor.isActive('blockquote');
                break;
            case 'toggleBulletList':
                isActive = this.editor.isActive('bulletList');
                break;
            case 'toggleOrderedList':
                isActive = this.editor.isActive('orderedList');
                break;
            }
            button.classList.toggle('is-active', isActive);
        }

        // A dropdown that shows the active state takes the icon of its active item
        for (const dropdown of document.querySelectorAll(`#${this.id}_toolbar .toolbar-dropdown[data-show-active]`)) {
            const active = dropdown.querySelector('.toolbar-dropdown-menu button.is-active');
            const toggle = dropdown.querySelector('.toolbar-dropdown-toggle');
            const icon = active?.dataset.icon ?? dropdown.dataset.showActive;
            if (toggle.dataset.icon !== icon) {
                toggle.dataset.icon = icon;
                toggle.innerHTML = this.getIcon(icon);
            }
            toggle.classList.toggle('is-active', active !== null);
        }
    }

    translate(string, ...args) {
        return typeof Translator !== 'undefined' ? Translator.translate(string, ...args) : string;
    }

    getPluginButtons() {
        return document.querySelectorAll(`#buttons${this.id} > button.plugin`);
    }

    getTextArea() {
        return this.textarea;
    }

    updateTextArea() {
        this.syncWysiwygToPlain();
    }

    getIcon(name) {
        const iconPath = tiptapWysiwygSetup.iconRegistry[name];
        if (!iconPath) {
            console.warn(`Icon "${name}" not found in registry`);
            return '';
        }
        return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${iconPath}</svg>`;
    }

    static iconRegistry = {
        // Formatting icons
        'bold': '<path d="M7 5h6a3.5 3.5 0 0 1 0 7h-6z"/><path d="M13 12h1a3.5 3.5 0 0 1 0 7h-7v-7"/>',
        'italic': '<path d="M11 5l6 0"/><path d="M7 19l6 0"/><path d="M14 5l-4 14"/>',
        'underline': '<path d="M7 5v5a5 5 0 0 0 10 0v-5"/><path d="M5 19h14"/>',
        'strike': '<path d="M5 12l14 0"/><path d="M16 6.5a4 2 0 0 0 -4 -1.5h-1a3.5 3.5 0 0 0 0 7h2a3.5 3.5 0 0 1 0 7h-1.5a4 2 0 0 1 -4 -1.5"/>',
        'blockquote': '<path d="M6 15h15"/><path d="M21 19h-15"/><path d="M15 11h6"/><path d="M21 7h-6"/><path d="M9 9h1a1 1 0 1 1 -1 1v-2.5a2 2 0 0 1 2 -2"/><path d="M3 9h1a1 1 0 1 1 -1 1v-2.5a2 2 0 0 1 2 -2"/>',

        // List icons
        'bullet-list': '<path d="M9 6l11 0"/><path d="M9 12l11 0"/><path d="M9 18l11 0"/><path d="M5 6l0 .01"/><path d="M5 12l0 .01"/><path d="M5 18l0 .01"/>',
        'ordered-list': '<path d="M11 6h9"/><path d="M11 12h9"/><path d="M12 18h8"/><path d="M4 16a2 2 0 1 1 4 0c0 .591 -.5 1 -1 1.5l-3 2.5h4"/><path d="M6 10v-6l-2 2"/>',

        // Alignment icons
        'align-left': '<path d="M4 6l16 0"/><path d="M4 12l10 0"/><path d="M4 18l14 0"/>',
        'align-center': '<path d="M4 6l16 0"/><path d="M8 12l8 0"/><path d="M6 18l12 0"/>',
        'align-right': '<path d="M4 6l16 0"/><path d="M10 12l10 0"/><path d="M6 18l14 0"/>',

        // Vertical alignment icons
        'valign-top': '<path d="M4 4h16"/><path d="M12 8v12"/><path d="M8 12l4 -4l4 4"/>',
        'valign-middle': '<path d="M12 4v6"/><path d="M12 14v6"/><path d="M8 8l4 4l4 -4"/><path d="M8 16l4 -4l4 4"/>',
        'valign-bottom': '<path d="M4 20h16"/><path d="M12 4v12"/><path d="M8 12l4 4l4 -4"/>',

        // Insert icons
        'source': '<path d="M7 8l-4 4l4 4"/><path d="M17 8l4 4l-4 4"/><path d="M14 4l-4 16"/>',
        'link': '<path d="M9 15l6 -6"/><path d="M11 6l.463 -.536a5 5 0 0 1 7.071 7.072l-.534 .464"/><path d="M13 18l-.397 .534a5.068 5.068 0 0 1 -7.127 0a4.972 4.972 0 0 1 0 -7.071l.524 -.463"/>',
        'image': '<path d="M15 8h.01"/><path d="M3 6a3 3 0 0 1 3 -3h12a3 3 0 0 1 3 3v12a3 3 0 0 1 -3 3h-12a3 3 0 0 1 -3 -3v-12z"/><path d="M3 16l5 -5c.928 -.893 2.072 -.893 3 0l5 5"/><path d="M14 14l1 -1c.928 -.893 2.072 -.893 3 0l3 3"/>',
        'table': '<path d="M3 5a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v14a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2v-14z"/><path d="M3 10h18"/><path d="M10 3v18"/>',
        'widget': '<path d="M18 16v.01"/><path d="M6 16v.01"/><path d="M12 5v.01"/><path d="M12 12v.01"/><path d="M12 1a4 4 0 0 1 2.001 7.464l.001 .072a3.998 3.998 0 0 1 1.987 3.758l.22 .128a3.978 3.978 0 0 1 1.591 -.417l.2 -.005a4 4 0 1 1 -3.994 3.77l-.28 -.16c-.522 .25 -1.108 .39 -1.726 .39c-.619 0 -1.205 -.14 -1.728 -.391l-.279 .16l.007 .231a4 4 0 1 1 -2.212 -3.579l.222 -.129a3.998 3.998 0 0 1 1.988 -3.756l.002 -.071a4 4 0 0 1 -1.995 -3.265l-.005 -.2a4 4 0 0 1 4 -4z"/>',
        'block': '<path d="M3 3m0 2a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v14a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2z"/><path d="M9 9h6v6h-6z"/><path d="M3 15h6m6 0h6m-18 -6h6m6 0h6"/>',
        'variable': '<path d="M5 4c-2.5 5 -2.5 10 0 16m14 -16c2.5 5 2.5 10 0 16m-10 -11h1c1 0 1 1 2.016 3.527c.984 2.473 .984 3.473 1.984 3.473h1"/><path d="M8 16c1.5 0 3 -2 4 -3.5s2.5 -3.5 4 -3.5"/>',
        'button': '<path d="M3 12l3 0"/><path d="M12 3l0 3"/><path d="M7.8 7.8l-2.2 -2.2"/><path d="M16.2 7.8l2.2 -2.2"/><path d="M7.8 16.2l-2.2 2.2"/><path d="M12 12l9 3l-4 2l-2 4l-3 -9"/>',
        'paragraph': '<path d="M13 4v16"/><path d="M17 4v16"/><path d="M19 4h-9.5a4.5 4.5 0 0 0 0 9h3.5"/>',
        'heading': '<path d="M7 12h10"/><path d="M7 5v14"/><path d="M17 5v14"/><path d="M15 19h4"/><path d="M15 5h4"/><path d="M5 19h4"/><path d="M5 5h4"/>',
        'slideshow': '<path d="M15 6l.01 0"/><path d="M3 3m0 3a3 3 0 0 1 3 -3h12a3 3 0 0 1 3 3v8a3 3 0 0 1 -3 3h-12a3 3 0 0 1 -3 -3z"/><path d="M3 13l4 -4a3 5 0 0 1 3 0l4 4"/><path d="M13 12l2 -2a3 5 0 0 1 3 0l3 3"/><path d="M8 21l.01 0"/><path d="M12 21l.01 0"/><path d="M16 21l.01 0"/>',

        // Accordion icons
        'accordion': '<rect x="3" y="4" width="18" height="5" rx="1"/><rect x="3" y="12" width="18" height="8" rx="1"/><path d="M15 6.5h3"/>',
        'tabs': '<path d="M3 8h18v11a1 1 0 0 1 -1 1h-16a1 1 0 0 1 -1 -1z"/><path d="M4 8v-3a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v3"/>',
        'plus': '<path d="M12 5l0 14"/><path d="M5 12l14 0"/>',

        // Table operation icons
        'column-insert-left': '<path d="M14 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1 -1 1h-4a1 1 0 0 1 -1 -1v-14a1 1 0 0 1 1 -1z"/><path d="M5 12l4 0"/><path d="M7 10l0 4"/>',
        'column-insert-right': '<path d="M6 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1 -1 1h-4a1 1 0 0 1 -1 -1v-14a1 1 0 0 1 1 -1z"/><path d="M15 12l4 0"/><path d="M17 10l0 4"/>',
        'column-remove': '<path d="M6 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1 -1 1h-4a1 1 0 0 1 -1 -1v-14a1 1 0 0 1 1 -1z"/><path d="M16 10l4 4"/><path d="M16 14l4 -4"/>',
        'row-insert-top': '<path d="M4 6h16a1 1 0 0 1 1 1v4a1 1 0 0 1 -1 1h-16a1 1 0 0 1 -1 -1v-4a1 1 0 0 1 1 -1z"/><path d="M12 2l0 4"/><path d="M10 4l4 0"/>',
        'row-insert-bottom': '<path d="M20 14v4a1 1 0 0 1 -1 1h-14a1 1 0 0 1 -1 -1v-4a1 1 0 0 1 1 -1h14a1 1 0 0 1 1 1z"/><path d="M12 2l0 4"/><path d="M10 4l4 0"/>',
        'row-remove': '<path d="M20 6v4a1 1 0 0 1 -1 1h-14a1 1 0 0 1 -1 -1v-4a1 1 0 0 1 1 -1h14a1 1 0 0 1 1 1z"/><path d="M10 16l4 4"/><path d="M10 20l4 -4"/>',
        'arrows-join': '<path d="M12 21v-6m-3 3l3 3l3 -3m-3 -9v-6m-3 3l3 -3l3 3"/>',
        'arrows-split': '<path d="M21 17h-8l-3.5 -5h-6.5"/><path d="M21 7h-8l-3.5 5h-6.5"/><path d="M18 10l3 -3l-3 -3"/><path d="M18 20l3 -3l-3 -3"/>',
        'table-row': '<path d="M3 5a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v14a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2v-14z"/><path d="M9 3l-6 6"/><path d="M14 3l-7 7"/><path d="M19 3l-7 7"/><path d="M21 6l-4 4"/><path d="M3 10h18"/><path d="M10 10v11"/>',
        'table-column': '<path d="M3 5a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v14a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2v-14z"/><path d="M10 10h11"/><path d="M10 3v18"/><path d="M9 3l-6 6"/><path d="M10 7l-7 7"/><path d="M10 12l-7 7"/><path d="M10 17l-4 4"/>',
        'trash': '<path d="M4 7l16 0"/><path d="M10 11l0 6"/><path d="M14 11l0 6"/><path d="M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2 -2l1 -12"/><path d="M9 7v-3a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v3"/>',

        // Misc icons
        'hamburger': '<path d="M4 6l16 0"></path><path d="M4 12l16 0"></path><path d="M4 18l16 0"></path>',
        'fullscreen-maximize': '<path d="M16 4l4 0l0 4"/><path d="M14 10l6 -6"/><path d="M8 20l-4 0l0 -4"/><path d="M4 20l6 -6"/><path d="M16 20l4 0l0 -4"/><path d="M14 14l6 6"/><path d="M8 4l-4 0l0 4"/><path d="M4 4l6 6"/>',
        'fullscreen-minimize': '<path d="M5 9l4 0l0 -4"/><path d="M3 3l6 6"/><path d="M5 15l4 0l0 4"/><path d="M3 21l6 -6"/><path d="M19 9l-4 0l0 -4"/><path d="M15 9l6 -6"/><path d="M19 15l-4 0l0 4"/><path d="M15 15l6 6"/>',
        'drag-handle': '<path d="M9 5m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/><path d="M9 12m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/><path d="M9 19m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/><path d="M15 5m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/><path d="M15 12m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/><path d="M15 19m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/>',

        // Page builder icons
        'blocks-pane': '<path d="M4 4m0 2a2 2 0 0 1 2 -2h12a2 2 0 0 1 2 2v12a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2z"/><path d="M9 4l0 16"/>',
        'preview-pane': '<path d="M10 12a2 2 0 1 0 4 0a2 2 0 0 0 -4 0"/><path d="M21 12c-2.4 4 -5.4 6 -9 6c-3.6 0 -6.6 -2 -9 -6c2.4 -4 5.4 -6 9 -6c3.6 0 6.6 2 9 6"/>',
        'search': '<path d="M10 10m-7 0a7 7 0 1 0 14 0a7 7 0 1 0 -14 0"/><path d="M21 21l-6 -6"/>',
        'reload': '<path d="M20 11a8 8 0 1 0 -2.34 5.66"/><path d="M20 4v7h-7"/>',
        'external-link': '<path d="M13 5h6v6"/><path d="M19 5l-8 8"/><path d="M18 14v4a2 2 0 0 1 -2 2h-9a2 2 0 0 1 -2 -2v-9a2 2 0 0 1 2 -2h4"/>',
        'scroll-sync': '<path d="M7 4v16"/><path d="M4 7l3 -3l3 3"/><path d="M4 17l3 3l3 -3"/><path d="M17 4v16"/><path d="M14 7l3 -3l3 3"/><path d="M14 17l3 3l3 -3"/>',
        'device-mobile': '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M12 18v.01"/>',
        'device-tablet': '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M12 17v.01"/>',
        'device-desktop': '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8"/><path d="M12 16v4"/>',

        // Dropdown icons
        'chevron-down': '<path d="M6 9l6 6l6 -6"/>',
        'columns': '<path d="M4 4m0 2a2 2 0 0 1 2 -2h12a2 2 0 0 1 2 2v12a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2z"/><path d="M12 4v16"/>',
        'rows': '<path d="M4 4m0 2a2 2 0 0 1 2 -2h12a2 2 0 0 1 2 2v12a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2z"/><path d="M4 12h16"/>',
        'cells': '<path d="M4 4m0 2a2 2 0 0 1 2 -2h12a2 2 0 0 1 2 2v12a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2z"/><path d="M4 10h16"/><path d="M10 4v16"/><path d="M4 16h16"/>',

        // Column layout icons
        'layout-columns': '<path d="M4 4m0 2a2 2 0 0 1 2 -2h12a2 2 0 0 1 2 2v12a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2z"/><path d="M12 4v16"/>',
        'columns-2': '<path d="M4 4m0 2a2 2 0 0 1 2 -2h12a2 2 0 0 1 2 2v12a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2z"/><path d="M12 4v16"/>',
        'columns-3': '<rect x="1" y="3" width="6" height="18" rx="1" stroke="currentColor" fill="none"/><rect x="9" y="3" width="6" height="18" rx="1" stroke="currentColor" fill="none"/><rect x="17" y="3" width="6" height="18" rx="1" stroke="currentColor" fill="none"/>',
        'columns-4': '<rect x="1" y="3" width="4" height="18" rx="1" stroke="currentColor" fill="none"/><rect x="6.5" y="3" width="4" height="18" rx="1" stroke="currentColor" fill="none"/><rect x="12" y="3" width="4" height="18" rx="1" stroke="currentColor" fill="none"/><rect x="17.5" y="3" width="4" height="18" rx="1" stroke="currentColor" fill="none"/>',
        'columns-sidebar-left': '<rect x="2" y="3" width="6" height="18" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/><rect x="10" y="3" width="12" height="18" rx="1" stroke="currentColor" fill="none"/>',
        'columns-sidebar-right': '<rect x="2" y="3" width="12" height="18" rx="1" stroke="currentColor" fill="none"/><rect x="16" y="3" width="6" height="18" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/>',
        'columns-wide-center': '<rect x="1" y="3" width="5" height="18" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/><rect x="8" y="3" width="8" height="18" rx="1" stroke="currentColor" fill="none"/><rect x="18" y="3" width="5" height="18" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/>',

        // Gap icons
        'gap-none': '<rect x="3" y="4" width="8" height="16" rx="1" fill="currentColor" opacity="0.3"/><rect x="13" y="4" width="8" height="16" rx="1" fill="currentColor" opacity="0.3"/>',
        'gap-small': '<rect x="3" y="4" width="7" height="16" rx="1" fill="currentColor" opacity="0.3"/><rect x="14" y="4" width="7" height="16" rx="1" fill="currentColor" opacity="0.3"/>',
        'gap-medium': '<rect x="3" y="4" width="6" height="16" rx="1" fill="currentColor" opacity="0.3"/><rect x="15" y="4" width="6" height="16" rx="1" fill="currentColor" opacity="0.3"/>',
        'gap-large': '<rect x="3" y="4" width="5" height="16" rx="1" fill="currentColor" opacity="0.3"/><rect x="16" y="4" width="5" height="16" rx="1" fill="currentColor" opacity="0.3"/>',

        // Style icons
        'style-none': '<rect x="3" y="4" width="18" height="16" rx="2" fill="none" stroke="currentColor" stroke-dasharray="2 2"/>',
        'style-cards': '<rect x="3" y="4" width="18" height="16" rx="2" fill="none" stroke="currentColor"/>',
        'bleed-boxed': '<rect x="2" y="4" width="20" height="16" rx="1" fill="none" stroke="currentColor" stroke-dasharray="2 2"/><rect x="6" y="8" width="12" height="8" rx="1" fill="currentColor" opacity="0.3"/>',
        'bleed-full': '<rect x="2" y="4" width="20" height="16" rx="1" fill="none" stroke="currentColor" stroke-dasharray="2 2"/><rect x="2" y="8" width="20" height="8" fill="currentColor" opacity="0.3"/>',
        'style-separated': '<rect x="3" y="4" width="7" height="16" rx="1" fill="currentColor" opacity="0.15"/><rect x="14" y="4" width="7" height="16" rx="1" fill="currentColor" opacity="0.15"/><path d="M12 4v16" stroke="currentColor" stroke-width="1"/>',

        // Bento grid icon (toolbar button)
        'bento-grid': '<rect x="2" y="2" width="20" height="10" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.1"/><rect x="2" y="14" width="9" height="8" rx="1" stroke="currentColor" fill="none"/><rect x="13" y="14" width="9" height="8" rx="1" stroke="currentColor" fill="none"/>',

        // Bento preset icons (2-column)
        'bento-hero-2': '<rect x="2" y="2" width="20" height="10" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/><rect x="2" y="14" width="9" height="8" rx="1" stroke="currentColor" fill="none"/><rect x="13" y="14" width="9" height="8" rx="1" stroke="currentColor" fill="none"/>',
        'bento-feature-left': '<rect x="2" y="2" width="12" height="20" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/><rect x="16" y="2" width="6" height="9" rx="1" stroke="currentColor" fill="none"/><rect x="16" y="13" width="6" height="9" rx="1" stroke="currentColor" fill="none"/>',
        'bento-feature-right': '<rect x="2" y="2" width="6" height="9" rx="1" stroke="currentColor" fill="none"/><rect x="10" y="2" width="12" height="20" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/><rect x="2" y="13" width="6" height="9" rx="1" stroke="currentColor" fill="none"/>',

        // Bento preset icons (3-column)
        'bento-hero-3': '<rect x="2" y="2" width="20" height="10" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/><rect x="2" y="14" width="6" height="8" rx="1" stroke="currentColor" fill="none"/><rect x="9.5" y="14" width="5" height="8" rx="1" stroke="currentColor" fill="none"/><rect x="16" y="14" width="6" height="8" rx="1" stroke="currentColor" fill="none"/>',
        'bento-dashboard': '<rect x="2" y="2" width="13" height="10" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/><rect x="16.5" y="2" width="5.5" height="10" rx="1" stroke="currentColor" fill="none"/><rect x="2" y="14" width="6" height="8" rx="1" stroke="currentColor" fill="none"/><rect x="9.5" y="14" width="5" height="8" rx="1" stroke="currentColor" fill="none"/><rect x="16" y="14" width="6" height="8" rx="1" stroke="currentColor" fill="none"/>',
        'bento-magazine': '<rect x="2" y="2" width="13" height="20" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/><rect x="16.5" y="2" width="5.5" height="9" rx="1" stroke="currentColor" fill="none"/><rect x="16.5" y="13" width="5.5" height="9" rx="1" stroke="currentColor" fill="none"/>',
        'bento-showcase': '<rect x="2" y="2" width="13" height="9" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/><rect x="16.5" y="2" width="5.5" height="9" rx="1" stroke="currentColor" fill="none"/><rect x="2" y="13" width="5.5" height="9" rx="1" stroke="currentColor" fill="none"/><rect x="9" y="13" width="13" height="9" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/>',
        'bento-mosaic': '<rect x="2" y="2" width="6" height="20" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/><rect x="9.5" y="2" width="12.5" height="9" rx="1" stroke="currentColor" fill="none"/><rect x="9.5" y="13" width="5.5" height="9" rx="1" stroke="currentColor" fill="none"/><rect x="16.5" y="13" width="5.5" height="9" rx="1" stroke="currentColor" fill="none"/>',

        // Bento preset icons (4-column)
        'bento-hero-4': '<rect x="1" y="2" width="22" height="10" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/><rect x="1" y="14" width="5" height="8" rx="1" stroke="currentColor" fill="none"/><rect x="7" y="14" width="4" height="8" rx="1" stroke="currentColor" fill="none"/><rect x="12.5" y="14" width="5" height="8" rx="1" stroke="currentColor" fill="none"/><rect x="18.5" y="14" width="4.5" height="8" rx="1" stroke="currentColor" fill="none"/>',
        'bento-gallery': '<rect x="1" y="2" width="10.5" height="9" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/><rect x="13" y="2" width="4.5" height="9" rx="1" stroke="currentColor" fill="none"/><rect x="19" y="2" width="4" height="20" rx="1" stroke="currentColor" fill="none"/><rect x="1" y="13" width="4.5" height="9" rx="1" stroke="currentColor" fill="none"/><rect x="7" y="13" width="10.5" height="9" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/>',
        'bento-editorial': '<rect x="1" y="2" width="5" height="20" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/><rect x="7.5" y="2" width="9.5" height="9" rx="1" stroke="currentColor" fill="none"/><rect x="18.5" y="2" width="4.5" height="20" rx="1" stroke="currentColor" fill="none"/><rect x="7.5" y="13" width="9.5" height="9" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/>',
        'bento-banner-cards': '<rect x="1" y="1" width="22" height="7" rx="1" stroke="currentColor" fill="currentColor" fill-opacity="0.15"/><rect x="1" y="10" width="10.5" height="6" rx="1" stroke="currentColor" fill="none"/><rect x="12.5" y="10" width="10.5" height="6" rx="1" stroke="currentColor" fill="none"/><rect x="1" y="18" width="5" height="5" rx="1" stroke="currentColor" fill="none"/><rect x="7.5" y="18" width="9.5" height="5" rx="1" stroke="currentColor" fill="none"/><rect x="18.5" y="18" width="4.5" height="5" rx="1" stroke="currentColor" fill="none"/>',
    };
}

window.tiptapWysiwygSetup = tiptapWysiwygSetup;
