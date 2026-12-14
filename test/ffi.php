<?php
declare(strict_types=1);

// Exercise the Reader/State interpreters with the actual Free continuation tree.
$freeCandidates = array_merge(
    glob(dirname(__DIR__) . '/.spago/p/free/*/src/Control/Monad/Free.php') ?: [],
    glob(dirname(__DIR__) . '/.spago/p/free-*/src/Control/Monad/Free.php') ?: [],
    [dirname(__DIR__, 2) . '/phpurs-free/src/Control/Monad/Free.php'],
);
$freePath = null;
foreach ($freeCandidates as $candidate) {
    if (is_file($candidate)) {
        $freePath = $candidate;
        break;
    }
}
if ($freePath === null) {
    throw new Exception('Unable to locate Control/Monad/Free.php');
}

require_once $freePath;
require_once dirname(__DIR__) . '/src/Run/Reader.php';
require_once dirname(__DIR__) . '/src/Run/State.php';

$checks = 0;
function same(string $label, mixed $expected, mixed $actual): void
{
    global $checks;
    if ($expected !== $actual) {
        throw new Exception(
            $label .
                ': expected ' .
                var_export($expected, true) .
                ', got ' .
                var_export($actual, true),
        );
    }
    $checks++;
}

$pure = \Control\Monad\Free\pureImpl(...);
$bind = \Control\Monad\Free\bindImpl(...);
$lift = \Control\Monad\Free\liftF(...);
$bindCurried = static fn(object $computation) => static fn(callable $continuation) => $bind($computation, $continuation);
$mapVariant = static fn(callable $map) => static fn(object $variant) => (object) [
    'type' => $variant->type,
    'value' => static fn(mixed $reply) => $map(($variant->value)($reply)),
];
$runReader = static fn(object $computation) => \Run\Reader\runReaderAtImpl(
    \Control\Monad\Free\bindNodeClass,
    \Control\Monad\Free\bindLeafClass,
    \Control\Monad\Free\freeObjClass,
    $bindCurried,
    $mapVariant,
    'reader',
    10,
    $computation,
);
$ask = static fn() => $lift((object) ['type' => 'reader', 'value' => static fn(mixed $environment) => $environment]);

// A continuation returning Pure must retain the rest of the bind tree.
$computation = $bind(
    $bind($pure(1), static fn(int $value) => $pure($value + 1)),
    static fn(int $value) => $pure($value * 10),
);
same('Reader pure chain', 20, $runReader($computation)->valueOrFa);
$stateResult = \Run\State\runStateAtImpl(
    \Control\Monad\Free\bindNodeClass,
    \Control\Monad\Free\bindLeafClass,
    \Control\Monad\Free\freeObjClass,
    $bindCurried,
    $mapVariant,
    static fn(mixed $state) => static fn(mixed $value) => [$state, $value],
    'state',
    10,
    $computation,
);
same('State pure chain', [10, 20], $stateResult->valueOrFa);

// Reader effects still resume the pending continuation after reading the environment.
$computation = $bind($bind($pure(1), static fn() => $ask()), static fn(int $value) => $pure($value * 2));
same('Reader effect in a chain', 20, $runReader($computation)->valueOrFa);

// Inner continuations run before the pending outer continuation.
$computation = $bind(
    $bind($pure(1), static fn(int $value) => $bind($pure($value + 1), static fn(int $next) => $pure($next * 3))),
    static fn(int $value) => $pure($value + 4),
);
same('Reader nested continuation tree', 10, $runReader($computation)->valueOrFa);

// Forward an unrelated effect, then resume Reader with its original environment.
$computation = $bind(
    $bind(
        $pure(1),
        static fn(int $value) => $lift(
            (object) [
                'type' => 'external',
                'value' => static fn(int $reply) => $value + $reply,
            ],
        ),
    ),
    static fn(int $value) => $bind($ask(), static fn(int $environment) => $pure($value + $environment)),
);
$current = $runReader($computation);
$handledEffects = [];
while (true) {
    $step = \Control\Monad\Free\resumePrime(
        static fn(object $variant) => static fn(callable $continuation) => ['effect', $variant, $continuation],
        static fn(mixed $value) => ['pure', $value],
        $current,
    );
    if ($step[0] === 'pure') {
        same('Reader resumes after an external effect', 31, $step[1]);
        break;
    }
    $variant = $step[1];
    $handledEffects[] = $variant->type;
    if ($variant->type !== 'external') {
        throw new Exception('Reader leaked its own effect to the external handler');
    }
    $current = $step[2](($variant->value)(20));
}
same('External effect forwarded exactly once', ['external'], $handledEffects);

echo "$checks Run checks passed\n";
