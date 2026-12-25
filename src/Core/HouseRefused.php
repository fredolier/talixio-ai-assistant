<?php
declare(strict_types=1);
namespace Talixio;

/** Something the organisation's rules do not allow (HouseRules). The web answers 403, a tool says it to the assistant. */
final class HouseRefused extends \RuntimeException {}
