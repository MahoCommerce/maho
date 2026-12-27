// SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
// SPDX-License-Identifier: OSL-3.0

import { COLUMN_PRESETS, BENTO_PRESETS, ACCORDION_STYLES } from './extensions.js';

const columnIcon = (key) => key.endsWith('-equal') ? `columns-${COLUMN_PRESETS[key].columns}` : `columns-${key}`;

/**
 * The items of a section that an email can use. `config.email_builder.sections` comes from the blocks that the
 * store declares for the email builder: a section is true for all its items, or lists the presets that it offers.
 * A section that is not there is left out. Any other editor uses every item.
 */
const emailItems = (config, id, items) => {
    if (!config.email_builder) {
        return items;
    }
    const allowed = config.email_builder.sections?.[id];
    if (Array.isArray(allowed)) {
        return items.filter((item) => allowed.includes(item.args?.[0]));
    }
    return allowed ? items : [];
};

/**
 * The blocks that the editor inserts, in sections. The toolbar dropdowns and the
 * Blocks pane of the page builder both read this list, so a new preset shows in both.
 *
 * Each item has the shape of a toolbar dropdown item: `title`, `icon`, and either
 * `command` with `args` or `onClick`. An item with `enabled: false` is left out.
 */
export const blockRegistry = (setup) => {
    const config = setup.config ?? {};
    const sections = [
        {
            id: 'columns',
            title: 'Columns',
            icon: 'columns-2',
            items: Object.entries(COLUMN_PRESETS).map(([key, preset]) => ({
                title: preset.label, icon: columnIcon(key), command: 'insertColumns', args: [key],
            })),
        },
        {
            id: 'bento',
            title: 'Bento Grid',
            icon: 'bento-grid',
            items: Object.entries(BENTO_PRESETS).map(([key, preset]) => ({
                title: preset.label, icon: `bento-${key}`, command: 'insertBentoGrid', args: [key],
            })),
        },
        {
            id: 'accordion',
            title: 'Accordion',
            icon: 'accordion',
            items: Object.entries(ACCORDION_STYLES).map(([key, style]) => ({
                title: style.label, icon: key, command: 'insertAccordion', args: [key],
            })),
        },
        {
            id: 'media',
            title: 'Media',
            items: [
                { title: 'Insert Image', icon: 'image', command: 'insertMahoImage', enabled: Boolean(config.add_images) },
                { title: 'Insert Slideshow', icon: 'slideshow', command: 'insertMahoSlideshow', enabled: Boolean(config.add_images) && config.add_slideshows !== false },
            ],
        },
        {
            id: 'dynamic',
            title: 'Dynamic',
            items: [
                { title: 'Insert Widget', icon: 'widget', command: 'insertMahoWidget', enabled: Boolean(config.add_widgets) },
                { title: 'Insert Variable', icon: 'variable', command: 'insertMahoVariable', enabled: Boolean(config.add_variables || config.variable_groups_fields?.length) },
            ],
        },
        {
            id: 'text',
            title: 'Text',
            items: [
                { title: 'Paragraph', icon: 'paragraph', command: 'setParagraph' },
                { title: 'Heading', icon: 'heading', command: 'setHeading', args: [{ level: 2 }] },
                { title: 'Insert Table', icon: 'table', command: 'insertTable', args: [{ rows: 3, cols: 3, withHeaderRow: true }] },
                { title: 'Button', icon: 'button', command: 'openButtonDialog' },
            ],
        },
    ];

    return sections
        .map((section) => ({ ...section, items: emailItems(config, section.id, section.items).filter((item) => item.enabled ?? true) }))
        .filter((section) => section.items.length > 0);
};

/** The items of the registry with these titles, in this order, as buttons of the main toolbar. */
export const blockButtons = (setup, titles) => {
    const items = blockRegistry(setup).flatMap((section) => section.items);
    return titles.flatMap((title) => items.filter((item) => item.title === title)).map((item) => ({ type: 'button', ...item }));
};

/** A section of the registry as a dropdown of the main toolbar. */
export const blockDropdown = (setup, id) => {
    const section = blockRegistry(setup).find((item) => item.id === id);
    return section ? {
        type: 'dropdown',
        title: section.title,
        icon: section.icon,
        showTitle: false,
        showChevron: false,
        items: section.items,
    } : { type: 'button', enabled: false };
};
