<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_MediaCleaner
 */

declare(strict_types=1);

use League\Flysystem\FilesystemException;
use Maho\Storage\Mount;

class Maho_MediaCleaner_Helper_Data extends Mage_Core_Helper_Abstract
{
    /** A scan never lists a file below a folder with one of these names. */
    public const array EXCLUDED_NAMES = ['cache', 'watermark', 'optimized', '.thumbs'];

    /** The directory on the media mount that holds the files of a scan type, or null for an unknown type. */
    public function getStorageDirByType(string $type): ?string
    {
        return match ($type) {
            'category'      => 'catalog/category',
            'product'       => 'catalog/product',
            'product_cache' => 'catalog/product/cache',
            'wysiwyg'       => 'wysiwyg',
            default         => null,
        };
    }

    /**
     * The mount path of a scan result, or null when the type is unknown or the path leaves its directory.
     */
    public function getImageStoragePath(Mount $mount, string $type, string $path): ?string
    {
        $directory = $this->getStorageDirByType($type);
        if ($directory === null) {
            return null;
        }

        return \Maho\Io::getPathWithinMount($mount, $directory, $path);
    }

    /**
     * Every file below $directory on the mount, relative to $directory, in sorted order.
     *
     * @return list<string>
     * @throws FilesystemException
     */
    public function listAllFiles(Mount $mount, string $directory): array
    {
        $directory = trim($directory, '/');
        $prefix = $directory === '' ? '' : $directory . '/';
        $files = [];
        foreach ($mount->listFiles($directory) as $item) {
            if (str_starts_with($item->path(), $prefix)) {
                $files[] = substr($item->path(), strlen($prefix));
            }
        }
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * The files below $directory on the mount that a scan examines, relative to $directory. Each
     * folder directly below $directory is one deep listing, which reads many files with each
     * request to a bucket.
     *
     * @param (callable(int $done, int $total): void)|null $onProgress called after each folder
     * @return list<string>
     * @throws FilesystemException
     */
    public function listScannedFiles(Mount $mount, string $directory, ?callable $onProgress = null): array
    {
        $directory = trim($directory, '/');
        $blacklistedPatterns = $this->getBlacklistedPatterns();
        $files = [];
        $folders = [];
        foreach ($mount->listContents($directory, false) as $item) {
            $file = ltrim(substr($item->path(), strlen($directory)), '/');
            if ($this->isExcluded($file, $directory, $blacklistedPatterns)) {
                continue;
            }
            if ($item->isDir()) {
                $folders[] = $item->path();
            } else {
                $files[] = $file;
            }
        }

        foreach ($folders as $i => $folder) {
            foreach ($mount->listFiles($folder) as $item) {
                $file = ltrim(substr($item->path(), strlen($directory)), '/');
                if (!$this->isExcluded($file, $directory, $blacklistedPatterns)) {
                    $files[] = $file;
                }
            }
            $onProgress !== null && $onProgress($i + 1, count($folders));
        }
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * Remove the files that are below an excluded folder or that match a blacklist pattern.
     *
     * @param list<string> $files paths relative to $directory
     * @param list<string> $blacklistedPatterns
     * @return list<string>
     */
    public function filterFiles(array $files, string $directory, array $blacklistedPatterns): array
    {
        return array_values(array_filter(
            $files,
            fn(string $file): bool => !$this->isExcluded($file, $directory, $blacklistedPatterns),
        ));
    }

    /**
     * True when a folder or the file in $file has an excluded name, or matches a blacklist pattern.
     * The patterns apply to the path relative to the media mount, like "wysiwyg/images2021".
     *
     * @param list<string> $blacklistedPatterns
     */
    public function isExcluded(string $file, string $directory, array $blacklistedPatterns): bool
    {
        $directory = trim($directory, '/');
        $path = $directory === '' ? '' : '/' . $directory;
        foreach (explode('/', $file) as $segment) {
            if (in_array($segment, self::EXCLUDED_NAMES, true)) {
                return true;
            }
            $path .= '/' . $segment;
            if ($this->isBlacklisted($path, $blacklistedPatterns)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The files of the product image cache that no page links to, relative to catalog/product/cache.
     * Each folder of originals and each "cache/{settings hash}/{width}" folder is one deep listing.
     *
     * @param (callable(int $done, int $total): void)|null $onProgress called after each folder
     * @return list<string>
     * @throws FilesystemException
     */
    public function findUnusedProductCacheFiles(Mount $mount, ?callable $onProgress = null): array
    {
        $root = 'catalog/product';
        $cacheFiles = [];
        $sourceFiles = [];
        $folders = [];
        $add = function (string $path) use ($root, &$cacheFiles, &$sourceFiles): void {
            $file = substr($path, strlen($root) + 1);
            if (str_starts_with($file, 'cache/')) {
                $cacheFiles[] = substr($file, strlen('cache/'));
            } else {
                $sourceFiles[$file] = true;
            }
        };

        // The cache holds most files, so each of its "{hash}/{width}" folders is a listing of its own
        $pending = [[$root, 0]];
        while ($pending !== []) {
            [$folder, $depth] = array_pop($pending);
            foreach ($mount->listContents($folder, false) as $item) {
                if (!$item->isDir()) {
                    $add($item->path());
                } elseif (($depth === 0 && $item->path() === "{$root}/cache") || $depth === 1) {
                    $pending[] = [$item->path(), $depth + 1];
                } else {
                    $folders[] = $item->path();
                }
            }
        }

        foreach ($folders as $i => $folder) {
            foreach ($mount->listFiles($folder) as $item) {
                $add($item->path());
            }
            $onProgress !== null && $onProgress($i + 1, count($folders));
        }

        $cacheFiles = $this->filterFiles($cacheFiles, 'catalog/product/cache', $this->getBlacklistedPatterns());
        $settingsList = Mage::getSingleton('core/image_config')->getAllSettings(Mage_Catalog_Model_Product_Image_Provider::ENTITY);

        return $this->getUnusedProductCacheFiles($cacheFiles, $sourceFiles, $settingsList);
    }

    /**
     * A cache file is "{settings hash}/{width}/{a}/{b}/{name}", see Mage_Core_Model_Image_Set::buildPath().
     * It is unused when no store view uses its settings or its width, or when it is not the file
     * that those settings give to a source in $sourceFiles.
     *
     * @param list<string> $cacheFiles paths relative to catalog/product/cache
     * @param array<string, true> $sourceFiles paths relative to catalog/product
     * @param array<string, Mage_Core_Model_Image_Settings> $settingsList the settings that store views use, by hash
     * @return list<string>
     */
    public function getUnusedProductCacheFiles(array $cacheFiles, array $sourceFiles, array $settingsList): array
    {
        $source = 'catalog/product';
        $unusedFiles = [];
        foreach ($cacheFiles as $cacheFile) {
            $parsed = Mage_Core_Model_Image_Set::parsePath($source, "{$source}/" . Mage_Core_Model_Image_Set::CACHE_FOLDER . "/{$cacheFile}", $settingsList);
            $used = $parsed !== null && array_any(
                $parsed[2],
                fn(string $sourcePath): bool => isset($sourceFiles[substr($sourcePath, strlen($source) + 1)]),
            );
            if (!$used) {
                $unusedFiles[] = $cacheFile;
            }
        }

        return $unusedFiles;
    }

    /**
     * The files in $files that no content in $contents names. $files are relative to the wysiwyg
     * directory, and a content names a file with its path below the media URL, like "wysiwyg/a.jpg".
     *
     * @param list<string> $files
     * @param list<string> $contents
     * @return list<string>
     */
    public function getUnusedWysiwygFiles(array $files, array $contents, bool $swatchesEnabled): array
    {
        $unusedFiles = [];
        foreach ($files as $file) {
            $mediaPath = 'wysiwyg/' . $file;
            if ($swatchesEnabled && fnmatch('wysiwyg/swatches/*', $mediaPath)) {
                continue;
            }
            if (array_any($contents, fn(string $content): bool => stripos($content, $mediaPath) !== false)) {
                continue;
            }
            $unusedFiles[] = $file;
        }

        return $unusedFiles;
    }

    /**
     * Delete the file of a scan result. A file that is already gone counts as deleted.
     * A path that leaves its directory is never touched on the mount and counts as deleted too,
     * because it cannot name a file of the scan.
     */
    public function deleteImageFile(Mount $mount, string $type, string $path): bool
    {
        $file = $this->getImageStoragePath($mount, $type, $path);
        if ($file === null) {
            return true;
        }

        try {
            $mount->delete($file);
            $imageFile = Mage::getSingleton('core/image_resizer')->findSourceFile($file);
            if ($imageFile !== null) {
                Mage::getSingleton('core/image_resizer')->deleteFiles(...$imageFile);
            }
        } catch (FilesystemException $e) {
            Mage::logException($e);
            return false;
        }

        return true;
    }

    /**
     * Delete everything below $directory on the mount and keep the directory. An empty $directory
     * is the mount root. Returns false when a new listing still finds a file.
     */
    public function flushDirectory(Mount $mount, string $directory): bool
    {
        try {
            foreach ($mount->listContents($directory, false)->toArray() as $item) {
                if ($item->isDir()) {
                    $mount->deleteDirectory($item->path());
                } else {
                    $mount->delete($item->path());
                }
            }
        } catch (FilesystemException $e) {
            Mage::logException($e);
        }

        try {
            return $this->listAllFiles($mount, $directory) === [];
        } catch (FilesystemException $e) {
            Mage::logException($e);
            return false;
        }
    }

    /**
     * @return list<string|false>
     */
    public function getAllCSSFilesContents(): array
    {
        $files = $this->getAllCSSFiles(Mage::getBaseDir('skin') . '/frontend');
        foreach ($files as $k => $cssFilePath) {
            $files[$k] = file_get_contents($cssFilePath);
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    public function getAllCSSFiles(string $dir): array
    {
        $result = [];
        $root = scandir($dir);
        foreach ($root as $value) {
            if ($value === '.' || $value === '..') {
                continue;
            }
            if (str_ends_with($value, '.css') && is_file("$dir/$value")) {
                $result[] = "$dir/$value";
                continue;
            }

            if (is_dir("$dir/$value")) {
                foreach ($this->getAllCSSFiles("$dir/$value") as $file) {
                    $result[] = $file;
                }
            }
        }
        return $result;
    }

    /**
     * @return list<string>
     */
    protected function getBlacklistedPatterns(): array
    {
        $blacklist = Mage::getStoreConfig('admin/mediacleaner/blacklist');
        if ($blacklist === null) {
            return [];
        }

        return array_values(array_filter(
            array_map(trim(...), preg_split('/\r\n|\r|\n/', (string) $blacklist)),
            fn(string $pattern): bool => $pattern !== '',
        ));
    }

    /**
     * @param list<string> $blacklistedPatterns
     */
    public function isBlacklisted(string $path, array $blacklistedPatterns): bool
    {
        return array_any($blacklistedPatterns, fn(string $blacklistedPattern): bool => fnmatch('*/' . $blacklistedPattern, $path));
    }
}
