<?php

// The `LoggerInterface` of psr/log v2.x, as a plugin that bundles that version without a
// prefix would load it. `ErrorLogLoggerTest` loads it before `ErrorLogLogger`.

namespace Psr\Log;

interface LoggerInterface
{
    public function emergency(string|\Stringable $message, array $context = []);

    public function alert(string|\Stringable $message, array $context = []);

    public function critical(string|\Stringable $message, array $context = []);

    public function error(string|\Stringable $message, array $context = []);

    public function warning(string|\Stringable $message, array $context = []);

    public function notice(string|\Stringable $message, array $context = []);

    public function info(string|\Stringable $message, array $context = []);

    public function debug(string|\Stringable $message, array $context = []);

    public function log($level, string|\Stringable $message, array $context = []);
}
