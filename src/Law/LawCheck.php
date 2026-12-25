<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.260.0 (docs/design/law-references.md): each legal reference of a document, looked up at its source with the access to
 * the law the assistant already has (Legifrance, Eurlex).
 *
 * Three answers, and no other:
 * - found: the source's own answer holds this very number (and the date the document gives, when it gives one);
 * - missing: the source answered, whole, without it, and the same request finds a reference that certainly exists (proved());
 * - check: anything else, with the reason. An error, a source not connected or an answer not understood is never "missing".
 * "Found" says that the text or the decision exists, never that it says what the document makes it say.
 *
 * Only the numbers go out, never the document. The person asked for it, so it works in a Confidential space; from a Secret
 * space nothing leaves the server. No model is called.
 */
final class LawCheck
{
    public const FOUND = 'found';
    public const MISSING = 'missing';
    public const CHECK = 'check';

    /** References looked up in one request: the page asks for the next ones and shows where it is. */
    public const BATCH = 4;
    /** References read in one document at most. */
    public const MAX = 300;

    // Why, in the words of the page (translated there); {title} is what the source holds, {date} a day.
    public const UNKNOWN_CODE = 'This code is not among those the assistant can look up.';
    public const ELSEWHERE = 'This is not the French code the assistant can look up.';
    public const WHICH_CODE = 'The document does not say clearly which code this is.';
    public const NO_NUMBER = 'Cited without its number: several texts can have this date.';
    public const NO_SOURCE = 'These decisions are not in the sources the assistant can read.';
    public const NOT_CONNECTED = 'French law is not connected yet.';
    public const SECRET = 'This document is in a Secret space: nothing leaves the server.';
    public const BLOCKED = 'The confidentiality rules do not let this request out.';
    public const NO_ANSWER = 'The source did not answer, or refused. Try again later.';
    public const IN_FORCE = 'In force today.';
    public const NOT_IN_FORCE = 'This article exists, but it is not in force today.';
    public const NO_ARTICLE = 'No article with this number in this code.';
    public const NOT_HELD = 'The source holds nothing under this number.';
    public const UNSURE = 'The source did not give a sure answer.';
    public const ARTICLE_OF_TEXT = 'The text exists; look at the article itself.';
    public const OTHER_DATE = 'This number exists, with another date.';
    public const OTHER_TEXT = 'This number is another text.';
    public const UNREAD_DATE = 'This number exists; the date written in the document could not be read: compare them.';
    public const DATE_NOT_SEEN = 'It exists; the date given by the document was not seen there.';
    public const OLD_ARTICLE = 'An earlier version is cited: read the one of that time.';
    public const NOT_ALL_HELD = 'Not at the source, which does not hold every decision.';
    public const TOO_OLD = 'Not at the source, which does not hold everything that old.';
    public const TOO_RECENT = 'Not at the source yet: it may be too recent.';
    public const SEVERAL = 'A decision has this number; several courts use the same ones.';
    public const EXISTS = 'It exists at the source.';
    public const NO_TEXT = 'It exists, but its text could not be read.';
    /** The reasons above, for the test that each one has its French. */
    public const REASONS = [self::UNKNOWN_CODE, self::ELSEWHERE, self::WHICH_CODE, self::UNREAD_DATE, self::DATE_NOT_SEEN, self::OLD_ARTICLE, self::NO_NUMBER, self::NO_SOURCE, self::NOT_CONNECTED, self::SECRET, self::BLOCKED, self::NO_ANSWER, self::IN_FORCE,
        self::NOT_IN_FORCE, self::NO_ARTICLE, self::NOT_HELD, self::UNSURE, self::ARTICLE_OF_TEXT, self::OTHER_DATE, self::OTHER_TEXT, self::NOT_ALL_HELD, self::TOO_OLD,
        self::TOO_RECENT, self::SEVERAL, self::EXISTS, self::NO_TEXT];

    // Where a person reads each kind of document.
    public const HUDOC = 'https://hudoc.echr.coe.int/fre';
    private const LEGIFRANCE = 'https://www.legifrance.gouv.fr';
    /** The start of a Légifrance id => its page. */
    private const PAGES = ['LEGIARTI' => '/codes/article_lc/', 'LEGITEXT' => '/loda/id/', 'JORFTEXT' => '/jorf/id/', 'JURITEXT' => '/juri/id/', 'CETATEXT' => '/ceta/id/', 'CONSTEXT' => '/cons/id/'];
    private const JUDILIBRE = 'https://www.courdecassation.fr/decision/';
    private const EURLEX = 'https://eur-lex.europa.eu/legal-content/FR/TXT/?uri=CELEX:';

    /** Texts and decisions before this year are not all at the sources: not finding one says nothing. */
    private const HELD_SINCE = 1990;
    /** Characters at the start of a judgment where its date stands. */
    private const HEADER = 3000;
    /** Days a decision may take to be there. */
    private const PUBLISHED_AFTER = 90;
    /** References that certainly exist, by what they prove: see proved(). */
    private const PROOFS = ['LODA_ETAT' => '78-17', 'JORF' => '2016-1321', 'CONSTIT' => '71-44 DC', 'JURI' => '05-13.255', 'cc' => '05-13.255'];

    public function __construct(private App $app) {}

    /** The sources that failed in this request: the next references do not wait for them again. @var array<string,true> */
    private array $down = [];

    /** Whether the reader shows the button: the law in sight, for a profession or for someone who connected it. */
    public function offered(): bool
    {
        return !in_array('law', $this->app->cfg->featuresOff, true) && ($this->app->cfg->trade !== '' || $this->app->legifrance()->configured());
    }

    /** The references of a document, not looked up yet: nothing goes out. */
    public function references(int $fileId): array
    {
        [$f, $list] = $this->read($fileId);
        return ['references' => array_slice(array_map(fn($r) => array_intersect_key($r, array_flip(['id', 'kind', 'label', 'quote', 'count'])), $list), 0, self::MAX),
            'total' => count($list), 'batch' => self::BATCH, 'connected' => $this->app->legifrance()->configured(), 'secret' => $this->secret($f)];
    }

    /** The answer for some of them, by id. @param list<string> $ids @return array{results:list<array>} */
    public function check(int $fileId, array $ids): array
    {
        [$f, $list] = $this->read($fileId);
        $asked = array_slice(array_values(array_filter($list, fn($r) => in_array($r['id'], $ids, true))), 0, self::BATCH);
        if ($this->secret($f)) return ['results' => array_map(fn($r) => $this->answer($r, self::CHECK, self::SECRET), $asked)];
        Privacy::begin();
        Privacy::raise($this->app->privacy()->folderLevel((string)$f['folder']));
        // the person asked for these numbers to be looked up: from a Confidential space too
        return ['results' => array_map(fn($r) => Privacy::approved(fn() => $this->one($r)), $asked)];
    }

    /** @return array{0:array, 1:list<array>} */
    private function read(int $fileId): array
    {
        if (in_array('law', Trade::withheld(), true)) throw new NotFound('This assistant does not include French and EU law.');
        $f = $this->app->files()->get($fileId) ?? throw new NotFound('This file no longer exists.');
        return [$f, LawReferences::find($this->app->files()->text($fileId))];
    }

    private function secret(array $file): bool { return $this->app->privacy()->folderLevel((string)$file['folder']) === 'secret'; }

    /** @return array{id:string, verdict:string, reason:string, title:string, url:string} */
    private function answer(array $r, string $verdict, string $reason, string $title = '', string $url = ''): array
    {
        return ['id' => $r['id'], 'verdict' => $verdict, 'reason' => $reason, 'title' => mb_substr($title, 0, 300), 'url' => $url ?: ($r['url'] ?? '')];
    }

    private function one(array $r): array
    {
        if ($r['kind'] === LawReferences::OTHER) return $this->answer($r, self::CHECK, $r['why']);
        $source = str_starts_with($r['kind'], 'eu_') ? 'eurlex' : 'legifrance';
        if ($source === 'legifrance' && !$this->app->legifrance()->configured()) return $this->answer($r, self::CHECK, self::NOT_CONNECTED);
        if (isset($this->down[$source])) return $this->answer($r, self::CHECK, self::NO_ANSWER);
        try {
            return match ($r['kind']) {
                LawReferences::ARTICLE => $this->article($r),
                LawReferences::TEXT => $this->text($r),
                LawReferences::CASSATION => $this->cassation($r),
                LawReferences::APPEAL => $this->appeal($r),
                LawReferences::ADMIN => $this->admin($r),
                LawReferences::CONSTITUTION => $this->constitution($r),
                LawReferences::EU_TEXT => $this->euText($r),
                LawReferences::EU_COURT => $this->euCourt($r),
            };
        } catch (PrivacyBlocked $e) {
            return $this->answer($r, self::CHECK, self::BLOCKED);
        } catch (\RuntimeException $e) {
            Log::warn("law references: $source: {$e->getMessage()}");
            $this->down[$source] = true;
            return $this->answer($r, self::CHECK, self::NO_ANSWER);
        }
    }

    // ---- French law ----

    private function article(array $r): array
    {
        [$now, $sure] = $this->codeArticle($r['code'], $r['number'], true);
        if ($now) return $this->answer($r, $r['old'] ? self::CHECK : self::FOUND, $r['old'] ? self::OLD_ARTICLE : self::IN_FORCE, '', self::page((string)$now['id']));
        [$ever, $sureEver] = $this->codeArticle($r['code'], $r['number'], false);
        if ($ever) return $this->answer($r, self::CHECK, $r['old'] ? self::OLD_ARTICLE : self::NOT_IN_FORCE, '', self::page((string)$ever['id']));
        $proof = LawCodes::proof($r['code']);
        $gone = $sure && $sureEver && $this->proved("code:{$r['code']}", fn() => $this->codeArticle($r['code'], $proof, true)[0] && $this->codeArticle($r['code'], $proof, false)[0]);
        return $gone ? $this->answer($r, self::MISSING, self::NO_ARTICLE) : $this->answer($r, self::CHECK, self::UNSURE);
    }

    /** The article of this code (in force today, or in any version), and whether its absence can be believed. @return array{0:?array, 1:bool} */
    private function codeArticle(string $code, string $number, bool $today): array
    {
        $filters = [['facette' => 'NOM_CODE', 'valeurs' => [$code]]];
        if ($today) $filters[] = ['facette' => 'DATE_VERSION', 'singleDate' => strtotime('today') * 1000];
        $r = $this->app->legifrance()->exact($today ? 'CODE_DATE' : 'CODE_ETAT', 'NUM_ARTICLE', $number, $filters);
        foreach ($r['results'] as $x) {
            if (self::same(self::title($x)) !== self::same($code)) continue;
            foreach ($x['sections'] ?? [] as $s) foreach ($s['extracts'] ?? [] as $e) {
                if (LawCodes::number((string)preg_replace('/^article\s+/i', '', (string)($e['num'] ?? ''))) !== $number) continue;
                if ($today && preg_match('/^(?:ABROGE|MODIFIE|PERIME|TRANSFERE|ANNULE)/', (string)($e['legalStatus'] ?? ''))) continue;
                return [['num' => (string)$e['num'], 'id' => (string)($e['id'] ?? '')], true];
            }
        }
        return [null, $r['complete']];
    }

    private function text(array $r): array
    {
        $sure = true; $other = null;
        foreach (['LODA_ETAT', 'JORF'] as $fond) {
            [$hits, $whole] = $this->numbered($fond, 'NUM', $r['number']);
            $sure = $sure && $whole;
            foreach ($hits as $h) {
                if (!str_starts_with(self::same($h['title']), $r['nature'])) { $other ??= [self::OTHER_TEXT, $h]; continue; }
                if ($r['date'] !== null && LawReferences::date($h['title']) !== $r['date']) { $other = [self::OTHER_DATE, $h]; continue; }
                if ($r['unread']) return $this->answer($r, self::CHECK, self::UNREAD_DATE, $h['title'], $h['url']);
                return $r['article'] !== '' ? $this->answer($r, self::CHECK, self::ARTICLE_OF_TEXT, $h['title'], $h['url']) : $this->answer($r, self::FOUND, self::EXISTS, $h['title'], $h['url']);
            }
        }
        if ($other) return $this->answer($r, self::CHECK, $other[0], $other[1]['title'], $other[1]['url']);
        if ($r['nature'] === 'arrêté') return $this->answer($r, self::CHECK, self::UNSURE); // not all are numbered, nor published there
        return $this->absent($r, $sure, ['LODA_ETAT', 'JORF']);
    }

    private function cassation(array $r): array
    {
        $found = $this->judilibre('cc', $r['number']);
        $hits = array_map(fn($x) => ['title' => 'Cour de cassation, ' . LawReferences::day((string)$x['decision_date']) . ", n° {$r['number']}", 'date' => (string)$x['decision_date'], 'url' => self::JUDILIBRE . $x['id']], $found['results']);
        $sure = $found['complete'];
        if (!$hits) {
            [$hits, $whole] = $this->numbered('JURI', 'NUM_AFFAIRE', $r['number']);
            $sure = $sure && $whole;
        }
        return $this->decision($r, $hits) ?? $this->absent($r, $sure, ['cc', 'JURI']);
    }

    private function appeal(array $r): array
    {
        $seen = null;
        foreach (['ca' => "Cour d'appel", 'tj' => 'Tribunal judiciaire'] as $court => $name) foreach ($this->judilibre($court, $r['number'])['results'] as $x) {
            $title = "$name, " . LawReferences::day((string)$x['decision_date']) . ", n° {$r['number']}"; $url = self::JUDILIBRE . $x['id'];
            if ($r['date'] !== null && $x['decision_date'] === $r['date']) return $this->answer($r, self::FOUND, self::EXISTS, $title, $url);
            $seen ??= [$title, $url];
        }
        return $seen ? $this->answer($r, self::CHECK, self::SEVERAL, ...$seen) : $this->answer($r, self::CHECK, self::NOT_ALL_HELD);
    }

    private function admin(array $r): array
    {
        return $this->decision($r, $this->numbered('CETAT', 'ALL', $r['number'])[0]) ?? $this->answer($r, self::CHECK, self::NOT_ALL_HELD);
    }

    private function constitution(array $r): array
    {
        [$hits, $sure] = $this->numbered('CONSTIT', 'ALL', $r['number']);
        return $this->decision($r, $hits) ?? $this->absent($r, $sure, ['CONSTIT']);
    }

    /** The answer for a decision the source holds under this number; null when it holds none. */
    private function decision(array $r, array $hits): ?array
    {
        if (!$hits) return null;
        if ($r['unread']) return $this->answer($r, self::CHECK, self::UNREAD_DATE, $hits[0]['title'], $hits[0]['url']);
        foreach ($hits as $h) if ($r['date'] === null || $h['date'] === $r['date']) return $this->answer($r, self::FOUND, self::EXISTS, $h['title'], $h['url']);
        return $this->answer($r, self::CHECK, self::OTHER_DATE, $hits[0]['title'], $hits[0]['url']);
    }

    /** Not found: "missing" only when the sources can be believed and hold what is of that time. */
    private function absent(array $r, bool $sure, array $asked): array
    {
        [$first] = explode('-', $r['number']);
        $year = strlen($first) === 4 ? (int)$first : LawReferences::year((int)$first);
        if ($year < self::HELD_SINCE) return $this->answer($r, self::CHECK, self::TOO_OLD);
        $recent = $r['date'] !== null ? strtotime($r['date']) > strtotime('-' . self::PUBLISHED_AFTER . ' days') : $year >= (int)date('Y') - 1;
        if ($recent) return $this->answer($r, self::CHECK, self::TOO_RECENT);
        foreach ($asked as $where) {
            $proof = self::PROOFS[$where];
            $sure = $sure && $this->proved($where, fn() => match ($where) {
                'cc' => (bool)$this->judilibre($where, $proof)['results'],
                default => (bool)$this->numbered($where, ['LODA_ETAT' => 'NUM', 'JORF' => 'NUM', 'JURI' => 'NUM_AFFAIRE'][$where] ?? 'ALL', $proof)[0],
            });
        }
        return $sure ? $this->answer($r, self::MISSING, self::NOT_HELD) : $this->answer($r, self::CHECK, self::UNSURE);
    }

    /** What a body of law holds whose own title carries this number, and whether the answer was whole. @return array{0:list<array{title:string,date:?string,url:string}>, 1:bool} */
    private function numbered(string $fond, string $field, string $number): array
    {
        $r = $this->app->legifrance()->exact($fond, $field, $number); $hits = [];
        foreach ($r['results'] as $x) {
            $title = self::title($x);
            if (preg_match('~(?<![\w.-])' . preg_quote($number, '~') . '(?![\w-])~u', LawReferences::plain($title)))
                $hits[] = ['title' => $title, 'date' => LawReferences::date($title), 'url' => self::page((string)($x['titles'][0]['id'] ?? $x['id'] ?? ''))];
        }
        return [$hits, $r['complete']];
    }

    /** JudiLibre's decisions that carry this very number. @return array{complete:bool, results:list<array>} */
    private function judilibre(string $court, string $number): array
    {
        $r = $this->app->legifrance()->decisions($number, $court);
        $r['results'] = array_values(array_filter($r['results'], fn($x) => isset($x['id'], $x['decision_date']) && in_array($number, [$x['number'] ?? '', ...($x['numbers'] ?? [])], true)));
        return $r;
    }

    /**
     * Whether "nothing" from this source can be believed: today, the same request found what certainly exists. Without it, a
     * change at the source (a field renamed, a code spelled otherwise) would make every reference look invented.
     */
    private function proved(string $what, callable $finds): bool
    {
        $key = "law_proof:$what"; $today = date('Y-m-d');
        if ($this->app->store->get($key) === $today) return true;
        if (!$finds()) return false;
        $this->app->store->set($key, $today);
        return true;
    }

    // ---- European law ----

    private function euText(array $r): array
    {
        $text = $this->app->eurlex()->document($r['celex']); $url = self::EURLEX . $r['celex'];
        if ($text === null) return $this->euAbsent($r, [$r['celex']]);
        $text = LawReferences::plain($text);
        if (!self::holds($text, $r['number'])) return $this->answer($r, self::CHECK, self::UNSURE, '', $url);
        $title = self::heading($text, $r['number']);
        if ($r['article'] === '') return $this->answer($r, self::FOUND, self::EXISTS, $title, $url);
        // an article is a line of its own in the text ("Article 6", "Article premier")
        $there = preg_match('~^\s*Article\s+(?:' . $r['article'] . ($r['article'] === '1' ? '|premier|1er' : '') . ')\s*$~miu', $text);
        return $there ? $this->answer($r, self::FOUND, self::EXISTS, $title, $url) : $this->answer($r, self::CHECK, self::ARTICLE_OF_TEXT, $title, $url);
    }

    private function euCourt(array $r): array
    {
        $text = $this->app->eurlex()->document($r['celex']); $url = self::EURLEX . $r['celex'];
        if ($text === null) return $this->euAbsent($r, array_map(fn($k) => substr_replace($r['celex'], $k, 6, 1), ['J', 'O', 'V'])); // a judgment, an order, an opinion
        $text = LawReferences::plain($text);
if (!self::holds($text, $r['number'])) return $this->answer($r, self::CHECK, self::UNSURE, '', $url);
        $title = self::heading($text, $r['number']);
        if ($r['unread']) return $this->answer($r, self::CHECK, self::UNREAD_DATE, $title, $url);
        $dated = $r['date'] === null || in_array($r['date'], LawReferences::dates(mb_substr($text, 0, self::HEADER)), true);
        return $this->answer($r, $dated ? self::FOUND : self::CHECK, $dated ? self::EXISTS : self::DATE_NOT_SEEN, $title, $url);
    }

    /** EUR-Lex has no text under this number: it may know the document all the same. */
    private function euAbsent(array $r, array $celex): array
    {
        $known = $this->app->eurlex()->known($celex);
        return $known ? $this->answer($r, self::CHECK, self::NO_TEXT, '', self::EURLEX . $known[0]) : $this->answer($r, self::MISSING, self::NOT_HELD);
    }

    /** Whether a European text carries this number, written "2016/679", "No 44/2001" or "C-362/14". */
    private static function holds(string $text, string $number): bool { return (bool)preg_match('~(?<![\d/])' . preg_quote($number, '~') . '(?![\d])~u', $text); }

    /** The line that carries the number: the title of the text, at its beginning. */
    private static function heading(string $text, string $number): string
    {
        foreach (explode("\n", $text) as $line) if (self::holds($line, $number)) return trim($line);
        return $number;
    }

    // ---- helpers ----

    private static function title(array $x): string { return trim(html_entity_decode(strip_tags((string)($x['titles'][0]['title'] ?? $x['title'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')); }

    private static function same(string $s): string { return mb_strtolower(trim(LawReferences::plain($s))); }

    /** The page of a Légifrance document; '' when its id is of a kind not known here. */
    private static function page(string $id): string
    {
        [$id] = explode('_', $id); // LEGITEXT000006069414_10-10-2025
        foreach (self::PAGES as $start => $path) if (str_starts_with($id, $start)) return self::LEGIFRANCE . $path . rawurlencode($id);
        return '';
    }
}
