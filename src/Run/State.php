<?php
declare(strict_types=1);

namespace Run\State;

function runStateAtImpl(
    string $bindNodeClass,
    string $bindLeafClass,
    string $freeObjClass,
    callable $bindImpl,
    callable $mapVariantF,
    callable $tuple,
    string $effectLabel,
    mixed $state,
    object $computation,
): object {
    $current = $computation;
    while (true) {
        if ($current->tag === 0) {
            // Pure: visit the leftmost continuation, retaining right branches.
            $bindTree = $current->binds;
            $stack = [];
            $continuation = null;

            while ($bindTree !== null) {
                if ($bindTree instanceof $bindLeafClass) {
                    $continuation = $bindTree->k;
                    break;
                }
                if ($bindTree instanceof $bindNodeClass) {
                    $stack[] = $bindTree->right;
                    $bindTree = $bindTree->left;
                }
            }

            if ($continuation === null) {
                return new $freeObjClass(0, $tuple($state)($current->valueOrFa), null);
            }

            $restBinds = null;
            foreach ($stack as $bindSubtree) {
                if ($restBinds === null) {
                    $restBinds = $bindSubtree;
                } else {
                    $restBinds = new $bindNodeClass($bindSubtree, $restBinds);
                }
            }

            $next = $continuation($current->valueOrFa);

            if ($next->binds === null) {
                $newBinds = $restBinds;
            } elseif ($restBinds === null) {
                $newBinds = $next->binds;
            } else {
                $newBinds = new $bindNodeClass($next->binds, $restBinds);
            }

            $current = new $freeObjClass($next->tag, $next->valueOrFa, $newBinds);
        } else {
            // Lift
            $variantF = $current->valueOrFa;
            if ($variantF->type === $effectLabel) {
                // State effect
                $stateObj = $variantF->value;
                $updateState = $stateObj->value0;
                $readState = $stateObj->value1;
                $state = $updateState($state);
                $value = $readState($state);
                $current = new $freeObjClass(0, $value, $current->binds);
            } else {
                // Another effect
                $binds = $current->binds;
                $resume = static fn(mixed $value): object => new $freeObjClass(0, $value, $binds);

                $mappedVariantF = $mapVariantF($resume)($variantF);
                $lifted = new $freeObjClass(1, $mappedVariantF, null);

                $nextLoop = static fn(object $nextComputation): object => runStateAtImpl(
                    $bindNodeClass,
                    $bindLeafClass,
                    $freeObjClass,
                    $bindImpl,
                    $mapVariantF,
                    $tuple,
                    $effectLabel,
                    $state,
                    $nextComputation,
                );

                return $bindImpl($lifted)($nextLoop);
            }
        }
    }
}
