<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What the assistant is made of: its version, and the public libraries shipped in `web/public/vendor/` (the PHP code uses none).
 * The model inventory (ModelUpdates) watches their published security flaws. A name and a version come from what is shipped:
 * the folder or file `<name>-<version>`, and for a bundle the list its licence file gives, one line per licence.
 */
final class Components
{
    private const VENDOR = 'web/public/vendor';
    private const REGISTRY = 'npm';
    /** The package behind the name of a folder; null: no program in it, only fonts. `tests/more/components.php` refuses a name left out. */
    public const PACKAGES = ['geist' => null, 'lucide' => 'lucide-static', 'milkdown' => '@milkdown/kit', 'pdf-lib' => 'pdf-lib', 'pdfjs' => 'pdfjs-dist'];

    /** @return array{version:string, software:list<array{ecosystem:string,name:string,version:string}>} */
    public static function all(?string $root = null): array
    {
        $root ??= dirname(__DIR__, 2);
        $found = [];
        foreach (self::shipped($root) as [$name, $version, $path]) {
            $package = self::PACKAGES[$name] ?? null;
            if ($package !== null) $found["$package $version"] = [$package, $version];
            if (str_ends_with($path, '.LICENSE.txt')) $found += self::bundled((string)file_get_contents($path));
        }
        ksort($found);
        return ['version' => Version::get()['number'], 'software' => array_map(fn($p) => ['ecosystem' => self::REGISTRY, 'name' => $p[0], 'version' => $p[1]], array_values($found))];
    }

    /** @return list<array{string,string,string}> name, version and path of what has a version in its name */
    public static function shipped(string $root): array
    {
        $out = [];
        foreach (glob("$root/" . self::VENDOR . '/*') ?: [] as $path)
            if (preg_match('/^([a-z][a-z-]*?)-(\d+(?:\.\d+)+)(?:\..*)?$/D', basename($path), $m)) $out[] = [$m[1], $m[2], $path];
        return $out;
    }

    /** The packages of a bundle: the lines « name version, name version » (web/vendor-src/milkdown/licences.mjs). @return array<string,array{string,string}> */
    private static function bundled(string $licences): array
    {
        $one = '(?:@[a-z0-9._-]+\/)?[a-z0-9._-]+ \d+\.\d+\.\d+[a-zA-Z0-9.+-]*';
        preg_match_all("/^$one(?:, $one)*$/m", $licences, $lines);
        $out = [];
        foreach ($lines[0] as $line) foreach (explode(', ', $line) as $p) $out[$p] = explode(' ', $p, 2);
        return $out;
    }
}
