<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The customer's look as pictures a phone or a mail app can show (1.255.0): PNG only, where the page draws an SVG or a CSS
 * colour. From their logo, on a white tile; without one, the app's own mark in their colour. Made once, kept in the data folder.
 */
final class ThemeIcon
{
    /** The sizes the page, the manifest and iOS ask for. */
    public const SIZES = [32, 180, 192, 512];
    /** An email's logo: at most this, for a picture shown half as big (sharp on a phone). */
    public const MAIL_WIDTH = 360;
    public const MAIL_HEIGHT = 96;
    private const DRAWN = 512; // the longer side of an SVG, drawn once
    private const RETRY = 3600; // seconds before a drawing that failed (no ffmpeg, a broken SVG) is tried again
    private const VERSION = 1; // to raise when the drawing below changes: the pictures kept are made again

    /** @param array{0:string,1:string}|null $logo type and bytes (Theme::logo); $color: '' for the app's own */
    public function __construct(private string $dataDir, private ?array $logo, private string $color) {}

    /** Nothing of the customer's: the app's icons as shipped. */
    public function own(): bool { return $this->logo !== null || $this->color !== ''; }

    /** Changes with the logo and the colour: part of the icons' address. */
    public function mark(): string { return substr(hash('sha256', self::VERSION . "\0" . ($this->logo[1] ?? '') . "\0" . $this->color), 0, 12); }

    /** One icon. $maskable: Android cuts it to its own shape, so the drawing keeps to the middle. null: it could not be made. */
    public function png(int $size, bool $maskable = false): ?string
    {
        if (!$this->own() || !in_array($size, self::SIZES, true)) return null;
        return $this->kept("$size" . ($maskable ? '-maskable' : ''), fn() => $this->tile($size, $maskable));
    }

    /** The logo for an email, on white, as a data: address (Smtp::build attaches it). '' without a logo. */
    public function mail(): string
    {
        if ($this->logo === null) return '';
        $png = $this->kept('mail', function () {
            $src = $this->source(); if (!$src) return null;
            $k = min(self::MAIL_WIDTH / imagesx($src), self::MAIL_HEIGHT / imagesy($src));
            return self::on($src, max(1, (int)round(imagesx($src) * $k)), max(1, (int)round(imagesy($src) * $k)), 1.0);
        });
        return $png === null ? '' : 'data:image/png;base64,' . base64_encode($png);
    }

    private function tile(int $size, bool $maskable): ?\GdImage
    {
        $src = $this->source(); if (!$src) return null;
        // a square picture that fills its corners is already a tile; anything else sits on a white one
        $full = self::filled($src);
        return self::on($src, $size, $size, $maskable ? 0.72 : ($full ? 1.0 : 0.84), $full ? imagecolorat($src, 1, 1) & 0xFFFFFF : 0xFFFFFF);
    }

    /** The picture in the middle of a plain rectangle, as big as $share of it. */
    private static function on(\GdImage $src, int $w, int $h, float $share, int $ground = 0xFFFFFF): \GdImage
    {
        $k = min($w * $share / imagesx($src), $h * $share / imagesy($src)); $dw = max(1, (int)round(imagesx($src) * $k)); $dh = max(1, (int)round(imagesy($src) * $k));
        $img = imagecreatetruecolor($w, $h); imagefill($img, 0, 0, $ground);
        imagecopyresampled($img, $src, intdiv($w - $dw, 2), intdiv($h - $dh, 2), 0, 0, $dw, $dh, imagesx($src), imagesy($src));
        return $img;
    }

    private static function filled(\GdImage $src): bool
    {
        $w = imagesx($src); $h = imagesy($src); if ($w < 4 || $h < 4 || abs($w / $h - 1) > 0.05) return false;
        foreach ([[1, 1], [$w - 2, 1], [1, $h - 2], [$w - 2, $h - 2]] as [$x, $y]) if ((imagecolorat($src, $x, $y) >> 24 & 0x7F) > 8) return false;
        return true;
    }

    /** The logo, or the app's mark in the customer's colour, as pixels. */
    private function source(): ?\GdImage
    {
        if ($this->logo !== null && $this->logo[0] !== 'image/svg+xml') $bytes = $this->logo[1];
        else $bytes = self::drawn($this->logo[1] ?? self::appMark($this->color));
        // the size is read first: a small file can hold a huge picture
        $info = $bytes === null ? false : @getimagesizefromstring($bytes);
        if (!$info || $info[0] > 4096 || $info[1] > 4096 || !($img = @imagecreatefromstring((string)$bytes))) return null;
        imagepalettetotruecolor($img); imagesavealpha($img, true);
        return $img;
    }

    /** icon.svg in another colour, with square corners: the phone rounds them itself. */
    private static function appMark(string $color): string
    {
        $svg = (string)file_get_contents(dirname(__DIR__, 2) . '/web/public/icon.svg');
        $own = preg_match('/<rect[^>]*fill="(#[0-9a-f]{6})"/i', $svg, $m) ? $m[1] : '';
        return $own === '' ? $svg : str_replace($own, $color, (string)preg_replace('/(<rect[^>]*) rx="\d+"/', '$1', $svg));
    }

    /** An SVG as a PNG, by ffmpeg (librsvg, which reads no file nor address outside the drawing). null without it. */
    private static function drawn(string $svg): ?string
    {
        [$w, $h] = self::sides($svg);
        // frame_size: the whole drawing in one piece, whatever the pipe cuts it into
        $p = @proc_open(['ffmpeg', '-v', 'error', '-nostdin', '-protocol_whitelist', 'pipe', '-f', 'svg_pipe', '-frame_size', (string)strlen($svg), '-width', (string)$w, '-height', (string)$h, '-keep_ar', '0', '-i', 'pipe:0',
            '-frames:v', '1', '-t', '1', '-timelimit', '10', '-f', 'image2pipe', '-c:v', 'png', 'pipe:1'], [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $io, null, ['PATH' => (string)getenv('PATH')]); // none of the app's secrets
        if (!is_resource($p)) return null;
        fwrite($io[0], $svg); fclose($io[0]);
        $png = (string)stream_get_contents($io[1]); fclose($io[1]);
        return proc_close($p) === 0 && $png !== '' ? $png : null;
    }

    /** The size an SVG is drawn at, in its own proportions. @return int[] width, height */
    private static function sides(string $svg): array
    {
        $root = preg_match('/<svg\b[^>]*>/i', $svg, $m) ? $m[0] : '';
        $n = '\s*([\d.]+)(?:px)?\s*';
        if (preg_match("/\swidth=[\"']{$n}[\"']/", $root, $w) && preg_match("/\sheight=[\"']{$n}[\"']/", $root, $h)) $r = [(float)$w[1], (float)$h[1]];
        elseif (preg_match('/\sviewBox=["\']\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)/', $root, $v)) $r = [(float)$v[1], (float)$v[2]];
        else $r = [1.0, 1.0];
        if (min($r) <= 0) $r = [1.0, 1.0];
        return array_map(fn($x) => max(1, (int)round($x * self::DRAWN / max($r))), $r);
    }

    /** Made once: the file's name changes with the look, and an older look's pictures go. */
    private function kept(string $name, callable $make): ?string
    {
        $dir = "{$this->dataDir}/theme"; $file = "$dir/{$this->mark()}-$name.png";
        $was = is_file($file) ? (string)file_get_contents($file) : '';
        if ($was !== '') return $was;
        if (is_file($file) && filemtime($file) > time() - self::RETRY) return null; // an empty file: it failed
        $img = $make(); $png = '';
        if ($img) { ob_start(); imagepng($img, null, 9); $png = (string)ob_get_clean(); }
        if (!is_dir($dir)) @mkdir($dir, 0700, true);
        foreach (glob("$dir/*.png") ?: [] as $old) if (!str_starts_with(basename($old), $this->mark())) @unlink($old);
        $tmp = "$file." . bin2hex(random_bytes(4)); if (@file_put_contents($tmp, $png) !== false) @rename($tmp, $file);
        return $png === '' ? null : $png;
    }
}
