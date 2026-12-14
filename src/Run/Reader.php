<?php
declare(strict_types=1);

namespace Run\Reader;

function runReaderAtImpl(
    string $bindNodeClass,
    string $bindLeafClass,
    string $freeObjClass,
    callable $bindImpl,
    callable $mapVariantF,
    string $effectLabel,
    mixed $environment,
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
                return new $freeObjClass(0, $current->valueOrFa, null);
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
                // Reader
                $readEnvironment = $variantF->value;
                $value = $readEnvironment($environment);
                $current = new $freeObjClass(0, $value, $current->binds);
            } else {
                // Another effect
                $binds = $current->binds;
                $resume = static fn(mixed $value): object => new $freeObjClass(0, $value, $binds);

                $mappedVariantF = $mapVariantF($resume)($variantF);
                $lifted = new $freeObjClass(1, $mappedVariantF, null);

                $nextLoop = static fn(object $nextComputation): object => runReaderAtImpl(
                    $bindNodeClass,
                    $bindLeafClass,
                    $freeObjClass,
                    $bindImpl,
                    $mapVariantF,
                    $effectLabel,
                    $environment,
                    $nextComputation,
                );

                return $bindImpl($lifted)($nextLoop);
            }
        }
    }
}
