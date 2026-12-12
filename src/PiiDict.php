<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Pseudonymisation phase 2 (docs/design/pseudonymisation.md §3, §9): dictionaries that make detection stronger, an
 * optional download the owner starts from Settings (never automatic). The first one is INSEE's "Fichier des prénoms":
 * a first name from it followed by a capitalised surname is a person (Pii::detect), beside the short list in the code.
 * The download goes through Http (the journal and the Privacy rules see it); its size and SHA-256 are kept and shown.
 * SIRENE and GLEIF company registers are too big for a local index (ROADMAP: "Left from P2").
 */
final class PiiDict
{
    /** The source: INSEE's national file, every first name given in France since 1900 with its births per year. */
    public const FIRSTNAMES = [
        'url' => 'https://www.insee.fr/fr/statistiques/fichier/7633685/nat2022_csv.zip',
        'page' => 'https://www.insee.fr/fr/statistiques/7633685',
        'name' => 'INSEE, Fichier des prénoms (1900-2022)',
        'licence' => 'Licence Ouverte / Open Licence 2.0 (Etalab)',
    ];
    /** A first name given fewer times than this since 1900 is left out: rare ones are more often ordinary words. */
    public const MIN_BIRTHS = 500;
    /** The file is a few megabytes: anything much bigger is not it. */
    public const MAX_BYTES = 40_000_000;
    /** The CSV inside the zip, once unpacked (INSEE's is about 20 MB). */
    public const MAX_CSV_BYTES = 200_000_000;

    /** @var array{0:string,1:array<string,true>}|null the loaded list and the version it was loaded at */
    private ?array $cache = null;

    public function __construct(private App $app) {}

    private function schema(): void
    {
        $this->app->store->db->exec('CREATE TABLE IF NOT EXISTS pii_dict(kind TEXT NOT NULL, word TEXT NOT NULL, PRIMARY KEY(kind, word)) WITHOUT ROWID');
    }

    /** Where the file is taken from: INSEE's address, or TALIXIO_PII_FIRSTNAMES_URL when INSEE moves it (https only). */
    public static function url(): string
    {
        $u = trim((string)getenv('TALIXIO_PII_FIRSTNAMES_URL'));
        return $u !== '' && str_starts_with($u, 'https://') ? $u : self::FIRSTNAMES['url'];
    }

    /** What the Settings card shows: the source, and what was downloaded (count, size, SHA-256, when) or null. */
    public function status(): array
    {
        $meta = json_decode($this->app->store->get('pii_dict_firstnames', ''), true);
        return ['firstnames' => ['source' => ['url' => self::url()] + self::FIRSTNAMES, 'min_births' => self::MIN_BIRTHS, 'installed' => is_array($meta) ? $meta : null]];
    }

    /** Downloads the first names now (the owner asked) and keeps them. Returns the status. */
    public function download(): array
    {
        $url = self::url();
        $body = '';
        for ($hop = 0; $hop < 4; $hop++) { // redirects are followed by hand: each address goes through Http's check and journal
            [$code, $body, $h] = Privacy::as('dictionary', fn() => Privacy::approved(fn() => Http::request('GET', $url, [], null, 300,
                [CURLOPT_MAXFILESIZE => self::MAX_BYTES, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS])));
            if ($code >= 300 && $code < 400 && ($loc = (string)($h['location'] ?? '')) !== '') {
                $url = str_starts_with($loc, 'https://') ? $loc : (str_starts_with($loc, '/') ? preg_replace('#^(https://[^/]+).*$#', '$1', $url) . $loc : '');
                if ($url === '') throw new \InvalidArgumentException('The download was sent to an address that is not https.');
                continue;
            }
            if ($code !== 200) { Log::warn("pii: first names download: HTTP $code from $url"); throw new \InvalidArgumentException('The download failed: the server answered with an error.'); }
            break;
        }
        if ($body === '' || strlen($body) > self::MAX_BYTES) throw new \InvalidArgumentException('The download failed: the file is empty or too big.');
        return $this->import($body, $url);
    }

    /** Reads INSEE's file (zip or CSV) and keeps the first names given at least MIN_BIRTHS times. */
    public function import(string $bytes, string $url): array
    {
        $csv = str_starts_with($bytes, "PK\x03\x04") ? self::unzip($bytes) : $bytes;
        $names = self::parse($csv);
        if (count($names) < 10) throw new \InvalidArgumentException('This file does not look like the list of first names.');
        $this->schema();
        $s = $this->app->store;
        $s->db->beginTransaction();
        try {
            $s->q("DELETE FROM pii_dict WHERE kind = 'firstname'");
            $ins = $s->db->prepare("INSERT OR IGNORE INTO pii_dict(kind, word) VALUES('firstname', ?)");
            foreach (array_keys($names) as $n) $ins->execute([$n]);
            $meta = ['count' => count($names), 'bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'url' => $url, 'at' => time()];
            $s->set('pii_dict_firstnames', json_encode($meta, JSON_UNESCAPED_SLASHES));
            $s->db->commit();
        } catch (\Throwable $e) { $s->db->rollBack(); throw $e; }
        $this->cache = null;
        $this->redoAll();
        return $this->status();
    }

    public function remove(): array
    {
        $this->schema();
        $this->app->store->q("DELETE FROM pii_dict WHERE kind = 'firstname'");
        $this->app->store->set('pii_dict_firstnames', '');
        $this->cache = null;
        return $this->status();
    }

    /** @return array<string,true> folded first names (empty when not downloaded) */
    public function firstNames(): array
    {
        $ver = $this->app->store->get('pii_dict_firstnames', '');
        if ($this->cache !== null && $this->cache[0] === $ver) return $this->cache[1];
        $set = [];
        if ($ver !== '') {
            $this->schema();
            foreach ($this->app->store->q("SELECT word FROM pii_dict WHERE kind = 'firstname'")->fetchAll(\PDO::FETCH_COLUMN) as $w) $set[(string)$w] = true;
        }
        $this->cache = [$ver, $set];
        return $set;
    }

    /** The documents are read again with the new list (masking on): the pass masks the names it now finds. */
    private function redoAll(): void
    {
        if (!$this->app->pii()->enabled()) return;
        $this->app->pii()->schema();
        $this->app->store->q("UPDATE files SET pii = 2 WHERE pii = 1"); // 2: masked, to redo (0 now means real: masked as it is)
    }

    /**
     * The CSV inside INSEE's zip. 1.91.1: the limit is on what it really unpacks to, read at most $max + 1 bytes, not on the
     * size its header announces (a header can lie). Public for its test.
     */
    public static function unzip(string $bytes, int $max = self::MAX_CSV_BYTES): string
    {
        if (!class_exists(\ZipArchive::class)) throw new \InvalidArgumentException('Reading this file needs PHP\'s zip extension.');
        $tmp = tempnam(sys_get_temp_dir(), 'tx-dict');
        try {
            file_put_contents($tmp, $bytes);
            $z = new \ZipArchive();
            if ($z->open($tmp) !== true) throw new \InvalidArgumentException('This file does not look like the list of first names.');
            for ($i = 0; $i < $z->numFiles; $i++) {
                $st = $z->statIndex($i);
                if (!$st || !preg_match('/\.(csv|txt)$/i', (string)$st['name'])) continue;
                $out = (int)$st['size'] > $max ? false : $z->getFromIndex($i, $max + 1); // stops reading past the limit
                $z->close();
                if ($out === false || strlen($out) > $max) throw new \InvalidArgumentException('This file is too big to be the list of first names.');
                return $out;
            }
            $z->close();
            throw new \InvalidArgumentException('This file does not look like the list of first names.');
        } finally { @unlink($tmp); } // a temporary copy: gone either way
    }

    /**
     * INSEE's CSV: "sexe;preusuel;annais;nombre" (the department files add "dpt"). Births are added up per name over the
     * years; "_PRENOMS_RARES" and names under MIN_BIRTHS are left out, so are everyday words.
     * @return array<string,int> folded first name => births
     */
    public static function parse(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        if (!mb_check_encoding($csv, 'UTF-8')) $csv = mb_convert_encoding($csv, 'UTF-8', 'ISO-8859-1');
        $lines = preg_split('/\r\n|\n|\r/', (string)$csv);
        $head = (string)array_shift($lines);
        $sep = substr_count($head, ';') >= substr_count($head, ',') ? ';' : ',';
        $cols = array_map(fn($c) => strtolower(trim($c, " \"'")), explode($sep, $head));
        $ni = array_search('preusuel', $cols, true); $ci = array_search('nombre', $cols, true);
        if ($ni === false || $ci === false) throw new \InvalidArgumentException('This file does not look like the list of first names.');
        $sum = [];
        foreach ($lines as $l) {
            if ($l === '') continue;
            $f = str_getcsv($l, $sep, '"', '');
            $n = trim((string)($f[$ni] ?? ''));
            if ($n === '' || $n[0] === '_' || !preg_match('/^\p{L}[\p{L}\'’ -]*\p{L}$/u', $n)) continue;
            $k = Pii::fold($n);
            $sum[$k] = ($sum[$k] ?? 0) + (int)($f[$ci] ?? 0);
        }
        return array_filter($sum, fn($c, $k) => $c >= self::MIN_BIRTHS && mb_strlen((string)$k) >= 2 && !Pii::everyday((string)$k), ARRAY_FILTER_USE_BOTH);
    }
}
