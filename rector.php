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
        __DIR__ . '/public',
        __DIR__ . '/tests',
    ])
    ->withPhpSets()
    ->withSkip([
        // ReadOnlyClass / ReadOnlyProperty change the contract, not the code:
        // a readonly class cannot be extended by a normal child, and a readonly
        // property cannot be written from one. Maho classes exist to be extended.
        Rector\Php81\Rector\Property\ReadOnlyPropertyRector::class,
        Rector\Php82\Rector\Class_\ReadOnlyClassRector::class,
        // Judges "extra" from the core signature alone, but a third-party
        // subclass may well declare the parameter the caller is passing.
        Rector\Php71\Rector\FuncCall\RemoveExtraParametersRector::class,
        // PHP turns a numeric string array key into an int, so (string) $key is
        // needed there, although the static type of the key is a string.
        DeadCode\Cast\RecastingRemovalRector::class => [
            __DIR__ . '/app/code/core/Mage/Usa/Model/Shipping/Carrier/Usps.php',
            __DIR__ . '/app/code/core/Maho/FeedManager/Block/Adminhtml/Feed/Edit/Tab/Mapping.php',
            __DIR__ . '/lib/Maho/Import/Importer/Attributes.php',
            __DIR__ . '/lib/Maho/Queue/PoolRegistry.php',
            __DIR__ . '/lib/MahoCLI/Commands/QueueList.php',
        ],
        // A denied record must give the same 404 as a missing one, so the denial
        // is not attached to the exception.
        CodeQuality\Catch_\ThrowWithPreviousExceptionRector::class => [
            __DIR__ . '/app/code/core/Maho/ApiPlatform/symfony/State/McpDispatchProvider.php',
        ],
        // The tokens and emails of a test are fake, and a stack trace must show them.
        AddSensitiveParameterAttributeRector::class => [__DIR__ . '/tests'],
        // A test restores real objects, such as a queue message, to check them.
        SecureUnserializeRector::class => [__DIR__ . '/tests'],
        // A class name in a string is test input: ::class drops its leading backslash.
        Rector\Php55\Rector\String_\StringClassNameToClassConstantRector::class => [__DIR__ . '/tests'],
    ])
    ->withRules([
        RemoveDuplicateParentMethodRector::class,
        SecureGetImageSizeRector::class,
        SecureUnserializeRector::class,
        SplitBetweenBindRector::class,
        CodeQuality\BooleanNot\ReplaceMultipleBooleanNotRector::class,
        CodeQuality\Catch_\ThrowWithPreviousExceptionRector::class,
        CodeQuality\Equal\UseIdenticalOverEqualWithSameTypeRector::class,
        CodeQuality\FuncCall\ChangeArrayPushToArrayAssignRector::class,
        CodeQuality\FuncCall\CompactToVariablesRector::class,
        CodeQuality\Identical\SimplifyArraySearchRector::class,
        CodeQuality\Identical\SimplifyConditionsRector::class,
        CodeQuality\Identical\StrlenZeroToIdenticalEmptyStringRector::class,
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
        EarlyReturn\If_\RemoveAlwaysElseRector::class,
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
