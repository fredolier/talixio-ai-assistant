<?php
declare(strict_types=1);
// Reads every class of src/ without calling any: a class no test touches then counts as 0 %, instead of being left out.
require_once dirname(__DIR__, 2) . '/src/autoload.php';
foreach (glob(dirname(__DIR__, 2) . '/src/*/*.php') ?: [] as $file) require_once $file;
