<?php

/*
 * Rector: keeps the code up to date for new PHP and Laravel versions (docs/development/guidelines.md, section 3).
 * The CI runs "vendor/bin/rector --dry-run" (job quality): a change that Rector would rewrite fails the check, run
 * "vendor/bin/rector" and commit the result. Sets: PHP up to 8.3 (the oldest supported version), Laravel up to 13 (without
 * the move of properties to attributes), dead code, code quality and Laravel's code quality and collections.
 *
 * The rules in withSkip() either change behaviour or only rewrite a lot of code without a gain (reasons there).
 */

declare(strict_types=1);

use Rector\CodeQuality\Rector\Catch_\ThrowWithPreviousExceptionRector;
use Rector\CodeQuality\Rector\ClassMethod\LocallyCalledStaticMethodToNonStaticRector;
use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\CodingStyle\Rector\ArrowFunction\ArrowFunctionDelegatingCallToFirstClassCallableRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\Cast\RecastingRemovalRector;
use Rector\DeadCode\Rector\FunctionLike\NarrowWideUnionReturnTypeRector;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Renaming\Rector\PropertyFetch\RenamePropertyRector;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;
use RectorLaravel\Rector\ArrayDimFetch\EnvVariableToEnvHelperRector;
use RectorLaravel\Rector\ArrayDimFetch\ServerVariableToRequestFacadeRector;
use RectorLaravel\Rector\Class_\AddMockConsoleOutputFalseToConsoleTestsRector;
use RectorLaravel\Rector\ClassMethod\MakeModelAttributesAndScopesProtectedRector;
use RectorLaravel\Rector\ClassMethod\MigrateToSimplifiedAttributeRector;
use RectorLaravel\Rector\ClassMethod\ScopeNamedClassMethodToScopeAttributedClassMethodRector;
use RectorLaravel\Rector\FuncCall\AppToResolveRector;
use RectorLaravel\Rector\FuncCall\SleepFuncToSleepStaticCallRector;
use RectorLaravel\Rector\FuncCall\UnlinkFuncCallToFileFacadeDeleteRector;
use RectorLaravel\Rector\StaticCall\CarbonToDateFacadeRector;
use RectorLaravel\Set\LaravelLevelSetList;
use RectorLaravel\Set\LaravelSetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/routes',
        __DIR__.'/tests',
    ])
    ->withPhpSets(php83: true)
    ->withPreparedSets(deadCode: true, codeQuality: true)
    ->withSets([
        LaravelLevelSetList::UP_TO_LARAVEL_130_WITHOUT_ATTRIBUTES,
        LaravelSetList::LARAVEL_CODE_QUALITY,
        LaravelSetList::LARAVEL_COLLECTION,
    ])
    ->withSkip([
        // The test compares the text of templates: '\\App\\Support\\Mail\\MailBody::START' is a string there, not a class.
        StringClassNameToClassConstantRector::class => [__DIR__.'/tests/Feature/System/TemplateEscapingTest.php'],
        // Laravel 7 renamed Model::$events to $dispatchesEvents: Rector renames every "->events", also columns and
        // relations of that name (Webhook::$events) – wrong.
        RenamePropertyRector::class,
        // declare(strict_types=1) changes how PHP converts scalar arguments: its own step, file by file, with tests.
        SafeDeclareStrictTypesRector::class,
        // Style only, hundreds of lines: app() → resolve(), Carbon → Date facade, "=== null" → "instanceof".
        AppToResolveRector::class,
        CarbonToDateFacadeRector::class,
        ExplicitNullableObjectInstanceRector::class,
        // Behaviour: File::delete() swallows the errors that unlink() reports; $_SERVER/$_ENV are read on purpose before
        // Laravel or where the hoster switched putenv() off (installer, InstallMail); env() belongs into config/ only.
        UnlinkFuncCallToFileFacadeDeleteRector::class,
        ServerVariableToRequestFacadeRector::class,
        EnvVariableToEnvHelperRector::class,
        // Casts that PHPDoc types call needless stay: they guard against values the PHPDoc does not promise (null, an
        // array from __()). Filament's Halt carries no message; a PDO error code is a string, not the int of Exception.
        RecastingRemovalRector::class,
        ThrowWithPreviousExceptionRector::class,
        // usort() passes two arguments, version_compare(...) would take a third: PHPStan rejects the callable.
        ArrowFunctionDelegatingCallToFirstClassCallableRector::class => [__DIR__.'/app/Support/System/PhpSupport.php'],
        // Programs without Laravel (a mail server for a test, the start file of a demo): no facade there.
        SleepFuncToSleepStaticCallRector::class => [__DIR__.'/tests/Fixtures/smtp-server.php', __DIR__.'/tests/ci/demo/start.php'],
        // Static helpers stay static (also called from other classes and tests).
        LocallyCalledStaticMethodToNonStaticRector::class,
        // Scopes and accessors stay public, named and in the classic form (Filament and the API call some of them).
        MakeModelAttributesAndScopesProtectedRector::class,
        MigrateToSimplifiedAttributeRector::class,
        ScopeNamedClassMethodToScopeAttributedClassMethodRector::class,
        // Tests: test doubles keep the signature of the class they replace; console output stays mocked.
        NarrowWideUnionReturnTypeRector::class,
        AddMockConsoleOutputFalseToConsoleTestsRector::class,
    ])
    ->withCache('/tmp/rector');
