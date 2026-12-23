<?php
declare(strict_types=1);
namespace Talixio;

/** An error of a long action whose values stay apart from its sentence, so that the admin page can translate it. */
final class FleetError extends \RuntimeException
{
    public function __construct(public readonly string $sentence, public readonly array $vars)
    {
        parent::__construct(strtr($sentence, array_combine(array_map(fn($k) => '{' . $k . '}', array_keys($vars)), array_map('strval', $vars))));
    }
}
