<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.210.0 (PRD Business pilot): the prospects to follow up, and the administrative deadlines.
 *
 * Prospects: a short pipeline (new → contacted → replied → meeting → proposal → won or lost), each with the date of its
 * next follow-up. The follow-ups that are due come up in the daily point on what is left hanging; the assistant writes
 * each email from the facts and sends it with mail_send, which the user approves. My agent team may look for new
 * prospects (a mission): what it finds is proposed here, never written to anyone.
 *
 * Deadlines (TALIXIO_DEADLINES): the declarations the user owes (URSSAF, VAT, CFE…), reminded a week before and the day
 * before, with the period's invoicing prepared from Dolibarr. The assistant never declares, pays or signs anything:
 * that stays the user's, on the official site (the person's rule: fiscal and legal declarations are always theirs).
 */
final class Business
{
    /** 1.240.0: signed_up, for an online sale: on the waiting list or a trial, not paying yet. */
    public const STAGES = ['new', 'contacted', 'replied', 'signed_up', 'meeting', 'proposal', 'won', 'lost'];
    /** Days to the next follow-up when a stage is saved without a date. */
    private const NEXT = ['new' => 0, 'contacted' => 7, 'replied' => 3, 'signed_up' => 14, 'meeting' => 7, 'proposal' => 7];
    /** A deadline is said this many days before. */
    public const NOTICE = 7;

    public function __construct(private App $app)
    {
        $app->store->db->exec("CREATE TABLE IF NOT EXISTS prospects(id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NOT NULL DEFAULT '', org TEXT NOT NULL DEFAULT '',
            stage TEXT NOT NULL DEFAULT 'new', next_ts INTEGER NOT NULL DEFAULT 0, source TEXT NOT NULL DEFAULT '', notes TEXT NOT NULL DEFAULT '',
            created INTEGER NOT NULL, updated INTEGER NOT NULL)");
    }

    public function register(Tools $tools): void
    {
        $tools->register('prospect_save', 'Add or update a prospect of the business (someone who might become a customer): name, email, organisation, stage '
            . '(new, contacted, replied, signed_up — on the waiting list or a trial —, meeting, proposal, won, lost), the date of the next follow-up (YYYY-MM-DD, or +N days; set by the stage when not given), '
            . 'where they came from, and a note (one fact, dated automatically). After a follow-up email is sent, save stage contacted (or what fits) so the next '
            . 'follow-up is dated. Never invent a prospect or an address: only people the user named or that a source gave.',
            ['name' => ['type' => 'string'], 'email' => ['type' => 'string'], 'org' => ['type' => 'string'], 'stage' => ['type' => 'string', 'enum' => self::STAGES],
             'next' => ['type' => 'string', 'description' => 'YYYY-MM-DD, or +N for N days from today'], 'source' => ['type' => 'string'], 'note' => ['type' => 'string']], ['name'],
            fn(array $a) => $this->saveTool($a));
        $tools->register('prospects', 'The business\'s prospects: what=due (the follow-ups due today or before, the oldest first, with what is known of each: write '
            . 'each follow-up email from these facts in the user\'s language, send it with mail_send, which the user approves, then prospect_save), what=all (the '
            . 'pipeline by stage), what=one with name (one prospect). It changes nothing.',
            ['what' => ['type' => 'string', 'enum' => ['due', 'all', 'one']], 'name' => ['type' => 'string']], [],
            fn(array $a) => $this->prospectsText((string)($a['what'] ?? 'due'), trim((string)($a['name'] ?? ''))));
        $tools->register('deadlines', 'The administrative deadlines the user owes (URSSAF, VAT, CFE… as set in Settings → Business figures), the next ones first, '
            . 'each with the period it covers and, when Dolibarr is connected, what was invoiced in that period. Preparation only: the assistant never declares, '
            . 'pays or signs; the user does it on the official site.',
            [], [], fn() => $this->deadlinesText());
    }

    // ---- prospects ----

    private function saveTool(array $a): string
    {
        $level = $this->app->privacy()->effective();
        if ($level !== 'internal') {
            Privacy::blocked('Write to the prospects');
            return 'error: not saved: this answer is at the ' . ucfirst($level) . ' level, and the prospects are read in every space. Tell the user it was not kept, and why.';
        }
        $p = $this->save($a);
        return is_string($p) ? $p : "saved prospect #{$p['id']} {$p['name']} ({$p['stage']}" . ($p['next_ts'] ? ', next follow-up ' . date('Y-m-d', $p['next_ts']) : '') . ')';
    }

    /** @return array<string,mixed>|string the saved row, or an error */
    public function save(array $a, ?int $now = null): array|string
    {
        $now ??= time();
        $st = $this->app->store;
        $name = trim(mb_substr(preg_replace('/\s+/u', ' ', (string)($a['name'] ?? '')), 0, 120));
        $email = mb_strtolower(trim((string)($a['email'] ?? '')));
        if ($name === '') return 'error: give the prospect\'s name.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return 'error: this email address is not valid.';
        $stage = (string)($a['stage'] ?? '');
        if ($stage !== '' && !in_array($stage, self::STAGES, true)) return 'error: stage is one of ' . implode(', ', self::STAGES) . '.';
        $row = $email !== '' ? $st->q('SELECT * FROM prospects WHERE email = ?', [$email])->fetch() : false;
        if ($row) $name = (string)$row['name']; // the address is who they are: a name said with it does not rename them
        $row = $row ?: $st->q('SELECT * FROM prospects WHERE lower(name) = lower(?) ORDER BY id LIMIT 1', [$name])->fetch();
        $next = null;
        $when = trim((string)($a['next'] ?? ''));
        if ($when !== '') {
            if (preg_match('/^\+(\d{1,3})$/', $when, $m)) $next = strtotime('today', $now) + (int)$m[1] * 86400 + 9 * 3600;
            elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $when) && ($t = strtotime($when . ' 09:00:00')) !== false) $next = $t;
            else return 'error: next is a date YYYY-MM-DD or +N days.';
        }
        $stage = $stage !== '' ? $stage : ($row['stage'] ?? 'new');
        if ($next === null && ($stage !== ($row['stage'] ?? null) || !$row)) // a new stage dates the next follow-up
            $next = isset(self::NEXT[$stage]) ? strtotime('today', $now) + self::NEXT[$stage] * 86400 + 9 * 3600 : 0;
        if (in_array($stage, ['won', 'lost'], true)) $next = 0;
        $note = trim(mb_substr((string)($a['note'] ?? ''), 0, 500));
        $notes = trim((string)($row['notes'] ?? '') . ($note !== '' ? "\n" . date('Y-m-d', $now) . ' ' . $note : ''));
        $notes = mb_substr($notes, -4000);
        $f = ['name' => $name, 'email' => $email !== '' ? $email : (string)($row['email'] ?? ''), 'org' => trim(mb_substr((string)($a['org'] ?? $row['org'] ?? ''), 0, 120)),
              'stage' => $stage, 'next_ts' => $next ?? (int)($row['next_ts'] ?? 0), 'source' => trim(mb_substr((string)($a['source'] ?? $row['source'] ?? ''), 0, 200)), 'notes' => $notes];
        if ($row) {
            $st->q('UPDATE prospects SET name=?, email=?, org=?, stage=?, next_ts=?, source=?, notes=?, updated=? WHERE id=?', [...array_values($f), $now, $row['id']]);
            $id = (int)$row['id'];
        } else {
            $st->q('INSERT INTO prospects(name, email, org, stage, next_ts, source, notes, created, updated) VALUES(?,?,?,?,?,?,?,?,?)', [...array_values($f), $now, $now]);
            $id = (int)$st->db->lastInsertId();
        }
        return $st->q('SELECT * FROM prospects WHERE id = ?', [$id])->fetch();
    }

    /** @return list<array<string,mixed>> the follow-ups due, the oldest first */
    public function due(?int $now = null): array
    {
        $now ??= time();
        return $this->app->store->q("SELECT * FROM prospects WHERE stage NOT IN ('won','lost') AND next_ts > 0 AND next_ts <= ? ORDER BY next_ts", [$now])->fetchAll();
    }

    public function prospectsText(string $what = 'due', string $name = '', ?int $now = null): string
    {
        $now ??= time();
        $st = $this->app->store;
        if ($what === 'one') {
            if ($name === '') return 'error: give the prospect\'s name.';
            $p = $st->q('SELECT * FROM prospects WHERE name LIKE ? OR org LIKE ? OR email LIKE ? ORDER BY updated DESC LIMIT 1', ["%$name%", "%$name%", "%$name%"])->fetch();
            return $p ? $this->describe($p, $now) : 'No prospect matches « ' . $name . ' ».';
        }
        if ($what === 'all') {
            $rows = $st->q("SELECT * FROM prospects ORDER BY updated DESC LIMIT 300")->fetchAll();
            if (!$rows) return I18n::t($this->app, 'No prospect yet.');
            $by = [];
            foreach ($rows as $r) $by[$r['stage']][] = $r;
            $out = [count($rows) . ' prospect(s). Pipeline: ' . implode(' → ', array_map(fn($s) => "$s " . count($by[$s] ?? []), array_slice(self::STAGES, 0, 6)))
                . '; won ' . count($by['won'] ?? []) . ', lost ' . count($by['lost'] ?? []) . '.']; // 1.240.0: the funnel in one line, for the weekly point
            foreach (self::STAGES as $s) if (!empty($by[$s])) {
                $out[] = "## $s (" . count($by[$s]) . ')';
                foreach (array_slice($by[$s], 0, 30) as $r) $out[] = '- ' . $this->label($r) . ($r['next_ts'] ? ', next follow-up ' . date('Y-m-d', (int)$r['next_ts']) : '');
            }
            return implode("\n", $out);
        }
        $due = $this->due($now);
        if (!$due) return I18n::t($this->app, 'No follow-up due.');
        $out = [count($due) . ' follow-up(s) due. Write one short email each from these facts (what was said last, why it may matter to them now), send it '
            . 'with mail_send (the user approves each), then prospect_save with the new stage. No address: ask the user.'];
        foreach (array_slice($due, 0, 15) as $p) $out[] = $this->describe($p, $now);
        return implode("\n\n", $out);
    }

    private function label(array $p): string
    {
        return $p['name'] . ($p['org'] !== '' ? ' (' . $p['org'] . ')' : '');
    }

    private function describe(array $p, int $now): string
    {
        $late = $p['next_ts'] ? intdiv($now - (int)$p['next_ts'], 86400) : 0;
        return '## ' . $this->label($p) . ' — ' . ($p['email'] !== '' ? $p['email'] : 'no email address') . "\nStage: {$p['stage']}"
            . ($p['next_ts'] ? ', follow-up ' . ($late > 0 ? "due for $late day(s)" : 'due ' . date('Y-m-d', (int)$p['next_ts'])) : '')
            . ($p['source'] !== '' ? ". Came from: {$p['source']}" : '') . '. Known since ' . date('Y-m-d', (int)$p['created']) . '.'
            . ($p['notes'] !== '' ? "\nNotes:\n" . $p['notes'] : '');
    }

    // ---- deadlines ----

    /**
     * TALIXIO_DEADLINES: « URSSAF=monthly:last; TVA=monthly:24; CFE=yearly:12-15 ». monthly:D (or last) each month, quarterly:D in
     * January, April, July and October, yearly:MM-DD. A monthly or quarterly deadline covers the month or quarter before it.
     * @return list<array{name:string, rule:string}>
     */
    public function rules(): array
    {
        $out = [];
        foreach (preg_split('/[;\n]+/', $this->app->cfg->deadlines) as $part) {
            if (!preg_match('/^\s*([^=]{1,60}?)\s*=\s*(monthly:(?:[1-9]|[12]\d|3[01]|last)|quarterly:(?:[1-9]|[12]\d|3[01]|last)|yearly:(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01]))\s*$/i', $part, $m)) continue;
            $out[] = ['name' => trim($m[1]), 'rule' => strtolower($m[2])];
        }
        return $out;
    }

    /** @return list<array{name:string, due:int, days:int, from:int, to:int, period:string}> the next occurrence of each, the soonest first */
    public function upcoming(?int $now = null): array
    {
        $now ??= time();
        $today = strtotime('today', $now);
        $out = [];
        foreach ($this->rules() as $r) {
            [$kind, $arg] = explode(':', $r['rule'], 2);
            for ($k = 0; $k < 14; $k++) { // this month or the next ones, until one is today or later
                $month = strtotime(date('Y-m-01', $today) . " +$k month");
                $y = (int)date('Y', $month); $mo = (int)date('n', $month);
                if ($kind === 'quarterly' && !in_array($mo, [1, 4, 7, 10], true)) continue;
                if ($kind === 'yearly' && $mo !== (int)substr($arg, 0, 2)) continue;
                $day = $kind === 'yearly' ? (int)substr($arg, 3, 2) : ($arg === 'last' ? 31 : (int)$arg);
                $due = mktime(0, 0, 0, $mo, min($day, (int)date('t', $month)), $y);
                if ($due < $today) continue;
                if ($kind === 'yearly') { $from = 0; $to = 0; $period = ''; }
                else {
                    $span = $kind === 'quarterly' ? 3 : 1;
                    $from = mktime(0, 0, 0, $mo - $span, 1, $y); $to = mktime(0, 0, 0, $mo, 1, $y) - 1;
                    $period = $span === 1 ? $this->month($from) . ' ' . date('Y', $from) : 'Q' . intdiv((int)date('n', $from) + 2, 3) . ' ' . date('Y', $from);
                }
                $out[] = ['name' => $r['name'], 'due' => $due, 'days' => intdiv($due - $today, 86400), 'from' => $from, 'to' => $to, 'period' => $period];
                break;
            }
        }
        usort($out, fn($a, $b) => $a['due'] <=> $b['due']);
        return $out;
    }

    public function deadlinesText(?int $now = null): string
    {
        $list = $this->upcoming($now);
        if (!$list) return I18n::t($this->app, 'No deadline is set: add them in Settings → Business figures (e.g. URSSAF=monthly:last; CFE=yearly:12-15).');
        $out = [];
        foreach ($list as $d) {
            $line = I18n::t($this->app, '{name}: {date} ({days})', ['name' => $d['name'], 'date' => (int)date('j', $d['due']) . ' ' . $this->month($d['due']) . ' ' . date('Y', $d['due']),
                'days' => $d['days'] === 0 ? I18n::t($this->app, 'the last day is today') : I18n::t($this->app, '{n} day(s) left', ['n' => $d['days']])]);
            if ($d['period'] !== '') {
                $line .= ', ' . I18n::t($this->app, 'for {period}', ['period' => $d['period']]);
                $inv = $this->invoiced($d['from'], $d['to']);
                if ($inv !== null) $line .= '. ' . I18n::t($this->app, 'Invoiced in Dolibarr over the period: {ht} excluding tax ({ttc} including tax), {n} invoice(s); declare what the rules ask (collected or invoiced), which may differ.',
                    ['ht' => Dolibarr::money($inv['ht']), 'ttc' => Dolibarr::money($inv['ttc']), 'n' => $inv['count']]);
            }
            $out[] = '- ' . $line;
        }
        return I18n::t($this->app, 'Deadlines:') . "\n" . implode("\n", $out) . "\n" . I18n::t($this->app, 'Prepared only: you declare, pay and sign yourself on the official site.');
    }

    /** @return array{count:int, ht:float, ttc:float}|null what Dolibarr shows as invoiced in the period, null without Dolibarr */
    private function invoiced(int $from, int $to): ?array
    {
        $d = $this->app->dolibarr();
        if (!$d->configured()) return null;
        try { return $d->invoiced($from, $to); }
        catch (\RuntimeException $e) { Log::info('deadlines: Dolibarr: ' . $e->getMessage()); return null; }
    }

    private function month(int $ts): string
    {
        $n = (int)date('n', $ts) - 1;
        return I18n::lang($this->app) === 'fr'
            ? ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'][$n]
            : ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'][$n];
    }

    // ---- the daily point ----

    /** For LooseEnds: the follow-ups due and the deadlines in the coming week. */
    public function looseEnds(int $now): array
    {
        $out = [];
        foreach ($this->due($now) as $p)
            $out[] = ['kind' => 'prospect', 'title' => $this->label($p) . ' — ' . $p['stage'], 'age' => max(0, intdiv($now - (int)$p['next_ts'], 86400)), 'id' => $p['id'] . '|' . $p['next_ts']];
        foreach ($this->upcoming($now) as $d)
            if ($d['days'] <= self::NOTICE)
                // said a week before, and again the day before (another id)
                $out[] = ['kind' => 'deadline', 'title' => $d['name'] . ' ' . date('Y-m-d', $d['due']) . ($d['period'] !== '' ? ' (' . $d['period'] . ')' : ''),
                          'age' => $d['days'], 'id' => $d['name'] . '|' . date('Y-m-d', $d['due']) . '|' . ($d['days'] <= 1 ? 1 : 7)];
        return $out;
    }

    /** « les échéances », « quelles échéances ? », « what deadlines? » */
    public static function isDeadlinesAsk(string $text): bool
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", mb_strtolower(trim($text)))));
        return (bool)preg_match("/^(?:talia[\\s,]*)?(?:les échéances|mes échéances|quelles échéances|quelles sont (?:les|mes) échéances|les déclarations à faire|qu'est-ce que je dois déclarer|the deadlines|my deadlines|what deadlines|which deadlines)$/u", $t);
    }

    /** « qui relancer ? », « les relances prospects », « who should I follow up? » */
    public static function isFollowUpAsk(string $text): bool
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", mb_strtolower(trim($text)))));
        return (bool)preg_match("/^(?:talia[\\s,]*)?(?:qui (?:dois-je |je dois )?relancer|les relances prospects|les prospects à relancer|mes prospects|les prospects|who should i follow up|who to follow up|my prospects|the prospects)$/u", $t);
    }

    /** The spoken or written answer to the follow-up question: names only where they may be read. */
    public function followUpText(bool $names, ?int $now = null): string
    {
        $due = $this->due($now);
        if (!$due) return I18n::t($this->app, 'No follow-up due.');
        $head = I18n::t($this->app, '{n} follow-up(s) due.', ['n' => count($due)]);
        if (!$names) return $head;
        return $head . ' ' . implode(', ', array_map(fn($p) => $this->label($p), array_slice($due, 0, 8))) . '. ' . I18n::t($this->app, 'Say « prepare the follow-ups » and I write them; each one goes out after your approval.');
    }
}
