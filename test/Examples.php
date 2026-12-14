<?php
declare(strict_types=1);

namespace Test\Examples;

// The JavaScript FFI schedules with setTimeout; here the event loop owns it.
function setTimeout(int $ms, callable $eff): void
{
    $cb = static function () use ($eff): void {
        $eff();
    };
    if (\class_exists(\Revolt\EventLoop::class)) {
        \Revolt\EventLoop::delay($ms / 1000.0, $cb);
    } elseif (\class_exists(\PhpursEventLoop::class)) {
        \PhpursEventLoop::delay($ms / 1000.0, $cb);
    } else {
        if ($ms > 0) {
            \usleep($ms * 1000);
        }
        $cb();
    }
}
