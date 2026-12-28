<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI\Commands;

use Mage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

#[AsCommand(
    name: 'health-check',
    description: 'Health check your Maho project',
)]
class HealthCheck extends BaseMahoCommand
{
    public const array LEGACY_CORE_FILES = [
        'app/bootstrap.php',
        'app/Mage.php',
        'app/code/core',
    ];

    public const array DEPRECATED_FOLDERS = [
        'app/code/core/Zend',
        'lib/Cm',
        'lib/Credis',
        'lib/mcryptcompat',
        'lib/Pelago',
        'lib/phpseclib',
        'lib/Zend',
        'skin',
    ];

    public const array LEGACY_XML_SCAN_DIRS = [
        'app/code/local',
        'app/code/community',
    ];

    private const string DESIGN_PATH = 'app/design/frontend';
    private const string SKIN_PATH = 'public/skin/frontend';

    private const string UNDECRYPTABLE_ADVICE = 'They read as empty at runtime. This usually means the database was '
        . 'encrypted under a different key (a Magento/OpenMage import, or a copy from another install): restore '
        . 'the key those values were encrypted with in app/etc/local.xml, then run '
        . '"./maho sys:encryptionkey:regenerate". Otherwise, if they were stored unencrypted, re-enter them.';

    private const string LEGACY_ENCRYPTOR_ADVICE = 'This store runs on the legacy mcrypt encryptor '
        . '(mahocommerce/module-mcrypt-compat), so its key is an mcrypt one and libsodium key rules do not apply. '
        . 'Encryption works, but that module is a migration aid: run "./maho sys:encryptionkey:regenerate" to '
        . 'move to a libsodium key, then remove it.';

    private const string ATTRIBUTE_CODE_ADVICE = 'Open each attribute in the attribute page of its entity type in the '
        . 'admin, for example Catalog > Attributes > Manage Attributes, enter a code and save. If the entity type has '
        . 'no attribute page, set eav_attribute.attribute_code in the database or delete the row.';

    private const string FREE_SPECIAL_PRICE_ADVICE = 'Ignore a product that is free on purpose. In each other product, '
        . 'empty the Special Price field: 0 is a price, and an empty field means no special price.';

    private const int FREE_SPECIAL_PRICE_LIMIT = 20;

    /** Blowfish, the cipher module-mcrypt-compat defaults to, takes no longer key. */
    private const int MCRYPT_MAX_KEY_LENGTH = 56;

    private const string CATALOG_SCRIPTS_NOTE = 'This check does not scan the catalog. Run ./maho health-check --check-catalog-scripts '
        . 'to scan it (slow on large catalogs).';

    /**
     * Mapping of deprecated Varien_ classes to their Maho\ replacements
     */
    private const array VARIEN_TO_MAHO_MAP = [
        'Varien_Convert' => \Maho\Convert::class,
        'Varien_Convert_Action_Abstract' => \Maho\Convert\Action\AbstractAction::class,
        'Varien_Convert_Action_Interface' => \Maho\Convert\Action\ActionInterface::class,
        'Varien_Convert_Container_Abstract' => \Maho\Convert\Container\AbstractContainer::class,
        'Varien_Convert_Container_Interface' => \Maho\Convert\Container\ContainerInterface::class,
        'Varien_Convert_Mapper_Abstract' => \Maho\Convert\Mapper\AbstractMapper::class,
        'Varien_Convert_Mapper_Interface' => \Maho\Convert\Mapper\MapperInterface::class,
        'Varien_Convert_Parser_Abstract' => \Maho\Convert\Parser\AbstractParser::class,
        'Varien_Convert_Parser_Interface' => \Maho\Convert\Parser\ParserInterface::class,
        'Varien_Convert_Profile_Abstract' => \Maho\Convert\Profile\AbstractProfile::class,
        'Varien_Data_Collection' => \Maho\Data\Collection::class,
        'Varien_Data_Collection_Db' => \Maho\Data\Collection\Db::class,
        'Varien_Data_Collection_Filesystem' => \Maho\Data\Collection\Filesystem::class,
        'Varien_Data_Form' => \Maho\Data\Form::class,
        'Varien_Data_Form_Abstract' => \Maho\Data\Form\AbstractForm::class,
        'Varien_Data_Form_Element_Abstract' => \Maho\Data\Form\Element\AbstractElement::class,
        'Varien_Data_Form_Element_Renderer_Interface' => \Maho\Data\Form\Element\Renderer\RendererInterface::class,
        'Varien_Data_Form_Filter_Interface' => \Maho\Data\Form\Filter\FilterInterface::class,
        'Varien_Data_Tree' => \Maho\Data\Tree::class,
        'Varien_Data_Tree_Node' => \Maho\Data\Tree\Node::class,
        'Varien_Data_Tree_Node_Collection' => \Maho\Data\Tree\Node\Collection::class,
        'Varien_Db_Adapter_Interface' => \Maho\Db\Adapter\AdapterInterface::class,
        'Varien_Db_Adapter_Pdo_Mysql' => \Maho\Db\Adapter\Pdo\Mysql::class,
        'Varien_Db_Ddl_Table' => \Maho\Db\Ddl\Table::class,
        'Varien_Db_Expr' => \Maho\Db\Expr::class,
        'Varien_Db_Select' => \Maho\Db\Select::class,
        'Varien_Db_Helper' => \Maho\Db\Helper::class,
        'Varien_Event' => \Maho\Event::class,
        'Varien_Event_Collection' => \Maho\Event\Collection::class,
        'Varien_Event_Observer' => \Maho\Event\Observer::class,
        'Varien_Event_Observer_Collection' => \Maho\Event\Observer\Collection::class,
        'Varien_File_Csv' => \Maho\File\Csv::class,
        'Varien_File_Uploader' => \Maho\File\Uploader::class,
        'Varien_Filter_Array' => \Maho\Filter\ArrayFilter::class,
        'Varien_Filter_Object' => \Maho\Filter\ObjectFilter::class,
        'Varien_Filter_Template' => \Maho\Filter\Template::class,
        'Varien_Filter_Template_Tokenizer_Abstract' => \Maho\Filter\Template\Tokenizer\AbstractTokenizer::class,
        'Varien_Io_Abstract' => \Maho\Io::class,
        'Varien_Io_File' => \Maho\Io\File::class,
        'Varien_Io_Ftp' => \Maho\Io\Ftp::class,
        'Varien_Io_Interface' => \Maho\Io\IoInterface::class,
        'Varien_Io_Sftp' => \Maho\Io\Sftp::class,
        'Varien_Object' => \Maho\DataObject::class,
        'Varien_Object_Cache' => \Maho\DataObject\Cache::class,
        'Varien_Object_Mapper' => \Maho\DataObject\Mapper::class, // @phpstan-ignore classConstant.deprecatedClass
        'Varien_Simplexml_Config' => \Maho\Simplexml\Config::class,
        'Varien_Simplexml_Element' => \Maho\Simplexml\Element::class,
        'Varien_Exception' => \Maho\Exception::class,
        'Varien_Profiler' => \Maho\Profiler::class,
    ];

    public static function isComposerAutoloaderOptimized(): bool
    {
        foreach (spl_autoload_functions() as $autoloader) {
            if (is_array($autoloader) && $autoloader[0] instanceof \Composer\Autoload\ClassLoader) {
                return isset($autoloader[0]->getClassMap()['Mage_Core_Model_App']);
            }
        }
        return false;
    }

    /**
     * @param array<string> $paths
     * @return array<string>
     */
    public static function findExistingPaths(array $paths): array
    {
        $existing = [];
        foreach ($paths as $path) {
            if (file_exists(MAHO_ROOT_DIR . "/{$path}")) {
                $existing[] = $path;
            }
        }
        return $existing;
    }

    /**
     * @return array<string>
     */
    public static function findOrphanedResourceIds(string $type): array
    {
        $rulesResource = Mage::getResourceModel("{$type}/rules");
        if (!method_exists($rulesResource, 'getOrphanedResourcesCollection')) {
            throw new \RuntimeException("Unable to load {$type}/rules resource model");
        }

        $collection = $rulesResource->getOrphanedResourcesCollection();
        $orphanedIds = [];
        foreach ($collection as $item) {
            $orphanedIds[] = $item->getResourceId();
        }
        return $orphanedIds;
    }

    /**
     * Tables still on a non-transactional engine, name => engine. Empty on
     * PostgreSQL and SQLite, which have no storage-engine concept.
     *
     * @return array<string, string>
     */
    public static function findLegacyEngineTables(): array
    {
        $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
        if (!($adapter instanceof \Maho\Db\Adapter\Pdo\Mysql)) {
            return [];
        }

        return \Maho\Db\Schema\Applier::legacyEngineTables(
            $adapter->getConnection(),
            \Maho\Db\Schema\Collector::tablePrefix(),
        );
    }

    /**
     * Tables that still hold utf8mb3 text, name => table collation. Empty on
     * PostgreSQL and SQLite, which already store 4-byte characters.
     *
     * @return array<string, string>
     */
    public static function findLegacyCharsetTables(): array
    {
        $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
        if (!($adapter instanceof \Maho\Db\Adapter\Pdo\Mysql)) {
            return [];
        }

        return \Maho\Db\Schema\Applier::legacyCharsetTables(
            $adapter->getConnection(),
            \Maho\Db\Schema\Collector::tablePrefix(),
        );
    }

    /**
     * Tables holding enough reclaimable free space to be worth a rebuild.
     * Works on all three backends, each measuring its own form of bloat.
     *
     * @return list<array{table: string, total: int, reclaimable: int, ratio: float, detail: string}>
     */
    public static function findBloatedTables(): array
    {
        $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');

        return \MahoCLI\Helper\TableBloatScanner::scan($adapter, \Maho\Db\Schema\Collector::tablePrefix());
    }

    /**
     * @return list<array{section: string, label: string, code: string, active: bool, model: string, reason: string, paths: list<string>}>
     */
    public static function findPhantomMethods(): array
    {
        return \MahoCLI\Helper\PhantomMethodScanner::scan();
    }

    /**
     * @return array{unclaimed: list<array{section: string, rows: int}>, disabled: list<array{section: string, module: string, rows: int}>}
     */
    public static function findUnclaimedConfigSections(): array
    {
        return \MahoCLI\Helper\UnclaimedConfigScanner::scan();
    }

    /**
     * @return array{stale: list<array{code: string, version: string}>, disabled: list<array{code: string, module: string}>}
     */
    public static function findStaleResourceVersions(): array
    {
        return \MahoCLI\Helper\StaleModuleVersionScanner::scan();
    }

    /**
     * @return array{unclaimed: list<string>, disabled: list<array{table: string, module: string}>}
     */
    public static function findUnclaimedTables(): array
    {
        return \MahoCLI\Helper\UnclaimedTableScanner::scan();
    }

    /**
     * @return list<array{kind: string, name: string, target: string, reason: string}>
     */
    public static function findStaleRegistrations(): array
    {
        return \MahoCLI\Helper\StaleRegistrationScanner::scan();
    }

    /**
     * EAV attributes with no attribute code. Mage_Eav_Model_Config ignores them.
     *
     * @return list<array{id: int, entity_type: string, label: string}>
     */
    public static function findAttributesWithoutCode(): array
    {
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $select = $adapter->select()
            ->from(['a' => $resource->getTableName('eav/attribute')], ['attribute_id', 'frontend_label'])
            ->join(['t' => $resource->getTableName('eav/entity_type')], 't.entity_type_id = a.entity_type_id', ['entity_type_code'])
            ->where("a.attribute_code IS NULL OR a.attribute_code = ''")
            ->order('a.attribute_id');

        $attributes = [];
        foreach ($adapter->fetchAll($select) as $row) {
            $attributes[] = [
                'id' => (int) $row['attribute_id'],
                'entity_type' => (string) $row['entity_type_code'],
                'label' => (string) $row['frontend_label'],
            ];
        }
        return $attributes;
    }

    /**
     * Products with a special price of 0, which makes them free. A bundle ignores a special price of 0.
     *
     * @return array{total: int, products: list<array{sku: string, store_id: int}>} the first products, and the number of all
     */
    public static function findFreeSpecialPrices(): array
    {
        $price = Mage::getSingleton('eav/config')->getAttribute(\Mage_Catalog_Model_Product::ENTITY, 'special_price');
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');

        $select = $adapter->select()
            ->from(['p' => $price->getBackendTable()], ['store_id'])
            ->join(['e' => $resource->getTableName('catalog/product')], 'e.entity_id = p.entity_id', ['sku'])
            ->where('p.attribute_id = ?', (int) $price->getId())
            ->where('p.value = 0')
            ->where('e.type_id <> ?', \Mage_Catalog_Model_Product_Type::TYPE_BUNDLE);

        $total = (int) $adapter->fetchOne((clone $select)->reset(\Maho\Db\Select::COLUMNS)->columns(new \Maho\Db\Expr('COUNT(*)')));

        $products = [];
        foreach ($adapter->fetchAll($select->order(['e.sku', 'p.store_id'])->limit(self::FREE_SPECIAL_PRICE_LIMIT)) as $row) {
            $products[] = ['sku' => (string) $row['sku'], 'store_id' => (int) $row['store_id']];
        }
        return ['total' => $total, 'products' => $products];
    }

    /**
     * Scans user code (app/code/local and app/code/community) for legacy XML config
     * declarations that have PHP-attribute equivalents introduced in v26.5.
     *
     * @return array{
     *     routes: list<array{module: string, file: string, frontName: string, area: string}>,
     *     observers: list<array{module: string, file: string, count: int}>,
     *     cron: list<array{module: string, file: string, count: int}>
     * }
     */
    public static function findLegacyXmlConfig(): array
    {
        $findings = ['routes' => [], 'observers' => [], 'cron' => []];

        foreach (self::LEGACY_XML_SCAN_DIRS as $dir) {
            $base = MAHO_ROOT_DIR . '/' . $dir;
            if (!is_dir($base)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($base, \RecursiveDirectoryIterator::SKIP_DOTS),
            );

            foreach ($iterator as $file) {
                if ($file->getFilename() !== 'config.xml') {
                    continue;
                }

                $relPath = str_replace(MAHO_ROOT_DIR . '/', '', $file->getPathname());
                $parts = explode('/', $relPath);
                // Expected layout: app/code/{pool}/{Vendor}/{Module}/etc/config.xml
                if (count($parts) < 7 || $parts[5] !== 'etc') {
                    continue;
                }
                $moduleName = $parts[3] . '_' . $parts[4];

                $xml = self::loadXmlFile($file->getPathname());
                if ($xml === false) {
                    continue;
                }

                // Legacy router declarations: <{area}><routers><X><use>{type}</use>
                $areaUseMap = ['frontend' => 'standard', 'admin' => 'admin', 'install' => 'install'];
                foreach ($areaUseMap as $area => $expectedUse) {
                    if (!isset($xml->{$area}->routers)) {
                        continue;
                    }
                    foreach ($xml->{$area}->routers->children() as $routerCode => $routerNode) {
                        $use = (string) ($routerNode->use ?? '');
                        if ($use !== $expectedUse) {
                            continue;
                        }
                        $frontName = (string) ($routerNode->args->frontName ?? $routerCode);
                        $findings['routes'][] = [
                            'module' => $moduleName,
                            'file' => $relPath,
                            'frontName' => $frontName,
                            'area' => $area,
                        ];
                    }
                }

                // Legacy observer declarations: <events> blocks under any scope
                $observerCount = 0;
                foreach (['global', 'frontend', 'adminhtml', 'crontab'] as $scope) {
                    if (!isset($xml->{$scope}->events)) {
                        continue;
                    }
                    foreach ($xml->{$scope}->events->children() as $eventNode) {
                        if (isset($eventNode->observers)) {
                            $observerCount += count($eventNode->observers->children());
                        }
                    }
                }
                if ($observerCount > 0) {
                    $findings['observers'][] = [
                        'module' => $moduleName,
                        'file' => $relPath,
                        'count' => $observerCount,
                    ];
                }

                // Legacy cron declarations: <crontab><jobs><X><run>
                $cronCount = 0;
                if (isset($xml->crontab->jobs)) {
                    foreach ($xml->crontab->jobs->children() as $jobNode) {
                        if (isset($jobNode->run)) {
                            $cronCount++;
                        }
                    }
                }
                if ($cronCount > 0) {
                    $findings['cron'][] = [
                        'module' => $moduleName,
                        'file' => $relPath,
                        'count' => $cronCount,
                    ];
                }
            }
        }

        return $findings;
    }

    /**
     * Cron jobs still declared, usually in the database, with no code left to run them.
     * They are scheduled on every cron run, never execute, and are never cleaned up.
     *
     * @return array{
     *     orphans: list<array{job_code: string, reason: string, model: string, paths: list<string>, schedules: int, xml_declared: bool}>,
     *     stale: list<array{job_code: string, model: string, reason: string}>,
     *     disabled: list<array{job_code: string, module: string, paths: list<string>}>,
     *     dead: list<array{job_code: string, schedules: int, paths: list<string>}>,
     * }
     */
    public static function findOrphanedCronJobs(): array
    {
        $config = Mage::getConfig();
        $findings = ['orphans' => [], 'stale' => [], 'disabled' => [], 'dead' => []];
        ['paths' => $paths, 'declaring' => $declaringPaths] = self::findCronConfigPaths();

        // A code named by a config_path is owned too: rows saved there are overrides.
        $claimed = [];
        foreach (\Maho::getCompiledAttributes()['crontab'] ?? [] as $jobCode => $jobDef) {
            $jobCode = (string) $jobCode;
            $claimed[$jobCode] = true;
            self::claimCronConfigPath($claimed, (string) ($jobDef['config_path'] ?? ''));

            $alias = (string) ($jobDef['alias'] ?? '');
            $method = (string) ($jobDef['method'] ?? '');

            // A disabled module's alias cannot resolve even when its code is there.
            $module = (string) ($jobDef['module'] ?? '');
            if ($module !== '' && !Mage::helper('core')->isModuleEnabled($module)) {
                if ($config->getNode('modules/' . $module) !== false) {
                    $findings['disabled'][] = [
                        'job_code' => $jobCode,
                        'module' => $module,
                        'paths' => $paths[$jobCode] ?? [],
                    ];
                    continue;
                }
                // Undeclared module: the scheduler skips the job even when its code
                // still loads, and recompiling drops it from the registry.
                $findings['stale'][] = [
                    'job_code' => $jobCode,
                    'model' => $alias . '::' . $method,
                    'reason' => sprintf('module %s is no longer declared under app/etc/modules', $module),
                ];
                continue;
            }

            $reason = self::findMissingCronCallback($alias, $method);
            if ($reason !== null) {
                $findings['stale'][] = [
                    'job_code' => $jobCode,
                    'model' => $alias . '::' . $method,
                    'reason' => $reason,
                ];
            }
        }

        // The database rows arrive here: loadToXml() merges default-scope core_config_data
        // paths into the config tree under `default/`. Node precedence matches dispatch():
        // the `crontab/jobs` node wins when it carries a <run> node at all, even an empty
        // one (dispatch() falls back to `default/` only when the node or its <run> is
        // missing; an empty <run/> is used as-is and errors every schedule).
        $declared = [];
        $xmlDeclared = [];
        foreach (['default/crontab/jobs', 'crontab/jobs'] as $path) {
            $node = $config->getNode($path);
            if (!$node instanceof \Maho\Simplexml\Element) {
                continue;
            }
            $jobs = $node->asArray();
            if (!is_array($jobs)) {
                continue;
            }
            foreach ($jobs as $jobCode => $jobConfig) {
                $jobCode = (string) $jobCode;
                if ($path === 'crontab/jobs') {
                    $xmlDeclared[$jobCode] = true;
                }
                if (is_array($jobConfig)) {
                    $configPath = $jobConfig['schedule']['config_path'] ?? '';
                    self::claimCronConfigPath($claimed, is_scalar($configPath) ? (string) $configPath : '', $jobCode);
                }
                if (!isset($declared[$jobCode]) || (is_array($jobConfig) && array_key_exists('run', $jobConfig))) {
                    $declared[$jobCode] = $jobConfig;
                }
            }
        }

        foreach (array_keys($declaringPaths) as $jobCode) {
            $declared[$jobCode] ??= [];
        }

        $schedules = self::countCronSchedules();
        $disabledModuleJobs = null;

        foreach ($declared as $jobCode => $jobConfig) {
            $jobCode = (string) $jobCode;
            if (isset($claimed[$jobCode])) {
                continue;
            }

            $model = is_array($jobConfig) ? ($jobConfig['run']['model'] ?? '') : '';
            $model = is_scalar($model) ? trim((string) $model) : '';
            if ($model === '') {
                $reason = 'declares no run/model and no #[Maho\Config\CronJob] registers it';
            } elseif (!preg_match(\Mage_Cron_Model_Observer::REGEX_RUN_MODEL, $model, $run)) {
                $reason = 'run/model is not of the "model/class::method" form the scheduler requires';
            } else {
                $reason = self::findMissingCronCallback($run[1], $run[2]);
            }
            if ($reason === null) {
                continue;
            }

            $disabledModuleJobs ??= self::findDisabledModuleCronJobs();
            if (isset($disabledModuleJobs[$jobCode])) {
                $findings['disabled'][] = [
                    'job_code' => $jobCode,
                    'module' => $disabledModuleJobs[$jobCode],
                    'paths' => $paths[$jobCode] ?? [],
                ];
                continue;
            }

            $findings['orphans'][] = [
                'job_code' => $jobCode,
                'reason' => $reason,
                'model' => $model,
                'paths' => $paths[$jobCode] ?? [],
                'schedules' => $schedules[$jobCode] ?? 0,
                // A `default/` node no default-scope row explains must come from module XML.
                'xml_declared' => isset($xmlDeclared[$jobCode]) || !isset($declaringPaths[$jobCode]),
            ];
        }

        foreach ($schedules as $jobCode => $count) {
            if (isset($claimed[$jobCode]) || isset($declared[$jobCode])) {
                continue;
            }
            // A disabled module's XML never merges, so its rows are not "dead": the
            // declaration still exists and re-enabling the module revives the job.
            $disabledModuleJobs ??= self::findDisabledModuleCronJobs();
            if (isset($disabledModuleJobs[$jobCode])) {
                $findings['disabled'][] = [
                    'job_code' => $jobCode,
                    'module' => $disabledModuleJobs[$jobCode],
                    'paths' => $paths[$jobCode] ?? [],
                ];
                continue;
            }
            $findings['dead'][] = [
                'job_code' => (string) $jobCode,
                'schedules' => $count,
                'paths' => $paths[$jobCode] ?? [],
            ];
        }

        return $findings;
    }

    /**
     * Parse an XML file without leaking libxml warnings, false on failure.
     */
    private static function loadXmlFile(string $file): \SimpleXMLElement|false
    {
        $previousLibxmlErrors = libxml_use_internal_errors(true);
        try {
            return simplexml_load_file($file);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousLibxmlErrors);
        }
    }

    /**
     * $ownJobCode keeps a job's self-referential config_path from hiding the job itself.
     *
     * @param array<string, true> $claimed
     */
    private static function claimCronConfigPath(array &$claimed, string $configPath, ?string $ownJobCode = null): void
    {
        $segments = explode('/', $configPath);
        if (($segments[0] ?? '') === 'crontab' && ($segments[1] ?? '') === 'jobs'
            && ($segments[2] ?? '') !== '' && $segments[2] !== $ownJobCode
        ) {
            $claimed[$segments[2]] = true;
        }
    }

    /**
     * Why `alias::method` cannot be called, or null when it can.
     */
    private static function findMissingCronCallback(string $alias, string $method): ?string
    {
        return \MahoCLI\Helper\CallbackResolver::findMissingCallback($alias, $method);
    }

    /**
     * Every core_config_data path under crontab/jobs, grouped by job code. Only
     * default-scope rows merge into the tree the scheduler reads, so only those
     * codes count as declarations; the paths of every scope remain deletable.
     *
     * @return array{paths: array<string, list<string>>, declaring: array<string, true>}
     */
    private static function findCronConfigPaths(): array
    {
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');

        $select = $adapter->select()
            ->from($resource->getTableName('core/config_data'), ['path', 'scope'])
            ->where('path LIKE ?', 'crontab/jobs/%')
            ->order('path');

        $paths = [];
        $declaring = [];
        foreach ($adapter->fetchAll($select) as $row) {
            $path = (string) $row['path'];
            $jobCode = explode('/', $path)[2] ?? '';
            if ($jobCode === '') {
                continue;
            }
            if (!in_array($path, $paths[$jobCode] ?? [], true)) {
                $paths[$jobCode][] = $path;
            }
            if ((string) ($row['scope'] ?? '') === 'default') {
                $declaring[$jobCode] = true;
            }
        }

        return ['paths' => $paths, 'declaring' => $declaring];
    }

    /**
     * @return array<int|string, int> job code => number of cron_schedule rows
     */
    private static function countCronSchedules(): array
    {
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');

        $select = $adapter->select()
            ->from($resource->getTableName('cron/schedule'), ['job_code', 'total' => new \Maho\Db\Expr('COUNT(*)')])
            ->group('job_code');

        $counts = [];
        foreach ($adapter->fetchPairs($select) as $jobCode => $total) {
            $counts[$jobCode] = (int) $total;
        }

        return $counts;
    }

    /**
     * Cron jobs of an installed but disabled module. Its config.xml is never merged,
     * so they look like leftovers even though the code is there.
     *
     * @return array<string, string> job code => module name
     */
    private static function findDisabledModuleCronJobs(): array
    {
        $jobs = [];
        $modules = Mage::getConfig()->getNode('modules');
        if (!$modules instanceof \Maho\Simplexml\Element) {
            return $jobs;
        }

        foreach ($modules->children() as $moduleName => $moduleNode) {
            // Same predicate the config loader merges config.xml with.
            if ($moduleNode->is('active')) {
                continue;
            }
            $file = \Maho::findFile(Mage::getConfig()->getModuleDir('etc', $moduleName) . '/config.xml');
            if ($file === false) {
                continue;
            }

            $xml = self::loadXmlFile($file);
            if ($xml === false) {
                continue;
            }

            foreach ([$xml->crontab->jobs ?? null, $xml->default->crontab->jobs ?? null] as $node) {
                if ($node === null) {
                    continue;
                }
                foreach ($node->children() as $jobCode => $jobNode) {
                    if (isset($jobNode->run)) {
                        $jobs[(string) $jobCode] ??= $moduleName;
                    }
                }
            }
        }

        return $jobs;
    }

    /**
     * Delete the given config rows and the schedule rows of the given job codes. Paths
     * are passed in rather than built as a LIKE prefix, where an underscore in a job
     * code would act as a wildcard.
     *
     * @param list<string> $jobCodes
     * @param list<string> $configPaths
     * @return array{0: int, 1: int} rows deleted from core_config_data and cron_schedule
     */
    public static function purgeOrphanedCronJobs(array $jobCodes, array $configPaths): array
    {
        $resource = Mage::getSingleton('core/resource');
        $write = $resource->getConnection('core_write');

        $configRows = $configPaths === [] ? 0 : $write->delete(
            $resource->getTableName('core/config_data'),
            ['path IN (?)' => $configPaths],
        );

        $scheduleRows = $jobCodes === [] ? 0 : $write->delete(
            $resource->getTableName('cron/schedule'),
            ['job_code IN (?)' => $jobCodes],
        );

        if ($configRows > 0) {
            Mage::app()->cleanCache([\Mage_Core_Model_Config::CACHE_TAG]);
        }

        return [$configRows, $scheduleRows];
    }

    /**
     * Validate the configured encryption key, returning the reason it is unusable
     * or null when it is a proper libsodium key. Magento/OpenMage stores carry an
     * mcrypt key (32 hex characters by default, but the installer took any key up
     * to the Blowfish maximum): copied into local.xml as-is it is the wrong length
     * and often not even hex, so `Mage::getEncryptionKeyAsBinary()` throws on every
     * encrypt/decrypt.
     */
    public static function findEncryptionKeyIssue(#[\SensitiveParameter] string $key): ?string
    {
        if ($key === '') {
            return 'No encryption key configured in app/etc/local.xml (<crypt><key>). '
                . 'Nothing can be encrypted or decrypted without it.';
        }
        // An mcrypt key is the right key for an mcrypt encryptor, so judge it by that
        // cipher's rules. Under that module Mage_Core_Model_Encryption is its class,
        // which has neither validateKeyAsHex() nor the KEY_LENGTH_* constants below.
        if (self::isLegacyEncryptionActive()) {
            return self::findLegacyEncryptionKeyIssue($key);
        }
        if (Mage::helper('core')->validateKeyAsHex($key)) {
            return null;
        }
        if (strlen($key) !== \Mage_Core_Model_Encryption::KEY_LENGTH_HEX) {
            return sprintf(
                'The key in app/etc/local.xml is %d characters long, a libsodium key is %d hexadecimal ones. '
                . 'Stores migrated from Magento/OpenMage carry an mcrypt key (32 characters by default), which '
                . 'makes every encrypt/decrypt call fail. Install mahocommerce/module-mcrypt-compat, then run '
                . '"./maho sys:encryptionkey:regenerate" to re-encrypt your data under a new libsodium key.',
                strlen($key),
                \Mage_Core_Model_Encryption::KEY_LENGTH_HEX,
            );
        }

        return sprintf(
            'The key in app/etc/local.xml is %d characters long but is not hexadecimal, so it is not a libsodium '
            . 'key and every encrypt/decrypt call fails. Restore the key your data was encrypted under, or run '
            . '"./maho sys:encryptionkey:regenerate" if there is no encrypted data left to keep.',
            \Mage_Core_Model_Encryption::KEY_LENGTH_HEX,
        );
    }

    /**
     * True when the store still runs on the legacy mcrypt encryptor rather than libsodium.
     */
    public static function isLegacyEncryptionActive(): bool
    {
        return Mage::helper('core')->isLegacyEncryptor();
    }

    /**
     * Prove the store can encrypt a value and read it back, rather than deciding from the
     * key's shape whether it ought to be able to. Whatever the encryptor is, this is the
     * question the check exists to answer, and the answer cannot go stale.
     *
     * Every successful login also hashes and judges credentials through the same
     * encryptor (getHashPassword()/hashNeedsUpgrade()), so the probe exercises that
     * surface too: interface drift there breaks logins, not encrypt/decrypt.
     */
    public static function findEncryptionFailure(): ?string
    {
        $probe = 'maho-health-check-probe';
        try {
            $helper = Mage::helper('core');
            if ($helper->decrypt($helper->encrypt($probe)) !== $probe) {
                return 'Encryption is not working: a test value did not survive an encrypt/decrypt round trip.';
            }
            if ($helper->hashNeedsUpgrade($helper->getHashPassword($probe))) {
                return 'Credential hashing is not working: a freshly generated hash already reports it needs an upgrade.';
            }
            return null;
        } catch (\Throwable $e) {
            return sprintf('Encryption is not working: probing it failed with %s: %s.', $e::class, $e->getMessage());
        }
    }

    /**
     * The one verdict both the CLI output and getCheckResults() render: measured by
     * findEncryptionFailure(), explained by findEncryptionKeyIssue() where the key is
     * the cause and by the failure itself where it is not.
     *
     * @return array{failure: ?string, keyIssue: ?string, legacyOk: bool}
     */
    private static function encryptionVerdict(): array
    {
        $failure = self::findEncryptionFailure();
        return [
            'failure' => $failure,
            'keyIssue' => $failure === null ? null : (self::findEncryptionKeyIssue(Mage::getEncryptionKeyAsHex()) ?? $failure),
            'legacyOk' => $failure === null && self::isLegacyEncryptionActive(),
        ];
    }

    /**
     * Judge the key by the legacy encryptor's rules: Blowfish takes any key up to
     * MCRYPT_MAX_KEY_LENGTH bytes and nothing longer. Two states are broken rather
     * than merely dated, and both are silent at runtime, so the check must name them.
     */
    private static function findLegacyEncryptionKeyIssue(#[\SensitiveParameter] string $key): ?string
    {
        if (self::looksLikeSodiumKey($key)) {
            return 'The key in app/etc/local.xml is already a libsodium key, but the store still loads the '
                . 'legacy mcrypt encryptor from mahocommerce/module-mcrypt-compat, which cannot take a key '
                . 'this long: every encrypt and decrypt call throws. The key regeneration is done, so finish '
                . 'it with "composer remove mahocommerce/module-mcrypt-compat".';
        }
        if (strlen($key) > self::MCRYPT_MAX_KEY_LENGTH) {
            return sprintf(
                'The key in app/etc/local.xml is %d characters long, but the legacy mcrypt encryptor from '
                . 'mahocommerce/module-mcrypt-compat (Blowfish) takes at most %d, so every encrypt and '
                . 'decrypt call throws. Restore the key this store was encrypted under.',
                strlen($key),
                self::MCRYPT_MAX_KEY_LENGTH,
            );
        }

        return null;
    }

    /**
     * Shape test only, and deliberately not routed through the encryptor: under the
     * compat module that object has no validateKeyAsHex() to ask.
     */
    private static function looksLikeSodiumKey(#[\SensitiveParameter] string $key): bool
    {
        return strlen($key) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES * 2 && ctype_xdigit($key);
    }

    /**
     * Find encrypted values that no longer open under the current key, which is what
     * an imported Magento/OpenMage database looks like next to a freshly generated
     * key. Decryption yields an empty string rather than an error, so payment and
     * SMTP credentials read as blank instead of failing loudly.
     *
     * Scans core_config_data and admin_user only: both are small and bounded, and a
     * key mismatch fails every row anyway.
     *
     * @return list<string>
     */
    public static function findUndecryptableData(): array
    {
        // Values under the legacy encryptor are not sodium ciphertext and the key is
        // not hex, so getEncryptionKeyAsBinary() would throw before the first row.
        if (self::isLegacyEncryptionActive()) {
            return [];
        }
        if (self::findEncryptionKeyIssue(Mage::getEncryptionKeyAsHex()) !== null) {
            return [];
        }

        $key = Mage::getEncryptionKeyAsBinary();
        $resource = Mage::getSingleton('core/resource');
        $read = $resource->getConnection('core_read');
        $failures = [];

        $encryptedPaths = Mage::helper('core')->getEncryptedConfigPaths();
        if (!empty($encryptedPaths)) {
            $configTable = $resource->getTableName('core_config_data');
            $select = $read->select()
                ->from($configTable, ['config_id', 'path', 'value'])
                ->where('value IS NOT NULL')
                ->where("value != ''")
                ->where('path IN (?)', $encryptedPaths);
            foreach ($read->fetchAll($select) as $row) {
                if (!self::canDecrypt($key, (string) $row['value'])) {
                    $failures[] = sprintf('%s #%s (%s)', $configTable, $row['config_id'], $row['path']);
                }
            }
        }

        $adminTable = $resource->getTableName('admin_user');
        $select = $read->select()
            ->from($adminTable, ['user_id', 'twofa_secret'])
            ->where('twofa_secret IS NOT NULL')
            ->where("twofa_secret != ''");
        foreach ($read->fetchAll($select) as $row) {
            if (!self::canDecrypt($key, (string) $row['twofa_secret'])) {
                $failures[] = sprintf('%s #%s (twofa_secret)', $adminTable, $row['user_id']);
            }
        }
        sodium_memzero($key);

        return $failures;
    }

    /**
     * Decrypt without going through the encryptor, which logs an exception per
     * failure: a health check must not fill exception.log with its own findings.
     */
    private static function canDecrypt(#[\SensitiveParameter] string $key, string $value): bool
    {
        try {
            $decoded = sodium_base642bin($value, SODIUM_BASE64_VARIANT_ORIGINAL);
        } catch (\SodiumException) {
            return false;
        }
        if (strlen($decoded) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return false;
        }

        return sodium_crypto_secretbox_open(
            substr($decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $key,
        ) !== false;
    }

    /**
     * @param list<string> $failures
     */
    private static function formatUndecryptableSummary(array $failures): string
    {
        $shown = array_slice($failures, 0, 10);
        return sprintf(
            '%d encrypted value(s) cannot be decrypted with the current key: %s%s. %s',
            count($failures),
            implode(', ', $shown),
            count($failures) > count($shown) ? ', ...' : '',
            self::UNDECRYPTABLE_ADVICE,
        );
    }

    /**
     * @param list<array{severity: string, record: string, found: list<string>}> $findings
     */
    private static function formatStoredScriptSummary(array $findings): string
    {
        $parts = [];
        foreach ([
            \MahoCLI\Helper\StoredScriptScanner::SEVERITY_ERROR => '%d value(s) hold a script that a save removes. The sanitizer did not check them, for example after a migration, an import or a direct database write. Records: %s%s. Remove the script, or open and save each record.',
            \MahoCLI\Helper\StoredScriptScanner::SEVERITY_WARNING => '%d value(s) hold a script in a field that keeps it on save. Make sure that you added each one: %s%s.',
        ] as $severity => $format) {
            $records = array_column(array_filter($findings, fn(array $f): bool => $f['severity'] === $severity), 'record');
            if ($records === []) {
                continue;
            }
            $shown = array_slice($records, 0, 10);
            $parts[] = sprintf($format, count($records), implode(', ', $shown), count($records) > count($shown) ? ', ...' : '');
        }

        return implode(' ', $parts);
    }

    /**
     * Detect a legacy `<admin><routers><adminhtml><args><frontName>` declaration
     * in `app/etc/local.xml`. The constant `Mage_Adminhtml_Helper_Data::XML_PATH_ADMINHTML_ROUTER_FRONTNAME`
     * now resolves to `admin/base_path`; an entry at the old path is silently ignored,
     * leaving the admin reachable only at `/admin/...` regardless of the value declared here.
     *
     * @return ?array{file: string, frontName: string}
     */
    public static function findLegacyLocalXmlAdminPath(): ?array
    {
        $file = MAHO_ROOT_DIR . '/app/etc/local.xml';
        if (!is_file($file)) {
            return null;
        }

        $xml = self::loadXmlFile($file);
        if ($xml === false) {
            return null;
        }

        $frontName = (string) ($xml->admin->routers->adminhtml->args->frontName ?? '');
        if ($frontName === '') {
            return null;
        }

        return ['file' => 'app/etc/local.xml', 'frontName' => $frontName];
    }

    /**
     * Detect the `SET NAMES utf8` that older installers wrote to `<initStatements>`
     * in `app/etc/local.xml`. Maho skips it and connects with utf8mb4, so the line
     * has no effect and the operator can delete it.
     *
     * @return ?array{file: string, statement: string}
     */
    public static function findLegacyCharsetInitStatement(): ?array
    {
        $file = MAHO_ROOT_DIR . '/app/etc/local.xml';
        if (!is_file($file)) {
            return null;
        }

        $xml = self::loadXmlFile($file);
        if ($xml === false) {
            return null;
        }

        $statement = trim((string) ($xml->global->resources->default_setup->connection->initStatements ?? ''));
        if (!\Mage_Core_Model_Resource::isLegacyCharsetStatement($statement)) {
            return null;
        }

        return ['file' => 'app/etc/local.xml', 'statement' => $statement];
    }

    /**
     * @param list<array{module: string, file?: string, frontName?: string, area?: string, count?: int}> $findings
     */
    private static function formatLegacyXmlSummary(string $label, array $findings, string $attribute): string
    {
        $modules = array_values(array_unique(array_column($findings, 'module')));
        return sprintf(
            'Found legacy XML %s in %d module(s): %s. Migrate to %s attributes.',
            $label,
            count($modules),
            implode(', ', $modules),
            $attribute,
        );
    }

    /**
     * @param array{
     *     orphans: list<array{job_code: string, reason: string, model: string, paths: list<string>, schedules: int, xml_declared: bool}>,
     *     stale: list<array{job_code: string, model: string, reason: string}>,
     *     disabled: list<array{job_code: string, module: string, paths: list<string>}>,
     *     dead: list<array{job_code: string, schedules: int, paths: list<string>}>,
     * } $findings
     */
    private static function formatOrphanedCronSummary(array $findings): string
    {
        $parts = [];

        if ($findings['orphans'] !== []) {
            $parts[] = sprintf(
                '%d job(s) declared with no code to run them (%s). Their cron_schedule rows can never '
                . 'execute or be cleaned up: run "./maho health-check" to review and remove the leftovers.',
                count($findings['orphans']),
                implode(', ', array_column($findings['orphans'], 'job_code')),
            );
        }

        if ($findings['stale'] !== []) {
            $parts[] = sprintf(
                '%d #[Maho\\Config\\CronJob] registration(s) point at code that no longer exists (%s). '
                . 'Run "composer dump-autoload" to recompile the attribute registry.',
                count($findings['stale']),
                implode(', ', array_column($findings['stale'], 'job_code')),
            );
        }

        if ($findings['disabled'] !== []) {
            $parts[] = sprintf(
                '%d job(s) still configured for a disabled module (%s). Re-enable the module or delete the config.',
                count($findings['disabled']),
                implode(', ', array_column($findings['disabled'], 'job_code')),
            );
        }

        if ($findings['dead'] !== []) {
            $parts[] = sprintf(
                '%d job code(s) in cron_schedule with no declaration anywhere (%s).',
                count($findings['dead']),
                implode(', ', array_column($findings['dead'], 'job_code')),
            );
        }

        return implode(' ', $parts);
    }

    /**
     * @param list<array{section: string, label: string, code: string, active: bool, model: string, reason: string, paths: list<string>}> $findings
     */
    private static function formatPhantomMethodSummary(array $findings): string
    {
        $labels = [];
        foreach ($findings as $finding) {
            $labels[] = $finding['section'] . '/' . $finding['code'] . ($finding['active'] ? ' (active)' : '');
        }

        $summary = sprintf(
            '%d payment method(s) or shipping carrier(s) are configured but have no model class: %s.',
            count($findings),
            implode(', ', $labels),
        );

        if (array_filter(array_column($findings, 'active')) !== []) {
            $summary .= ' An active one is offered at checkout and breaks the admin order view.';
        }

        return $summary . ' Run "./maho health-check" to delete their configuration rows.';
    }

    /**
     * @param array{unclaimed: list<array{section: string, rows: int}>, disabled: list<array{section: string, module: string, rows: int}>} $findings
     */
    private static function formatUnclaimedConfigSummary(array $findings): string
    {
        $parts = [];

        if ($findings['unclaimed'] !== []) {
            $sections = [];
            foreach ($findings['unclaimed'] as $section) {
                $sections[] = sprintf('%s (%d row(s))', $section['section'], $section['rows']);
            }
            $parts[] = sprintf(
                '%d core_config_data section(s) that no installed module declares: %s. '
                . 'Report only: a section can also be hand-written. Delete the rows only when the module that '
                . 'wrote them is gone for good.',
                count($findings['unclaimed']),
                implode(', ', $sections),
            );
        }

        if ($findings['disabled'] !== []) {
            $parts[] = sprintf(
                '%d section(s) belong to a disabled module (%s). Re-enable the module or delete the rows.',
                count($findings['disabled']),
                implode(', ', array_column($findings['disabled'], 'section')),
            );
        }

        return implode(' ', $parts);
    }

    /**
     * @param array{stale: list<array{code: string, version: string}>, disabled: list<array{code: string, module: string}>} $findings
     */
    private static function formatStaleResourceSummary(array $findings): string
    {
        $parts = [];

        if ($findings['stale'] !== []) {
            $codes = [];
            foreach ($findings['stale'] as $row) {
                $codes[] = sprintf('%s (%s)', $row['code'], $row['version'] === '' ? 'no version' : $row['version']);
            }
            $parts[] = sprintf(
                '%d core_resource row(s) record the install history of a setup resource no installed module '
                . 'ships: %s. Run "./maho health-check" to delete them.',
                count($findings['stale']),
                implode(', ', $codes),
            );
        }

        if ($findings['disabled'] !== []) {
            $parts[] = sprintf(
                '%d row(s) belong to a disabled module (%s), so they are kept.',
                count($findings['disabled']),
                implode(', ', array_column($findings['disabled'], 'code')),
            );
        }

        return implode(' ', $parts);
    }

    /**
     * @param array{unclaimed: list<string>, disabled: list<array{table: string, module: string}>} $findings
     */
    private static function formatUnclaimedTableSummary(array $findings): string
    {
        $parts = [];

        if ($findings['unclaimed'] !== []) {
            $parts[] = sprintf(
                '%d table(s) that no installed module declares, in sql/schema.php or as a resource entity: %s. '
                . 'Report only, and never dropped automatically: a module can create a table in an install '
                . 'script and name it nowhere else. Back up the database before you drop one.',
                count($findings['unclaimed']),
                implode(', ', $findings['unclaimed']),
            );
        }

        if ($findings['disabled'] !== []) {
            $parts[] = sprintf(
                '%d table(s) belong to a disabled module (%s), so they are kept.',
                count($findings['disabled']),
                implode(', ', array_column($findings['disabled'], 'table')),
            );
        }

        return implode(' ', $parts);
    }

    /**
     * @param list<array{kind: string, name: string, target: string, reason: string}> $findings
     */
    private static function formatStaleRegistrationSummary(array $findings): string
    {
        $counts = array_count_values(array_column($findings, 'kind'));
        $parts = [];
        foreach ($counts as $kind => $count) {
            $parts[] = sprintf('%d %s(s)', $count, $kind);
        }

        return sprintf(
            'The compiled attribute registry holds %d registration(s) that point at code that no longer '
            . 'exists (%s). Run "composer dump-autoload" to recompile it.',
            count($findings),
            implode(', ', $parts),
        );
    }

    /**
     * @param list<array{id: int, entity_type: string, label: string}> $attributes
     */
    private static function formatAttributesWithoutCodeSummary(array $attributes): string
    {
        $names = [];
        foreach ($attributes as $attribute) {
            $names[] = sprintf('%s attribute %d "%s"', $attribute['entity_type'], $attribute['id'], $attribute['label']);
        }

        return sprintf(
            '%d EAV attribute(s) have no attribute code, so Maho ignores them: %s. ' . self::ATTRIBUTE_CODE_ADVICE,
            count($attributes),
            implode(', ', $names),
        );
    }

    /**
     * @param array{total: int, products: list<array{sku: string, store_id: int}>} $findings
     */
    private static function formatFreeSpecialPriceSummary(array $findings): string
    {
        $names = [];
        foreach ($findings['products'] as $product) {
            $names[] = sprintf('%s (store ID %d)', $product['sku'], $product['store_id']);
        }

        return sprintf(
            '%d special price(s) of 0 make a product free during their dates: %s%s. ' . self::FREE_SPECIAL_PRICE_ADVICE,
            $findings['total'],
            implode(', ', $names),
            $findings['total'] > count($names) ? ', ...' : '',
        );
    }

    /**
     * @return array<int, array{check: string, severity: string, details: string}>
     */
    public static function getCheckResults(): array
    {
        $checks = [];

        $isOptimized = self::isComposerAutoloaderOptimized();
        $checks[] = [
            'check' => 'Composer Autoloader',
            'severity' => $isOptimized ? 'warning' : 'ok',
            'details' => $isOptimized ? 'Optimized autoloader detected. This is fine for production, but may cause issues during development. Run "composer dump" to fix.' : '',
        ];

        $legacyFiles = self::findExistingPaths(self::LEGACY_CORE_FILES);
        $checks[] = [
            'check' => 'Legacy Core Files',
            'severity' => $legacyFiles === [] ? 'ok' : 'error',
            'details' => $legacyFiles === [] ? '' : 'Found old Magento/OpenMage files: ' . implode(', ', $legacyFiles) . '. These should be removed.',
        ];

        $deprecatedFolders = self::findExistingPaths(self::DEPRECATED_FOLDERS);
        $checks[] = [
            'check' => 'Deprecated Folders',
            'severity' => $deprecatedFolders === [] ? 'ok' : 'error',
            'details' => $deprecatedFolders === [] ? '' : 'Found deprecated folders: ' . implode(', ', $deprecatedFolders) . '. Remove them to avoid unpredictable behavior.',
        ];

        foreach (['admin' => 'Admin', 'api' => 'API'] as $type => $label) {
            try {
                $orphanedIds = self::findOrphanedResourceIds($type);
                $checks[] = [
                    'check' => "{$label} Orphaned Role Resources",
                    'severity' => $orphanedIds === [] ? 'ok' : 'warning',
                    'details' => $orphanedIds === [] ? '' : 'Found ' . count($orphanedIds) . ' orphaned resource(s): ' . implode(', ', $orphanedIds),
                ];
            } catch (\Exception) {
                $checks[] = [
                    'check' => "{$label} Orphaned Role Resources",
                    'severity' => 'error',
                    'details' => 'Unable to check orphaned resources.',
                ];
            }
        }

        try {
            $legacyEngines = self::findLegacyEngineTables();
            $checks[] = [
                'check' => 'Table Storage Engines',
                'severity' => $legacyEngines === [] ? 'ok' : 'warning',
                'details' => $legacyEngines === [] ? '' : sprintf(
                    '%d table(s) are not InnoDB (%s). Writing them inside a transaction fails on MySQL 8.4+, '
                    . 'where enforce_gtid_consistency defaults to ON. Run "./maho migrate" to convert them.',
                    count($legacyEngines),
                    implode(', ', array_keys($legacyEngines)),
                ),
            ];
        } catch (\Exception) {
            $checks[] = [
                'check' => 'Table Storage Engines',
                'severity' => 'error',
                'details' => 'Unable to check table storage engines.',
            ];
        }

        try {
            $legacyCharsets = self::findLegacyCharsetTables();
            $checks[] = [
                'check' => 'Table Charset',
                'severity' => $legacyCharsets === [] ? 'ok' : 'warning',
                'details' => $legacyCharsets === [] ? '' : sprintf(
                    '%d table(s) are utf8mb3 (%s). Text with an emoji or another 4-byte character cannot be saved '
                    . 'in them. Run "./maho migrate" to convert them to utf8mb4.',
                    count($legacyCharsets),
                    implode(', ', array_keys($legacyCharsets)),
                ),
            ];
        } catch (\Exception) {
            $checks[] = [
                'check' => 'Table Charset',
                'severity' => 'error',
                'details' => 'Unable to check table charsets.',
            ];
        }

        try {
            $bloated = self::findBloatedTables();
            $checks[] = [
                'check' => 'Table Optimization',
                'severity' => $bloated === [] ? 'ok' : 'warning',
                'details' => $bloated === [] ? '' : sprintf(
                    '%d table(s) hold ~%s of reclaimable free space (%s). Bloat this size usually means rows were '
                    . 'purged in bulk, or that a cleanup job (./maho log:clean) is not running. Run "./maho db:optimize" '
                    . 'during a maintenance window to return the space to the filesystem.',
                    count($bloated),
                    Mage::helper('core')->formatFileSize(array_sum(array_column($bloated, 'reclaimable'))),
                    implode(', ', array_column($bloated, 'table')),
                ),
            ];
        } catch (\Exception) {
            $checks[] = [
                'check' => 'Table Optimization',
                'severity' => 'error',
                'details' => 'Unable to check table optimization.',
            ];
        }

        $legacyXml = self::findLegacyXmlConfig();

        $checks[] = [
            'check' => 'Legacy XML Routing',
            'severity' => empty($legacyXml['routes']) ? 'ok' : 'warning',
            'details' => empty($legacyXml['routes']) ? '' : self::formatLegacyXmlSummary(
                'route declarations',
                $legacyXml['routes'],
                '#[Maho\\Config\\Route]',
            ),
        ];

        $checks[] = [
            'check' => 'Legacy XML Observers',
            'severity' => empty($legacyXml['observers']) ? 'ok' : 'warning',
            'details' => empty($legacyXml['observers']) ? '' : self::formatLegacyXmlSummary(
                'observer declarations',
                $legacyXml['observers'],
                '#[Maho\\Config\\Observer]',
            ),
        ];

        $checks[] = [
            'check' => 'Legacy XML Cron Jobs',
            'severity' => empty($legacyXml['cron']) ? 'ok' : 'warning',
            'details' => empty($legacyXml['cron']) ? '' : self::formatLegacyXmlSummary(
                'cron job declarations',
                $legacyXml['cron'],
                '#[Maho\\Config\\CronJob]',
            ),
        ];

        try {
            $orphanedCron = self::findOrphanedCronJobs();
            $cronHealthy = array_filter($orphanedCron) === [];
            $checks[] = [
                'check' => 'Orphaned Cron Jobs',
                'severity' => $cronHealthy ? 'ok' : 'warning',
                'details' => $cronHealthy ? '' : self::formatOrphanedCronSummary($orphanedCron),
            ];
        } catch (\Throwable) {
            $checks[] = [
                'check' => 'Orphaned Cron Jobs',
                'severity' => 'error',
                'details' => 'Unable to check cron job declarations.',
            ];
        }

        try {
            $phantomMethods = self::findPhantomMethods();
            $checks[] = [
                'check' => 'Phantom Payment Methods and Carriers',
                'severity' => match (true) {
                    $phantomMethods === [] => 'ok',
                    array_filter(array_column($phantomMethods, 'active')) !== [] => 'error',
                    default => 'warning',
                },
                'details' => $phantomMethods === [] ? '' : self::formatPhantomMethodSummary($phantomMethods),
            ];
        } catch (\Throwable) {
            $checks[] = [
                'check' => 'Phantom Payment Methods and Carriers',
                'severity' => 'error',
                'details' => 'Unable to check payment methods and shipping carriers.',
            ];
        }

        try {
            $unclaimedSections = self::findUnclaimedConfigSections();
            $sectionsHealthy = array_filter($unclaimedSections) === [];
            $checks[] = [
                'check' => 'Unclaimed Config Sections',
                'severity' => $sectionsHealthy ? 'ok' : 'warning',
                'details' => $sectionsHealthy ? '' : self::formatUnclaimedConfigSummary($unclaimedSections),
            ];
        } catch (\Throwable) {
            $checks[] = [
                'check' => 'Unclaimed Config Sections',
                'severity' => 'error',
                'details' => 'Unable to check store configuration sections.',
            ];
        }

        try {
            $staleResources = self::findStaleResourceVersions();
            $resourcesHealthy = array_filter($staleResources) === [];
            $checks[] = [
                'check' => 'Stale Module Versions',
                'severity' => $resourcesHealthy ? 'ok' : 'warning',
                'details' => $resourcesHealthy ? '' : self::formatStaleResourceSummary($staleResources),
            ];
        } catch (\Throwable) {
            $checks[] = [
                'check' => 'Stale Module Versions',
                'severity' => 'error',
                'details' => 'Unable to check module version records.',
            ];
        }

        try {
            $unclaimedTables = self::findUnclaimedTables();
            $tablesHealthy = $unclaimedTables['unclaimed'] === [] && $unclaimedTables['disabled'] === [];
            $checks[] = [
                'check' => 'Unclaimed Tables',
                'severity' => $tablesHealthy ? 'ok' : 'warning',
                'details' => $tablesHealthy ? '' : self::formatUnclaimedTableSummary($unclaimedTables),
            ];
        } catch (\Throwable) {
            $checks[] = [
                'check' => 'Unclaimed Tables',
                'severity' => 'error',
                'details' => 'Unable to check table ownership.',
            ];
        }

        try {
            $staleRegistrations = self::findStaleRegistrations();
            $checks[] = [
                'check' => 'Compiled Attribute Registry',
                'severity' => $staleRegistrations === [] ? 'ok' : 'warning',
                'details' => $staleRegistrations === [] ? '' : self::formatStaleRegistrationSummary($staleRegistrations),
            ];
        } catch (\Throwable) {
            $checks[] = [
                'check' => 'Compiled Attribute Registry',
                'severity' => 'error',
                'details' => 'Unable to check the compiled attribute registry.',
            ];
        }

        try {
            $attributesWithoutCode = self::findAttributesWithoutCode();
            $checks[] = [
                'check' => 'EAV Attribute Codes',
                'severity' => $attributesWithoutCode === [] ? 'ok' : 'error',
                'details' => $attributesWithoutCode === [] ? '' : self::formatAttributesWithoutCodeSummary($attributesWithoutCode),
            ];
        } catch (\Throwable) {
            $checks[] = [
                'check' => 'EAV Attribute Codes',
                'severity' => 'error',
                'details' => 'Unable to check the EAV attribute codes.',
            ];
        }

        try {
            $freeSpecialPrices = self::findFreeSpecialPrices();
            $checks[] = [
                'check' => 'Special Prices of 0',
                'severity' => $freeSpecialPrices['total'] === 0 ? 'ok' : 'warning',
                'details' => $freeSpecialPrices['total'] === 0 ? '' : self::formatFreeSpecialPriceSummary($freeSpecialPrices),
            ];
        } catch (\Throwable) {
            $checks[] = [
                'check' => 'Special Prices of 0',
                'severity' => 'error',
                'details' => 'Unable to check the special prices.',
            ];
        }

        ['failure' => $failure, 'keyIssue' => $keyIssue, 'legacyOk' => $legacyOk] = self::encryptionVerdict();
        $checks[] = [
            'check' => 'Encryption Key',
            'severity' => $legacyOk ? 'warning' : ($failure === null ? 'ok' : 'error'),
            'details' => $legacyOk ? self::LEGACY_ENCRYPTOR_ADVICE : ($keyIssue ?? ''),
        ];

        if ($legacyOk) {
            $checks[] = [
                'check' => 'Encrypted Data',
                'severity' => 'warning',
                'details' => 'Not checked: the store is still on the legacy mcrypt encryptor.',
            ];
        } elseif ($keyIssue !== null) {
            $checks[] = [
                'check' => 'Encrypted Data',
                'severity' => 'warning',
                'details' => 'Not checked: nothing can be decrypted until the encryption key is fixed.',
            ];
        } else {
            try {
                $undecryptable = self::findUndecryptableData();
                $checks[] = [
                    'check' => 'Encrypted Data',
                    'severity' => $undecryptable === [] ? 'ok' : 'error',
                    'details' => $undecryptable === [] ? '' : self::formatUndecryptableSummary($undecryptable),
                ];
            } catch (\Throwable) {
                $checks[] = [
                    'check' => 'Encrypted Data',
                    'severity' => 'error',
                    'details' => 'Unable to check encrypted data.',
                ];
            }
        }

        try {
            $scripts = \MahoCLI\Helper\StoredScriptScanner::scan();
            $severities = array_column($scripts, 'severity');
            $checks[] = [
                'check' => 'Scripts in Stored Content',
                'severity' => match (true) {
                    in_array(\MahoCLI\Helper\StoredScriptScanner::SEVERITY_ERROR, $severities, true) => 'error',
                    $severities !== [] => 'warning',
                    default => 'ok',
                },
                'details' => trim(self::formatStoredScriptSummary($scripts) . ' ' . self::CATALOG_SCRIPTS_NOTE),
            ];
        } catch (\Throwable) {
            $checks[] = [
                'check' => 'Scripts in Stored Content',
                'severity' => 'error',
                'details' => 'Unable to check the stored content for scripts.',
            ];
        }

        $legacyAdminPath = self::findLegacyLocalXmlAdminPath();
        $checks[] = [
            'check' => 'Legacy Admin Frontname in local.xml',
            'severity' => $legacyAdminPath === null ? 'ok' : 'warning',
            'details' => $legacyAdminPath === null ? '' : sprintf(
                'Found <admin><routers><adminhtml><args><frontName>%s</frontName> in %s. This node is ignored; '
                . 'replace it with <admin><base_path>%s</base_path> (or run `./maho legacy:migrate-routes`).',
                $legacyAdminPath['frontName'],
                $legacyAdminPath['file'],
                $legacyAdminPath['frontName'],
            ),
        ];

        $legacyInitStatement = self::findLegacyCharsetInitStatement();
        $checks[] = [
            'check' => 'Legacy Init Statement in local.xml',
            'severity' => $legacyInitStatement === null ? 'ok' : 'warning',
            'details' => $legacyInitStatement === null ? '' : sprintf(
                'Found <initStatements>%s</initStatements> in %s. Maho skips it and connects with utf8mb4. Delete this element.',
                $legacyInitStatement['statement'],
                $legacyInitStatement['file'],
            ),
        ];

        return $checks;
    }

    /**
     * Check frontend themes for common issues
     *
     * @return array{errors: array<string>, warnings: array<string>}
     */
    protected function checkFrontendThemes(): array
    {
        $errors = [];
        $warnings = [];

        // Get themes from all packages (including vendor) for parent validation
        $packageThemes = $this->getAllThemesFromPackages();
        $allThemes = $packageThemes['all'];
        $allDesignThemes = $packageThemes['design'];
        $allSkinThemes = $packageThemes['skin'];

        // Get themes only from the project root for checking issues
        // (we don't want to report issues in vendor packages)
        $projectDesignThemes = $this->getThemesFromProjectPath(self::DESIGN_PATH);
        $projectSkinThemes = $this->getThemesFromProjectPath(self::SKIN_PATH);
        $projectThemes = array_unique(array_merge($projectDesignThemes, $projectSkinThemes));

        foreach ($projectThemes as $theme) {
            [$package, $themeName] = explode('/', $theme);

            // Check for orphaned directories
            // A project skin/design directory is not orphaned if a matching counterpart
            // exists in any package (including vendor)
            $hasDesignInProject = in_array($theme, $projectDesignThemes, true);
            $hasSkinInProject = in_array($theme, $projectSkinThemes, true);
            $hasDesignAnywhere = in_array($theme, $allDesignThemes, true);
            $hasSkinAnywhere = in_array($theme, $allSkinThemes, true);

            if ($hasDesignInProject && !$hasSkinInProject && !$hasSkinAnywhere) {
                $warnings[] = "{$theme}: Missing skin directory (expected: " . self::SKIN_PATH . "/{$theme}/)";
            } elseif (!$hasDesignInProject && $hasSkinInProject && !$hasDesignAnywhere) {
                $warnings[] = "{$theme}: Orphaned skin directory (no matching design folder at " . self::DESIGN_PATH . "/{$theme}/)";
            }

            // Check theme.xml if design directory exists in project
            if ($hasDesignInProject) {
                $themeXmlPath = MAHO_ROOT_DIR . '/' . self::DESIGN_PATH . "/{$package}/{$themeName}/etc/theme.xml";

                if (file_exists($themeXmlPath)) {
                    // Validate against ALL themes (including vendor) for parent checking
                    $themeXmlErrors = $this->validateThemeXml($themeXmlPath, $theme, $allThemes);
                    $errors = array_merge($errors, $themeXmlErrors);
                }
            }
        }

        // Check for circular inheritance (only for project themes, but considering all available parents)
        $circularErrors = $this->checkCircularInheritance($projectThemes, $allThemes);
        $errors = array_merge($errors, $circularErrors);

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * Get all theme identifiers from all installed packages (including vendor)
     *
     * @return array{design: array<string>, skin: array<string>, all: array<string>}
     */
    private function getAllThemesFromPackages(): array
    {
        $designThemes = [];
        $skinThemes = [];

        foreach (\Maho::listDirectories(self::DESIGN_PATH) as $packageName) {
            foreach (\Maho::listDirectories(self::DESIGN_PATH . '/' . $packageName) as $themeName) {
                $designThemes[] = "{$packageName}/{$themeName}";
            }
        }

        foreach (\Maho::listDirectories(self::SKIN_PATH) as $packageName) {
            foreach (\Maho::listDirectories(self::SKIN_PATH . '/' . $packageName) as $themeName) {
                $skinThemes[] = "{$packageName}/{$themeName}";
            }
        }

        return [
            'design' => array_unique($designThemes),
            'skin' => array_unique($skinThemes),
            'all' => array_unique(array_merge($designThemes, $skinThemes)),
        ];
    }

    /**
     * Get theme identifiers from the project root only (not vendor)
     *
     * @return array<string>
     */
    private function getThemesFromProjectPath(string $relativePath): array
    {
        $themes = [];
        $basePath = MAHO_ROOT_DIR . '/' . $relativePath;

        if (!is_dir($basePath)) {
            return $themes;
        }

        $packages = glob($basePath . '/*', GLOB_ONLYDIR);
        foreach ($packages as $packagePath) {
            $packageName = basename($packagePath);
            $themeDirs = glob($packagePath . '/*', GLOB_ONLYDIR);

            foreach ($themeDirs as $themePath) {
                $themeName = basename($themePath);
                $themes[] = "{$packageName}/{$themeName}";
            }
        }

        return $themes;
    }

    /**
     * Validate theme.xml file
     *
     * @param array<string> $allThemes
     * @return array<string>
     */
    private function validateThemeXml(string $themeXmlPath, string $theme, array $allThemes): array
    {
        $errors = [];

        // Check XML syntax
        libxml_use_internal_errors(true);
        $xml = simplexml_load_file($themeXmlPath);

        if ($xml === false) {
            $xmlErrors = libxml_get_errors();
            $errorMessages = [];
            foreach ($xmlErrors as $error) {
                $errorMessages[] = trim($error->message);
            }
            libxml_clear_errors();
            $errors[] = "{$theme}: Invalid theme.xml syntax - " . implode(', ', $errorMessages);
            return $errors;
        }

        libxml_clear_errors();

        // Check parent theme reference
        if (isset($xml->parent)) {
            $parentTheme = (string) $xml->parent;

            if (!empty($parentTheme) && !in_array($parentTheme, $allThemes, true)) {
                $errors[] = "{$theme}: Parent theme '{$parentTheme}' does not exist";
            }
        }

        return $errors;
    }

    /**
     * Check for circular inheritance in themes
     *
     * @param array<string> $projectThemes Themes in the project to check
     * @param array<string> $allThemes All available themes (including vendor)
     * @return array<string>
     */
    private function checkCircularInheritance(array $projectThemes, array $allThemes): array
    {
        $errors = [];
        $parentMap = [];

        // Build parent map for all themes (need to know parent relationships across all packages)
        foreach ($allThemes as $theme) {
            [$package, $themeName] = explode('/', $theme);

            // Find theme.xml across all packages
            $themeXmlPath = \Maho::findFile(self::DESIGN_PATH . "/{$package}/{$themeName}/etc/theme.xml");

            if ($themeXmlPath !== false) {
                $xml = self::loadXmlFile($themeXmlPath);

                if ($xml !== false && isset($xml->parent)) {
                    $parentMap[$theme] = (string) $xml->parent;
                }
            }
        }

        // Only check for cycles starting from project themes
        foreach ($projectThemes as $theme) {
            if (!isset($parentMap[$theme])) {
                continue;
            }

            $visited = [$theme];
            $current = $parentMap[$theme];

            while (!empty($current)) {
                if (in_array($current, $visited, true)) {
                    $cycle = array_slice($visited, array_search($current, $visited, true));
                    $cycle[] = $current;
                    $errors[] = "{$theme}: Circular inheritance detected (" . implode(' → ', $cycle) . ')';
                    break;
                }
                $visited[] = $current;
                $current = $parentMap[$current] ?? null;
            }
        }

        return array_unique($errors);
    }

    /**
     * Reads of a price attribute that skip the website rate.
     *
     * @return array<string, array<string, list<int>>> file => finding => line numbers
     */
    protected function checkUnconvertedPriceReads(): array
    {
        $patterns = [
            'extends a core price model, check that its getPrice() derives'
                => '/extends\s+\w*Product_(Type_)?Price\b/',
            "getData('price') instead of getPriceAttributeValue()"
                => "/_?getData\(\s*['\"](price|special_price|msrp)['\"]\s*\)/",
            'direct read of website-scope price rows'
                => '/catalog_product_entity_decimal/',
        ];

        $findings = [];

        foreach ($this->readProjectFiles(['php', 'phtml']) as $relativePath => $content) {
            foreach (explode("\n", $content) as $lineNum => $line) {
                foreach ($patterns as $label => $pattern) {
                    if (preg_match($pattern, $line)) {
                        $findings[$relativePath][$label][] = $lineNum + 1;
                    }
                }
            }
        }

        return $findings;
    }

    /**
     * Templates with a POST form and no form key, which the storefront refuses.
     *
     * @return array<string, list<int>> file => line numbers of the form tags
     */
    protected function checkFormsWithoutFormKey(): array
    {
        $findings = [];

        foreach ($this->readProjectFiles(['phtml']) as $relativePath => $content) {
            if (preg_match('/formkey|form_key/i', $content)) {
                continue;
            }

            // A PHP tag inside the form tag holds a ">", so skip it as one piece
            if (!preg_match_all('/<form\b(?:<\?.*?\?>|[^>])*?\bmethod\s*=\s*["\']?post\b/is', $content, $matches, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            foreach ($matches[0] as [, $offset]) {
                $findings[$relativePath][] = substr_count($content, "\n", 0, $offset) + 1;
            }
        }

        return $findings;
    }

    /**
     * Read each file with one of $extensions in the user modules and the project themes.
     *
     * @param list<string> $extensions
     * @return \Generator<string, string> file => content
     */
    private function readProjectFiles(array $extensions): \Generator
    {
        $dirs = ['app/code/local', 'app/code/community'];
        foreach ($this->getThemesFromProjectPath(self::DESIGN_PATH) as $theme) {
            $dirs[] = self::DESIGN_PATH . '/' . $theme;
        }

        foreach ($dirs as $dir) {
            $fullPath = MAHO_ROOT_DIR . '/' . $dir;
            if (!is_dir($fullPath)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($fullPath, \RecursiveDirectoryIterator::SKIP_DOTS),
            );

            foreach ($iterator as $file) {
                if (!in_array($file->getExtension(), $extensions, true)) {
                    continue;
                }

                $content = file_get_contents($file->getPathname());
                if ($content !== false) {
                    yield str_replace(MAHO_ROOT_DIR . '/', '', $file->getPathname()) => $content;
                }
            }
        }
    }

    /**
     * Check for usage of deprecated Varien_ classes in user code
     *
     * @return array<string, array<string, array<int>>>
     */
    protected function checkVarienClassUsage(): array
    {
        $findings = [];

        // Directories to scan (user code, not vendor or Maho core)
        $scanDirs = [
            'app/code/local',
            'app/code/community',
        ];

        foreach ($scanDirs as $dir) {
            $fullPath = MAHO_ROOT_DIR . '/' . $dir;
            if (!is_dir($fullPath)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($fullPath, \RecursiveDirectoryIterator::SKIP_DOTS),
            );

            foreach ($iterator as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $content = file_get_contents($file->getPathname());
                if ($content === false) {
                    continue;
                }

                $relativePath = str_replace(MAHO_ROOT_DIR . '/', '', $file->getPathname());
                $lines = explode("\n", $content);

                foreach ($lines as $lineNum => $line) {
                    // Look for Varien_ class references
                    if (preg_match_all('/\bVarien_[A-Za-z_]+/', $line, $matches)) {
                        foreach ($matches[0] as $match) {
                            // Only report if it's a known Varien class that has a Maho replacement
                            $classKey = $this->findVarienClassKey($match);
                            if ($classKey !== null) {
                                $findings[$relativePath][$classKey][] = $lineNum + 1;
                            }
                        }
                    }
                }
            }
        }

        return $findings;
    }

    /**
     * Find the matching Varien class key for a given class name
     * Handles both exact matches and partial matches (e.g., Varien_Data_Form_Element_Text)
     */
    private function findVarienClassKey(string $className): ?string
    {
        // Check for exact match first
        if (isset(self::VARIEN_TO_MAHO_MAP[$className])) {
            return $className;
        }

        // Check if it starts with any known Varien class prefix
        // Sort by length descending to match most specific first
        $keys = array_keys(self::VARIEN_TO_MAHO_MAP);
        usort($keys, fn(string $a, string $b): int => strlen($b) - strlen($a));

        foreach ($keys as $key) {
            if (str_starts_with($className, $key . '_') || $className === $key) {
                return $key;
            }
        }

        // It's a Varien_ class but not in our map - still report it generically
        if (str_starts_with($className, 'Varien_')) {
            return $className;
        }

        return null;
    }

    /**
     * Format Varien class usage findings for output
     *
     * @param array<string, array<string, array<int>>> $findings
     * @return array<string>
     */
    private function formatVarienFindings(array $findings): array
    {
        $output = [];

        foreach ($findings as $file => $classes) {
            $classDetails = [];
            foreach ($classes as $className => $lines) {
                $replacement = self::VARIEN_TO_MAHO_MAP[$className] ?? 'Maho\\*';
                $lineList = implode(', ', array_unique($lines));
                $classDetails[] = "{$className} → {$replacement} (lines: {$lineList})";
            }
            $output[] = "{$file}:";
            foreach ($classDetails as $detail) {
                $output[] = "    {$detail}";
            }
        }

        return $output;
    }

    public function __invoke(
        InputInterface $input,
        OutputInterface $output,
        #[Option(description: 'Also scan every date column for stored zero-date values (full table scans, slow on large stores)')]
        bool $checkZeroDates = false,
        #[Option(description: 'Also scan the catalog attribute values for scripts (slow on large catalogs)')]
        bool $checkCatalogScripts = false,
    ): int {
        $hasErrors = false;

        $output->writeln(sprintf('<info>Maho %s</info>, build %s', Mage::getVersion(), \Maho\Build\Info::get()->getBuild()));
        $output->writeln('');

        // Check for use-include-path in composer.json
        $output->write('Checking composer.json... ');
        if (self::isComposerAutoloaderOptimized()) {
            $hasErrors = true;
            $output->writeln('');
            $output->writeln('<comment>Warning: Optimized autoloader detected.</comment>');
            $output->writeln('Ignore if you are in a production environment, otherwise run: composer dump');
            $output->writeln('');
        } else {
            $output->writeln('<info>OK</info>');
        }

        // Check for M1 core files
        $output->write('Checking Magento/OpenMage core... ');
        $existingFolders = self::findExistingPaths(self::LEGACY_CORE_FILES);

        if ($existingFolders === []) {
            $output->writeln('<info>OK</info>');
        } else {
            $hasErrors = true;
            $output->writeln('');
            $output->writeln('<error>Error: Detected files/folder from an old Magento/OpenMage core:</error>');
            foreach ($existingFolders as $folder) {
                $output->writeln('- ' . $folder);
            }
            $output->writeln('Make sure you delete them,');
            $output->writeln('unless you need to override a specific file from the core (not advisable).');
            $output->writeln('');
        }

        // Check for custom API
        $output->write('Checking custom APIs... ');
        exec('grep -ir -l -E "urn:Magento|urn:OpenMage" . --include="*.xml"', $matchingFiles, $returnCode);

        if (empty($matchingFiles)) {
            $output->writeln('<info>OK</info>');
        } else {
            $hasErrors = true;
            $output->writeln('');
            $output->writeln('<error>Error: Found "urn:Magento" or "urn:OpenMage" in the following files:</error>');
            foreach ($matchingFiles as $file) {
                $output->writeln('- ' . substr($file, 2));
            }
            $output->writeln('Replace all occurrences of "urn:Magento" or "urn:OpenMage" with "urn:Maho".');
            $output->writeln('');
        }

        // Check for deprecated folders
        $output->write('Checking for deprecated folders... ');
        $existingFolders = self::findExistingPaths(self::DEPRECATED_FOLDERS);
        if ($existingFolders === []) {
            $output->writeln('<info>OK</info>');
        } else {
            $hasErrors = true;
            $output->writeln('');
            $output->writeln('<error>Error: Found deprecated folders:</error>');
            foreach ($existingFolders as $folder) {
                $output->writeln('- ' . $folder);
            }
            $output->writeln('You should remove them to avoid unpredictable behaviors.');
            $output->writeln('');
        }

        // Check frontend themes
        $output->write('Checking frontend themes... ');
        $themeResults = $this->checkFrontendThemes();

        if (empty($themeResults['errors']) && empty($themeResults['warnings'])) {
            $output->writeln('<info>OK</info>');
        } else {
            if (!empty($themeResults['errors'])) {
                $hasErrors = true;
                $output->writeln('');
                $output->writeln('<error>Error: Frontend theme issues found:</error>');
                foreach ($themeResults['errors'] as $error) {
                    $output->writeln('- ' . $error);
                }
            }
            if (!empty($themeResults['warnings'])) {
                if (empty($themeResults['errors'])) {
                    $output->writeln('');
                }
                $output->writeln('<comment>Warning: Frontend theme warnings:</comment>');
                foreach ($themeResults['warnings'] as $warning) {
                    $output->writeln('- ' . $warning);
                }
            }
            $output->writeln('');
        }

        // Check for deprecated Varien_ class usage
        $output->write('Checking for deprecated Varien_ classes... ');
        $varienFindings = $this->checkVarienClassUsage();

        if ($varienFindings === []) {
            $output->writeln('<info>OK</info>');
        } else {
            $output->writeln('');
            $output->writeln('<comment>Warning: Found deprecated Varien_ class usage:</comment>');
            $output->writeln('These classes have been migrated to the Maho\\ namespace.');
            $output->writeln('Maho does not create the Varien_ aliases unless MAHO_ENABLE_VARIEN_ALIASES=1 is set.');
            $output->writeln('Migrate this code to the Maho\\ classes, for example with Rector and Maho\\Rector\\VarienToMahoClassMap.');
            $output->writeln('');
            foreach ($this->formatVarienFindings($varienFindings) as $line) {
                $output->writeln($line);
            }
            $output->writeln('');
            $output->writeln('See: https://github.com/MahoCommerce/maho/pull/340');
            $output->writeln('');
        }

        $output->write('Checking for unconverted price reads... ');
        $priceFindings = $this->checkUnconvertedPriceReads();

        if ($priceFindings === []) {
            $output->writeln('<info>OK</info>');
        } else {
            $output->writeln('');
            $output->writeln('<comment>Warning: Found price reads that may skip the website currency rate:</comment>');
            $output->writeln('A website pricing in another currency derives its prices from the default scope and');
            $output->writeln('the rate. Reading the attribute data directly returns the unconverted amount.');
            $output->writeln('');
            foreach ($priceFindings as $file => $labels) {
                $output->writeln("  <info>{$file}</info>");
                foreach ($labels as $label => $lines) {
                    $output->writeln("    {$label}: line " . implode(', ', $lines));
                }
            }
            $output->writeln('');
            $output->writeln('Use $product->getPriceAttributeValue(\'price\') to get the amount this website charges.');
            $output->writeln('');
        }

        $output->write('Checking for POST forms without a form key... ');
        $formKeyFindings = $this->checkFormsWithoutFormKey();

        if ($formKeyFindings === []) {
            $output->writeln('<info>OK</info>');
        } else {
            $output->writeln('');
            $output->writeln('<comment>Warning: Found POST forms without a form key:</comment>');
            $output->writeln('The storefront refuses a POST request without a form key. JavaScript adds the key when');
            $output->writeln('the page loads, but a request sent without JavaScript still fails.');
            $output->writeln('');
            foreach ($formKeyFindings as $file => $lines) {
                $output->writeln("  <info>{$file}</info>: line " . implode(', ', $lines));
            }
            $output->writeln('');
            $output->writeln('Add <?= $this->getBlockHtml(\'formkey\') ?> inside each form.');
            $output->writeln('');
        }

        // Check for legacy XML config (routes, observers, cron jobs)
        $output->write('Checking for legacy XML config... ');
        $legacyXml = self::findLegacyXmlConfig();
        $totalLegacy = count($legacyXml['routes']) + count($legacyXml['observers']) + count($legacyXml['cron']);

        if ($totalLegacy === 0) {
            $output->writeln('<info>OK</info>');
        } else {
            $output->writeln('');
            $output->writeln('<comment>Warning: Found legacy XML configuration in user modules:</comment>');
            $output->writeln('These declarations still work via a back-compatibility shim, but should be migrated to PHP attributes.');
            $output->writeln('');

            if (!empty($legacyXml['routes'])) {
                $output->writeln('<comment>Legacy XML routes (migrate to #[Maho\Config\Route]):</comment>');
                foreach ($legacyXml['routes'] as $r) {
                    $output->writeln(sprintf('  - %s (%s area, frontName: %s) in %s', $r['module'], $r['area'], $r['frontName'], $r['file']));
                }
                $output->writeln('');
            }

            if (!empty($legacyXml['observers'])) {
                $output->writeln('<comment>Legacy XML observers (migrate to #[Maho\Config\Observer]):</comment>');
                foreach ($legacyXml['observers'] as $o) {
                    $output->writeln(sprintf('  - %s (%d observer(s)) in %s', $o['module'], $o['count'], $o['file']));
                }
                $output->writeln('');
            }

            if (!empty($legacyXml['cron'])) {
                $output->writeln('<comment>Legacy XML cron jobs (migrate to #[Maho\Config\CronJob]):</comment>');
                foreach ($legacyXml['cron'] as $c) {
                    $output->writeln(sprintf('  - %s (%d job(s)) in %s', $c['module'], $c['count'], $c['file']));
                }
                $output->writeln('');
            }

            $output->writeln('See: https://mahocommerce.com/routing/');
            $output->writeln('');
        }

        // Check for a legacy admin frontName declaration in app/etc/local.xml
        $output->write('Checking app/etc/local.xml admin frontName... ');
        $legacyAdminPath = self::findLegacyLocalXmlAdminPath();
        if ($legacyAdminPath === null) {
            $output->writeln('<info>OK</info>');
        } else {
            $output->writeln('');
            $output->writeln(sprintf(
                '<comment>Warning: Legacy admin frontName found in %s.</comment>',
                $legacyAdminPath['file'],
            ));
            $output->writeln(sprintf(
                '  <admin><routers><adminhtml><args><frontName>%s</frontName>... is no longer honored.',
                $legacyAdminPath['frontName'],
            ));
            $output->writeln(sprintf(
                '  Replace it with <admin><base_path>%s</base_path>, or run: ./maho legacy:migrate-routes',
                $legacyAdminPath['frontName'],
            ));
            $output->writeln('');
        }

        $output->write('Checking app/etc/local.xml init statement... ');
        $legacyInitStatement = self::findLegacyCharsetInitStatement();
        if ($legacyInitStatement === null) {
            $output->writeln('<info>OK</info>');
        } else {
            $output->writeln('');
            $output->writeln(sprintf(
                '<comment>Warning: Found <initStatements>%s</initStatements> in %s.</comment>',
                $legacyInitStatement['statement'],
                $legacyInitStatement['file'],
            ));
            $output->writeln('  Maho skips it and connects with utf8mb4. Delete this element.');
            $output->writeln('');
        }

        // Checks below need the application (and its database) bootstrapped
        $this->initMaho();

        if (!$this->checkEncryption($output)) {
            $hasErrors = true;
        }

        if (!$this->checkStoredScripts($output, $checkCatalogScripts)) {
            $hasErrors = true;
        }

        $this->checkOrphanedResources($input, $output, Mage::getResourceModel('admin/rules'), 'admin');
        $this->checkOrphanedResources($input, $output, Mage::getResourceModel('api/rules'), 'API');
        $this->checkOrphanedCronJobs($input, $output);
        $this->checkPhantomMethods($input, $output);
        $this->checkStaleResourceVersions($input, $output);
        $this->checkUnclaimedConfigSections($output);
        $this->checkUnclaimedTables($output);
        $this->checkStaleRegistrations($output);
        if ($this->checkAttributeCodes($output)) {
            $hasErrors = true;
        }

        $this->checkFreeSpecialPrices($output);
        $this->checkZeroDates($output, $checkZeroDates);
        $this->checkTableEngines($output);
        $this->checkTableCharsets($output);
        $this->checkTableBloat($output);

        if ($hasErrors) {
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * Report an unusable encryption key, and data that no longer decrypts under it.
     * Returns false when either check failed.
     */
    private function checkEncryption(OutputInterface $output): bool
    {
        $output->write('Checking encryption key... ');
        ['keyIssue' => $keyIssue, 'legacyOk' => $legacyOk] = self::encryptionVerdict();
        if ($legacyOk) {
            $output->writeln('<comment>LEGACY</comment>');
            $output->writeln(wordwrap(self::LEGACY_ENCRYPTOR_ADVICE, 100));
            $output->writeln('Checking encrypted data... <comment>SKIPPED (legacy mcrypt encryptor)</comment>');
            $output->writeln('');
            return true;
        }

        if ($keyIssue !== null) {
            $output->writeln('');
            $output->writeln('<error>Error: ' . $keyIssue . '</error>');
            $output->writeln('Checking encrypted data... <comment>SKIPPED (fix the key first)</comment>');
            $output->writeln('');
            return false;
        }
        $output->writeln('<info>OK</info>');

        $output->write('Checking encrypted data... ');
        try {
            $undecryptable = self::findUndecryptableData();
        } catch (\Throwable $e) {
            $output->writeln('');
            $output->writeln('<error>Error: unable to check encrypted data: ' . $e->getMessage() . '</error>');
            $output->writeln('');
            return false;
        }
        if ($undecryptable === []) {
            $output->writeln('<info>OK</info>');
            return true;
        }

        $output->writeln('');
        $output->writeln(sprintf(
            '<error>Error: %d encrypted value(s) cannot be decrypted with the current key:</error>',
            count($undecryptable),
        ));
        foreach ($undecryptable as $row) {
            $output->writeln('- ' . $row);
        }
        $output->writeln(wordwrap(self::UNDECRYPTABLE_ADVICE, 100));
        $output->writeln('');

        return false;
    }

    /**
     * Report stored content that can run a script on the storefront.
     * Returns false when a value holds a script that the save-time sanitizer removes.
     */
    private function checkStoredScripts(OutputInterface $output, bool $includeCatalog): bool
    {
        $output->write('Checking stored content for scripts... ');
        try {
            $findings = \MahoCLI\Helper\StoredScriptScanner::scan($includeCatalog);
        } catch (\Throwable $e) {
            $output->writeln('');
            $output->writeln('<error>Error: unable to check the stored content for scripts: ' . OutputFormatter::escape($e->getMessage()) . '</error>');
            $output->writeln('');
            return false;
        }

        if ($findings === []) {
            $output->writeln('<info>OK</info>');
            if (!$includeCatalog) {
                $output->writeln(self::CATALOG_SCRIPTS_NOTE);
            }
            return true;
        }

        $errors = array_filter($findings, fn(array $f): bool => $f['severity'] === \MahoCLI\Helper\StoredScriptScanner::SEVERITY_ERROR);
        $warnings = array_filter($findings, fn(array $f): bool => $f['severity'] === \MahoCLI\Helper\StoredScriptScanner::SEVERITY_WARNING);

        $output->writeln('');
        if ($errors !== []) {
            $output->writeln(sprintf('<error>Error: %d stored value(s) hold a script that a save removes:</error>', count($errors)));
            foreach ($errors as $finding) {
                $output->writeln(OutputFormatter::escape('- ' . $finding['record'] . ': ' . implode(', ', $finding['found'])));
            }
            $output->writeln('The sanitizer did not check these values, for example after a migration, an import or a direct database write.');
            $output->writeln('Remove the script, or open and save each record.');
            $output->writeln('');
        }
        if ($warnings !== []) {
            $output->writeln(sprintf('<comment>Warning: %d stored value(s) hold a script in a field that keeps it on save:</comment>', count($warnings)));
            foreach ($warnings as $finding) {
                $output->writeln(OutputFormatter::escape('- ' . $finding['record'] . ': ' . implode(', ', $finding['found'])));
            }
            $output->writeln('Make sure that you added each one. A script that you do not know can be a card skimmer.');
            $output->writeln('');
        }
        if (!$includeCatalog) {
            $output->writeln(self::CATALOG_SCRIPTS_NOTE);
            $output->writeln('');
        }

        return $errors === [];
    }

    /**
     * Detect legacy zero dates that are incompatible with the strict SQL_MODE
     * baseline (NO_ZERO_DATE): stored '0000-00-00' values make any later UPDATE
     * of those rows fail, and zero-date column defaults make INSERTs omitting
     * the column fail. Typically found on stores migrated from Magento/OpenMage.
     *
     * The DEFAULT check is a single indexed information_schema query and always
     * runs. The stored-value scan is a full table scan per date column (slow on
     * large stores), so it runs only when explicitly requested via $scanValues.
     */
    private function checkZeroDates(OutputInterface $output, bool $scanValues): void
    {
        $output->write('Checking for legacy zero dates... ');

        $adapter = \Mage::getSingleton('core/resource')->getConnection('core_read');
        if (!($adapter instanceof \Maho\Db\Adapter\Pdo\Mysql)) {
            $output->writeln('<info>OK (MySQL/MariaDB only check)</info>');
            return;
        }

        $badDefaults = \MahoCLI\Helper\ZeroDateScanner::findZeroDateDefaults($adapter);
        $badValues = $scanValues ? \MahoCLI\Helper\ZeroDateScanner::findZeroDateValues($adapter) : [];

        if ($badDefaults === [] && $badValues === []) {
            $output->writeln('<info>OK</info>');
            if (!$scanValues) {
                $output->writeln('(DEFAULTs only; add --check-zero-dates to also scan stored values, slow on large stores)');
            }
            return;
        }

        $output->writeln('');
        $output->writeln('<comment>Warning: Found legacy zero dates, which strict SQL_MODE (NO_ZERO_DATE) rejects:</comment>');
        if ($badDefaults !== []) {
            $output->writeln('Columns with a zero-date DEFAULT (INSERTs omitting the column will fail):');
            foreach ($badDefaults as $finding) {
                $output->writeln('- ' . $finding['table'] . '.' . $finding['column']);
            }
        }
        if ($badValues !== []) {
            $output->writeln('Columns containing zero-date values (UPDATEs rewriting those rows will fail):');
            foreach ($badValues as $finding) {
                $output->writeln(sprintf('- %s.%s (%d row(s))', $finding['table'], $finding['column'], $finding['rows']));
            }
        }
        $output->writeln('Run: ./maho legacy:fix-zero-dates');
        $output->writeln('To temporarily restore the old behavior, set <sql_mode></sql_mode> on the');
        $output->writeln('connection in app/etc/local.xml while you clean up.');
        $output->writeln('');
    }

    /**
     * Detect tables still on a non-transactional storage engine, which the
     * indexers and checkout write inside transactions: that fails with SQLSTATE
     * 1785 on MySQL 8.4+, where enforce_gtid_consistency defaults to ON.
     */
    private function checkTableEngines(OutputInterface $output): void
    {
        $output->write('Checking table storage engines... ');

        $adapter = \Mage::getSingleton('core/resource')->getConnection('core_read');
        if (!($adapter instanceof \Maho\Db\Adapter\Pdo\Mysql)) {
            $output->writeln('<info>OK (MySQL/MariaDB only check)</info>');
            return;
        }

        $tables = self::findLegacyEngineTables();
        if ($tables === []) {
            $output->writeln('<info>OK</info>');
            return;
        }

        // Warned about either way: a store on 8.0 today is a store on 8.4+ after
        // one upgrade, and MariaDB (which has no such variable) still holds no
        // foreign keys on MyISAM and still empties MEMORY on restart.
        $enforced = false;
        try {
            $enforced = (string) $adapter->fetchOne('SELECT @@enforce_gtid_consistency') === 'ON';
        } catch (\Exception) {
        }

        $output->writeln('');
        $output->writeln(sprintf(
            '<comment>Warning: %d table(s) are not InnoDB, so writing them inside a transaction %s:</comment>',
            count($tables),
            $enforced ? 'fails on this server (enforce_gtid_consistency=ON)' : 'is unsafe, and fails outright on MySQL 8.4+',
        ));
        foreach ($tables as $table => $engine) {
            $output->writeln(sprintf('- %s (%s)', $table, $engine));
        }
        $output->writeln('Run: ./maho migrate');
        $output->writeln('');
    }

    private function checkTableCharsets(OutputInterface $output): void
    {
        $output->write('Checking table charsets... ');

        $adapter = \Mage::getSingleton('core/resource')->getConnection('core_read');
        if (!($adapter instanceof \Maho\Db\Adapter\Pdo\Mysql)) {
            $output->writeln('<info>OK (MySQL/MariaDB only check)</info>');
            return;
        }

        $tables = self::findLegacyCharsetTables();
        if ($tables === []) {
            $output->writeln('<info>OK</info>');
            return;
        }

        $output->writeln('');
        $output->writeln(sprintf(
            '<comment>Warning: %d table(s) are utf8mb3, so text with an emoji or another 4-byte character cannot be saved in them:</comment>',
            count($tables),
        ));
        foreach ($tables as $table => $collation) {
            $output->writeln(sprintf('- %s (%s)', $table, $collation));
        }
        $output->writeln('Run: ./maho migrate');
        $output->writeln('');
    }

    /**
     * Detect tables whose on-disk footprint is mostly free space left behind by
     * bulk deletes. All three backends are covered, each with its own measure:
     * InnoDB's DATA_FREE, PostgreSQL's dead-tuple share, and SQLite's page
     * freelist. Detection is metadata-only; the rebuild that reclaims the space
     * is a maintenance-window operation, so it is never run from here.
     */
    private function checkTableBloat(OutputInterface $output): void
    {
        $output->write('Checking table optimization... ');

        $adapter = \Mage::getSingleton('core/resource')->getConnection('core_read');
        $tables = \MahoCLI\Helper\TableBloatScanner::scan($adapter, \Maho\Db\Schema\Collector::tablePrefix());

        if ($tables === []) {
            $output->writeln('<info>OK</info>');
            $reason = \MahoCLI\Helper\TableBloatScanner::reclaimUnavailableReason($adapter);
            if ($reason !== null) {
                $output->writeln('(not measurable here: ' . $reason . ')');
            }
            return;
        }

        $output->writeln('');
        $output->writeln(sprintf(
            '<comment>Warning: %d table(s) hold reclaimable free space:</comment>',
            count($tables),
        ));
        $helper = Mage::helper('core');
        foreach ($tables as $table) {
            $output->writeln(sprintf(
                '- %s: %s of %s reclaimable (%d%%)%s',
                $table['table'],
                $helper->formatFileSize($table['reclaimable']),
                $helper->formatFileSize($table['total']),
                (int) round($table['ratio'] * 100),
                $table['detail'] === '' ? '' : ', ' . $table['detail'],
            ));
        }
        $output->writeln('Bloat this size usually means rows were purged in bulk, or that a cleanup job is not');
        $output->writeln('running: check ./maho log:status and ./maho log:clean before rebuilding.');
        $output->writeln('Run: ./maho db:optimize (during a maintenance window)');
        $output->writeln('');
    }

    /**
     * Only plain leftovers can be deleted: a stale registry needs recompiling, and a
     * disabled module needs re-enabling.
     */
    private function checkOrphanedCronJobs(InputInterface $input, OutputInterface $output): void
    {
        $output->write('Checking cron job declarations... ');

        $findings = self::findOrphanedCronJobs();
        if (array_filter($findings) === []) {
            $output->writeln('<info>OK</info>');
            return;
        }

        $output->writeln('');

        if ($findings['orphans'] !== []) {
            $output->writeln(sprintf(
                '<comment>Warning: Found %d cron job(s) with no code left to run them:</comment>',
                count($findings['orphans']),
            ));
            foreach ($findings['orphans'] as $orphan) {
                $output->writeln(sprintf(
                    '- %s: %s%s',
                    $orphan['job_code'],
                    $orphan['reason'],
                    $orphan['schedules'] === 0 ? '' : sprintf(' (%d cron_schedule row(s))', $orphan['schedules']),
                ));
                foreach ($orphan['paths'] as $path) {
                    $output->writeln('    core_config_data: ' . $path);
                }
            }
            $output->writeln('Unless disabled, they are scheduled on every cron run and can never execute,');
            $output->writeln('and their pending rows are never deleted until the declaration is removed.');
        }

        if ($findings['stale'] !== []) {
            $output->writeln('');
            $output->writeln('<comment>Warning: Attribute-registered cron jobs pointing at missing code:</comment>');
            foreach ($findings['stale'] as $stale) {
                $output->writeln(sprintf('- %s (%s): %s', $stale['job_code'], $stale['model'], $stale['reason']));
            }
            $output->writeln('The compiled registry is out of date. Run: composer dump-autoload');
        }

        if ($findings['disabled'] !== []) {
            $output->writeln('');
            $output->writeln('<comment>Warning: Cron config left over from disabled modules:</comment>');
            foreach ($findings['disabled'] as $disabled) {
                $output->writeln(sprintf('- %s (module %s is disabled)', $disabled['job_code'], $disabled['module']));
                foreach ($disabled['paths'] as $path) {
                    $output->writeln('    core_config_data: ' . $path);
                }
            }
            $output->writeln('Re-enable the module, or remove its configuration.');
        }

        if ($findings['dead'] !== []) {
            $output->writeln('');
            $output->writeln('<comment>Warning: cron_schedule rows for job codes nothing declares:</comment>');
            foreach ($findings['dead'] as $dead) {
                $output->writeln(sprintf('- %s (%d row(s))', $dead['job_code'], $dead['schedules']));
                foreach ($dead['paths'] as $path) {
                    $output->writeln('    core_config_data: ' . $path);
                }
            }
        }

        // Purging an XML-declared orphan is futile: the declaration survives in the
        // module's config.xml and generate() recreates the schedule rows on the next tick.
        $purgeableOrphans = [];
        $xmlOrphans = [];
        foreach ($findings['orphans'] as $orphan) {
            if ($orphan['xml_declared']) {
                $xmlOrphans[] = $orphan['job_code'];
            } else {
                $purgeableOrphans[] = $orphan;
            }
        }
        if ($xmlOrphans !== []) {
            $output->writeln('');
            $output->writeln(sprintf(
                '<comment>%s: declared in a module\'s XML, so deleting database rows cannot remove them;</comment>',
                implode(', ', $xmlOrphans),
            ));
            $output->writeln('<comment>remove the crontab declaration from the module\'s config.xml instead.</comment>');
        }

        $purgeable = array_merge(
            array_column($purgeableOrphans, 'job_code'),
            array_column($findings['dead'], 'job_code'),
        );
        $configPaths = array_merge(
            ...array_column($purgeableOrphans, 'paths'),
            ...array_column($findings['dead'], 'paths'),
        );
        if ($purgeable === []) {
            $output->writeln('');
            return;
        }

        $output->writeln('');

        /** @var \Symfony\Component\Console\Helper\QuestionHelper $helper */
        $helper = $this->getHelper('question');
        $question = new ConfirmationQuestion(
            sprintf(
                '<question>Delete the configuration and schedule rows of %s? [y/N]</question> ',
                implode(', ', $purgeable),
            ),
            false,
        );
        if ($helper->ask($input, $output, $question)) {
            [$configRows, $scheduleRows] = self::purgeOrphanedCronJobs($purgeable, $configPaths);
            $output->writeln(sprintf(
                '<info>Deleted %d core_config_data row(s) and %d cron_schedule row(s).</info>',
                $configRows,
                $scheduleRows,
            ));
        }
        $output->writeln('');
    }

    private function checkOrphanedResources(
        InputInterface $input,
        OutputInterface $output,
        \Mage_Admin_Model_Resource_Rules|\Mage_Api_Model_Resource_Rules $rulesResource,
        string $label,
    ): void {
        $output->write("Checking for orphaned {$label} role resources... ");

        $collection = $rulesResource->getOrphanedResourcesCollection();

        $orphanedIds = [];
        foreach ($collection as $item) {
            $orphanedIds[] = $item->getResourceId();
        }

        if ($orphanedIds === []) {
            $output->writeln('<info>OK</info>');
            return;
        }

        $output->writeln('');
        $output->writeln('<comment>Warning: Found ' . count($orphanedIds) . " orphaned {$label} role resource(s):</comment>");
        foreach ($orphanedIds as $resource) {
            $output->writeln('  - ' . $resource);
        }

        /** @var \Symfony\Component\Console\Helper\QuestionHelper $helper */
        $helper = $this->getHelper('question');
        $question = new ConfirmationQuestion(
            "<question>Do you want to delete these orphaned {$label} role resources? [y/N]</question> ",
            false,
        );
        if ($helper->ask($input, $output, $question)) {
            $deleted = $rulesResource->deleteOrphanedResources($orphanedIds);
            $output->writeln("<info>Deleted {$deleted} orphaned {$label} role resource rule(s).</info>");
        }
        $output->writeln('');
    }

    private function checkPhantomMethods(InputInterface $input, OutputInterface $output): void
    {
        $output->write('Checking payment methods and shipping carriers... ');

        $findings = self::findPhantomMethods();
        if ($findings === []) {
            $output->writeln('<info>OK</info>');
            return;
        }

        $output->writeln('');
        $output->writeln(sprintf(
            '<comment>Warning: Found %d %s with no model class:</comment>',
            count($findings),
            count($findings) === 1 ? 'method or carrier' : 'methods or carriers',
        ));
        foreach ($findings as $finding) {
            $output->writeln(sprintf(
                '- %s "%s"%s: %s',
                $finding['label'],
                $finding['code'],
                $finding['active'] ? ' <error>is active</error>' : '',
                $finding['reason'],
            ));
            foreach ($finding['paths'] as $path) {
                $output->writeln('    core_config_data: ' . $path);
            }
        }
        $output->writeln('An active one is offered at checkout, and it breaks the admin view of every');
        $output->writeln('order that used it.');

        $paths = array_merge(...array_column($findings, 'paths'));
        if ($paths === []) {
            $output->writeln('');
            return;
        }

        $output->writeln('');

        /** @var \Symfony\Component\Console\Helper\QuestionHelper $helper */
        $helper = $this->getHelper('question');
        $question = new ConfirmationQuestion(
            sprintf(
                '<question>Delete the %d configuration path(s) behind them, in every scope? [y/N]</question> ',
                count($paths),
            ),
            false,
        );
        if ($helper->ask($input, $output, $question)) {
            $deleted = \MahoCLI\Helper\PhantomMethodScanner::purge($paths);
            $output->writeln(sprintf('<info>Deleted %d core_config_data row(s).</info>', $deleted));
        }
        $output->writeln('');
    }

    private function checkStaleResourceVersions(InputInterface $input, OutputInterface $output): void
    {
        $output->write('Checking module version records... ');

        $findings = self::findStaleResourceVersions();
        if (array_filter($findings) === []) {
            $output->writeln('<info>OK</info>');
            return;
        }

        $output->writeln('');

        if ($findings['stale'] !== []) {
            $output->writeln(sprintf(
                '<comment>Warning: %d core_resource row(s) name a setup resource no installed module ships:</comment>',
                count($findings['stale']),
            ));
            foreach ($findings['stale'] as $row) {
                $output->writeln(sprintf(
                    '- %s (version %s)',
                    $row['code'],
                    $row['version'] === '' ? 'unknown' : $row['version'],
                ));
            }
        }

        if ($findings['disabled'] !== []) {
            $output->writeln('');
            $output->writeln('<comment>Warning: version records of disabled modules:</comment>');
            foreach ($findings['disabled'] as $row) {
                $output->writeln(sprintf('- %s (module %s is disabled)', $row['code'], $row['module']));
            }
            $output->writeln('They are kept. Re-enable the module, or remove it for good first.');
        }

        if ($findings['stale'] === []) {
            $output->writeln('');
            return;
        }

        $output->writeln('');
        $output->writeln('<comment>A version record is install history. If the module ever comes back, its</comment>');
        $output->writeln('<comment>install script runs again from the start.</comment>');

        /** @var \Symfony\Component\Console\Helper\QuestionHelper $helper */
        $helper = $this->getHelper('question');
        $question = new ConfirmationQuestion(
            sprintf(
                '<question>Delete the version record of %s? [y/N]</question> ',
                implode(', ', array_column($findings['stale'], 'code')),
            ),
            false,
        );
        if ($helper->ask($input, $output, $question)) {
            $deleted = \MahoCLI\Helper\StaleModuleVersionScanner::purge(
                array_column($findings['stale'], 'code'),
            );
            $output->writeln(sprintf('<info>Deleted %d core_resource row(s).</info>', $deleted));
        }
        $output->writeln('');
    }

    private function checkUnclaimedConfigSections(OutputInterface $output): void
    {
        $output->write('Checking store configuration sections... ');

        $findings = self::findUnclaimedConfigSections();
        if (array_filter($findings) === []) {
            $output->writeln('<info>OK</info>');
            return;
        }

        $output->writeln('');

        if ($findings['unclaimed'] !== []) {
            $output->writeln(sprintf(
                '<comment>Warning: %d configuration section(s) that no installed module declares:</comment>',
                count($findings['unclaimed']),
            ));
            $table = Mage::getSingleton('core/resource')->getTableName('core/config_data');
            foreach ($findings['unclaimed'] as $section) {
                $output->writeln(sprintf('- %s (%d row(s))', $section['section'], $section['rows']));
                // "_" and "%" are LIKE wildcards, and a section name may hold either.
                $pattern = str_replace(['!', '_', '%'], ['!!', '!_', '!%'], $section['section']);
                $output->writeln(sprintf(
                    "    DELETE FROM %s WHERE path LIKE '%s/%%' ESCAPE '!';",
                    $table,
                    $pattern,
                ));
            }
            $output->writeln('This check reports only. An operator can also hand-write a section that no');
            $output->writeln('system.xml declares, so read the rows before you delete them.');
        }

        if ($findings['disabled'] !== []) {
            $output->writeln('');
            $output->writeln('<comment>Warning: configuration of disabled modules:</comment>');
            foreach ($findings['disabled'] as $section) {
                $output->writeln(sprintf(
                    '- %s (%d row(s), module %s is disabled)',
                    $section['section'],
                    $section['rows'],
                    $section['module'],
                ));
            }
            $output->writeln('Re-enable the module, or remove its configuration.');
        }

        $output->writeln('');
    }

    private function checkUnclaimedTables(OutputInterface $output): void
    {
        $output->write('Checking table ownership... ');

        $findings = self::findUnclaimedTables();
        if ($findings['unclaimed'] === [] && $findings['disabled'] === []) {
            $output->writeln('<info>OK</info>');
            return;
        }

        $output->writeln('');

        if ($findings['unclaimed'] !== []) {
            $output->writeln(sprintf(
                '<comment>Warning: %d table(s) that no installed module declares:</comment>',
                count($findings['unclaimed']),
            ));
            foreach ($findings['unclaimed'] as $table) {
                $output->writeln(sprintf('- %s', $table));
                $output->writeln(sprintf('    DROP TABLE %s;', $table));
            }
            $output->writeln('This check reports only, and it never drops a table. A module can create a');
            $output->writeln('table in an install script and declare it nowhere else. Back up the database');
            $output->writeln('before you drop one.');
        }

        if ($findings['disabled'] !== []) {
            $output->writeln('');
            $output->writeln('<comment>Warning: tables of disabled modules:</comment>');
            foreach ($findings['disabled'] as $table) {
                $output->writeln(sprintf('- %s (module %s is disabled)', $table['table'], $table['module']));
            }
        }

        $output->writeln('');
    }

    private function checkStaleRegistrations(OutputInterface $output): void
    {
        $output->write('Checking the compiled attribute registry... ');

        $findings = self::findStaleRegistrations();
        if ($findings === []) {
            $output->writeln('<info>OK</info>');
            return;
        }

        $output->writeln('');
        $output->writeln(sprintf(
            '<comment>Warning: %d registration(s) point at code that no longer exists:</comment>',
            count($findings),
        ));
        foreach ($findings as $finding) {
            $output->writeln(sprintf('- %s %s: %s', $finding['kind'], $finding['name'], $finding['reason']));
        }
        $output->writeln('The compiled registry is out of date. Run: composer dump-autoload');
        $output->writeln('');
    }

    /**
     * Return true when an attribute has no code.
     */
    private function checkAttributeCodes(OutputInterface $output): bool
    {
        $output->write('Checking EAV attribute codes... ');

        $attributes = self::findAttributesWithoutCode();
        if ($attributes === []) {
            $output->writeln('<info>OK</info>');
            return false;
        }

        $output->writeln('');
        $output->writeln(sprintf(
            '<error>Error: %d EAV attribute(s) have no attribute code, so Maho ignores them:</error>',
            count($attributes),
        ));
        foreach ($attributes as $attribute) {
            $output->writeln(sprintf('- %s attribute %d "%s"', $attribute['entity_type'], $attribute['id'], $attribute['label']));
        }
        $output->writeln(self::ATTRIBUTE_CODE_ADVICE);
        $output->writeln('');
        return true;
    }

    private function checkFreeSpecialPrices(OutputInterface $output): void
    {
        $output->write('Checking for special prices of 0... ');

        ['total' => $total, 'products' => $products] = self::findFreeSpecialPrices();
        if ($total === 0) {
            $output->writeln('<info>OK</info>');
            return;
        }

        $output->writeln('');
        $output->writeln(sprintf('<comment>Warning: %d special price(s) of 0 make a product free during their dates:</comment>', $total));
        foreach ($products as $product) {
            $output->writeln(sprintf('- %s (store ID %d)', OutputFormatter::escape($product['sku']), $product['store_id']));
        }
        if ($total > count($products)) {
            $output->writeln(sprintf('... and %d more', $total - count($products)));
        }
        $output->writeln(self::FREE_SPECIAL_PRICE_ADVICE);
        $output->writeln('');
    }
}
