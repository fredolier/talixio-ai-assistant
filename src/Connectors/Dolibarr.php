<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Dolibarr (J2-3, Talia/Fleet PRD): the user's invoices, quotes and customers from their Dolibarr, through its REST API
 * (module « API REST » on, a user's API key sent as DOLAPIKEY).
 *
 * J5-2 (1.204.0): payment reminders are prepared from the late invoices (dolibarr_reminders, a read: the email itself
 * goes through mail_send, which asks), and draft invoices are created (dolibarr_invoice_draft, always asked, never by
 * voice) with a second key, TALIXIO_DOLIBARR_DRAFT_KEY, of a Dolibarr user who may create invoices: the read key stays
 * read-only. Nothing here validates, sends or deletes an invoice: the number and the sending stay the user's, in Dolibarr.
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
        $tools->register('dolibarr_reminders', 'Prepare payment reminders from Dolibarr: the late invoices grouped by customer, with the customer\'s email address, '
            . 'what is left on each invoice, how late it is, and the tone that fits (a first friendly reminder, a second one, a formal one). Write each email '
            . 'in the user\'s language from these facts and send it with mail_send (the user approves each one). With name: only that customer. It changes nothing in Dolibarr.',
            ['name' => ['type' => 'string', 'description' => 'optional: one customer\'s name, or part of it'],
             'again' => ['type' => 'boolean', 'description' => 'only when the user asks for it: include the invoices already reminded these last 7 days']], [],
            fn(array $a) => $this->remindersText(trim((string)($a['name'] ?? '')), !empty($a['again'])));
        $tools->register('dolibarr_invoice_draft', 'Create a DRAFT invoice in the user\'s Dolibarr (asks the user to approve first, always). Dolibarr gives it a provisional '
            . 'reference; validating it (its final number) and sending it stay the user\'s, in Dolibarr. customer: the customer\'s name as in Dolibarr. Each line: '
            . 'label, qty, unit_price excluding tax, vat in percent (e.g. 20).',
            ['customer' => ['type' => 'string'],
             'lines' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['label' => ['type' => 'string'], 'qty' => ['type' => 'number'],
                 'unit_price' => ['type' => 'number'], 'vat' => ['type' => 'number']], 'required' => ['label', 'qty', 'unit_price']]],
             'note' => ['type' => 'string', 'description' => 'optional: a note on the invoice, for the customer']], ['customer', 'lines'],
            fn(array $a) => $this->draft((string)($a['customer'] ?? ''), (array)($a['lines'] ?? []), (string)($a['note'] ?? '')),
            fn(array $a) => $this->draftSummary((string)($a['customer'] ?? ''), (array)($a['lines'] ?? [])));
    }

    /**
     * J5-2: the lines of a draft, checked: 1 to 50, a label, a quantity above zero, a price of zero or more, a VAT rate
     * from 0 to 100 (20 when not given). An error string when one is wrong.
     * @return list<array{label:string,qty:float,price:float,vat:float}>|string
     */
    public static function lines(array $lines): array|string
    {
        if (!$lines || count($lines) > 50) return 'error: give 1 to 50 lines.';
        $out = [];
        foreach (array_values($lines) as $n => $l) {
            if (!is_array($l)) return 'error: line ' . ($n + 1) . ' is not a line.';
            $label = trim((string)preg_replace('/[\x00-\x08\x0b-\x1f\x7f]+/', ' ', (string)($l['label'] ?? '')));
            $qty = is_numeric($l['qty'] ?? null) ? (float)$l['qty'] : 0.0;
            $price = is_numeric($l['unit_price'] ?? null) ? (float)$l['unit_price'] : -1.0;
            $vat = isset($l['vat']) && $l['vat'] !== '' ? (is_numeric($l['vat']) ? (float)$l['vat'] : -1.0) : 20.0;
            if ($label === '' || mb_strlen($label) > 500) return 'error: line ' . ($n + 1) . ' needs a label (500 characters at most).';
            if ($qty <= 0 || $qty > 1e6) return 'error: line ' . ($n + 1) . ': the quantity must be above zero.';
            if ($price < 0 || $price > 1e8) return 'error: line ' . ($n + 1) . ': the unit price must be zero or more.';
            if ($vat < 0 || $vat > 100) return 'error: line ' . ($n + 1) . ': the VAT rate is a percentage from 0 to 100.';
            $out[] = ['label' => $label, 'qty' => $qty, 'price' => round($price, 4), 'vat' => $vat];
        }
        return $out;
    }

    /** @return array{0:float,1:float} the total excluding tax and including it */
    public static function totals(array $lines): array
    {
        $ht = 0.0; $ttc = 0.0;
        foreach ($lines as $l) { $h = round($l['qty'] * $l['price'], 2); $ht += $h; $ttc += round($h * (1 + $l['vat'] / 100), 2); }
        return [round($ht, 2), round($ttc, 2)];
    }

    /** What the approval request shows: the customer, each line, the totals. */
    public function draftSummary(string $customer, array $lines): string
    {
        $l = self::lines($lines);
        if (is_string($l)) return 'Create a draft invoice in Dolibarr for « ' . trim($customer) . ' » (' . $l . ')';
        [$ht, $ttc] = self::totals($l);
        return 'Create a draft invoice in Dolibarr for « ' . trim($customer) . ' »: ' . self::money($ht) . ' excl. tax, ' . self::money($ttc) . " incl. tax\n"
            . implode("\n", array_map(fn($x) => '- ' . $x['label'] . ': ' . rtrim(rtrim(number_format($x['qty'], 2, '.', ''), '0'), '.') . ' × ' . self::money($x['price']) . ' (VAT ' . $x['vat'] . ' %)', $l))
            . "\nIt stays a draft: you validate and send it in Dolibarr.";
    }

    /** J5-2: creates the draft (after the user's approval). */
    public function draft(string $customer, array $lines, string $note = ''): string
    {
        if (!$this->configured()) return I18n::t($this->app, 'Dolibarr is not connected: set its address and an API key in Settings → Connected accounts → Dolibarr.');
        $key = $this->app->cfg->dolibarrDraftKey;
        if ($key === '') return 'error: drafts need a second Dolibarr key, of a user who may create invoices: TALIXIO_DOLIBARR_DRAFT_KEY in Settings → Connected accounts → Dolibarr (the read key stays read-only).';
        $l = self::lines($lines);
        if (is_string($l)) return $l;
        try {
            $c = $this->customer($customer);
            if (is_string($c)) return $c;
            $body = ['socid' => $c['id'], 'type' => 0, 'date' => time(), 'lines' => array_map(fn($x) => ['desc' => $x['label'], 'qty' => $x['qty'], 'subprice' => $x['price'],
                'tva_tx' => $x['vat'], 'product_type' => 1], $l)];
            $note = trim(mb_substr($note, 0, 2000));
            if ($note !== '') $body['note_public'] = $note;
            $id = $this->send('POST', '/invoices', $body, $key);
            $id = is_array($id) ? (int)($id['id'] ?? 0) : (int)$id;
            if ($id <= 0) return 'error: Dolibarr did not return the new invoice.';
            $made = $this->get('/invoices/' . $id);
            [$ht, $ttc] = self::totals($l);
            return 'Draft invoice ' . (string)($made['ref'] ?? "#$id") . ' created in Dolibarr for ' . $c['name'] . ': ' . self::money($ht) . ' excl. tax, ' . self::money($ttc)
                . ' incl. tax. It is a draft: validate it (its final number) and send it in Dolibarr.';
        } catch (\RuntimeException $e) {
            return 'error: ' . $e->getMessage();
        }
    }

    /** One customer by name: the one whose name is it (case aside), else the only one that contains it; an error string otherwise. */
    private function customer(string $name): array|string
    {
        $q = trim((string)preg_replace('/[^\p{L}\p{N} .&-]+/u', ' ', $name));
        if (mb_strlen($q) < 2) return 'error: give at least two letters of the customer\'s name.';
        $found = array_values(array_filter($this->get('/thirdparties', ['sqlfilters' => "(t.nom:like:'%" . str_replace("'", '', $q) . "%')", 'limit' => '10']), 'is_array'));
        $nameOf = fn(array $x) => (string)($x['name'] ?? $x['nom'] ?? '');
        $exact = array_values(array_filter($found, fn($x) => mb_strtolower($nameOf($x)) === mb_strtolower(trim($name))));
        $pick = count($exact) === 1 ? $exact[0] : (count($found) === 1 ? $found[0] : null);
        if ($pick === null) return $found ? 'error: several customers match « ' . $name . ' »: ' . implode(', ', array_map($nameOf, $found)) . '. Give the exact name.'
            : "error: no customer named « $name » in Dolibarr.";
        return ['id' => (int)($pick['id'] ?? 0), 'name' => $nameOf($pick), 'email' => trim((string)($pick['email'] ?? ''))];
    }

    /** J5-2: the late invoices by customer, the facts a reminder needs. */
    /** 1.210.0: an invoice is reminded once a week at most; the preparation is what is counted (the email then goes out after approval). */
    public const REMIND_AGAIN = 7;

    public function remindersText(string $name = '', bool $again = false, ?int $now = null): string
    {
        if (!$this->configured()) return I18n::t($this->app, 'Dolibarr is not connected: set its address and an API key in Settings → Connected accounts → Dolibarr.');
        try {
            $now ??= time();
            $late = array_filter($this->unpaid(), fn($i) => $i['due'] > 0 && $i['due'] < $now);
            $st = $this->app->store;
            $done = array_filter(json_decode((string)$st->get('dolibarr.reminded', '{}'), true) ?: [], fn($ts) => (int)$ts > $now - 120 * 86400);
            $held = [];
            if (!$again) foreach ($late as $k => $i) if (isset($done[$i['ref']]) && (int)$done[$i['ref']] > $now - self::REMIND_AGAIN * 86400) { $held[] = $i['ref'] . ' (' . date('Y-m-d', (int)$done[$i['ref']]) . ')'; unset($late[$k]); }
            if ($name !== '') {
                $c = $this->customer($name);
                if (is_string($c)) return $c;
                $late = array_filter($late, fn($i) => $i['socid'] === $c['id']);
            }
            $heldText = $held ? "\nAlready reminded these last " . self::REMIND_AGAIN . ' days, left out (not again before a week, unless the user asks): ' . implode(', ', $held) . '.' : '';
            if (!$late) return ($name !== '' ? 'No late invoice for this customer to remind.' : 'No late invoice to remind.') . $heldText;
            $by = [];
            foreach ($late as $i) $by[$i['socid']][] = $i;
            uasort($by, fn($a, $b) => array_sum(array_column($b, 'left')) <=> array_sum(array_column($a, 'left')));
            $out = [count($by) . ' customer(s) to remind. Write one email per customer; send each with mail_send.'];
            foreach (array_slice($by, 0, 20, true) as $socid => $list) {
                $email = $this->email((int)$socid);
                $worst = max(array_map(fn($i) => (int)floor(($now - $i['due']) / 86400), $list));
                $tone = $worst <= 15 ? 'first reminder, friendly (perhaps an oversight)' : ($worst <= 45 ? 'second reminder, clear, ask for a payment date' : 'formal reminder, firm, mention the amounts and dates precisely');
                $out[] = '## ' . $list[0]['customer'] . ' — ' . ($email !== '' ? $email : 'no email address in Dolibarr (ask the user)') . "\nTone: $tone. Total left: " . self::money(array_sum(array_column($list, 'left'))) . '.';
                foreach ($list as $i) $done[$i['ref']] = $now;
                foreach ($list as $i) $out[] = '- invoice ' . $i['ref'] . ' of ' . date('Y-m-d', $i['date'] ?: $now) . ': ' . self::money($i['left']) . ' left of ' . self::money($i['total'])
                    . ', due ' . date('Y-m-d', $i['due']) . ' (' . (int)floor(($now - $i['due']) / 86400) . ' days late)';
            }
            $st->set('dolibarr.reminded', json_encode($done));
            return implode("\n", $out) . $heldText;
        } catch (\RuntimeException $e) {
            return 'error: ' . $e->getMessage();
        }
    }

    private function email(int $socid): string
    {
        try { $t = $this->get('/thirdparties/' . $socid); } catch (\RuntimeException) { return ''; }
        $e = trim((string)($t['email'] ?? ''));
        return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : '';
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

    /**
     * 1.210.0: what was invoiced (validated invoices, credit notes included as they come) between two times, for a deadline.
     * @return array{count:int, ht:float, ttc:float}
     */
    public function invoiced(int $from, int $to): array
    {
        $l = array_filter($this->invoices(['sortfield' => 't.datef', 'sortorder' => 'DESC', 'limit' => '500',
            'sqlfilters' => "(t.datef:>=:'" . date('Y-m-d', $from) . "') and (t.datef:<=:'" . date('Y-m-d', $to) . "')"]),
            fn($i) => $i['status'] >= 1 && $i['date'] >= $from && $i['date'] <= $to);
        return ['count' => count($l), 'ht' => round(array_sum(array_column($l, 'ht')), 2), 'ttc' => round(array_sum(array_column($l, 'total')), 2)];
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
                      'due' => (int)($i['date_lim_reglement'] ?? 0), 'total' => $total, 'ht' => (float)($i['total_ht'] ?? 0), 'left' => $paid ? 0.0 : round($left, 2),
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

    /** One write on Dolibarr's REST API, with the drafts' key. */
    private function send(string $method, string $path, array $body, string $key): mixed
    {
        $url = rtrim($this->app->cfg->dolibarrUrl, '/') . '/api/index.php' . $path;
        [$code, $out] = Http::request($method, $url, ['DOLAPIKEY: ' . $key, 'Accept: application/json', 'Content-Type: application/json'],
            json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 20);
        if ($code === 401 || $code === 403) throw new \RuntimeException('Dolibarr refused the drafts\' key (HTTP ' . $code . '): check TALIXIO_DOLIBARR_DRAFT_KEY, and that its user may create invoices.');
        if ($code < 200 || $code >= 300) throw new \RuntimeException('Dolibarr refused the draft (HTTP ' . $code . '): ' . mb_substr(trim(strip_tags((string)$out)), 0, 200));
        return json_decode((string)$out, true);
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
