<?php

$exports = [];

// The JavaScript FFI schedules with setTimeout; here the event loop owns it.
$exports['setTimeout'] = function ($ms, $eff) {
    return function () use ($ms, $eff) {
        $cb = function () use ($eff) {
            $eff($GLOBALS['Data_Unit_unit']);
        };
        if (\class_exists(\Revolt\EventLoop::class)) {
            \Revolt\EventLoop::delay($ms / 1000, $cb);
        } elseif (\class_exists(\PhpursEventLoop::class)) {
            \PhpursEventLoop::delay($ms / 1000, $cb);
        } else {
            if ($ms > 0) {
                \usleep((int) \round($ms * 1000));
            }
            $cb();
        }
    };
};

return $exports;
