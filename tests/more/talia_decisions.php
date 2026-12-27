<?php
declare(strict_types=1);
// 1.223.0 (lot 3 of docs/design/talia/presence.md, « readable decisions »): an option is answered by its words or its
// place, not only its letter; « plus tard » leaves what was read waiting and closes the spoken « yes » window; a request
// read back on the web comes with its decision card (what, what leaves, how it is answered, never a class letter); the
// spoken style carries the rules of a sentence written to be heard.
require_once __DIR__ . '/../helpers.php';
use Talixio\{Agent, App, TaliaQuestions, QuickAnswers};

$opts = ['A' => 'Garder le champ région', 'B' => 'Retirer le champ région', 'C' => 'Attendre la semaine prochaine'];
foreach (['retirer le champ région' => 'B', 'la deuxième' => 'B', 'la dernière' => 'C', 'la première' => 'A', 'on attend la semaine prochaine' => 'C',
    'je prends garder' => 'A', 'Garder.' => 'A', 'le champ région' => null, 'statut ?' => null] as $said => $want)
    check("talia decisions: « $said » names option " . ($want ?? 'none'), (TaliaQuestions::byWord($said, $opts)[1] ?? null) === $want, json_encode(TaliaQuestions::byWord($said, $opts), JSON_UNESCAPED_UNICODE));
check('talia decisions: later is said alone', QuickAnswers::isLater('plus tard') && QuickAnswers::isLater('Talia, pas maintenant.') && !QuickAnswers::isLater('rappelle-moi plus tard de payer'));
check('talia decisions: the spoken style starts with the answer, names options by their words, ends with one question at most',
    str_contains(Agent::SPOKEN_STYLE, 'start with the answer') && str_contains(Agent::SPOKEN_STYLE, 'never its letter') && str_contains(Agent::SPOKEN_STYLE, 'never two questions'));

$d = test_dir('talia-decisions');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = []; $app->agentHub(); $app->taliaQuestions();
$lastMeta = function () use ($app): array { $m = $app->store->messagesAfter(0, 500, 0); $l = end($m); return is_array($l['meta']) ? $l['meta'] : (json_decode((string)$l['meta'], true) ?: []); };

// an agent's question answered by the words of an option
$now = time();
$app->store->q('INSERT INTO agent_sessions(id, agent, machine, cwd, state, question, last_message, started, updated, seen, seq) VALUES(?,?,?,?,?,?,?,?,?,0,1)',
    ['claude-code:q', 'claude-code', 'talixio', '/home/dev/agriswap', 'waiting', '', "Le champ région ?\n\nA) Garder le champ région\nB) Retirer le champ région\n\nRecommandation : A", $now - 120, $now - 60]);
$asked = fn(): bool => $app->taliaQuestions()->asked('web'); // 1.299.0: what the phone waits for its unlocking on
check('talia decisions: nothing read, an answer said aloud decides nothing', !$asked());
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' lis-moi la question');
check('talia decisions: a question read aloud, an answer decides', $asked());
check('talia decisions: the options are said by their words, the recommended one too, no letter', str_contains($reply, 'Garder le champ région; Retirer le champ région')
    && str_contains($reply, 'lean towards: Garder le champ région') && !preg_match('/\b[AB],/', $reply), $reply);
$app->agent()->chat('web', Agent::SPOKEN . ' retirer le champ région');
$cmd = $app->store->q("SELECT * FROM agent_commands WHERE session = 'claude-code:q'")->fetch();
check('talia decisions: « retirer le champ région » said aloud answers B, by you', $cmd && $cmd['text'] === 'B' && $cmd['by'] === 'you', json_encode($cmd));

// « plus tard » to a request read back: it stays pending, and a « oui » after it approves nothing
$app->store->q("UPDATE agent_sessions SET seen = updated");
$app->approvals()->request('send_email', ['to' => 'paul@example.com', 'subject' => 'Devis'], "Send an email to paul@example.com: Devis\nBonjour Paul, voici le devis.");
$id = (int)$app->store->q('SELECT MAX(id) FROM approvals')->fetchColumn();
check('talia decisions: a request nobody read back is not decided by a « oui »', !$asked());
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' lis-moi la demande');
check('talia decisions: read back, it is; on its own channel only', $asked() && !$app->taliaQuestions()->asked('telegram'));
$card = $lastMeta()['approval'] ?? [];
check('talia decisions: a request read back on the web comes with its decision card: what, what leaves, how it is answered',
    ($card['id'] ?? 0) === $id && $card['what'] === 'Send an email to paul@example.com: Devis' && str_contains($card['detail'], 'voici le devis') && in_array($card['how'], ['a', 'b', 'c'], true) && $card['hold'] === 10, json_encode($card));
check('talia decisions: what is said names no class letter', !preg_match('/\bclass\b|\b[ABC]\b/u', $reply), $reply);
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' plus tard');
check('talia decisions: « plus tard » keeps it waiting, in under five words', $app->approvals()->get($id)['status'] === 'pending' && $app->approvals()->spokenTarget('web') === null && str_word_count($reply) < 5, $reply);
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' oui');
check('talia decisions: after « plus tard », a « oui » approves nothing', $app->approvals()->get($id)['status'] === 'pending' && str_contains($reply, 'Nothing was read back'), $reply);
$reply = $app->agent()->chat('web', Agent::SPOKEN . ' plus tard');
check('talia decisions: « plus tard » with nothing read back is an ordinary message', !($lastMeta()['later'] ?? false));
$app->agent()->chat('telegram', Agent::SPOKEN . ' lis-moi la demande');
check('talia decisions: no decision card off the web (the card is the screen\'s)', !isset($lastMeta()['approval']));

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
