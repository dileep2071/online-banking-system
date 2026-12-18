<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once APP_PATH . '/Core/helpers.php';

spl_autoload_register(static function (string $class): void {
    if (!preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $class)) return;
    foreach ([APP_PATH . '/Core/' . $class . '.php', APP_PATH . '/Controllers/' . $class . '.php'] as $file) {
        if (is_file($file)) { require_once $file; return; }
    }
});
