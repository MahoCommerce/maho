<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Ai
 */

declare(strict_types=1);

class Maho_Ai_Model_Safety_OutputSanitizer
{
    /**
     * PII patterns — detects but doesn't block.
     *
     * Phone is the trickiest: a permissive `[\d\s\-\(\)]{10,}` matches order
     * IDs, invoice numbers and SKUs and floods the log. The patterns below
     * require recognisable phone shapes (E.164, or grouped digits with at
     * least one delimiter) so prose with stray long digit strings doesn't trip.
     */
    private const array PII_PATTERNS = [
        'email' => '/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/',
        'phone' => '/(?:\+\d{1,3}[\s\-]?)?\(?\d{2,4}\)?[\s\-]\d{2,4}[\s\-]\d{2,4}(?:[\s\-]\d{2,4})?/',
        'ssn'   => '/\b\d{3}[-\s]?\d{2}[-\s]?\d{4}\b/',
        'cc'    => '/\b(?:\d{4}[-\s]?){3}\d{4}\b/',
    ];

    /**
     * Sanitize AI output for safe use
     *
     * @param array{pii_flagged?: bool, pii_types?: list<string>} $metadata
     */
    public function sanitize(string $output, bool $isHtml = false, array &$metadata = []): string
    {
        if ($isHtml && Mage::getStoreConfigFlag('ai/safety/output_sanitize_html')) {
            $output = (string) Mage::helper('core/purifier')->purify($output);
        }

        if (Mage::getStoreConfigFlag('ai/safety/pii_detection')) {
            $this->detectPii($output, $metadata);
        }

        return $output;
    }

    /**
     * @param array{pii_flagged?: bool, pii_types?: list<string>} $metadata
     */
    private function detectPii(string $text, array &$metadata): void
    {
        $foundTypes = [];
        foreach (self::PII_PATTERNS as $type => $pattern) {
            if (preg_match($pattern, $text)) {
                $foundTypes[] = $type;
            }
        }

        if ($foundTypes !== []) {
            $metadata['pii_flagged'] = true;
            $metadata['pii_types'] = $foundTypes;
            Mage::log(
                sprintf('Maho AI: PII detected in output (%s)', implode(', ', $foundTypes)),
                Mage::LOG_WARNING,
                'ai.log',
            );
        }
    }
}
