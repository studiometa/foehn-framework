<?php

// The `LoggerInterface` of psr/log v1.x, as a plugin that bundles that version without a
// prefix would load it. `ErrorLogLoggerTest` loads it before `ErrorLogLogger`.

namespace Psr\Log;

interface LoggerInterface
{
    public function emergency($message, array $context = array());

    public function alert($message, array $context = array());

    public function critical($message, array $context = array());

    public function error($message, array $context = array());

    public function warning($message, array $context = array());

    public function notice($message, array $context = array());

    public function info($message, array $context = array());

    public function debug($message, array $context = array());

    public function log($level, $message, array $context = array());
}
