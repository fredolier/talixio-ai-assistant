<?php
declare(strict_types=1);
// 1.260.0: the made-up matter of a profession (DemoMatter): made on request, at the level of the profession's matters, with dates that
// follow today; taken away whole, unless the person put files of their own in it.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, LawReferences, NotFound};

$d = test_dir('demo-matter');
$app = with_env(['TALIXIO_DATA_DIR' => $d, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_PII' => '', 'TALIXIO_TRADE' => ''], fn() => App::fromEnv());
$demo = $app->demoMatter();
$said = function (callable $fn): string { try { $fn(); } catch (NotFound|\InvalidArgumentException $e) { return $e->getMessage(); } return ''; };
$cards = fn(): int => (int)$app->store->q('SELECT COUNT(*) FROM cards WHERE deleted_at IS NULL')->fetchColumn();

check('demo: without a profession there is none', $demo->state() === ['available' => false, 'space' => null, 'file' => null] && $said(fn() => $demo->create()) === 'There is no demonstration for this profession.');
$app->board(); $app->cfg->trade = 'lawyer';
check('demo: a lawyer is offered one, and nothing is made by itself', $demo->state()['available'] && $demo->state()['space'] === null && count($app->spaces()->all(true)) === 1);
$s = $demo->create(); $space = $app->spaces()->get($s['space']);
check('demo: a space at the level of the profession\'s matters, its documents, its tasks to come', $space['privacy'] === $app->trade()->status()['level'] && $cards() === 3 && count($app->fileRepository()->idsBelow($space['folder'])) === 5
    && !$app->store->q('SELECT 1 FROM cards WHERE due_date <= ?', [date('Y-m-d')])->fetchColumn());
$texts = array_map(fn($id) => $app->files()->text((int)$id), $app->fileRepository()->idsBelow($space['folder']));
check('demo: its days are counted from today, none left to fill', str_contains(implode('', $texts), date('d/m/Y', strtotime('-48 days'))) && !str_contains(implode('', $texts), '{day'));
check('demo: every document says that it is made up', count(array_filter($texts, fn($t) => (bool)preg_match('/fictif|inventé/', $t))) === 5);
$labels = array_column(LawReferences::find(implode("\n\n", $texts)), 'label');
check('demo: its draft holds references to check, the two false ones included', count($labels) === 11 && in_array('art. L. 1235-99, Code du travail', $labels, true) && in_array('Cour de cassation, 14/02/2019, n° 17-99.999', $labels, true), json_encode($labels, JSON_UNESCAPED_UNICODE));
check('demo: asked twice, it is made once', $demo->create() === $s && $cards() === 3);

$own = (int)$app->library()->saveNote($space['folder'], 'Mes notes.md', 'À moi.')['id'];
check('demo: not taken away with a file of the person in it', str_contains($said(fn() => $demo->remove()), 'You added files') && $app->spaces()->get($s['space']) !== null && $cards() === 3);
$app->library()->moveFile($own, '/Notes');
$app->library()->deleteFile($s['file']); // one of its documents already gone
$app->spaces()->save(['name' => 'Autre nom', 'folder' => $space['folder']], $s['space']);
$r = $demo->remove();
check('demo: taken away whole: space, documents, tasks; the person\'s own file stays', $r['space'] === null && $r['available'] && $app->spaces()->get($s['space']) === null && $cards() === 0 && !$app->library()->exists($space['folder']) && $app->files()->get($own) !== null);
check('demo: … again, nothing happens', $demo->remove()['space'] === null);
$app->library()->saveNote($space['folder'], 'Ici avant.md', 'À moi.');
check('demo: its folder already used by the person: nothing is mixed in', str_contains($said(fn() => $demo->create()), 'already holds files') && $demo->state()['space'] === null);

// 1.294.0: the client files of the two professions after the lawyer, each with its false reference and what contradicts it
$false = ['wealth' => ['art. 990-99, Code général des impôts', 'art. 990 I, Code général des impôts'], 'accountant' => ['art. L. 123-99, Code de commerce', 'art. L. 223-21, Code de commerce']];
foreach ($false as $trade => $cited) {
    $app->cfg->trade = $trade; $before = $cards(); $s = $demo->create(); $folder = $app->spaces()->get($s['space'])['folder']; $ids = $app->fileRepository()->idsBelow($folder);
    $texts = array_map(fn($id) => $app->files()->text((int)$id), $ids);
    check("demo: $trade: five documents, all said to be made up, no day left to fill, three tasks", count($ids) === 5 && $cards() === $before + 3 && count(array_filter($texts, fn($t) => (bool)preg_match('/fictif|inventé/', $t))) === 5 && !str_contains(implode('', $texts), '{day'));
    $labels = array_column(LawReferences::find(implode("\n\n", $texts)), 'label');
    check("demo: $trade: its references are read, the false one included", !array_diff($cited, $labels), json_encode($labels, JSON_UNESCAPED_UNICODE));
    check("demo: $trade: taken away whole", $demo->remove()['space'] === null && $cards() === $before && !$app->library()->exists($folder));
}
