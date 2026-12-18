<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.212.0 (PRD J5-5, R236, R240): money within a fixed budget. The person's rule: autonomous within the budget, blocked
 * beyond it.
 *
 * - TALIXIO_MONEY_BUDGET: euros a month the assistant and the agent team may spend without asking (0: every spend asks).
 *   TALIXIO_MONEY_MAX_ONE: the most for one spend (the budget when empty). TALIXIO_MONEY_CARD: how to pay (the name of a
 *   virtual card whose own monthly cap, set at the bank, is the hard limit). No card number ever reaches the assistant.
 * - money_spend: a card payment or a subscription that fits in what is left this month and under the per-spend limit is
 *   recorded and allowed at once, and said to the person; anything else (over the budget, over the limit, a bank
 *   transfer, which needs the person's strong authentication anyway: R240) becomes money_spend_over, which always asks
 *   on screen (class C: a « yes » said aloud never spends).
 * - A subscription counts in every month until it is ended (money_end). money_list: the month, what is left, the
 *   subscriptions.
 * The assistant never pays by itself: it decides whether a payment is within the rule, and the payment is made with the
 * capped card. Taxes, social contributions and declarations are never spends: they stay the person's.
 */
final class Money
{
    private const KINDS = ['card', 'subscription', 'transfer'];

    public function __construct(private App $app)
    {
        $app->store->db->exec("CREATE TABLE IF NOT EXISTS spends(id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, amount REAL NOT NULL, payee TEXT NOT NULL,
            purpose TEXT NOT NULL DEFAULT '', kind TEXT NOT NULL DEFAULT 'card', state TEXT NOT NULL, ended INTEGER NOT NULL DEFAULT 0, link TEXT NOT NULL DEFAULT '')");
    }

    public function register(Tools $tools): void
    {
        $params = ['amount' => ['type' => 'number', 'description' => 'euros, taxes included'], 'payee' => ['type' => 'string', 'description' => 'who is paid (a company or a service)'],
            'purpose' => ['type' => 'string', 'description' => 'what for, in one line'], 'kind' => ['type' => 'string', 'enum' => self::KINDS, 'description' => 'card (one payment), subscription (monthly), transfer'],
            'link' => ['type' => 'string', 'description' => 'optional: the offer\'s https page']];
        $tools->register('money_spend', 'Ask to spend money for the business (a tool, a subscription, an ad): within the monthly budget the person set, it is '
            . 'allowed at once and recorded; beyond it (or for a bank transfer) it becomes a request the person approves on screen. Say what for. It does not pay: '
            . 'once allowed, the payment is made with the card the answer names. Never for taxes, social contributions or a person.',
            $params, ['amount', 'payee', 'purpose'], fn(array $a) => $this->spend($a));
        $tools->register('money_spend_over', 'A spend beyond the monthly budget or the per-spend limit, or a bank transfer: always asked to the person on screen. '
            . 'money_spend calls it by itself when needed; do not call it to get around the budget.',
            $params, ['amount', 'payee', 'purpose'], fn(array $a) => $this->record($a, 'approved'),
            fn(array $a) => $this->overSummary($a));
        $tools->register('money_list', 'The business\'s spending this month: the budget, what was spent, what is left, the subscriptions running. It changes nothing.',
            [], [], fn() => $this->text());
        $tools->register('money_end', 'End a subscription recorded with money_spend (its id from money_list): it no longer counts from next month. Cancelling it '
            . 'at the provider stays to be done (by the person, or on the provider\'s page).',
            ['id' => ['type' => 'integer']], ['id'], fn(array $a) => $this->end((int)$a['id']));
    }

    /** @return array{amount:float, payee:string, purpose:string, kind:string, link:string}|string */
    public static function check(array $a): array|string
    {
        $amount = round((float)($a['amount'] ?? 0), 2);
        $payee = trim(mb_substr(preg_replace('/\s+/u', ' ', (string)($a['payee'] ?? '')), 0, 120));
        $purpose = trim(mb_substr(preg_replace('/\s+/u', ' ', (string)($a['purpose'] ?? '')), 0, 300));
        $kind = (string)($a['kind'] ?? 'card');
        $link = trim((string)($a['link'] ?? ''));
        if ($amount <= 0 || $amount > 100000) return 'error: the amount is in euros, above zero.';
        if (mb_strlen($payee) < 2) return 'error: say who is paid.';
        if (mb_strlen($purpose) < 3) return 'error: say what the money is for.';
        if (!in_array($kind, self::KINDS, true)) return 'error: kind is card, subscription or transfer.';
        if ($link !== '' && !preg_match('#^https://[^\s]{4,500}$#', $link)) return 'error: the link is an https address.';
        if (preg_match('/urssaf|imp[ôo]ts?|dgfip|\btva\b|\bvat\b|cotisation|amende|fine\b|tax(es)?\b/iu', "$payee $purpose")) return 'error: taxes, social contributions and fines are never spent from here: they stay the person\'s.';
        return ['amount' => $amount, 'payee' => $payee, 'purpose' => $purpose, 'kind' => $kind, 'link' => $link];
    }

    /** What is spent this month: the month's payments, and every subscription still running. */
    public function spent(?int $now = null): float
    {
        $now ??= time();
        $from = strtotime(date('Y-m-01 00:00:00', $now));
        $to = strtotime(date('Y-m-01 00:00:00', $now) . ' +1 month');
        $st = $this->app->store;
        $once = (float)$st->q("SELECT COALESCE(SUM(amount), 0) FROM spends WHERE state IN ('auto','approved') AND kind <> 'subscription' AND ts >= ? AND ts < ?", [$from, $to])->fetchColumn();
        $subs = (float)$st->q("SELECT COALESCE(SUM(amount), 0) FROM spends WHERE state IN ('auto','approved') AND kind = 'subscription' AND ts < ? AND (ended = 0 OR ended >= ?)", [$to, $from])->fetchColumn();
        return round($once + $subs, 2);
    }

    public function budget(): float { return max(0.0, $this->app->cfg->moneyBudget); }

    public function maxOne(): float { return $this->app->cfg->moneyMaxOne > 0 ? min($this->app->cfg->moneyMaxOne, $this->budget()) : $this->budget(); }

    public function spend(array $a, ?int $now = null): string
    {
        $c = self::check($a);
        if (is_string($c)) return $c;
        $now ??= time();
        $left = round($this->budget() - $this->spent($now), 2);
        $why = match (true) {
            $c['kind'] === 'transfer' => 'a bank transfer is always the person\'s (the bank asks for their strong authentication)',
            $this->budget() <= 0 => 'no budget is set: every spend asks',
            $c['amount'] > $this->maxOne() => 'more than the limit for one spend (' . Dolibarr::money($this->maxOne()) . ')',
            $c['amount'] > $left => 'more than what is left this month (' . Dolibarr::money(max(0, $left)) . ')',
            default => '',
        };
        if ($why !== '') {
            $out = $this->app->approvals()->request('money_spend_over', $c, $this->overSummary($c));
            return "Not within the budget: $why. " . $out;
        }
        $this->record($c, 'auto', $now);
        return 'Within the budget: allowed and recorded. ' . $this->payWith() . ' Left this month: ' . Dolibarr::money($left - $c['amount']) . '.';
    }

    private function payWith(): string
    {
        $card = trim($this->app->cfg->moneyCard);
        return $card !== '' ? "Pay with « $card »; its own monthly cap at the bank is the hard limit." : 'Pay with the card the person keeps for this (no card is named in the settings: ask them).';
    }

    public function overSummary(array $a): string
    {
        $c = self::check($a);
        if (is_string($c)) return 'Spend money (refused before asking: ' . substr($c, 7) . ')';
        return 'Spend ' . Dolibarr::money($c['amount']) . ($c['kind'] === 'subscription' ? ' a month' : '') . ' to ' . $c['payee'] . ': ' . $c['purpose']
            . ($c['kind'] === 'transfer' ? ' (bank transfer)' : '') . '. Spent this month: ' . Dolibarr::money($this->spent()) . ' of a budget of ' . Dolibarr::money($this->budget())
            . ($c['link'] !== '' ? "\n" . $c['link'] : '');
    }

    /** Records an allowed spend (auto: within the budget; approved: by the person) and says it to the person. */
    public function record(array $a, string $state, ?int $now = null): string
    {
        $c = self::check($a);
        if (is_string($c)) return $c;
        $now ??= time();
        $st = $this->app->store;
        $st->q('INSERT INTO spends(ts, amount, payee, purpose, kind, state, link) VALUES(?,?,?,?,?,?,?)', [$now, $c['amount'], $c['payee'], $c['purpose'], $c['kind'], $state, $c['link']]);
        $id = (int)$st->db->lastInsertId();
        $what = ($c['kind'] === 'subscription' ? I18n::t($this->app, '{amount} a month', ['amount' => Dolibarr::money($c['amount'])]) : Dolibarr::money($c['amount'])) . ' — ' . $c['payee'] . ' : ' . $c['purpose'];
        try {
            $this->app->notifier()->notify($state === 'auto' ? I18n::t($this->app, 'Spent within the budget') : I18n::t($this->app, 'Spend approved by you'),
                $what . "\n" . I18n::t($this->app, 'Spent this month: {spent} of {budget}.', ['spent' => Dolibarr::money($this->spent($now)), 'budget' => Dolibarr::money($this->budget())]), type: 'system');
        } catch (\Throwable $e) { Log::warn("money: {$e->getMessage()}"); }
        return $state === 'auto' ? "recorded spend #$id" : "Approved by the user and recorded (#$id). " . $this->payWith();
    }

    public function end(int $id, ?int $now = null): string
    {
        $now ??= time();
        $n = $this->app->store->q("UPDATE spends SET ended = ? WHERE id = ? AND kind = 'subscription' AND ended = 0", [$now, $id])->rowCount();
        return $n ? "Subscription #$id ended: it no longer counts from next month. Cancel it at the provider too." : "error: no running subscription #$id.";
    }

    public function text(?int $now = null): string
    {
        $now ??= time();
        $st = $this->app->store;
        $from = strtotime(date('Y-m-01 00:00:00', $now));
        $spent = $this->spent($now);
        $out = [I18n::t($this->app, 'Spent this month: {spent} of a budget of {budget}, {left} left.', ['spent' => Dolibarr::money($spent), 'budget' => Dolibarr::money($this->budget()),
            'left' => Dolibarr::money(max(0, $this->budget() - $spent))])];
        foreach ($st->q("SELECT * FROM spends WHERE state IN ('auto','approved') AND ((kind <> 'subscription' AND ts >= ?) OR (kind = 'subscription' AND (ended = 0 OR ended >= ?))) ORDER BY ts", [$from, $from])->fetchAll() as $s)
            $out[] = "- #{$s['id']} " . date('Y-m-d', (int)$s['ts']) . ' ' . ($s['kind'] === 'subscription' ? I18n::t($this->app, '{amount} a month', ['amount' => Dolibarr::money((float)$s['amount'])]) : Dolibarr::money((float)$s['amount']))
                . " {$s['payee']} : {$s['purpose']}" . ($s['state'] === 'approved' ? ' ' . I18n::t($this->app, '(approved by you)') : '');
        return implode("\n", $out);
    }

    /** « combien reste-t-il dans le budget ? », « le budget », « what is left in the budget? » */
    public static function isAsk(string $text): bool
    {
        $t = trim((string)preg_replace('/[\s?.!]+$/u', '', str_replace('’', "'", mb_strtolower(trim($text)))));
        return (bool)preg_match("/^(?:talia[\\s,]*)?(?:combien (?:reste-t-il|il reste|me reste-t-il) (?:dans|sur) le budget|le budget des dépenses|les dépenses du mois|qu'est-ce qu'on a dépensé ce mois-ci|what is left in the budget|how much is left in the budget|this month's spending)$/u", $t);
    }
}
