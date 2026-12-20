<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\BooleanAnd\RepeatedAndNotEqualToNotInArrayRector;
use Rector\CodeQuality\Rector\BooleanNot\NegatedAndsToPositiveOrsRector;
use Rector\CodeQuality\Rector\BooleanOr\RepeatedOrEqualToInArrayRector;
use Rector\CodeQuality\Rector\Equal\UseIdenticalOverEqualWithSameTypeRector;
use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector;
use Rector\Config\RectorConfig;
use Rector\EarlyReturn\Rector\If_\ChangeIfElseValueAssignToEarlyReturnRector;
use Rector\Php55\Rector\FuncCall\GetCalledClassToStaticClassRector;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Php56\Rector\FuncCall\PowToExpRector;
use Rector\Php74\Rector\If_\IfToNullCoalescingAssignRector;
use Rector\Php80\Rector\Catch_\RemoveUnusedVariableInCatchRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\Php80\Rector\Class_\StringableForToStringRector;
use Rector\Php80\Rector\NotIdentical\MbStrContainsRector;
use Rector\Php80\Rector\Ternary\TernaryToNullsafeCoalesceRector;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\Php82\Rector\Class_\ReadOnlyClassRector;
use Rector\PHPUnit\PHPUnit100\Rector\Class_\ParentTestClassConstructorRector;
use Rector\PHPUnit\PHPUnit120\Rector\CallLike\CreateStubOverCreateMockArgRector;
use Rector\PHPUnit\PHPUnit120\Rector\Class_\PropertyCreateMockToCreateStubRector;
use Rector\PHPUnit\PHPUnit120\Rector\ClassMethod\ExpressionCreateMockToCreateStubRector;
use Rector\PHPUnit\Set\PHPUnitSetList;
use Rector\Set\ValueObject\SetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    // explicit: with no arguments, rector also uses polyfilled functions that the split packages don't require
    ->withPhpSets(php82: true)
    ->withSets([
        SetList::CODE_QUALITY,
        PHPUnitSetList::COMPOSER_BASED,
    ])
    ->withSkip([
        ExplicitNullableObjectInstanceRector::class,
        ReadOnlyPropertyRector::class => [
            __DIR__ . '/src/SDK/Metrics/Stream/SynchronousMetricStream.php',
            __DIR__ . '/tests/Unit/Extension/Propagator',
        ],
        ReadOnlyClassRector::class, // a class may need a mutable property later
        RepeatedOrEqualToInArrayRector::class,
        RepeatedAndNotEqualToNotInArrayRector::class,
        NegatedAndsToPositiveOrsRector::class,
        ChangeIfElseValueAssignToEarlyReturnRector::class,
        ParentTestClassConstructorRector::class, // misfires on test classes, breaking phpunit
        FunctionFirstClassCallableRector::class => [
            __DIR__ . '/src/Context/DebugScope.php',
        ],
        UseIdenticalOverEqualWithSameTypeRector::class => [
            __DIR__ . '/src/SDK/Metrics/Stream', // bitwise ops on int|GMP yield GMP, never identical to int
        ],
        // misses expectations set on the doubles in another method
        CreateStubOverCreateMockArgRector::class => [
            __DIR__ . '/tests/Unit/SDK/Logs/Processor/MultiLogRecordProcessorTest.php',
            __DIR__ . '/tests/Unit/SDK/Trace/SpanProcessor/MultiSpanProcessorTest.php',
        ],
        // assertEquals() against createMock() doubles fails once these become stubs
        ExpressionCreateMockToCreateStubRector::class => [
            __DIR__ . '/tests/Unit/SDK/Trace/SpanProcessor/MultiSpanProcessorTest.php',
        ],
        // types the property as Stub&FinalClass, which PHPStan can't resolve
        PropertyCreateMockToCreateStubRector::class => [
            __DIR__ . '/tests/Unit/SDK/Trace/ImmutableSpanTest.php',
            __DIR__ . '/tests/Unit/SDK/Trace/TracerSharedStateTest.php',
            __DIR__ . '/tests/Unit/SDK/Trace/TracerTest.php',
        ],
        // the leak test needs the caught exception to stay alive, used or not
        RemoveUnusedVariableInCatchRector::class => [
            __DIR__ . '/tests/Unit/API/Trace/TraceTest.php',
        ],
        // deferred: each of these changes src
        GetCalledClassToStaticClassRector::class,
        StringClassNameToClassConstantRector::class,
        PowToExpRector::class,
        IfToNullCoalescingAssignRector::class,
        ClassPropertyAssignToConstructorPromotionRector::class,
        StringableForToStringRector::class,
        MbStrContainsRector::class,
        TernaryToNullsafeCoalesceRector::class,
    ]);
