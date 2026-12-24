<?php
// php -S runs its router without auto_prepend_file: during a coverage run, web_app() starts it on this one (TALIXIO_TEST_ROUTER)
require_once __DIR__ . '/record.php';
return require dirname(__DIR__, 2) . '/web/router.php';
