<?php
declare(strict_types=1);
namespace Talixio;

/** A change this person may not make in the common library (403): what they may not even see is a NotFound. */
final class CommonsRefused extends \RuntimeException {}
