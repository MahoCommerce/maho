<?php

/**
 * Writes the export of a privacy request as a ZIP file with data.json, for a program, and data.html, for a person.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

class Maho_PrivacyCenter_Model_Export_Archive
{
    private const int JSON_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    /**
     * Write the data that $exporters find for $subject to a new file in the privacy_exports storage mount, and return
     * the path of the file. Each record goes to the disk before the exporter reads the next one.
     *
     * @param array<string, Maho_PrivacyCenter_Model_Export_AbstractExporter> $exporters
     */
    public function write(Maho_PrivacyCenter_Model_Request $request, Maho_PrivacyCenter_Model_Subject $subject, array $exporters): string
    {
        $helper = Mage::helper('privacycenter');
        $files = [];
        try {
            foreach (['zip', 'json', 'html'] as $type) {
                $files[$type] = (string) tempnam(sys_get_temp_dir(), 'privacy');
            }
            $json = $this->open($files['json']);
            $html = $this->open($files['html']);
            $generatedAt = Mage_Core_Model_Locale::nowUtc();
            $this->writeHeader($json, $html, $request, $generatedAt);
            $first = true;
            foreach ($exporters as $code => $exporter) {
                fwrite($json, ($first ? '' : ',') . "\n        " . $this->encode($code, 2) . ': ');
                fwrite($html, '<h2>' . $this->escape($exporter->getLabel()) . '</h2>');
                $this->writeSection($json, $html, $exporter->export($subject));
                $first = false;
            }
            fwrite($json, ($first ? '' : "\n    ") . "}\n}");
            fwrite($html, '</body></html>');
            fclose($json);
            fclose($html);

            $zip = new ZipArchive();
            if ($zip->open($files['zip'], ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot create the ZIP file of the export');
            }
            $zip->addFile($files['json'], 'data.json');
            $zip->addFile($files['html'], 'data.html');
            if (!$zip->close()) {
                throw new RuntimeException('Cannot write the ZIP file of the export');
            }

            $path = sprintf('%d/%s.zip', (int) $request->getId(), bin2hex(random_bytes(16)));
            $helper->getStorage()->copyFromLocalFile($files['zip'], $path);
            return $path;
        } finally {
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    /**
     * @return resource
     */
    protected function open(string $file): mixed
    {
        $handle = fopen($file, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Cannot write the temporary file of the export');
        }
        return $handle;
    }

    /**
     * @param resource $json
     * @param resource $html
     */
    protected function writeHeader(mixed $json, mixed $html, Maho_PrivacyCenter_Model_Request $request, string $generatedAt): void
    {
        $helper = Mage::helper('privacycenter');
        fwrite($json, "{\n    \"email\": " . $this->encode((string) $request->getEmail(), 1)
            . ",\n    \"generated_at\": " . $this->encode($generatedAt, 1) . ",\n    \"sections\": {");

        $title = $helper->__('Your Personal Data');
        fwrite($html, '<!doctype html><html><head><meta charset="utf-8"><title>' . $this->escape($title) . '</title>'
            . '<style>body{font-family:system-ui,sans-serif;margin:2rem;color:#111}table{border-collapse:collapse;margin:.5rem 0 1.5rem}'
            . 'th,td{border:1px solid #ccc;padding:.25rem .5rem;text-align:left;vertical-align:top}th{background:#f4f4f4}</style>'
            . '</head><body><h1>' . $this->escape($title) . '</h1><p>'
            . $this->escape($helper->__('Email: %s', (string) $request->getEmail())) . '<br>'
            . $this->escape($helper->__('Generated at: %s UTC', $generatedAt)) . '</p>');
    }

    /**
     * Write the data of one exporter. An array is already in memory, so it goes out in one piece. A generator goes
     * out one record at a time.
     *
     * @param resource $json
     * @param resource $html
     * @param iterable<array-key, mixed> $data
     */
    protected function writeSection(mixed $json, mixed $html, iterable $data): void
    {
        $noData = '<p>' . $this->escape(Mage::helper('privacycenter')->__('No data.')) . '</p>';
        if (is_array($data)) {
            fwrite($json, $this->encode($data, 2));
            fwrite($html, $data === [] ? $noData : $this->renderValue($data));
            return;
        }

        $count = 0;
        foreach ($data as $record) {
            fwrite($json, ($count === 0 ? '[' : ',') . "\n            " . $this->encode($record, 3));
            fwrite($html, $this->renderValue($record));
            $count++;
        }
        fwrite($json, $count === 0 ? '[]' : "\n        ]");
        if ($count === 0) {
            fwrite($html, $noData);
        }
    }

    /**
     * $value as pretty JSON, with each line after the first one indented by $depth levels, so that it fits at that
     * depth of the document.
     */
    protected function encode(mixed $value, int $depth): string
    {
        return str_replace("\n", "\n" . str_repeat('    ', $depth), json_encode($value, self::JSON_FLAGS));
    }

    protected function renderValue(mixed $value): string
    {
        if (!is_array($value)) {
            return $this->escape(is_bool($value) ? ($value ? 'true' : 'false') : (string) $value);
        }
        if ($value === []) {
            return '';
        }
        if (array_is_list($value) && is_array($value[0])) {
            $html = '';
            foreach ($value as $item) {
                $html .= $this->renderValue($item);
            }
            return $html;
        }
        $html = '<table>';
        foreach ($value as $key => $item) {
            $html .= '<tr><th>' . $this->escape((string) $key) . '</th><td>' . $this->renderValue($item) . '</td></tr>';
        }
        return $html . '</table>';
    }

    protected function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
