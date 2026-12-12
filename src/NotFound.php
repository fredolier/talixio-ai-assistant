<?php
declare(strict_types=1);
namespace Talixio;

/** What the request names does not exist (or not under that parent): the router answers 404. */
final class NotFound extends \RuntimeException {}
