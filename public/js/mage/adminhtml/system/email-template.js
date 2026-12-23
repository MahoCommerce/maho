// SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
// SPDX-License-Identifier: AFL-3.0

/**
 * Class to control transactional email and newsletter templates
 */
class EmailTemplateEditForm {
    static TYPE_TEXT = 1;
    static TYPE_HTML = 2;
    static TYPE_BUILDER = 3;

    templateName = null;
    typeChange = false;
    unconvertedText = '';

    constructor(config) {
        this.templateName = config.templateName;
        this.forms = config.forms;
        this.urls = config.urls;
        this.elements = {
            convertButton: document.getElementById('convert_button'),
            convertButtonBack: document.getElementById('convert_button_back'),
            convertToBuilderButton: document.getElementById('convert_to_builder_button'),
        };

        for (const [ key, id ] of Object.entries(config.elements)) {
            this.elements[key] = document.getElementById(id);
        }

        if (typeof config.paths === 'object' && config.paths !== null) {
            for (const [ fieldId, paths ] of Object.entries(config.paths)) {
                this.renderPaths(paths, fieldId);
            }
        }

        // A transactional email opens its HTML in the source view, and its builder content in the page builder
        this.htmlMode = config.htmlMode ?? 'html';
        // The editor starts when the page is ready, so the mode waits for it
        mahoOnReady(() => this.toggleEditMode(this.isBuilder() ? 'builder' : this.htmlMode));
    }

    isBuilder() {
        return this.elements.templateType?.value === String(EmailTemplateEditForm.TYPE_BUILDER);
    }

    convertToBuilder() {
        if (!this.elements.templateType) {
            return false;
        }
        if (this.elements.templateText?.value.trim()
            && !window.confirm(Translator.translate('The email builder keeps only the content that it can edit, and the email takes the colors and fonts of the storefront theme. Continue?'))) {
            return false;
        }
        this.elements.templateType.value = String(EmailTemplateEditForm.TYPE_BUILDER);
        this.toggleEditMode('builder');
        return false;
    }

    getEditorInstance() {
        if (this.elements.templateText?.id) {
            return window[`wysiwyg${this.elements.templateText.id}`];
        }
    }

    toggleEditMode(mode) {
        if (this.elements.convertButton && this.elements.convertButtonBack) {
            if (mode === 'plainonly') {
                toggleVis(this.elements.convertButton, false);
                toggleVis(this.elements.convertButtonBack, false);
            } else if (mode === 'plain') {
                toggleVis(this.elements.convertButton, false);
                toggleVis(this.elements.convertButtonBack, true);
            } else if (mode === 'html' || mode === 'source') {
                toggleVis(this.elements.convertButton, true);
                toggleVis(this.elements.convertButtonBack, false);
            } else if (mode === 'builder') {
                toggleVis(this.elements.convertButton, false);
                toggleVis(this.elements.convertButtonBack, false);
            }
        }
        // A plain text template and an HTML email stay in the source view, with no way to the rich text editor
        const editor = this.getEditorInstance();
        if (mode === 'html' || mode === 'builder') {
            editor?.turnOn();
        } else {
            editor?.turnOff();
        }
        editor?.lockSource(mode === 'plainonly' || mode === 'source');

        if (this.elements.convertToBuilderButton) {
            toggleVis(this.elements.convertToBuilderButton, !!this.elements.templateType && (mode === 'html' || mode === 'source'));
        }
        // The theme of the store styles a builder template
        const templateStylesRow = this.elements.templateStyles?.closest('tr');
        if (templateStylesRow) {
            toggleVis(templateStylesRow, mode === 'html' || mode === 'source');
        }
    }

    stripTags() {
        if (!window.confirm(Translator.translate('Are you sure that you want to strip tags?'))) {
            return false;
        }

        // Turn off editor ensuring contents are synced to textarea
        this.toggleEditMode('plain');
        this.typeChange = true;

        // Store current value for returning to HTML version, then strip tags
        this.unconvertedText = this.elements.templateText.value;
        this.elements.templateText.value = stripTags(this.elements.templateText.value, true);
        this.getEditorInstance()?.syncPlainToWysiwyg();

        return false;
    }

    unStripTags() {
        // Restore HTML version and sync back to editor
        this.elements.templateText.value = this.unconvertedText;
        this.getEditorInstance()?.syncPlainToWysiwyg();

        this.toggleEditMode(this.htmlMode);
        this.typeChange = false;

        return false;
    }

    save(saveAs = false) {
        const saveAsFlag = document.getElementById('save_as_flag');
        if (saveAsFlag) {
            saveAsFlag.value = saveAs ? '1' : '';
        }
        const changeFlag = document.getElementById('change_flag_element');
        if (changeFlag) {
            changeFlag.value = this.typeChange ? '1' : '';
        }
        const resumeFlag = document.getElementById('_resume_flag');
        if (resumeFlag) {
            resumeFlag.value = '';
        }
        this.forms.edit.submit();
        return false;
    }

    saveAs() {
        if (!this.elements.templateName) {
            return;
        }
        // Prompt for new template name
        let templateName = this.elements.templateName.value.trim();
        if (!templateName || templateName === this.templateName) {
            templateName = prompt(
                Translator.translate('Please enter new template name'),
                this.templateName + Translator.translate(' Copy'),
            );
            if (templateName === null) {
                return;
            }
            this.elements.templateName.value = templateName;
        }
        this.save(true);
        return false;
    }

    resume() {
        const resumeFlag = document.getElementById('_resume_flag');
        if (resumeFlag) {
            resumeFlag.value = '1';
        }
        this.forms.edit.submit();
        return false;
    }

    preview() {
        if (this.elements.previewType) {
            this.elements.previewType.value = this.typeChange ? 1 : (this.elements.templateType?.value ?? 2);
        }
        if (this.elements.previewText) {
            const editor = this.getEditorInstance();
            if (editor?.isTiptapActive()) {
                editor.syncWysiwygToPlain();
            }
            this.elements.previewText.value = this.elements.templateText?.value;
        }
        if (this.elements.previewStyles) {
            this.elements.previewStyles.value = this.elements.templateStyles?.value;
        }
        if (this.elements.previewOrigTemplateCode) {
            this.elements.previewOrigTemplateCode.value = this.elements.origTemplateCode?.value ?? '';
        }
        if (this.elements.previewId) {
            this.elements.previewId.value = this.elements.templateId?.value;
        }
        this.forms.preview.submit();
        return false;
    }

    deleteTemplate() {
        confirmSetLocation(Translator.translate('Are you sure that you want to delete this template?'), this.urls.delete);
    }

    async load() {
        if (!this.forms.load?.validator.validate()) {
            return;
        }

        try {
            const formEl = document.getElementById(this.forms.load.formId);
            const formData = new FormData(formEl);
            const formAction = formEl.action;

            const result = await mahoFetch(formAction, {
                method: 'POST',
                body: formData,
            });

            // Leave the rich text editor first, so that it does not write its old content over the new one
            const type = Number(result.template_type);
            this.typeChange = type === EmailTemplateEditForm.TYPE_TEXT;
            this.toggleEditMode(this.typeChange ? 'plainonly' : this.htmlMode === 'html' ? 'html' : 'source');

            for (const [ key, value ] of Object.entries(result)) {
                const element = document.getElementById(key);
                if (element && key !== 'template_type') {
                    element.value = typeof value === 'string' ? value.trim() : value;
                }
                if (key === 'template_type' && this.elements.templateType && !this.typeChange) {
                    this.elements.templateType.value = String(type === EmailTemplateEditForm.TYPE_BUILDER ? type : EmailTemplateEditForm.TYPE_HTML);
                }

                if (key === 'orig_template_used_default_for') {
                    const usedDefaultFor = document.getElementById('used_default_for');
                    if (value) {
                        this.renderPaths(value, 'used_default_for');
                        toggleVis(usedDefaultFor, true);
                    } else {
                        toggleVis(usedDefaultFor, false);
                    }
                }
            }

            this.getEditorInstance()?.syncPlainToWysiwyg();
            this.elements.templateStyles?.mahoCodeEditor?.load();
            if (type === EmailTemplateEditForm.TYPE_BUILDER) {
                this.toggleEditMode('builder');
            }

        } catch (error) {
            alert(`Failed to load template: ${error.message}`);
        }
    }

    renderPaths(paths, fieldId) {
        const td = document.getElementById(fieldId)?.querySelector('td.value');
        if (td) {
            td.innerHTML = this.parsePath(paths, '<span class="path-delimiter">&nbsp;-&gt;&nbsp;</span>', '<br>');
        }
    }

    parsePath(value, pathDelimiter, lineDelimiter) {
        if (Array.isArray(value)) {
            const result = [];
            for (let i = 0; i < value.length; i++) {
                result.push(this.parsePath(value[i], pathDelimiter, pathDelimiter));
            }
            return result.join(lineDelimiter);
        }

        if (typeof value === 'object' && value?.title) {
            value = (value.url ? `<a href="${value.url}">${value.title}</a>` : value.title) +
                    (value.scope ? `&nbsp;&nbsp;<span class="path-scope-label">${value.scope}</span>` : '');
        }

        return value;
    }

    openVariableChooser() {
        const variables = [];
        const addVariablesFromField = (fieldId) => {
            try {
                const field = document.getElementById(fieldId);
                const value = JSON.parse(field?.value ?? null);
                if (Array.isArray(value)) {
                    variables.push(...value);
                } else if (value && typeof value === 'object' && Array.isArray(value.value)) {
                    variables.push(value);
                }
            } catch (error) {
                console.error(`Failed to parse ${fieldId}:`, error);
            }
        }

        addVariablesFromField('variables');
        addVariablesFromField('template_variables');

        if (variables.length && this.elements.templateText?.id) {
            Variables.openVariableChooser(variables, { target_id: this.elements.templateText.id });
        }
    }
};
