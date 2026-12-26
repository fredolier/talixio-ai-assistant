<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The look of an assistant for one customer (1.247.0, docs/design/trades.md): a theme shipped with the app, their colour, their
 * logo. Nothing chosen: Talixio's own look. The page gets it from the server (attributes()), so that the sign-in page has it too;
 * the pages opened by people outside (shared links, invited people) take the colour and the logo (outsideCss()).
 */
final class Theme
{
    /** id => name, about, colour ('' for Talixio's), for: the professions it was drawn for. Letters, corners and papers: app.css, [data-skin=<id>]. */
    public const THEMES = [
        '' => ['name' => 'Talixio', 'about' => 'The usual look.', 'color' => '', 'for' => []],
        'cabinet' => ['name' => 'Chambers', 'about' => 'Sober: midnight blue, titles in a book face, square corners.', 'color' => '#1f3a5f', 'for' => ['lawyer']],
        'robe' => ['name' => 'Robe', 'about' => 'Black and white, like the gown and its bands. Titles in a book face.', 'color' => '#1d1d20', 'for' => ['lawyer']],
        'palais' => ['name' => 'Courthouse', 'about' => 'Burgundy on warm stone, titles in a book face.', 'color' => '#6d1f2c', 'for' => ['lawyer']],
        'conseil' => ['name' => 'Counsel', 'about' => 'Modern: petrol blue, clear letters, soft corners.', 'color' => '#0f5566', 'for' => ['lawyer', 'wealth', 'accountant']],
        'etude' => ['name' => 'Study', 'about' => 'Calm: deep green on cream, titles in a book face.', 'color' => '#24513d', 'for' => ['lawyer', 'wealth', 'accountant']],
    ];
    public const LOGO_MAX = 65536;
    public const ORG_MAX = 60;
    /** Light text is read on the colour (4.5:1, WCAG AA): a lighter colour is darkened to it. */
    private const CONTRAST = 4.5;
    private const TYPES = ['image/png' => "\x89PNG\r\n", 'image/jpeg' => "\xFF\xD8\xFF", 'image/webp' => 'RIFF', 'image/svg+xml' => ''];

    public function __construct(private Config $cfg) {}

    /** @return array<string,string> what TALIXIO_THEME accepts */
    public static function choices(): array { return array_map(fn($t) => $t['name'], self::THEMES); }

    public static function known(string $id): string { return isset(self::THEMES[$id]) ? $id : ''; }

    /** '#1F3A5F' or '#abc' -> '#1f3a5f'; '' when it is not a colour. */
    public static function hex(string $v): string
    {
        $v = strtolower(trim($v));
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $v, $m)) return "#{$m[1]}{$m[1]}{$m[2]}{$m[2]}{$m[3]}{$m[3]}";
        return preg_match('/^#[0-9a-f]{6}$/', $v) ? $v : '';
    }

    /** The colour, darkened step by step until white text is read on it. */
    public static function readable(string $hex): string
    {
        $c = sscanf($hex, '#%02x%02x%02x');
        while (self::onWhite($c) < self::CONTRAST) $c = array_map(fn($x) => (int)floor($x * 0.95), $c);
        return vsprintf('#%02x%02x%02x', $c);
    }

    /** @param int[] $c the contrast ratio between this colour and white */
    private static function onWhite(array $c): float
    {
        [$r, $g, $b] = array_map(fn($x) => ($x /= 255) <= 0.04045 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4, $c);
        return 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05);
    }

    /**
     * A logo kept as a data: address. An SVG with a script or a link outside is refused: it is only drawn as a picture, but its
     * address can be opened too.
     * @return array{0:string,1:string}|null type and bytes; null when it is not one
     */
    public static function logo(string $v): ?array
    {
        if (!preg_match('#^data:(image/(?:png|jpeg|webp|svg\+xml));base64,([A-Za-z0-9+/=]+)$#', trim($v), $m) || strlen($m[2]) > self::LOGO_MAX * 4 / 3 + 4) return null;
        $bytes = base64_decode($m[2], true);
        if ($bytes === false || $bytes === '' || !str_starts_with($bytes, self::TYPES[$m[1]])) return null;
        if ($m[1] === 'image/svg+xml' && (!preg_match('/<svg[\s>]/i', $bytes) || preg_match('/<\s*(script|foreignObject|iframe|(use|image|feImage)\s[^>]*href\s*=\s*["\']?\s*(?!data:image\/)[^#"\'\s])|\son[a-z]+\s*=|javascript:|<!ENTITY/i', $bytes))) return null;
        return [$m[1], $bytes];
    }

    /** The name of an organisation, '' when it is not one. */
    public static function org(string $v): string
    {
        $v = trim($v);
        return mb_check_encoding($v, 'UTF-8') && mb_strlen($v) <= self::ORG_MAX && !preg_match('/[<>\x00-\x1F\x7F]/', $v) ? $v : '';
    }

    /** What is wrong with a value from the settings, '' when nothing. */
    public static function error(string $key, string $v): string
    {
        if ($v === '') return '';
        if ($key === 'TALIXIO_THEME_COLOR') return self::hex($v) === '' ? 'a colour is expected, e.g. #1f3a5f' : '';
        if ($key === 'TALIXIO_THEME_ORG') return self::org($v) === '' ? 'a name of 60 characters at most is expected, without < or >' : '';
        if ($key === 'TALIXIO_THEME_LOGO') return self::logo($v) === null ? 'a PNG, JPEG, WebP or SVG picture of 64 KB at most is expected' : '';
        return '';
    }

    /** The main colour, '' for Talixio's: the customer's, else the theme's. */
    public function color(): string
    {
        return self::colorOf($this->cfg->theme, $this->cfg->themeColor);
    }

    private static function colorOf(string $theme, string $own): string
    {
        $c = self::hex($own) ?: (self::THEMES[$theme]['color'] ?? '');
        return $c === '' ? '' : self::readable($c);
    }

    /** What an email shows of a look (MailTemplate::page options): this assistant's, or one the server's agent keeps for an assistant (Fleet: name, color, logo). */
    public function forMail(): array { return self::mailLook($this->cfg->dataDir, ['name' => $this->cfg->theme, 'color' => $this->cfg->themeColor, 'logo' => $this->cfg->themeLogo]); }

    public static function mailLook(string $dataDir, array $look): array
    {
        $color = self::colorOf($look['name'] ?? '', $look['color'] ?? '');
        return ['color' => $color, 'logo' => (new ThemeIcon($dataDir, self::logo($look['logo'] ?? ''), $color))->mail()];
    }

    /** The logo's address, with its fingerprint so that a new one replaces the one kept by the browser. '' without a logo. */
    public function logoUrl(): string
    {
        return self::logo($this->cfg->themeLogo) ? Config::basePath() . '/theme/logo?' . substr(hash('sha256', $this->cfg->themeLogo), 0, 12) : '';
    }

    /** The customer's organisation as they call it, '' when they gave no name (the page then says « My organisation »). */
    public function organisation(): string { return self::org($this->cfg->themeOrg); }

    /** The name at the top of the pages, as HTML: the organisation's, else the assistant's. */
    public function shownName(): string { return htmlspecialchars($this->organisation() ?: $this->cfg->name); }

    /** For the card of the settings: the themes, those drawn for the profession first. */
    public function page(): array
    {
        $themes = array_map(fn($id, $t) => ['id' => $id, 'name' => $t['name'], 'about' => $t['about'], 'color' => $t['color'], 'first' => in_array($this->cfg->trade, $t['for'], true)], array_keys(self::THEMES), self::THEMES);
        usort($themes, fn($a, $b) => $b['first'] <=> $a['first']); // stable: the order of THEMES otherwise
        return ['themes' => $themes, 'logo_max' => self::LOGO_MAX];
    }

    /** What the page's <html> carries; '' with Talixio's look. */
    public function attributes(): string
    {
        $color = $this->color(); $logo = $this->logoUrl(); $style = ($color !== '' ? "--tint:$color;--logo-tile:$color;" : '') . ($logo !== '' ? "--logo:url('$logo')" : '');
        return ($this->cfg->theme !== '' ? " data-skin=\"{$this->cfg->theme}\"" : '') . ($color !== '' ? " class=\"tinted\" data-house=\"$color\"" : '')
            . ($logo !== '' ? ' data-logo="1"' : '') . ($this->organisation() !== '' ? ' data-org="' . htmlspecialchars($this->organisation()) . '"' : '') . ($style !== '' ? ' style="' . htmlspecialchars($style) . '"' : '');
    }

    /** The customer gave a name, a colour or a logo: their name shows before anyone signs in. */
    public function own(): bool { return $this->organisation() !== '' || self::hex($this->cfg->themeColor) !== '' || $this->logoUrl() !== ''; }

    /** For the pages people outside open (shareHtml): the colour over theirs, '' with Talixio's look. */
    public function outsideCss(): string
    {
        $c = $this->color();
        return $c === '' ? '' : ":root{--accent:$c;--accent-ink:#fff}@media (prefers-color-scheme:dark){:root{--accent:color-mix(in srgb,$c 62%,#fff);--accent-ink:#0b1210}}";
    }

    /** The installed app's icon, the tab's and the emails' logo. */
    public function icon(): ThemeIcon { return new ThemeIcon($this->cfg->dataDir, self::logo($this->cfg->themeLogo), $this->color()); }

    /** Sends the logo; open to everyone, as the sign-in page shows it. */
    public function send(): void
    {
        $l = self::logo($this->cfg->themeLogo);
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
        if (!$l) { http_response_code(404); return; }
        header('Content-Type: ' . $l[0]); header('Cache-Control: public, max-age=31536000, immutable');
        echo $l[1];
    }
}
