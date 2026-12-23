<?php
declare(strict_types=1);
namespace Talixio;

/**
 * /guest: the pages of the people invited (Guests). Plain pages with forms: the app's API, its session and its scripts are
 * not theirs, and nothing here calls a model.
 *
 *   /guest                       sign in, or the folders opened to them
 *   /guest/join/<token>          choose a password, with the invitation
 *   /guest/d/<opening>?p=<sub>   a folder; POST adds files
 *   /guest/zip/<opening>?p=<sub> everything in it
 *   /guest/f/<id>/(view|download|thumb)
 *   /guest/code, /guest/out      the sign-in code, signing out
 */
final class GuestPages
{
    private const COOKIE = 'tlx_guest';
    private const ZIP_MAX = 1_000_000_000;
    private string $lang;
    private string $token;
    private Guests $guests;

    public function __construct(private App $app, private Web $web)
    {
        $this->guests = $app->guests();
        $this->lang = I18n::visitor((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
        $this->token = (string)($_COOKIE[self::cookie()] ?? '');
    }

    /** Instances under one address keep separate cookies, as their sessions do. */
    private static function cookie(): string { return self::COOKIE . preg_replace('/[^a-z0-9]/', '', strtolower(Config::basePath())); }

    public function handle(string $method, string $path): void
    {
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        if (!$this->guests->on()) { $this->page(404, $this->t('Not found'), ''); return; }
        if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) { $this->page(405, $this->t('Not allowed'), ''); return; }
        $post = $method === 'POST';
        // a form sent from another site, or from a neighbouring one, is refused by what the browser says of it
        $site = strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
        if ($post && $site !== '' && $site !== 'same-origin' && $site !== 'none') { $this->page(403, $this->t('Not allowed'), ''); return; }
        if (preg_match('#^/guest/join/([A-Za-z0-9_-]{40,64})$#', $path, $m)) { $this->join($m[1], $post); return; }
        $g = $this->guests->current($this->token);
        if (!$g) { $this->signIn($post && $path === '/guest', $path !== '/guest'); return; }
        if ($post && !hash_equals(Guests::formKey($this->token), (string)($_POST['k'] ?? ''))) { $this->page(403, $this->t('Not allowed'), $this->p('This page is out of date: open it again.') . $this->home()); return; }
        if ($path === '/guest/out' && $post) { $this->guests->leave($this->token); $this->keep('', 1); $this->go('/guest'); return; }
        if ($path === '/guest/code') { $this->code($g, $post); return; }
        if (preg_match('#^/guest/(d|zip)/(\d{1,9})$#', $path, $m)) {
            $place = $this->guests->place($g, (int)$m[2], is_string($_GET['p'] ?? null) ? $_GET['p'] : '');
            if (!$place) { $this->missing(); return; }
            if ($m[1] === 'zip') $this->zip($g, $place); elseif ($post) $this->add($g, (int)$m[2], $place); else $this->folder($g, (int)$m[2], $place);
            return;
        }
        if (preg_match('#^/guest/f/(\d{1,12})/(view|download|thumb)$#', $path, $m) && !$post) {
            $f = $this->guests->file($g, (int)$m[1]);
            if (!$f) { $this->missing(); return; }
            $office = $f['kind'] === 'office';
            if ($m[2] === 'thumb' && $office) { $this->missing(); return; } // each would start LibreOffice
            if ($m[2] !== 'thumb') $this->guests->opened($g, $m[2], Library::join((string)$f['folder'], (string)$f['name']), isset($_SERVER['HTTP_RANGE']));
            $turn = $office && $m[2] === 'view' ? $this->guests->turn((int)$g['id']) : true;
            if (!$turn) { $this->busy(); return; }
            $this->web->serveShared($f, $m[2]);
            return;
        }
        if ($path === '/guest') { $this->folders($g); return; }
        $this->missing();
    }

    // ---- signing in ----

    /** $asked: a document's address opened without a session, answered with the form and a 401. */
    private function signIn(bool $post, bool $asked): void
    {
        $error = ''; $email = $post && is_string($_POST['email'] ?? null) ? $_POST['email'] : '';
        if ($post) {
            try { $this->enter($this->guests->signIn($email, self::field('password'), self::field('code'))); return; }
            catch (\InvalidArgumentException $e) { $error = $e->getMessage(); }
        }
        $this->page($error ? 403 : ($asked ? 401 : 200), $this->t('Shared documents'), '<form method="post" action="' . $this->url('/guest') . '" class="pw">'
            . $this->input('email', 'Your email address', 'email', 'autocomplete="username" required' . ($email === '' ? ' autofocus' : ''), $email)
            . $this->input('password', 'Password', 'password', 'autocomplete="current-password" required')
            . $this->input('code', 'Code of your authenticator app, if you use one', 'text', 'inputmode="numeric" autocomplete="one-time-code" maxlength="7"')
            . $this->button('Sign in') . $this->error($error) . '</form>'
            . '<p class="muted">' . $this->t('Password or phone lost? Ask the person who invited you for a new invitation.') . '</p>');
    }

    private function join(string $token, bool $post): void
    {
        $g = $this->guests->byInvite($token);
        if (!$g) { $this->page(404, $this->t('Invitation not available'), $this->p('This invitation has ended or was already used. Ask for a new one.') . $this->home()); return; }
        $error = '';
        if ($post) {
            try {
                if (self::field('password') !== self::field('again')) throw new \InvalidArgumentException('The two passwords differ.');
                $this->enter($this->guests->join($token, self::field('password'))); return;
            } catch (\InvalidArgumentException $e) { $error = $e->getMessage(); }
        }
        // opening the link changes nothing: a mail filter that visits it does not use it up
        $this->page($error ? 400 : 200, $this->t('Welcome, {name}', ['name' => (string)$g['name']]), $this->p('Choose the password you will use to open the documents shared with you.')
            . '<form method="post" class="pw">' . $this->input('email', 'Your email address', 'email', 'autocomplete="username" readonly', (string)$g['email'])
            . $this->input('password', 'New password (12 characters at least)', 'password', 'autocomplete="new-password" minlength="' . Guests::MIN_PASSWORD . '" required autofocus')
            . $this->input('again', 'The same password again', 'password', 'autocomplete="new-password" minlength="' . Guests::MIN_PASSWORD . '" required')
            . $this->button('Open my access') . $this->error($error) . '</form>');
    }

    private function enter(string $session): void { $this->keep($session, 0); $this->go('/guest'); }

    /** The session's cookie, sent to these pages only; it goes with the browser's window. */
    private function keep(string $value, int $expires): void
    {
        setcookie(self::cookie(), $value, ['expires' => $expires, 'path' => Config::basePath() . '/guest', 'httponly' => true, 'samesite' => 'Lax', 'secure' => Auth::secureCookies($this->app->cfg->publicUrl)]);
    }

    private function code(array $g, bool $post): void
    {
        $error = '';
        try {
            if ($post) { $this->guests->turnCodeOn($this->token, $g, self::field('code')); $this->go('/guest'); return; }
            $secret = $this->guests->pendingCode($this->token, $g);
        } catch (\InvalidArgumentException $e) {
            $error = $e->getMessage();
            if ($g['totp'] !== '') { $this->page(400, $this->t('Sign-in code'), $this->error($error) . $this->home()); return; }
            $secret = $this->guests->pendingCode($this->token, $this->guests->current($this->token) ?? $g);
        }
        $uri = 'otpauth://totp/' . rawurlencode($this->app->cfg->name . ':' . $g['email']) . "?secret=$secret&issuer=" . rawurlencode($this->app->cfg->name);
        $this->page($error ? 400 : 200, $this->t('Sign-in code'), $this->p('Scan this with an authenticator app (Google Authenticator, Microsoft Authenticator, 2FAS…), then type the 6 digits it shows. They are asked each time you sign in.')
            . '<div id="qr" class="qr" data-uri="' . self::h($uri) . '"></div><p class="muted">' . $this->t('Or type this key in the app:') . ' <code>' . self::h(trim(chunk_split($secret, 4, ' '))) . '</code></p>'
            . '<form method="post" class="pw">' . $this->key() . $this->input('code', 'The 6 digits', 'text', 'inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus')
            . $this->button('Turn on') . $this->error($error) . '</form>' . $this->home(), true);
    }

    // ---- the documents ----

    private function folders(array $g): void
    {
        $rows = ''; $hidden = false;
        foreach ($this->guests->folders((int)$g['id']) as $o) {
            $place = $this->guests->place($g, (int)$o['id']);
            if (!$place) { $hidden = $hidden || $this->app->privacy()->folderLevel($o['folder']) === 'confidential'; continue; }
            $n = count($this->guests->below($g, $o['folder']));
            $rows .= $this->line('<span class="th ext">▸</span>', basename($o['folder']), $this->t($n === 1 ? '1 document' : '{n} documents', ['n' => $n]) . ($place['add'] ? ' · ' . $this->t('you can add to it') : ''), $this->link("/guest/d/{$o['id']}", 'Open'));
        }
        $this->page(200, $this->t('Documents shared with you'), $this->bar($g)
            . ($hidden && $g['totp'] === '' ? '<blockquote>' . $this->t('A confidential folder is open to you: it asks for a sign-in code.') . ' ' . $this->link('/guest/code', 'Turn on the code') . '</blockquote>' : '')
            . ($rows !== '' ? "<ul class=\"files\">$rows</ul>" : ($hidden ? '' : $this->p('No folder is open to you for now.')))
            . ($g['ends'] !== null ? '<p class="muted">' . $this->t('Available until {date}.', ['date' => date($this->lang === 'fr' ? 'd/m/Y' : 'Y-m-d', (int)$g['ends'])]) . '</p>' : ''));
    }

    private function folder(array $g, int $opening, array $place, string $note = '', string $error = ''): void
    {
        $list = $this->app->library()->list($place['folder']);
        $sub = fn(string $folder) => ltrim(mb_substr($folder, mb_strlen($place['root'])), '/');
        $here = $sub($place['folder']); $rows = ''; $held = false;
        foreach ($list['folders'] as $d) {
            if (!$this->guests->levelOk($g, $d['path'])) { $held = $held || $this->app->privacy()->folderLevel($d['path']) === 'confidential'; continue; }
            $rows .= $this->line('<span class="th ext">▸</span>', $d['name'], '', $this->link("/guest/d/$opening", 'Open', ['p' => $sub($d['path'])]));
        }
        foreach ($list['files'] as $f) {
            $rows .= $this->line(in_array($f['kind'], ['image', 'pdf'], true) ? '<img class="th" loading="lazy" alt="" src="' . $this->url("/guest/f/{$f['id']}/thumb") . '">' : '<span class="th ext">' . self::h(strtoupper(pathinfo($f['name'], PATHINFO_EXTENSION) ?: '?')) . '</span>',
                $f['name'], Web::shareSize($f['size']) . ' · ' . date($this->lang === 'fr' ? 'd/m/Y' : 'Y-m-d', $f['changed']),
                (Web::shareViewable($f) ? $this->link("/guest/f/{$f['id']}/view", 'View', [], true) : '') . $this->link("/guest/f/{$f['id']}/download", 'Download'));
        }
        $crumbs = $this->link('/guest', 'My folders');
        if ($here !== '') $crumbs .= $this->link("/guest/d/$opening", basename($place['root']), [], false, true);
        for ($parts = $here === '' ? [] : explode('/', $here), $i = 1; $i < count($parts); $i++) $crumbs .= $this->link("/guest/d/$opening", $parts[$i - 1], ['p' => implode('/', array_slice($parts, 0, $i))], false, true);
        $q = $here === '' ? [] : ['p' => $here];
        $this->page($error ? 400 : 200, basename($place['folder']), $this->bar($g) . "<p class=\"acts left\">$crumbs</p>" . $this->error($error) . ($note !== '' ? '<blockquote>' . $note . '</blockquote>' : '')
            . ($rows !== '' ? "<ul class=\"files\">$rows</ul>" : $this->p('This folder is empty.'))
            . ($held ? $this->p('Some of its folders are confidential and ask for a sign-in code.') : '')
            . ($list['files'] || $list['folders'] ? '<p>' . $this->link("/guest/zip/$opening", 'Download everything (zip)', $q) . '</p>' : '')
            . ($place['add'] ? '<form method="post" enctype="multipart/form-data" class="pw" action="' . $this->url("/guest/d/$opening", $q) . '">' . $this->key() . '<label for="files">' . $this->t('Add documents to this folder') . '</label><input id="files" type="file" name="files[]" multiple required>' . $this->button('Add') . '</form>' : ''));
    }

    private function add(array $g, int $opening, array $place): void
    {
        $f = $_FILES['files'] ?? null; $n = 0; $error = '';
        foreach (is_array($f['error'] ?? null) ? $f['error'] : [] as $i => $err) {
            if ($err === UPLOAD_ERR_NO_FILE || !is_string($f['name'][$i] ?? null)) continue;
            if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'][$i])) { $error = $err === UPLOAD_ERR_INI_SIZE ? 'File too large.' : 'Upload failed.'; continue; }
            try { $this->guests->add($g, $place, (string)$f['tmp_name'][$i], $f['name'][$i], (string)$f['type'][$i]); $n++; }
            catch (\InvalidArgumentException $e) { $error = $e->getMessage(); break; }
        }
        if (!$n && $error === '') $error = 'Choose a file first.';
        $this->folder($g, $opening, $place, $n ? $this->t($n === 1 ? '1 document added.' : '{n} documents added.', ['n' => $n]) : '', $error);
    }

    private function zip(array $g, array $place): void
    {
        $files = $this->guests->below($g, $place['folder']);
        if (array_sum($files) > self::ZIP_MAX) { $this->page(400, $this->t('Not allowed'), $this->p('This folder is too large to download at once: download its folders or documents one by one.') . $this->home()); return; }
        $turn = $this->guests->turn((int)$g['id']);
        if (!$turn) { $this->busy(); return; }
        $this->guests->log((int)$g['id'], 'zip', $place['folder']);
        $this->web->serveZip($place['folder'], array_keys($files));
    }

    // ---- pieces of the pages: everything written in them is escaped here ----

    private static function h(string $x): string { return htmlspecialchars($x, ENT_QUOTES); }
    private static function field(string $k): string { return is_string($_POST[$k] ?? null) ? $_POST[$k] : ''; }
    /** A sentence in the visitor's language, escaped. */
    private function t(string $s, array $v = []): string { return self::h(I18n::tl($this->lang, $s, $v)); }
    private function p(string $s): string { return '<p class="muted">' . $this->t($s) . '</p>'; }
    private function url(string $path, array $q = []): string { return self::h(Config::basePath() . $path . ($q ? '?' . http_build_query($q) : '')); }
    private function key(): string { return '<input type="hidden" name="k" value="' . Guests::formKey($this->token) . '">'; }
    private function home(): string { return '<p>' . $this->link('/guest', 'Back to the documents') . '</p>'; }
    private function error(string $s): string { return $s === '' ? '' : '<p class="err" role="alert">' . $this->t($s) . '</p>'; }
    private function button(string $s): string { return '<button type="submit">' . $this->t($s) . '</button>'; }
    private function line(string $mark, string $name, string $small, string $acts): string { return "<li>$mark<div class=\"meta\"><b>" . self::h($name) . "</b><span>$small</span></div><div class=\"acts\">$acts</div></li>"; }
    private function input(string $name, string $label, string $type, string $more, string $value = ''): string
    {
        return "<label for=\"$name\">" . $this->t($label) . "</label><input id=\"$name\" name=\"$name\" type=\"$type\" $more" . ($value !== '' ? ' value="' . self::h($value) . '"' : '') . '>';
    }
    private function link(string $path, string $text, array $q = [], bool $new = false, bool $raw = false): string
    {
        return '<a class="btn" href="' . $this->url($path, $q) . '"' . ($new ? ' target="_blank" rel="noopener"' : '') . '>' . ($raw ? self::h($text) : $this->t($text)) . '</a>';
    }
    private function bar(array $g): string
    {
        return '<form method="post" action="' . $this->url('/guest/out') . '" class="who">' . $this->key() . '<span class="muted">' . self::h((string)$g['name']) . '</span>'
            . ($g['totp'] === '' ? $this->link('/guest/code', 'Sign-in code') : '') . '<button type="submit" class="btn">' . $this->t('Sign out') . '</button></form>';
    }
    private function busy(): void { $this->page(429, $this->t('One moment'), $this->p('Another document of yours is being prepared. Try again in a moment.') . $this->home()); }
    private function missing(): void { $this->page(404, $this->t('Not found'), $this->p('This document is not open to you, or is no longer there.') . $this->home()); }
    private function go(string $path): void { header('Cache-Control: no-store'); header('Location: ' . Config::basePath() . $path, true, 303); }
    /** $title comes escaped from t(), or is a folder's name. */
    private function page(int $code, string $title, string $body, bool $qr = false): void { $this->web->shareHtml($code, $this->lang, html_entity_decode($title, ENT_QUOTES), $body, $qr); }
}
