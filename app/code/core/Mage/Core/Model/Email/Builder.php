<?php

/**
 * The blocks that the email builder offers in the editor and renders in an email, from the config.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Model_Email_Builder
{
    public const string XML_PATH_BLOCKS = 'global/email_builder/blocks';

    /**
     * The renderer of each block that has one, by the data-type of the element that the page builder writes.
     *
     * @return array<string, \Maho\Email\BlockRenderer>
     */
    public function getBlockRenderers(): array
    {
        $renderers = [];
        foreach ($this->getBlocks() as $code => $block) {
            $class = $block['renderer'] ?? '';
            if ($class === '') {
                continue;
            }
            $type = $block['data_type'] ?? '';
            $renderer = $type !== '' && class_exists($class) ? new $class() : null;
            if (!$renderer instanceof \Maho\Email\BlockRenderer) {
                throw new \LogicException("The email builder block '{$code}' needs a data_type and a renderer that implements Maho\\Email\\BlockRenderer.");
            }
            $renderers[$type] = $renderer;
        }
        return $renderers;
    }

    /**
     * The config of the page builder for an email: the sections of its Blocks pane that an email can show. A
     * section gives the presets that it offers, or true for all its items.
     *
     * @return array{sections: array<string, true|list<string>>}
     */
    public function getEditorConfig(): array
    {
        $sections = [];
        foreach ($this->getBlocks() as $block) {
            $section = $block['editor_section'] ?? '';
            if ($section === '') {
                continue;
            }
            $presets = array_values(array_filter(
                array_map(trim(...), explode(',', $block['editor_presets'] ?? '')),
                static fn(string $preset): bool => $preset !== '',
            ));
            $sections[$section] = $presets === [] ? true : $presets;
        }
        return ['sections' => $sections];
    }

    /**
     * @return array<string, array<string, string>> the values of each block of the config, by block code
     */
    protected function getBlocks(): array
    {
        $node = Mage::getConfig()->getNode(self::XML_PATH_BLOCKS);
        $blocks = [];
        foreach ($node ? $node->children() : [] as $code => $block) {
            foreach ($block->children() as $key => $value) {
                $blocks[(string) $code][(string) $key] = trim((string) $value);
            }
        }
        return $blocks;
    }
}
