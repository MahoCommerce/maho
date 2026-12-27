<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Convert\Parser;

use Maho\Convert\Mapper\Column;

class Csv extends AbstractParser
{
    #[\Override]
    public function parse(): static
    {
        $fDel = (string) $this->getVar('delimiter', ',');
        $fEnc = (string) $this->getVar('enclose', '"');
        $fEsc = (string) $this->getVar('escape', '\\');

        if ($fDel === '\\t') {
            $fDel = "\t";
        }

        // fixed for multibyte characters
        setlocale(LC_ALL, \Mage::app()->getLocale()->getLocaleCode() . '.UTF-8');

        $fp = tmpfile();
        fputs($fp, (string) $this->getData());
        fseek($fp, 0);

        $data = [];
        $fields = [];
        for ($i = 0; $line = fgetcsv($fp, 4096, $fDel, $fEnc, $fEsc); $i++) {
            if (0 === $i) {
                if ($this->getVar('fieldnames')) {
                    $fields = $line;
                    continue;
                }
                foreach (array_keys($line) as $j) {
                    $fields[$j] = 'column' . ($j + 1);
                }
            }
            $row = [];
            foreach ($fields as $j => $f) {
                $row[$f] = $line[$j];
            }
            $data[] = $row;
        }
        fclose($fp);
        $this->setData($data);
        return $this;
    }

    // experimental code
    public function parseTest(): static
    {
        $fDel = (string) $this->getVar('delimiter', ',');
        $fEnc = (string) $this->getVar('enclose', '"');
        $fEsc = (string) $this->getVar('escape', '\\');

        if ($fDel === '\\t') {
            $fDel = "\t";
        }

        // fixed for multibyte characters
        setlocale(LC_ALL, \Mage::app()->getLocale()->getLocaleCode() . '.UTF-8');

        $fp = tmpfile();
        fputs($fp, (string) $this->getData());
        fseek($fp, 0);

        $sessionId = \Mage::registry('current_dataflow_session_id');
        $import = \Mage::getModel('dataflow/import');
        $map = new Column();
        $fields = [];
        for ($i = 0; $line = fgetcsv($fp, 4096, $fDel, $fEnc, $fEsc); $i++) {
            if (0 === $i) {
                if ($this->getVar('fieldnames')) {
                    $fields = $line;
                    continue;
                }
                foreach (array_keys($line) as $j) {
                    $fields[$j] = 'column' . ($j + 1);
                }
            }
            $row = [];
            foreach ($fields as $j => $f) {
                $row[$f] = $line[$j];
            }
            $map->setData([$row]);
            $map->map();
            $row = $map->getData();
            $import->setImportId(0);
            $import->setSessionId($sessionId === null ? null : (int) $sessionId);
            $import->setSerialNumber($i);
            $import->setValue(serialize($row[0]));
            $import->save();
        }
        fclose($fp);
        unset($sessionId);
        return $this;
    }

    #[\Override]
    public function unparse(): static
    {
        $fDel = (string) $this->getVar('delimiter', ',');
        $fEnc = (string) $this->getVar('enclose', '"');
        $fEsc = (string) $this->getVar('escape', '\\');
        $lDel = "\r\n";

        if ($fDel === '\\t') {
            $fDel = "\t";
        }

        $data = $this->getData();
        $fields = $this->getGridFields($data);
        $lines = [];

        if ($this->getVar('fieldnames')) {
            $line = [];
            foreach ($fields as $f) {
                $line[] = $fEnc . str_replace(['"', '\\'], [$fEsc . '"', $fEsc . '\\'], $f) . $fEnc;
            }
            $lines[] = implode($fDel, $line);
        }
        foreach ($data as $row) {
            $line = [];
            foreach ($fields as $f) {
                /*
                if (isset($row[$f]) && (preg_match('\"', $row[$f]) || preg_match('\\', $row[$f]))) {
                    $tmp = str_replace('\\', '\\\\',$row[$f]);
                    echo str_replace('"', '\"',$tmp).'<br>';
                }
                */
                $v = isset($row[$f]) ? str_replace(['"', '\\'], [$fEnc . '"', $fEsc . '\\'], (string) $row[$f]) : '';

                $line[] = $fEnc . $v . $fEnc;
            }
            $lines[] = implode($fDel, $line);
        }
        $result = implode($lDel, $lines);
        $this->setData($result);

        return $this;
    }
}
