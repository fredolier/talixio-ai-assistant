<?php

declare(strict_types=1);

namespace Talixio;

/**
 * Makes documents (PDF, Word, Excel, OpenDocument, HTML) from text the assistant writes, with LibreOffice,
 * and saves them to the library. Everything runs on the server: nothing is sent to an outside service.
 */
final class Documents
{
    // Target format => [the --convert-to value, extension]. HTML and Markdown are written as-is (no LibreOffice).
    private const DOC = ['pdf' => 'pdf', 'docx' => 'docx:MS Word 2007 XML', 'odt' => 'odt'];
    private const SHEET = ['xlsx' => 'xlsx:Calc MS Excel 2007 XML', 'ods' => 'ods'];

    public function __construct(private App $app) {}

    /** @return string[] the formats make() accepts */
    public static function formats(): array { return ['pdf', 'docx', 'odt', 'xlsx', 'ods', 'html', 'md']; }

    public static function needsOffice(string $format): bool { return isset(self::DOC[$format]) || isset(self::SHEET[$format]); }

    /**
     * Makes one document and saves it to the library. For pdf/docx/odt/html, $content is Markdown ($from 'markdown')
     * or HTML ($from 'html'); for xlsx/ods it is CSV, or a Markdown/HTML table. $may: which files' pictures it may show (Preview::pictures). @return int the new file's id.
     */
    public function make(string $content, string $format, string $name, string $folder = Library::INBOX, string $from = 'markdown', ?\Closure $may = null): int
    {
        $format = strtolower(trim($format));
        if (!in_array($format, self::formats(), true)) throw new \InvalidArgumentException('format: one of ' . implode(', ', self::formats()));
        if (trim($content) === '') throw new \InvalidArgumentException('content is empty');
        if (self::needsOffice($format) && Files::officeBinary() === null) throw new \RuntimeException('making a ' . strtoupper($format) . ' needs LibreOffice (install.sh --with-office)');
        $base = preg_replace('/\.[A-Za-z0-9]{1,5}$/', '', trim($name)) ?: 'document';
        $tmp = sys_get_temp_dir() . '/talixio-doc-' . bin2hex(random_bytes(6));
        mkdir($tmp, 0700, true);
        $pictures = Preview::pictures($this->app, $folder, false, $may);
        try {
            if ($format === 'md') { $path = "$tmp/$base.md"; file_put_contents($path, $content); $mime = 'text/markdown'; }
            elseif ($format === 'html') { $path = "$tmp/$base.html"; file_put_contents($path, self::htmlDoc($content, $from, $base, I18n::lang($this->app), $pictures)); $mime = 'text/html'; }
            elseif (isset(self::SHEET[$format])) {
                file_put_contents("$tmp/in.csv", $from === 'csv' ? $content : self::toCsv($content, $from));
                $path = $this->convert($tmp, 'in.csv', $format, self::SHEET[$format], "$base.$format");
                $mime = '';
            } else {
                file_put_contents("$tmp/in.html", self::paper($from === 'html' ? $content : Markdown::document($content, I18n::lang($this->app), $pictures, true), $base));
                $path = $this->convert($tmp, 'in.html', $format, self::DOC[$format], "$base.$format");
                $mime = '';
            }
            return $this->app->files()->save($path, basename($path), $mime, $folder, false);
        } finally {
            exec('rm -rf ' . escapeshellarg($tmp));
        }
    }

    /** A styled, self-contained HTML page from Markdown or HTML. */
    private static function htmlDoc(string $content, string $from, string $title, string $lang, \Closure $pictures): string
    {
        if ($from === 'html') {
            return preg_match('/<(!doctype|html)[\s>]/i', $content) ? $content : Preview::page($title, '<div class="doc">' . $content . '</div>');
        }
        return Preview::page($title, '<div class="doc">' . Markdown::document($content, $lang, $pictures) . '</div>');
    }

    /** 1.230.0: a Markdown file of the library as a Word or PDF file, kept until its text or its pictures change. @return string its path */
    public function export(array $f, string $format, string $look = ''): string
    {
        if (!isset(self::DOC[$format])) throw new \InvalidArgumentException('format: pdf or docx');
        if (!$f['note'] && !in_array(strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)), ['md', 'markdown'], true)) throw new \InvalidArgumentException('Only a Markdown file can be exported.');
        $title = preg_replace('/\.[^.]+$/', '', (string)$f['name']);
        $html = self::paper(Markdown::document((string)file_get_contents($f['path'], false, null, 0, 20_000_000), I18n::lang($this->app), Preview::pictures($this->app, (string)$f['folder']), true), $title, $look);
        $out = $this->app->files()->madePath((int)$f['id'], $html, $format);
        if (is_file($out)) return $out;
        $tmp = sys_get_temp_dir() . '/talixio-doc-' . bin2hex(random_bytes(6));
        mkdir($tmp, 0700, true);
        try {
            file_put_contents("$tmp/in.html", $html);
            rename($this->convert($tmp, 'in.html', $format, self::DOC[$format], "done.$format"), $out);
        } finally { exec('rm -rf ' . escapeshellarg($tmp)); }
        return $out;
    }

    /** The page LibreOffice makes a Word or PDF file from. Only the pictures inside it stay: one kept elsewhere would be asked for,
     *  by Word, each time the file is opened. Plain colours and sizes: LibreOffice reads no variables. */
    private static function paper(string $body, string $title, string $look = ''): string
    {
        $body = preg_replace_callback('/<img\b[^>]*>/i', function ($m) {
            if (!preg_match('/\ssrc\s*=\s*["\']?data:image\/(png|jpe?g|gif|webp);base64,/i', $m[0])) return preg_match('/\salt\s*=\s*"([^"]*)"/i', $m[0], $a) ? '[' . $a[1] . ']' : '';
            if (!preg_match('/ width="(\d+)" height="(\d+)"/', $m[0], $s)) return $m[0];
            $k = min(1, self::PAGE[0] / max(1, (int)$s[1]), self::PAGE[1] / max(1, (int)$s[2])); // no larger than the page
            return str_replace($s[0], ' width="' . max(1, (int)($s[1] * $k)) . '" height="' . max(1, (int)($s[2] * $k)) . '"', $m[0]);
        }, $body);
        if (preg_match('/<(!doctype|html)[\s>]/i', $body)) return $body;
        // what LibreOffice draws only when it is written on the element itself
        $body = preg_replace_callback('/<input type="checkbox" disabled( checked)?>/', fn($m) => isset($m[1]) ? '☒ ' : '☐ ', $body);
        $body = str_replace(['<mark>', '</mark>', '<table>', '<th>', '<th style="'], ['<span style="background:#fdf0a6">', '</span>', '<table width="100%" border="1" bordercolor="#c9d4d0" cellspacing="0" cellpadding="5">', '<th bgcolor="#f2f5f4">', '<th bgcolor="#f2f5f4" style="'], $body);
        return '<!doctype html><html><head><meta charset="utf-8"><title>' . Preview::e($title) . '</title><style>' . self::CSS . (self::LOOKS[$look] ?? '') . '</style></head><body>' . $body . '</body></html>';
    }
    /** What a page holds, in CSS pixels: A4 less its margins. */
    private const PAGE = [640, 880];
    /** 1.233.0: the appearances of a page (app.js, MD_LOOKS), on paper. */
    private const LOOKS = [
        'report' => 'body,p,li,td,th,h1,h2,h3,h4,h5,h6{font-family:"Liberation Serif","Times New Roman",serif} p,li{font-size:12pt;line-height:150%} h1{font-size:26pt;font-weight:normal} h2{font-size:18pt;font-weight:normal}',
        'dense' => 'p,li{font-size:9.5pt;line-height:120%} p{margin-bottom:5pt} td,th{font-size:8.5pt} h1{font-size:17pt;margin-bottom:8pt} h2{font-size:13pt;margin-top:12pt} h3{font-size:11pt;margin-top:9pt}',
    ];
    private const CSS = <<<'CSS'
@page{size:21cm 29.7cm;margin:2cm}
body,p,li,td,th,h1,h2,h3,h4,h5,h6{font-family:"Liberation Sans",Arial,sans-serif;color:#1d2523}
p,li{font-size:11pt;line-height:140%} p{margin-top:0;margin-bottom:8pt} td p,th p{margin-top:0;margin-bottom:0} td,th{font-size:10pt;text-align:left;vertical-align:top}
h1{font-size:22pt;margin-top:0;margin-bottom:12pt} h2{font-size:16pt;margin-top:18pt;margin-bottom:6pt} h3{font-size:13pt;margin-top:14pt;margin-bottom:4pt} h4,h5,h6{font-size:11pt;margin-top:12pt;margin-bottom:4pt}
a{color:#0e7c6b} code,pre{font-family:"Liberation Mono",monospace;font-size:9.5pt} pre{background:#f2f5f4;padding:6pt;margin-top:0;margin-bottom:8pt}
blockquote{margin-left:18pt} blockquote,blockquote p{font-size:11pt;color:#5b6a66} p.sdfootnote{font-size:9pt;margin-bottom:2pt} p.task{margin-left:12pt;margin-bottom:3pt}
CSS;

    /** CSV from a Markdown or HTML table (the first table found), so a sheet can be made from either. */
    private static function toCsv(string $content, string $from): string
    {
        $rows = [];
        if ($from === 'html' || preg_match('/<table[\s>]/i', $content)) {
            if (preg_match('/<table[^>]*>(.*?)<\/table>/is', $content, $tm)
                && preg_match_all('/<tr[^>]*>(.*?)<\/tr>/is', $tm[1], $trs)) {
                foreach ($trs[1] as $tr) {
                    preg_match_all('/<t[hd][^>]*>(.*?)<\/t[hd]>/is', $tr, $cells);
                    $rows[] = array_map(fn($c) => trim(html_entity_decode(strip_tags($c), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $cells[1]);
                }
            }
        } else { // Markdown table: pipe-separated rows, with a |---|---| separator line
            foreach (explode("\n", trim($content)) as $line) {
                $line = trim($line);
                if ($line === '' || preg_match('/^\|?[\s:|-]+\|?$/', $line) && str_contains($line, '-')) continue;
                $cells = preg_split('/\s*\|\s*/', trim($line, '| '));
                $rows[] = array_map('trim', $cells);
            }
        }
        if (!$rows) throw new \InvalidArgumentException('no table found: give CSV, or a Markdown/HTML table, for a spreadsheet');
        $out = fopen('php://temp', 'r+');
        foreach ($rows as $r) fputcsv($out, $r, ',', '"', '');
        rewind($out);
        return (string)stream_get_contents($out);
    }

    /** Runs LibreOffice once in its own throwaway profile and returns the produced file, renamed to $outName. */
    private function convert(string $tmp, string $inName, string $format, string $filter, string $outName): string
    {
        $bin = Files::officeBinary() ?? throw new \RuntimeException('LibreOffice is not installed');
        mkdir("$tmp/out", 0700, true);
        $cmd = 'HOME=' . escapeshellarg($tmp) . ' timeout 180 ' . escapeshellarg($bin) . ' --headless --norestore --nolockcheck -env:UserInstallation=file://' . $tmp . '/profile'
            . ' --convert-to ' . escapeshellarg($filter) . ' --outdir ' . escapeshellarg("$tmp/out") . ' ' . escapeshellarg("$tmp/$inName") . ' 2>&1';
        $log = (string)shell_exec($cmd);
        $produced = "$tmp/out/" . pathinfo($inName, PATHINFO_FILENAME) . ".$format";
        if (!is_file($produced)) throw new \RuntimeException('LibreOffice could not make the ' . strtoupper($format) . ': ' . mb_substr(trim($log), -300));
        $dest = "$tmp/$outName";
        rename($produced, $dest);
        return $dest;
    }
}
