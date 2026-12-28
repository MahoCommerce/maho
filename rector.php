<?php

declare(strict_types=1);

use Maho\Rector\AddSensitiveParameterAttributeRector;
use Maho\Rector\DeclareStrictTypesAfterDocblockRector;
use Maho\Rector\RemoveDuplicateParentMethodRector;
use Maho\Rector\SecureGetImageSizeRector;
use Maho\Rector\SecureUnserializeRector;
use Maho\Rector\SplitBetweenBindRector;
use Maho\Rector\VarienToMahoClassMap;
use Rector\CodeQuality\Rector as CodeQuality;
use Rector\CodingStyle\Rector as CodingStyle;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector as DeadCode;
use Rector\EarlyReturn\Rector as EarlyReturn;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Rector\TypeDeclaration\Rector as TypeDeclaration;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/app',
        __DIR__ . '/lib',
        __DIR__ . '/maho',
        __DIR__ . '/public',
        __DIR__ . '/tests',
    ])
    ->withRootFiles()
    ->withFileExtensions(['php', 'phtml'])
    ->withPhpSets()
    ->withPHPStanConfigs([__DIR__ . '/.rector.phpstan.neon'])
    ->withSkip([
        // A readonly property cannot be written from a child class, and Maho classes
        // exist to be extended. The rule cannot be limited to final classes.
        Rector\Php81\Rector\Property\ReadOnlyPropertyRector::class,
        // Judges "extra" from the core signature alone, but a third-party
        // subclass may well declare the parameter the caller is passing.
        Rector\Php71\Rector\FuncCall\RemoveExtraParametersRector::class => [
            __DIR__ . '/app',
            __DIR__ . '/lib',
            __DIR__ . '/public',
        ],
        // Since Rector 2.9.8 it also wraps $object->$name, which is only a style change.
        Rector\Php70\Rector\Variable\WrapVariableVariableNameInCurlyBracesRector::class,
        // Since Rector 2.9.8 it also splits sentences that mention a class, and a text
        // passed to __() must stay one literal string.
        Rector\Php55\Rector\String_\StringClassNameToClassConstantRector::class,
        CodeQuality\Catch_\ThrowWithPreviousExceptionRector::class => [
            // The database exception carries the values of the query.
            __DIR__ . '/app/code/core/Maho/ApiPlatform/symfony/EventListener/IdempotencyListener.php',
            // A denied record must give the same 404 as a missing one, so the denial
            // is not attached to the exception.
            __DIR__ . '/app/code/core/Maho/ApiPlatform/symfony/State/McpDispatchProvider.php',
        ],
        // No template declares strict types.
        TypeDeclaration\StmtsAwareInterface\SafeDeclareStrictTypesRector::class => ['*.phtml'],
        // The tokens and emails of a test are fake, and a stack trace must show them.
        AddSensitiveParameterAttributeRector::class => [__DIR__ . '/tests'],
    ])
    ->withRules([
        RemoveDuplicateParentMethodRector::class,
        SecureGetImageSizeRector::class,
        SecureUnserializeRector::class,
        SplitBetweenBindRector::class,
        CodeQuality\Attribute\SortAttributeNamedArgsRector::class,
        CodeQuality\BooleanNot\ReplaceMultipleBooleanNotRector::class,
        CodeQuality\Catch_\ThrowWithPreviousExceptionRector::class,
        CodeQuality\Empty_\SimplifyEmptyCheckOnEmptyArrayRector::class,
        CodeQuality\Equal\UseIdenticalOverEqualWithSameTypeRector::class,
        CodeQuality\FuncCall\ChangeArrayPushToArrayAssignRector::class,
        CodeQuality\FuncCall\CompactToVariablesRector::class,
        CodeQuality\Identical\SimplifyArraySearchRector::class,
        CodeQuality\Identical\SimplifyConditionsRector::class,
        CodeQuality\Identical\StrlenZeroToIdenticalEmptyStringRector::class,
        CodeQuality\If_\ArrayExplicitBoolCompareRector::class,
        CodeQuality\LogicalAnd\LogicalToBooleanRector::class,
        CodeQuality\NotEqual\CommonNotEqualRector::class,
        CodeQuality\Ternary\SimplifyTautologyTernaryRector::class,
        CodingStyle\ClassMethod\MakeInheritedMethodVisibilitySameAsParentRector::class,
        DeadCode\Cast\RecastingRemovalRector::class,
        DeadCode\ClassMethod\RemoveUselessParamTagRector::class,
        DeadCode\ClassMethod\RemoveUselessReturnTagRector::class,
        DeadCode\Concat\RemoveConcatAutocastRector::class,
        DeadCode\MethodCall\RemoveNullArgOnNullDefaultParamRector::class,
        DeadCode\Property\RemoveUselessVarTagRector::class,
        DeadCode\TryCatch\RemoveDeadTryCatchRector::class,
        EarlyReturn\If_\RemoveAlwaysElseRector::class,
        TypeDeclaration\ClassLike\OwnClassNameToSelfRector::class,
        TypeDeclaration\ClassLike\OwnClassTypeToSelfRector::class,
        TypeDeclaration\Closure\AddClosureNeverReturnTypeRector::class,
        TypeDeclaration\Closure\ClosureReturnTypeRector::class,
        TypeDeclaration\FuncCall\AddArrayAnyAllClosureParamTypeRector::class,
        TypeDeclaration\FuncCall\AddArrayFunctionClosureParamTypeRector::class,
        TypeDeclaration\FuncCall\AddArrowFunctionParamArrayWhereDimFetchRector::class,
        TypeDeclaration\StmtsAwareInterface\SafeDeclareStrictTypesRector::class,
        // Must run with (after) SafeDeclareStrictTypesRector: it repairs the
        // docblock-below-declare layout that rule leaves behind
        DeclareStrictTypesAfterDocblockRector::class,
    ])
    // Promoting a Magento-lineage property renames the constructor parameter to
    // the underscore-prefixed property name, which breaks named arguments.
    // rename_property: false keeps promotion to the cases where both already agree.
    ->withConfiguredRule(Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector::class, [
        Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector::RENAME_PROPERTY => false,
    ])
    ->withConfiguredRule(AddSensitiveParameterAttributeRector::class, [
        AddSensitiveParameterAttributeRector::SENSITIVE_PARAMETERS => [
            'token', 'apiKey', 'email', 'useremail', 'username', 'password', 'newPassword',
        ],
    ])
    // Varien_* to Maho\* namespace migration
    ->withConfiguredRule(RenameClassRector::class, VarienToMahoClassMap::getMap());
