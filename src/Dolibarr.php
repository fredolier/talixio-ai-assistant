<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Dolibarr, read (J2-3, Talia/Fleet PRD): the user's invoices, quotes and customers from their Dolibarr, through its
 * REST API (module « API REST » on, a user's API key sent as DOLAPIKEY). Only reads: drafts of invoices and payment
 * reminders are J5-2, later and gated.
 *
 * Settings → Connected accounts → Dolibarr: TALIXIO_DOLIBARR_URL (the Dolibarr address, e.g. https://erp.example.com)
 * and TALIXIO_DOLIBARR_KEY (the API key of a Dolibarr user who may read invoices, quotes and third parties: give it
 * read rights only).
 *
 * « qui me doit de l'argent ? », « les factures impayées » are answered without the model (Agent), titles and amounts
 * only on the web app or where the level is internal.
 */
final class Dolibarr
{
    /** @var array<int,string> third party id => name, for one call */
    private array $names = [];

    public function __construct(private App $app) {}

    public function register(Tools $tools): void
    {
        $tools->register('dolibarr', "The user's business figures from their Dolibarr (read only). what: « summary » (unpaid and overdue invoices, open quotes, "
            . 'invoiced this month), « unpaid » (each unpaid invoice, the late ones first: customer, amount left, due date), « quotes » (open quotes), '
            . '« customer » with name (one customer: what they owe, their open quotes, their last invoices). It changes nothing in Dolibarr.',
            ['what' => ['type' => 'string', 'enum' => ['summary', 'unpaid', 'quotes', 'customer']],
             'name' => ['type' => 'string', 'description' => 'with what=customer: the customer\'s name, or part of it']], ['what'],
            fn(array $a) => $this->run((string)($a['what'] ?? 'summary'), trim((string)($a['name'] ?? ''))));
    }

    public function configured(): bool
    {
        return $this->app->cfg->dolibarrUrl !== '' && $this->app->cfg->dolibarrKey !== '';
    }

    public function run(string $what, string $name = ''): string
    {
        if (!$this->configured()) return I18n::t($this->app, 'Dolibarr is not connected: set its address and an API key in Settings → Connected accounts → Dolibarr.');
        try {
            return match ($what) {
                'unpaid' => $this->unpaidText(),
                'quotes' => $this->quotesText(),
                'customer' => $name === '' ? 'error: give the customer\'s name.' : $this->customerText($name),
                default => $this->summaryText(),
            };
        } catch (PrivacyBlocked $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return 'error: ' . $e->getMessage();
        }
    }

    /**
     * The figures, for a card or the spoken answer.
     * @return array{unpaid:array{count:int,total:float},overdue:array{count:int,total:float},quotes:array{count:int,total:float},month:array{count:int,total:float}}
     */
    public function summary(?int $now = null): array
    {
        $now ??= time();
        $unpaid = $this->unpaid();
        $late = array_filter($unpaid, fn($i) => $i['due'] > 0 && $i['due'] < $now);
        $quotes = $this->quotes();
        $month = strtotime(date('Y-m-01 00:00:00', $now));
        $recent = array_filter($this->invoices(['sortfield' => 't.datef', 'sortorder' => 'DESC', 'limit' => '100']), fn($i) => $i['date'] >= $month && $i['status'] >= 1);
        $sum = fn(array $l, string $k) => round(array_sum(array_column($l, $k)), 2);
        return ['unpaid' => ['count' => count($unpaid), 'total' => $sum($unpaid, 'left')], 'overdue' => ['count' => count($late), 'total' => $sum($late, 'left')],
                'quotes' => ['count' => count($quotes), 'total' => $sum($quotes, 'total')], 'month' => ['count' => count($recent), 'total' => $sum($recent, 'total')]];
    }

    public function summaryText(): string
    {
        $s = $this->summary();
        return I18n::t($this->app, '{n} unpaid invoice(s), {amount} left to collect, of which {late} late ({lateAmount}). {q} open quote(s) ({qAmount}). Invoiced this month: {month}.', [
            'n' => $s['unpaid']['count'], 'amount' => self::money($s['unpaid']['total']), 'late' => $s['overdue']['count'], 'lateAmount' => self::money($s['overdue']['total']),
            'q' => $s['quotes']['count'], 'qAmount' => self::money($s['quotes']['total']), 'month' => self::money($s['month']['total'])]);
    }

    /** The spoken answer to « qui me doit de l'argent ? »: the totals, and the late customers where they may be named. */
    public function owedText(bool $names): string
    {
        if (!$this->configured()) return I18n::t($this->app, 'Dolibarr is not connected: set its address and an API key in Settings → Connected accounts → Dolibarr.');
        try {
            $unpaid = $this->unpaid();
        } catch (\RuntimeException $e) {
            return I18n::t($this->app, 'Dolibarr did not answer: {why}', ['why' => $e->getMessage()]);
        }
        if (!$unpaid) return I18n::t($this->app, 'Nobody owes you anything: no unpaid invoice.');
        $now = time();
        $late = array_values(array_filter($unpaid, fn($i) => $i['due'] > 0 && $i['due'] < $now));
        $head = I18n::t($this->app, '{n} unpaid invoice(s), {amount} left to collect, of which {late} late.', ['n' => count($unpaid),
            'amount' => self::money(array_sum(array_column($unpaid, 'left'))), 'late' => count($late)]);
        if (!$names || !$late) return $head;
        $by = [];
        foreach ($late as $i) $by[$i['customer']] = ($by[$i['customer']] ?? 0) + $i['left'];
        arsort($by);
        $parts = [];
        foreach (array_slice($by, 0, 5, true) as $c => $v) $parts[] = $c . ' ' . self::money($v);
        $rows = array_map(fn($i) => [$i['customer'], $i['ref'], round($i['left'], 2), (int)floor(($now - $i['due']) / 86400)], array_slice($late, 0, 30));
        usort($rows, fn($a, $b) => $b[3] <=> $a[3]);
        $card = json_encode(['type' => 'table', 'title' => I18n::t($this->app, 'Late invoices'), 'columns' => [I18n::t($this->app, 'Customer name'), I18n::t($this->app, 'Invoice number'),
            I18n::t($this->app, 'Left (€)'), I18n::t($this->app, 'Days late')], 'rows' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $head . ' ' . I18n::t($this->app, 'Late: {list}.', ['list' => implode(', ', $parts)]) . "\n---\n```card\n" . $card . "\n```";
    }

    private function unpaidText(): string
    {
        $l = $this->unpaid();
        if (!$l) return 'No unpaid invoice.';
        $now = time();
        $out = [count($l) . ' unpaid invoice(s), ' . self::money(array_sum(array_column($l, 'left'))) . ' left to collect.'];
        foreach (array_slice($l, 0, 40) as $i) {
            $days = $i['due'] > 0 ? (int)floor(($now - $i['due']) / 86400) : null;
            $out[] = '- ' . $i['ref'] . ' ' . $i['customer'] . ': ' . self::money($i['left']) . ' left of ' . self::money($i['total'])
                . ($i['due'] > 0 ? ', due ' . date('Y-m-d', $i['due']) . ($days > 0 ? " ($days days late)" : '') : '');
        }
        if (count($l) > 40) $out[] = '… and ' . (count($l) - 40) . ' more.';
        return implode("\n", $out);
    }

    private function quotesText(): string
    {
        $l = $this->quotes();
        if (!$l) return 'No open quote.';
        $out = [count($l) . ' open quote(s), ' . self::money(array_sum(array_column($l, 'total'))) . ' in all.'];
        foreach (array_slice($l, 0, 40) as $q) {
            $out[] = '- ' . $q['ref'] . ' ' . $q['customer'] . ': ' . self::money($q['total']) . ($q['until'] > 0 ? ', valid until ' . date('Y-m-d', $q['until']) : '');
        }
        return implode("\n", $out);
    }

    private function customerText(string $name): string
    {
        $q = trim((string)preg_replace('/[^\p{L}\p{N} .&-]+/u', ' ', $name)); // only what a name holds: nothing reaches sqlfilters' syntax
        if (mb_strlen($q) < 2) return 'error: give at least two letters of the customer\'s name.';
        $found = $this->get('/thirdparties', ['sqlfilters' => "(t.nom:like:'%" . str_replace("'", '', $q) . "%')", 'limit' => '5']);
        if (!$found) return "No customer named « $name » in Dolibarr.";
        $c = $found[0];
        $id = (int)($c['id'] ?? 0);
        $this->names[$id] = (string)($c['name'] ?? $c['nom'] ?? $name);
        $inv = $this->invoices(['thirdparty_ids' => (string)$id, 'sortfield' => 't.datef', 'sortorder' => 'DESC', 'limit' => '20']);
        $unpaid = array_values(array_filter($inv, fn($i) => $i['status'] === 1 && !$i['paid']));
        $quotes = array_values(array_filter($this->quotes(), fn($p) => $p['socid'] === $id));
        $out = [$this->names[$id] . ': ' . self::money(array_sum(array_column($unpaid, 'left'))) . ' owed on ' . count($unpaid) . ' invoice(s), '
            . count($quotes) . ' open quote(s)' . (count($found) > 1 ? ' (other matches: ' . implode(', ', array_map(fn($x) => (string)($x['name'] ?? $x['nom'] ?? '?'), array_slice($found, 1))) . ')' : '') . '.'];
        foreach (array_slice($inv, 0, 10) as $i) {
            $out[] = '- ' . $i['ref'] . ' ' . date('Y-m-d', $i['date'] ?: time()) . ': ' . self::money($i['total'])
                . ($i['paid'] ? ', paid' : ($i['status'] === 1 ? ', ' . self::money($i['left']) . ' left' : ($i['status'] === 0 ? ', draft' : '')));
        }
        foreach ($quotes as $p) $out[] = '- quote ' . $p['ref'] . ': ' . self::money($p['total']);
        return implode("\n", $out);
    }

    /** @return list<array{ref:string,socid:int,customer:string,date:int,due:int,total:float,left:float,status:int,paid:bool}> unpaid, late first */
    public function unpaid(): array
    {
        $l = array_values(array_filter($this->invoices(['status' => 'unpaid', 'sortfield' => 't.date_lim_reglement', 'sortorder' => 'ASC', 'limit' => '200']), fn($i) => $i['left'] > 0));
        usort($l, fn($a, $b) => [$a['due'] ?: PHP_INT_MAX, $a['ref']] <=> [$b['due'] ?: PHP_INT_MAX, $b['ref']]);
        return $l;
    }

    /** @return list<array{ref:string,socid:int,customer:string,total:float,until:int}> the validated quotes not signed yet */
    public function quotes(): array
    {
        $out = [];
        foreach ($this->get('/proposals', ['sqlfilters' => '(t.fk_statut:=:1)', 'sortfield' => 't.datep', 'sortorder' => 'DESC', 'limit' => '100']) as $p) {
            if (!is_array($p) || (int)($p['statut'] ?? $p['status'] ?? 1) !== 1) continue;
            $socid = (int)($p['socid'] ?? 0);
            $out[] = ['ref' => (string)($p['ref'] ?? '?'), 'socid' => $socid, 'customer' => $this->name($socid), 'total' => (float)($p['total_ttc'] ?? 0),
                      'until' => (int)($p['fin_validite'] ?? 0)];
        }
        return $out;
    }

    private function invoices(array $query): array
    {
        $out = [];
        foreach ($this->get('/invoices', $query) as $i) {
            if (!is_array($i)) continue;
            $total = (float)($i['total_ttc'] ?? 0);
            $paid = (int)($i['paye'] ?? $i['paid'] ?? 0) === 1;
            $left = isset($i['remaintopay']) ? (float)$i['remaintopay'] : $total - (float)($i['totalpaid'] ?? $i['sumpayed'] ?? 0);
            $socid = (int)($i['socid'] ?? 0);
            $out[] = ['ref' => (string)($i['ref'] ?? '?'), 'socid' => $socid, 'customer' => $this->name($socid), 'date' => (int)($i['date'] ?? $i['datef'] ?? 0),
                      'due' => (int)($i['date_lim_reglement'] ?? 0), 'total' => $total, 'left' => $paid ? 0.0 : round($left, 2),
                      'status' => (int)($i['statut'] ?? $i['status'] ?? 0), 'paid' => $paid];
        }
        return $out;
    }

    private function name(int $socid): string
    {
        if ($socid <= 0) return '?';
        if (!isset($this->names[$socid])) {
            if (count($this->names) >= 60) return '#' . $socid; // a bound on the calls of one answer
            try {
                $t = $this->get('/thirdparties/' . $socid);
                $this->names[$socid] = (string)($t['name'] ?? $t['nom'] ?? '#' . $socid);
            } catch (\RuntimeException) {
                $this->names[$socid] = '#' . $socid;
            }
        }
        return $this->names[$socid];
    }

    /** One GET on Dolibarr's REST API. A 404 on a list is Dolibarr's « nothing found »: an empty list. */
    private function get(string $path, array $query = []): array
    {
        $c = $this->app->cfg;
        $url = rtrim($c->dolibarrUrl, '/') . '/api/index.php' . $path . ($query ? '?' . http_build_query($query) : '');
        [$code, $body] = Http::request('GET', $url, ['DOLAPIKEY: ' . $c->dolibarrKey, 'Accept: application/json'], null, 20);
        if ($code === 401 || $code === 403) throw new \RuntimeException('Dolibarr refused the API key (HTTP ' . $code . '): check TALIXIO_DOLIBARR_KEY in Settings → Connected accounts → Dolibarr, and that its user may read invoices, quotes and third parties.');
        if ($code === 404) return [];
        $d = json_decode($body, true);
        if ($code < 200 || $code >= 300 || !is_array($d)) throw new \RuntimeException('Dolibarr did not answer (HTTP ' . $code . '): is the « API REST » module on?');
        return $d;
    }

    public static function money(float $v): string
    {
        return number_format($v, $v == floor($v) ? 0 : 2, ',', ' ') . ' €';
    }

    public static function isAsk(string $text): bool
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", mb_strtolower(trim($text)))));
        return (bool)preg_match("/^(?:talia[\\s,]*)?(?:qui me doit (?:de l'argent|des sous)|les factures impayées|factures impayées|les impayés|impayés|qui n'a pas payé|who owes me(?: money)?|unpaid invoices|the unpaid invoices)$/u", $t);
    }
}
