<?php
// The PHP inside FrankenPHP can run Talixio (deploy/web-server-check.sh, 1.72.7): the extensions the image build asks
// for (deploy/docker/base.Dockerfile, the same list), thread-safe, and 8.4.27 or later (PHP2Shell).
$missing = array_filter(["curl", "sqlite3", "pdo_sqlite", "mbstring", "gd", "zip", "xml", "dom", "simplexml", "sodium", "openssl", "iconv", "posix", "session", "fileinfo"], fn($e) => !extension_loaded($e));
if ($missing) { fwrite(STDERR, 'Its PHP lacks: ' . implode(', ', $missing) . "\n"); exit(1); }
if (!PHP_ZTS) { fwrite(STDERR, "Its PHP is not thread-safe (ZTS)\n"); exit(1); }
if (version_compare(PHP_VERSION, '8.4.27', '<')) { fwrite(STDERR, 'Its PHP is ' . PHP_VERSION . ", older than 8.4.27 (PHP2Shell)\n"); exit(1); }
