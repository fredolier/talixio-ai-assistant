<?php
declare(strict_types=1);
// Loaded by PHP before every script of a coverage run (auto_prepend_file, set by tests/coverage.php): when the script ends,
// writes what it went through in src/, one file per process or request. pcov gives the lines, Xdebug the branches too.
(function (): void {
    $out = getenv('TALIXIO_COVERAGE_DIR') ?: ini_get('talixio.coverage_dir') ?: (string)get_cfg_var('talixio.coverage_dir');
    if ($out === '' || defined('TALIXIO_COVERAGE')) return;
    define('TALIXIO_COVERAGE', true);
    $src = dirname(__DIR__, 2) . '/src/';
    $only = array_filter(explode(':', ini_get('talixio.coverage_only') ?: (string)get_cfg_var('talixio.coverage_only'))) ?: [$src]; // a few files, or all of them
    $branches = extension_loaded('xdebug');
    if ($branches) {
        xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, $only);
        xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE | XDEBUG_CC_BRANCH_CHECK);
    } else \pcov\start();
    // registered first, so it runs before the tests' own shutdown functions: tests_done() exits, and nothing runs after it
    register_shutdown_function(function () use ($out, $src, $only, $branches): void {
        $lines = $ways = [];
        if ($branches) {
            $all = xdebug_get_code_coverage();
            xdebug_stop_code_coverage(false);
        } else {
            \pcov\stop();
            $all = \pcov\collect();
        }
        foreach ($all as $file => $found) {
            if (!str_starts_with($file, $src) || ($only !== [$src] && !in_array($file, $only, true))) continue;
            $name = substr($file, strlen($src));
            foreach ($branches ? $found['lines'] : $found as $line => $n) if ($n !== -2) $lines[$name][$line] = $n > 0; // -2: dead code
            // a way out of a branch: one side of an if, of a ?:, of a &&
            foreach ($found['functions'] ?? [] as $function => $f) foreach ($f['branches'] as $b) foreach ($b['out'] as $i => $to) $ways[$name][$function . '#' . $b['op_start'] . '>' . $to . '@' . $b['line_end']] = (bool)$b['out_hit'][$i];
        }
        if ($lines) file_put_contents($out . '/' . getmypid() . '-' . bin2hex(random_bytes(6)), serialize([$lines, $ways]));
    });
})();
