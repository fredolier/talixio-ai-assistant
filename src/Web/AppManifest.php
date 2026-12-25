<?php
declare(strict_types=1);
namespace Talixio;

/** The app as a phone or a computer installs it: web/public/manifest.json, with the customer's name and icon (Theme) when they have their own. */
final class AppManifest
{
    private const PUBLIC = __DIR__ . '/../../web/public';

    public function __construct(private App $app) {}

    public function send(): void
    {
        header('Content-Type: application/manifest+json'); header('Cache-Control: no-cache'); header('X-Content-Type-Options: nosniff');
        $raw = (string)file_get_contents(self::PUBLIC . '/manifest.json'); $m = $this->changed(json_decode($raw, true));
        echo $m === null ? $raw : json_encode($m, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    /** null: as shipped. */
    private function changed(array $m): ?array
    {
        $theme = $this->app->theme(); $icon = $theme->icon(); $was = $m;
        // assistants under one address (/fred-work/, /fred-pia/) linked together: the installed app covers the whole address, so
        // switching to another one stays in the app's window instead of showing it as an outside page with an address bar
        if (Config::basePath() !== '' && json_decode((string)getenv('TALIXIO_LINKS'), true)) $m['scope'] = '/';
        if ($theme->own()) { $m['name'] = $theme->organisation() ?: $this->app->cfg->name; $m['short_name'] = $m['name']; }
        if ($theme->color() !== '') $m['theme_color'] = $theme->color();
        if ($icon->png(192) !== null) {
            $m['icons'] = [];
            foreach (['any' => false, 'maskable' => true] as $purpose => $maskable) foreach ([192, 512] as $n) $m['icons'][] = ['src' => $this->icon($n, $maskable), 'sizes' => "{$n}x$n", 'type' => 'image/png', 'purpose' => $purpose];
            foreach ($m['shortcuts'] ?? [] as $i => $s) $m['shortcuts'][$i]['icons'] = [['src' => $this->icon(192), 'sizes' => '192x192']];
        }
        return $m === $was ? null : $m;
    }

    /** An icon's address, from the app's own: the customer's, else the shipped one. */
    public function icon(int $size, bool $maskable = false): string
    {
        $i = $this->app->theme()->icon();
        return $i->png($size, $maskable) === null ? self::shipped($size, $maskable) : "theme/icon/$size" . ($maskable ? '/maskable' : '') . '?' . $i->mark();
    }

    private static function shipped(int $size, bool $maskable): string
    {
        return $size === 32 ? 'icons/favicon-32.png' : ($size === 180 ? 'icons/apple-touch-icon.png' : 'icons/icon-' . ($maskable ? 'maskable-' : '') . "$size.png");
    }

    /** The page's own <link>s to its icons (app.html). */
    public function links(string $html): string
    {
        if ($this->app->theme()->icon()->png(32) === null) return $html;
        $html = (string)preg_replace('#<link rel="icon" href="icon\.svg"[^>]*>\s*#', '', $html); // the app's drawing would win over the picture
        return str_replace(['href="icons/favicon-32.png"', 'href="icons/apple-touch-icon.png"'], ['href="' . $this->icon(32) . '"', 'href="' . $this->icon(180) . '"'], $html);
    }

    /** Open to everyone, like the shipped ones: the phone asks without the session. */
    public function sendIcon(int $size, bool $maskable): void
    {
        $png = $this->app->theme()->icon()->png($size, $maskable);
        if ($png === null) { http_response_code(404); return; }
        header('Content-Type: image/png'); header('Content-Length: ' . strlen($png)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: public, max-age=31536000, immutable');
        echo $png;
    }
}
