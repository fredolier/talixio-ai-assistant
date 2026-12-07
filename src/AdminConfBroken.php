<?php
declare(strict_types=1);
namespace Talixio;

/** admin.json is there but does not read: the admin page stays closed (S3, Q25), never treated as not set up. */
final class AdminConfBroken extends \RuntimeException {}
