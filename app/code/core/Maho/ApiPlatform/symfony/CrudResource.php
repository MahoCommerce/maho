<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;

/**
 * Base class for convention-based CRUD API resources.
 *
 * Extend this instead of Resource to get automatic model loading,
 * property mapping, and CRUD operations with zero boilerplate.
 *
 * Usage:
 *   #[ApiResource(
 *       provider: CrudProvider::class,
 *       operations: [new Get(uriTemplate: '/articles/{id}')],
 *   )]
 *   class Article extends CrudResource {
 *       public const MODEL = 'blog/article';
 *       public ?int $id = null;
 *       public ?string $title = null;
 *       public ?string $urlKey = null;  // maps to url_key on the model
 *   }
 *
 * Properties are mapped to model fields via camelCase to snake_case convention.
 * Types are coerced based on PHP property type declarations.
 *
 * Constants:
 *   MODEL        = 'module/model'   (required) Mage model alias
 *   PRIMARY_KEY  = 'page_id'        (optional) model PK field, auto-detected by default
 *
 * Serialization & IRIs (read before adding action endpoints):
 *   Whatever a provider/processor returns is serialized as *this resource*
 *   (JSON-LD). The kernel sets `gen_id`/`force_iri_generation` to false so a DTO
 *   whose identifier isn't populated won't 500 during IRI generation — but a
 *   sub-resource endpoint that returns a *different* shape (a flat totals object,
 *   a plain list of methods) must NOT be normalized as the resource. Return a
 *   `Response` from the provider/processor for those — use
 *   `RawResponseTrait::respondRaw()` (both base classes have it) — and widen the
 *   method return type to `<Resource>|Response`.
 *
 *   Operation-name rules enforced by tests/Backend/.../OperationNamingTest:
 *   a GraphQL op and a REST op on the same resource must not share a `name`
 *   (collision breaks the whole GraphQL schema), and a custom GraphQL op name
 *   must not contain the resource noun (the shortName is appended, so it would
 *   stutter: `order` → `orderOrder`).
 */
abstract class CrudResource extends Resource
{
    /** The properties that applyToModel() leaves out, because the subclass writes them itself. */
    protected const array SELF_WRITTEN_FIELDS = [];

    /** @var array<class-string, CrudMetadata> */
    private static array $metadataCache = [];

    /**
     * Resolve metadata for this resource class (cached).
     * Named to avoid "get*" pattern which API Platform serializer treats as a property.
     */
    public static function metadata(): CrudMetadata
    {
        $class = static::class;
        if (isset(self::$metadataCache[$class])) {
            return self::$metadataCache[$class];
        }

        $ref = new \ReflectionClass($class);

        // Read model alias from MODEL constant (preferred) or extraProperties fallback
        $model = defined("{$class}::MODEL") ? constant("{$class}::MODEL") : null;
        $primaryKey = defined("{$class}::PRIMARY_KEY") ? constant("{$class}::PRIMARY_KEY") : null;

        if (!$model) {
            // Fallback: read from ApiResource extraProperties
            $attrs = $ref->getAttributes(ApiResource::class);
            if ($attrs !== []) {
                $extra = $attrs[0]->getArguments()['extraProperties'] ?? [];
                $model = $extra['model'] ?? null;
                $primaryKey ??= $extra['primaryKey'] ?? null;
            }
        }

        if (!$model) {
            throw new \LogicException(
                "{$class} extends CrudResource but has no model. "
                . "Add: public const string MODEL = 'module/model';",
            );
        }

        // Build field mappings from public properties
        $fields = [];
        $identifierProp = null;
        foreach ($ref->getProperties(\ReflectionProperty::IS_PUBLIC) as $prop) {
            if ($prop->getName() === 'extensions') {
                continue;
            }

            $name = $prop->getName();
            $refType = $prop->getType();
            $type = $refType instanceof \ReflectionNamedType ? $refType->getName() : 'mixed';
            $nullable = $refType?->allowsNull() ?? true;

            $isIdentifier = false;
            $writable = true;
            $computed = false;
            $customModelField = null;
            $apiPropAttrs = $prop->getAttributes(ApiProperty::class);
            if (!empty($apiPropAttrs)) {
                $apiPropArgs = $apiPropAttrs[0]->getArguments();
                $isIdentifier = $apiPropArgs['identifier'] ?? false;
                if (isset($apiPropArgs['writable'])) {
                    $writable = $apiPropArgs['writable'];
                }
                $extraProps = $apiPropArgs['extraProperties'] ?? [];
                $computed = $extraProps['computed'] ?? false;
                $customModelField = $extraProps['modelField'] ?? null;
            }

            if ($isIdentifier) {
                $writable = false;
                $identifierProp = $name;
            }

            $fields[] = new FieldMapping(
                property: $name,
                modelField: $customModelField ?? self::camelToSnake($name),
                type: $type,
                nullable: $nullable,
                writable: $writable,
                isIdentifier: $isIdentifier,
                computed: $computed,
            );
        }

        // Auto-detect primary key: use extraProperties['primaryKey'], or model's idFieldName
        if (!$primaryKey && $identifierProp) {
            // Try to get the model's actual PK field name
            try {
                $testModel = \Mage::getModel($model);
                if ($testModel) {
                    $primaryKey = $testModel->getResource()->getIdFieldName();
                }
            } catch (\Throwable) {
                // Fallback
            }
            $primaryKey = $primaryKey ?: 'entity_id';
        }

        // If identifier property maps to 'id' but PK is different (e.g. page_id),
        // update the field mapping
        if ($identifierProp && $primaryKey) {
            foreach ($fields as $i => $field) {
                if ($field->isIdentifier && $field->modelField !== $primaryKey) {
                    $fields[$i] = new FieldMapping(
                        property: $field->property,
                        modelField: $primaryKey,
                        type: $field->type,
                        nullable: $field->nullable,
                        writable: false,
                        isIdentifier: true,
                    );
                }
            }
        }

        return self::$metadataCache[$class] = new CrudMetadata($model, $primaryKey ?: 'entity_id', $fields);
    }

    /**
     * Map a Mage model to this DTO using convention-based field mapping.
     * Called on concrete subclasses only (e.g. Article::fromModel($model)).
     */
    public static function fromModel(object $model): static
    {
        $class = static::class;
        $dto = new $class();
        foreach (static::metadata()->fields as $field) {
            if ($field->computed) {
                continue;
            }
            $value = $model->getData($field->modelField);
            $dto->{$field->property} = self::castValue($value, $field->type, $field->nullable);
        }

        // Call afterLoad() if the DTO defines it
        if (method_exists($class, 'afterLoad')) {
            $class::afterLoad($dto, $model);
        }

        return $dto;
    }

    /**
     * Filter CMS content directives ({{media}}, {{block}}, {{config}}, etc.)
     * using the core CMS template filter.
     */
    public static function filterContent(string $content, ?int $storeId = null): string
    {
        if ($content === '') {
            return '';
        }

        $storeId ??= Service\StoreContext::getStoreId();

        // Strip {{widget}} directives, they instantiate theme blocks that
        // typically need layout/session context (wishlist, minicart, viewed
        // products). The API context has no session, so rendering them would
        // throw. If callers need widget output they should use server-side
        // rendering at the storefront layer.
        $content = preg_replace('/\{\{widget\b[^}]*\}\}/', '', $content);

        // Resolve {{block type="cms/block" block_id="..."}} and {{block id="..."}} inline
        // by loading the referenced CMS block directly, NOT via Maho's block
        // rendering pipeline, which calls Mage_Core_Block_Abstract::_saveCache()
        // → $session->getSessionName() → null deref in the API context
        // (no HTTP session). This recursive inlining is bounded to prevent
        // cycles and unbounded nesting.
        $content = self::resolveCmsBlockDirectives($content, $storeId);

        // Any remaining non-cms-block {{block}} directives need layout context
        // (e.g. type="core/template", type="catalog/product_list_new"). Strip
        // them, they'd throw the same session error if rendered.
        $content = preg_replace('/\{\{block\b[^}]*\}\}/', '', $content);

        // If no directives remain, return early.
        if (!str_contains($content, '{{')) {
            return $content;
        }

        // Resolve remaining safe directives ({{media}}, {{config}}, {{store}}).
        // None of these touch the session. If the filter still throws for any
        // reason, strip what's left rather than returning empty content.
        try {
            $filter = \Mage::helper('cms')->getPageTemplateProcessor();
            $filter->setStoreId($storeId);
            return $filter->filter($content);
        } catch (\Throwable $e) {
            \Mage::logException($e);
            return preg_replace('/\{\{[^}]+\}\}/', '', $content);
        }
    }

    /**
     * Recursively inline the {{block}} directives that name a CMS block
     * by loading the referenced CMS block content from the database. Avoids
     * Maho's block rendering pipeline (which crashes in no-session contexts).
     *
     * Depth-limited and cycle-safe, a block that references itself, or a
     * chain deeper than 5 levels, falls back to stripping the directive.
     *
     * @param array<string, true> $seen
     */
    private static function resolveCmsBlockDirectives(
        string $content,
        ?int $storeId,
        array $seen = [],
        int $depth = 0,
    ): string {
        if ($depth >= 5 || !str_contains($content, '{{block')) {
            return $content;
        }
        return preg_replace_callback(
            '/\{\{block(\s[^}]*)\}\}/',
            static function (array $m) use ($storeId, $seen, $depth): string {
                $blockId = self::getCmsBlockId($m[1]);
                if ($blockId === null) {
                    return $m[0];
                }
                if (isset($seen[$blockId])) {
                    return '';
                }
                $seen[$blockId] = true;
                try {
                    $block = \Mage::getModel('cms/block')
                        ->setStoreId((int) $storeId)
                        ->load($blockId);
                    if (!$block->getIsActive() || !$block->getContent()) {
                        return '';
                    }
                    // Recurse into the nested block's content so chained
                    // cms/block includes resolve all the way down.
                    return self::resolveCmsBlockDirectives(
                        (string) $block->getContent(),
                        $storeId,
                        $seen,
                        $depth + 1,
                    );
                } catch (\Throwable) {
                    return '';
                }
            },
            $content,
        ) ?? $content;
    }

    /**
     * Return the CMS block that the parameters of a {{block}} directive name, as an identifier or a numeric ID.
     * Return null for another block type. As on the storefront, type="cms/block" takes block_id, and no type takes id.
     */
    private static function getCmsBlockId(string $parameters): ?string
    {
        $tokenizer = new \Maho\Filter\Template\Tokenizer\Parameter();
        $tokenizer->setString($parameters);
        $values = $tokenizer->tokenize();
        if (isset($values['type'])) {
            $blockId = $values['type'] === 'cms/block' ? ($values['block_id'] ?? '') : '';
        } else {
            $blockId = $values['id'] ?? '';
        }
        return $blockId === '' ? null : $blockId;
    }

    /**
     * Apply writable DTO properties onto a Mage model.
     *
     * A create leaves out $newModel: a null value is not written, so $model keeps the default of a new record.
     * An update gives $newModel, a model that is not saved: a null value takes the value that a new record has.
     * When $sentProperties is a list, only the properties in that list are written.
     *
     * @param list<string>|null $sentProperties
     */
    public function applyToModel(object $model, ?array $sentProperties = null, ?\Mage_Core_Model_Abstract $newModel = null): void
    {
        foreach (static::metadata()->fields as $field) {
            if (!$field->writable || in_array($field->property, static::SELF_WRITTEN_FIELDS, true)) {
                continue;
            }
            if ($sentProperties !== null && !in_array($field->property, $sentProperties, true)) {
                continue;
            }
            $value = $this->{$field->property};
            if ($value !== null) {
                $model->setData($field->modelField, $value);
            } elseif ($newModel !== null && !$field->computed) {
                $model->setData($field->modelField, $newModel->getData($field->modelField) ?? self::columnDefault($newModel, $field->modelField));
            }
        }
    }

    /**
     * Whether an update gives $property the value of a new record. The parameters are those of applyToModel().
     *
     * @param list<string>|null $sentProperties
     */
    protected function isReset(string $property, ?array $sentProperties, ?\Mage_Core_Model_Abstract $newModel): bool
    {
        return $newModel !== null && $this->{$property} === null
            && ($sentProperties === null || in_array($property, $sentProperties, true));
    }

    /**
     * Return the database default of a column that cannot be null. A save skips a null for such a column, so
     * without the default the stored value stays.
     */
    private static function columnDefault(\Mage_Core_Model_Abstract $model, string $column): mixed
    {
        $resource = $model->getResource();
        $table = $resource instanceof \Mage_Eav_Model_Entity_Abstract ? $resource->getEntityTable() : $resource->getMainTable();
        $description = $resource->getReadConnection()->describeTable($table)[$column] ?? null;
        return $description === null || $description['NULLABLE'] ? null : $description['DEFAULT'];
    }

    public static function camelToSnake(string $name): string
    {
        return strtolower((string) preg_replace('/[A-Z]/', '_$0', lcfirst($name)));
    }

    private static function castValue(mixed $value, string $type, bool $nullable): mixed
    {
        if ($value === null) {
            return $nullable ? null : match ($type) {
                'int' => 0,
                'float' => 0.0,
                'bool' => false,
                'string' => '',
                'array' => [],
                default => null,
            };
        }

        return match ($type) {
            'int' => (int) $value,
            'float' => (float) $value,
            'bool' => (bool) $value,
            'string' => (string) $value,
            'array' => (array) $value,
            default => $value,
        };
    }
}

/**
 * Cached metadata for a CrudResource class.
 */
final readonly class CrudMetadata
{
    /**
     * @param list<FieldMapping> $fields
     */
    public function __construct(
        public string $model,
        public string $primaryKey,
        public array $fields,
    ) {}
}

/**
 * Describes how a single DTO property maps to a model field.
 */
final readonly class FieldMapping
{
    public function __construct(
        public string $property,
        public string $modelField,
        public string $type,
        public bool $nullable,
        public bool $writable,
        public bool $isIdentifier,
        public bool $computed = false,
    ) {}
}
