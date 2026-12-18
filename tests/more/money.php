<?php
declare(strict_types=1);
// 1.212.0 (PRD J5-5, R236, R240): money within a fixed budget: autonomous below it, asked beyond it, a bank transfer
// always asked, never by voice; taxes are never spent; subscriptions count every month until ended.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Money, Tools, VoiceRules};

$d = test_dir('money');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_MONEY_BUDGET', 'TALIXIO_MONEY_MAX_ONE', 'TALIXIO_MONEY_CARD', 'TALIXIO_AUTO_APPROVE'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv('TALIXIO_MONEY_BUDGET=30'); putenv('TALIXIO_MONEY_MAX_ONE=20'); putenv('TALIXIO_MONEY_CARD=Carte virtuelle 4970123412341234');
putenv('TALIXIO_AUTO_APPROVE=money_spend_over'); // even « auto-approved » in the settings, beyond the budget asks
$app = App::fromEnv(); $app->cfg->notify = [];
$m = $app->money();

check('money: the spend is an act gated by the budget, beyond it always asked, never by a « yes » said aloud, the list a read',
    in_array('money_spend', Tools::EFFECTS, true) && !$app->tools->needsApproval('money_spend') && in_array('money_spend_over', Tools::ALWAYS_ASK, true)
    && $app->tools->needsApproval('money_spend_over') && (new VoiceRules($app))->classOf('money_spend_over') === 'C' && in_array('money_list', Tools::READS, true));
check('money: a card number in the settings is never kept', !str_contains($app->cfg->moneyCard, '4970123412341234') && str_contains($app->cfg->moneyCard, 'Carte virtuelle'), $app->cfg->moneyCard);

$now = mktime(10, 0, 0, 12, 18, 2026);
$r = $m->spend(['amount' => 12, 'payee' => 'Plausible', 'purpose' => 'site statistics, one month', 'kind' => 'card'], $now);
check('money: within the budget, allowed at once, recorded, with the card to pay with', str_contains($r, 'Within the budget') && str_contains($r, 'Carte virtuelle') && str_contains($r, 'Left this month: 18 €'), $r);
$r = $m->spend(['amount' => 9, 'payee' => 'Buffer', 'purpose' => 'scheduling posts', 'kind' => 'subscription'], $now);
check('money: a subscription counts this month', str_contains($r, 'Within the budget') && $m->spent($now) === 21.0, $r);
$r = $m->spend(['amount' => 25, 'payee' => 'Canva', 'purpose' => 'images', 'kind' => 'card'], $now);
$pending = $app->store->q("SELECT * FROM approvals WHERE tool = 'money_spend_over' AND status = 'pending' ORDER BY id DESC LIMIT 1")->fetch();
check('money: over the limit for one spend, it becomes a request, nothing recorded', str_contains($r, 'more than the limit for one spend') && $pending !== false && $m->spent($now) === 21.0, $r);
$r = $m->spend(['amount' => 15, 'payee' => 'LinkedIn Ads', 'purpose' => 'boost a post', 'kind' => 'card'], $now);
check('money: over what is left this month, asked', str_contains($r, 'more than what is left this month (9 €)'), $r);
$r = $m->spend(['amount' => 5, 'payee' => 'Freelance', 'purpose' => 'a logo', 'kind' => 'transfer'], $now);
check('money: a bank transfer is always asked, even small', str_contains($r, 'bank transfer is always the person'), $r);
$bad = [['amount' => 0, 'payee' => 'X Corp', 'purpose' => 'thing'], ['amount' => 5, 'payee' => 'URSSAF', 'purpose' => 'cotisations'], ['amount' => 5, 'payee' => 'Shop', 'purpose' => 'TVA de novembre'],
    ['amount' => 5, 'payee' => 'S', 'purpose' => 'thing'], ['amount' => 5, 'payee' => 'Shop', 'purpose' => 'x'], ['amount' => 5, 'payee' => 'Shop', 'purpose' => 'thing', 'link' => 'javascript:alert(1)']];
check('money: taxes, contributions and wrong input are refused before anything', !array_filter($bad, fn($b) => !str_starts_with($m->spend($b, $now), 'error:')));

// the person approves the request beyond the budget: recorded as approved by them
$a = $app->approvals()->decide((int)$pending['id'], true);
check('money: approved by the person, it is recorded and counted', str_contains($a, 'Approved by the user and recorded') && $m->spent($now) === 46.0, $a);
$t = $m->text($now);
check('money: the month listed: budget, spent, each spend, the one approved by the person', str_contains($t, 'Spent this month: 46 € of a budget of 30 €, 0 € left') && str_contains($t, 'Buffer')
    && str_contains($t, 'Canva : images (approved by you)'), $t);

// next month: payments are gone, the subscription stays until ended
$next = mktime(10, 0, 0, 1, 5, 2027);
check('money: next month, only the running subscription counts', $m->spent($next) === 9.0);
$id = (int)$app->store->q("SELECT id FROM spends WHERE payee = 'Buffer'")->fetchColumn();
check('money: an ended subscription stops counting from the next month', str_contains($m->end($id, $next), 'ended') && $m->spent($next) === 9.0 && $m->spent(mktime(10, 0, 0, 2, 5, 2027)) === 0.0
    && str_starts_with($m->end($id, $next), 'error:'));

// without a budget, every spend asks
$app->cfg->moneyBudget = 0;
check('money: no budget set, every spend asks', str_contains($m->spend(['amount' => 1, 'payee' => 'Shop', 'purpose' => 'a domain name'], $now), 'no budget is set'));
check('money: « combien reste-t-il dans le budget ? » is understood', Money::isAsk('Talia, combien reste-t-il dans le budget ?') && Money::isAsk('les dépenses du mois') && !Money::isAsk('le budget de la fête'));

foreach ($saved as $k => $v) $v === false ? putenv($k) : putenv("$k=$v");
