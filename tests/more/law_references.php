<?php
declare(strict_types=1);
// 1.260.0 (docs/design/law-references.md): the legal references of a document, found by rules (LawReferences), then looked up at
// their source (LawCheck). What must hold: "found" only when the source's own answer holds the number; "missing" only when the
// source answered whole, without it, and finds what certainly exists; only the numbers go out, and nothing from a Secret space.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Library, LawCheck, LawCodes, LawReferences, NotFound};

$labels = fn(string $text): array => array_column(LawReferences::find($text), 'label');
$finds = function (string $what, string $text, array $expected) use ($labels): void { $got = $labels($text); check("law references: $what", $got === $expected, json_encode($got, JSON_UNESCAPED_UNICODE)); };

// ---- what is found in a text ----
$finds('a list of articles, a paragraph between them, a line break before the code', "Vu les articles L. 1232-1, alinéa 2, L.1235-3 et R* 1452‑6\ndu code du travail", ['art. L. 1232-1, Code du travail', 'art. L. 1235-3, Code du travail', 'art. R. 1452-6, Code du travail']);
$finds('the short forms, before and after the number', 'C. civ., art. 1103 ; art. 700 CPC ; 1240 C. civ. ; C. trav., art. L. 1221-1', ['art. 1103, Code civil', 'art. 700, Code de procédure civile', 'art. 1240, Code civil', 'art. L. 1221-1, Code du travail']);
$finds('"the same code" is the last one named, and nothing when there is none', "L'article 9 du même code. L'article 56 du code de procédure civile et l'article 58 du même code", ['art. 56, Code de procédure civile', 'art. 58, Code de procédure civile']);
$finds('numbers of the tax code', 'articles 1649 quater B bis et 39 A du CGI', ['art. 1649 quater B bis, Code général des impôts', 'art. 39 A, Code général des impôts']);
$finds('Markdown emphasis and the hyphens of a word processor', '**Article L. 1234–5** du Code du travail', ['art. L. 1234-5, Code du travail']);
$finds('laws and decrees, the date on either side, and an article of one', "la loi n° 78-17 du 6 janvier 1978, le décret du 30 juin 2023 n° 2023-552, l'article 5 de la loi nº 89-462 du 6 juillet 1989, la loi du 29 juillet 1881",
    ['loi n° 78-17 du 06/01/1978', 'décret n° 2023-552 du 30/06/2023', 'art. 5, loi n° 89-462 du 06/07/1989', 'loi du 29/07/1881']);
$finds('French decisions, each with its own date', "Cass. soc., 15 mars 2022, n° 21-12.345 ; Cass. com., 1er févr. 2018, pourvoi 16-26926 ; CA Paris, 12/01/2023, RG n° 21/01234 ; CE, 21 avril 2021, French Data Network, n° 393099 ; CAA Paris, 3 mars 2022, n° 21PA01234 ; TA Lyon, 2 juin 2021, n° 2001234 ; Cons. const., 28 mai 2010, n° 2010-1 QPC ; CEDH, 12 mars 2003, Öcalan, n° 46221/99",
    ['Cour de cassation, 15/03/2022, n° 21-12.345', 'Cour de cassation, 01/02/2018, n° 16-26.926', 'RG, 12/01/2023, n° 21/01234', "Conseil d'État, 21/04/2021, n° 393099", "Cour administrative d'appel, 03/03/2022, n° 21PA01234", 'Tribunal administratif, 02/06/2021, n° 2001234', 'Conseil constitutionnel, 28/05/2010, n° 2010-1 QPC', 'CEDH, 12/03/2003, n° 46221/99']);
$eu = array_column(LawReferences::find("règlement (UE) 2016/679 ; article 6 du RGPD ; règlement (CE) n° 44/2001 ; règlement n° 1408/71 ; directive 93/13/CEE ; article 3 de la directive 2011/83/UE ; CJUE, C‑362/14 ; T-201/04 ; règlement (UE) n° 1215/2012 ; règlement 12/3 ; directive 12/3"), 'celex', 'label');
check('law references: the CELEX number of European texts and cases, whichever way round they are numbered', $eu === ['règlement 2016/679' => '32016R0679', 'art. 6, règlement 2016/679' => '32016R0679', 'règlement 44/2001' => '32001R0044',
    'règlement 1408/71' => '31971R1408', 'directive 93/13' => '31993L0013', 'art. 3, directive 2011/83' => '32011L0083', 'CJUE, n° C-362/14' => '62014CJ0362', "Tribunal de l'UE, n° T-201/04" => '62004TJ0201', 'règlement 1215/2012' => '32012R1215'], json_encode($eu, JSON_UNESCAPED_UNICODE));
$finds('nothing in what only looks like one', "L'article 5 du contrat et l'article 12 des statuts. Facture n° 2024-118, tél. 06 12 34 56 78, 69003 Lyon, le 01/02/2024. La réforme de 2016 du code civil. Le code source. Une loi votée hier.", []);
foreach (['31 février 2022', '15 mars 22', 'mars 2022', '32/01/2022'] as $w) $finds("a date that cannot be read is said ($w)", "Cass. soc., $w, n° 21-12.345", ['Cour de cassation, date ?, n° 21-12.345']);
$finds('a date with hyphens', 'Cass. soc., 15-03-2022, n° 21-12.345 ; loi n° 78-17 du 32 janvier 1978', ['Cour de cassation, 15/03/2022, n° 21-12.345', 'loi n° 78-17 (date ?)']);
$finds('a date after the number, whatever letters follow', 'Cass., n° 21-12.345 du 4 avril 2024 ' . str_repeat('é', 30) . '. Cass., n° 21-12.346 du 5 avril 2024.' . str_repeat('é', 31), ['Cour de cassation, 04/04/2024, n° 21-12.345', 'Cour de cassation, 05/04/2024, n° 21-12.346']);
$finds('"the same code" is the last one named, looked up here or not', "Art. 1240 du code civil. Art. 12 du code de la famille. Art. 5 du même code. Le code pénal le dit aussi : l'article 121-3 du même code. Le code civil belge diffère, article 7 du même code. Les CP sont dus, article 8 du même code.",
    ['art. 1240, Code civil', 'art. 12, code de la famille', 'art. 5, code de la famille', 'art. 121-3, Code pénal', 'art. 7, Code civil belge', 'art. 8, Code pénal ?']);
$finds('the code of another country is not the French one', 'article 1240 du code civil belge ; article 41 du code civil (suisse) ; Code civil du Québec, art. 1457 ; article 1240 du code civil français', ['art. 1240, Code civil belge', 'art. 41, Code civil suisse', 'art. 1457, Code civil Québec', 'art. 1240, Code civil']);
$finds('an earlier article is not today\'s', "l'art. 1382 ancien du code civil, l'ancien article 1147 du code civil, article 1382 anc. C. civ.", ['art. 1382 ancien, Code civil', 'art. 1147 ancien, Code civil']);
$finds('a paragraph in Roman figures is not part of the number', "l'article L. 441-10 II du code de commerce, l'article 39 I du CGI, les articles 199 undecies B et 81 A du CGI", ['art. L. 441-10, Code de commerce', 'art. 39, Code général des impôts', 'art. 199 undecies B, Code général des impôts', 'art. 81 A, Code général des impôts']);
$finds('... except where the article is called so', "les articles 990 I et 757 B du CGI, l'article 39 I du CGI", ['art. 990 I, Code général des impôts', 'art. 757 B, Code général des impôts', 'art. 39, Code général des impôts']);
$finds('two articles, each with its code', "l'article 1240 du code civil et 700 du CPC", ['art. 1240, Code civil', 'art. 700, Code de procédure civile']);
$finds('an old way to write a number', 'Cass. 1re civ., 3 janv. 1980, n° 78-11 193', ['Cour de cassation, 03/01/1980, n° 78-11.193']);
foreach ([str_repeat('I ', 400), implode(' ', array_map(fn($i) => chr(97 + $i % 26) . ')', range(0, 400))), str_repeat('1, ', 2000), str_repeat('alinéa 2 ', 500)] as $long)
    $finds('a long run of paragraphs hides nothing (' . substr($long, 0, 5) . '…)', "article 1240 du code civil. article 12 $long. article 700 du CPC", ['art. 1240, Code civil', 'art. 700, Code de procédure civile']);
$cut = ''; try { LawReferences::find("Vu l'article 1240 du code civil, article 12 " . str_repeat('1, ', 20000)); } catch (\RuntimeException $e) { $cut = $e->getMessage(); }
check('law references: a search that gives up is an error, not a shorter list', $cut === LawReferences::NOT_READ, $cut);
$twice = LawReferences::find("L'article 1240 du code civil. " . str_repeat('Des mots avant la suite. ', 8) . 'Selon C. civ., art. 1240, il faut réparer.');
check('law references: cited twice, listed once with its count and the words around it', count($twice) === 1 && $twice[0]['count'] === 2 && str_starts_with($twice[0]['quote'], "L'article 1240 du code civil") && str_ends_with($twice[0]['quote'], '…'), json_encode($twice, JSON_UNESCAPED_UNICODE));
$unknown = LawReferences::find("l'article 6 du code de déontologie");
check('law references: a code not known here is listed, to check by hand', ($unknown[0]['kind'] ?? '') === LawReferences::OTHER && $unknown[0]['why'] === LawCheck::UNKNOWN_CODE);
$bad = [];
foreach (LawCodes::CODES as $name => [, $short, $proof]) foreach ([$name, ...$short] as $way) if (($labels("article $proof du $way")[0] ?? '') !== 'art. ' . preg_replace('/^L/', 'L. ', $proof) . ", $name") $bad[] = $way;
check('law references: every code is read by its name and its acronyms', !$bad, implode(', ', $bad));
$dup = array_filter(array_count_values(array_merge(...array_column(LawCodes::CODES, 1))), fn($n) => $n > 1);
check('law references: an acronym names one code only', !$dup, json_encode($dup));
$t0 = microtime(true); LawReferences::find(str_repeat("Vu les articles 1240, 1241, alinéa 2, et 1242 du code civil et l'article 12 des statuts, n° 21-12.345. Lorem ipsum dolor sit amet, 12, 13, 14, 15 et 16. ", 3000));
check('law references: a long document (400 000 characters) is read in a few seconds', microtime(true) - $t0 < 5, round(microtime(true) - $t0, 1) . ' s');

// ---- at the source ----
$d = test_dir('law-references'); $mode = "$d/mode"; $log = "$d/log";
$fake = function (string $name) use ($mode, $log): string {
    $port = free_port();
    $p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . "/../fakes/$name.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['TALIXIO_FAKE_LAW' => $mode, 'TALIXIO_FAKE_LAW_LOG' => $log] + getenv());
    register_shutdown_function(function () use ($p) { proc_terminate($p); proc_close($p); });
    wait_port($port);
    return "http://127.0.0.1:$port";
};
$piste = $fake('piste'); $europe = $fake('eurlex');
$env = ['TALIXIO_DATA_DIR' => "$d/data", 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_PII' => '', 'TALIXIO_PISTE_TOKEN_URL' => "$piste/token", 'TALIXIO_PISTE_API_BASE' => $piste,
    'TALIXIO_EURLEX_SPARQL_URL' => "$europe/sparql", 'TALIXIO_EURLEX_CONTENT_BASE' => $europe, 'TALIXIO_PISTE_CLIENT_ID' => 'pcid', 'TALIXIO_PISTE_CLIENT_SECRET' => 'psec'];
mkdir("$d/data", 0700);
$app = with_env($env, fn() => App::fromEnv());
$save = function (string $text, string $folder = '/Notes') use ($d, $app): int {
    $tmp = "$d/" . bin2hex(random_bytes(3)); file_put_contents($tmp, $text);
    Library::$system = true;
    try { return (int)$app->files()->save($tmp, 'Conclusions.md', '', $folder); } finally { Library::$system = false; }
};
/** The answers for a whole text, by label: "verdict: reason". */
$answers = function (string $text, string $folder = '/Notes') use ($app, $save): array {
    $id = $save($text, $folder); $refs = array_column($app->lawCheck()->references($id)['references'], 'label', 'id'); $out = [];
    foreach (array_chunk(array_keys($refs), LawCheck::BATCH) as $ids) foreach ($app->lawCheck()->check($id, $ids)['results'] as $r) $out[$refs[$r['id']]] = $r;
    return $out;
};
$is = function (string $what, array $r, string $verdict, string $reason, string $url = '') : void {
    check("law check: $what", $r['verdict'] === $verdict && $r['reason'] === $reason && ($url === '' ? true : str_contains($r['url'], $url)), json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
};
$text = "Le dossier de Mme Durand. Article 1240 du code civil, article 1382-9 du code civil, article 9999 du code civil, article L. 1234-5 du code du travail.\n"
    . "Loi n° 78-17 du 6 janvier 1978 ; loi n° 78-17 du 7 janvier 1978 ; décret n° 2016-1321 ; loi n° 2015-99999 du 3 mars 2015 ; article 2 de la loi n° 2016-1321 ; loi n° 65-557 du 10 juillet 1965 ; arrêté n° 2012-15 du 3 mai 2012.\n"
    . "Cass. soc., 15 mars 2022, n° 21-12.345 ; Cass. 2e civ., 4 juin 2020, n° 19-10.001 ; Cass. com., 3 mars 2020, n° 18-99.999 ; Cass. soc., 16 mars 2022, n° 21-12.345.\n"
    . 'Cass. soc., mars 2022, n° 21-12.345 ; loi n° 78-17 du 32 janvier 1978 ; CJUE, 7 octobre 2015, C-362/14 ; CJUE, 6 octobre 2015, C-362/14 ; article 1240 ancien du code civil. '
    . 'CA Paris, 12 janvier 2023, RG 21/01234 ; TJ Lyon, 1 mars 2023, RG 21/01234 ; RG 22/09999. CE, 21 avril 2021, n° 393099 ; CE, 2 mai 2021, n° 123456. Cons. const., n° 2010-1 QPC ; n° 2011-999 QPC. ' . "\n"
    . "Règlement (UE) 2016/679, article 1 du RGPD, article 99 du RGPD, directive 93/13/CEE, directive 2099/12/UE, règlement (UE) 2019/9999, CJUE C-362/14, C-999/15. CEDH, n° 46221/99.\nCass. soc., 2 décembre " . date('Y') . ', n° ' . date('y') . '-10.123.';
$a = $answers($text);
$is('an article in force is found, with its page', $a['art. 1240, Code civil'], LawCheck::FOUND, LawCheck::IN_FORCE, 'https://www.legifrance.gouv.fr/codes/article_lc/LEGIARTI');
$is('an article no longer in force is to check', $a['art. 1382-9, Code civil'], LawCheck::CHECK, LawCheck::NOT_IN_FORCE);
$is('an article the code never had is missing', $a['art. 9999, Code civil'], LawCheck::MISSING, LawCheck::NO_ARTICLE);
$is('a law is found with its title', $a['loi n° 78-17 du 06/01/1978'], LawCheck::FOUND, LawCheck::EXISTS, '/loda/id/LEGITEXT');
$is('the right number with another date is to check, with what the source says', $a['loi n° 78-17 du 07/01/1978'], LawCheck::CHECK, LawCheck::OTHER_DATE);
check('law check: … and shows the title held there', str_contains($a['loi n° 78-17 du 07/01/1978']['title'], '6 janvier 1978'));
$is('a decree with the number of a law is to check', $a['décret n° 2016-1321'], LawCheck::CHECK, LawCheck::OTHER_TEXT);
$is('a law no source holds is missing', $a['loi n° 2015-99999 du 03/03/2015'], LawCheck::MISSING, LawCheck::NOT_HELD);
$is('an article of a law: the text exists, the article is to check', $a['art. 2, loi n° 2016-1321'], LawCheck::CHECK, LawCheck::ARTICLE_OF_TEXT, '/jorf/id/');
$is('an old law not found is never missing', $a['loi n° 65-557 du 10/07/1965'], LawCheck::CHECK, LawCheck::TOO_OLD);
$is('an order not found is never missing', $a['arrêté n° 2012-15 du 03/05/2012'], LawCheck::CHECK, LawCheck::UNSURE);
$is('a decision of the Cour de cassation is found on JudiLibre', $a['Cour de cassation, 15/03/2022, n° 21-12.345'], LawCheck::FOUND, LawCheck::EXISTS, 'courdecassation.fr/decision/dec-1');
$is('… with a wrong date it is to check', $a['Cour de cassation, 16/03/2022, n° 21-12.345'], LawCheck::CHECK, LawCheck::OTHER_DATE);
$is('… or found on Légifrance when JudiLibre has not got it', $a['Cour de cassation, 04/06/2020, n° 19-10.001'], LawCheck::FOUND, LawCheck::EXISTS, '/juri/id/JURITEXT');
$is('… or missing when neither has it', $a['Cour de cassation, 03/03/2020, n° 18-99.999'], LawCheck::MISSING, LawCheck::NOT_HELD);
$is('… a date that cannot be read never makes it found', $a['Cour de cassation, date ?, n° 21-12.345'], LawCheck::CHECK, LawCheck::UNREAD_DATE);
$is('… nor a law', $a['loi n° 78-17 (date ?)'], LawCheck::CHECK, LawCheck::UNREAD_DATE);
$is('an earlier version of an article is to check, even when today\'s exists', $a['art. 1240 ancien, Code civil'], LawCheck::CHECK, LawCheck::OLD_ARTICLE);
$is('a judgment of the Court of Justice with its date is found', $a['CJUE, 06/10/2015, n° C-362/14'], LawCheck::FOUND, LawCheck::EXISTS);
$is('… with another date it is to check', $a['CJUE, 07/10/2015, n° C-362/14'], LawCheck::CHECK, LawCheck::DATE_NOT_SEEN);
$recent = array_values(array_filter($a, fn($k) => str_contains($k, date('y') . '-10.123'), ARRAY_FILTER_USE_KEY))[0];
$is('a recent decision not found may not be published yet', $recent, LawCheck::CHECK, LawCheck::TOO_RECENT);
$is('a court of appeal decision is found with its number and its date', $a['RG, 12/01/2023, n° 21/01234'], LawCheck::FOUND, LawCheck::EXISTS);
$is('… with the number only, it may be another court\'s', $a['RG, 01/03/2023, n° 21/01234'], LawCheck::CHECK, LawCheck::SEVERAL);
$is('… and is never missing', $a['RG, n° 22/09999'], LawCheck::CHECK, LawCheck::NOT_ALL_HELD);
$is('a decision of the Conseil d\'État is found', $a["Conseil d'État, 21/04/2021, n° 393099"], LawCheck::FOUND, LawCheck::EXISTS, '/ceta/id/');
$is('… and never missing: not all are published', $a["Conseil d'État, 02/05/2021, n° 123456"], LawCheck::CHECK, LawCheck::NOT_ALL_HELD);
$is('a decision of the Conseil constitutionnel is found', $a['Conseil constitutionnel, n° 2010-1 QPC'], LawCheck::FOUND, LawCheck::EXISTS, '/cons/id/');
$is('… or missing', $a['Conseil constitutionnel, n° 2011-999 QPC'], LawCheck::MISSING, LawCheck::NOT_HELD);
$is('a European regulation is found', $a['règlement 2016/679'], LawCheck::FOUND, LawCheck::EXISTS, 'CELEX:32016R0679');
$is('… and an article of it, read in its text', $a['art. 1, règlement 2016/679'], LawCheck::FOUND, LawCheck::EXISTS);
$is('… an article its text does not show is to check', $a['art. 99, règlement 2016/679'], LawCheck::CHECK, LawCheck::ARTICLE_OF_TEXT);
$is('a directive known without its text is to check', $a['directive 93/13'], LawCheck::CHECK, LawCheck::NO_TEXT, 'CELEX:31993L0013');
$is('a regulation EUR-Lex does not know is missing', $a['règlement 2019/9999'], LawCheck::MISSING, LawCheck::NOT_HELD);
$is('a judgment of the Court of Justice is found', $a['CJUE, n° C-362/14'], LawCheck::FOUND, LawCheck::EXISTS);
$is('… or missing', $a['CJUE, n° C-999/15'], LawCheck::MISSING, LawCheck::NOT_HELD);
$is('Strasbourg is not a source here: where to look is given', $a['CEDH, n° 46221/99'], LawCheck::CHECK, LawCheck::NO_SOURCE, LawCheck::HUDOC);
check('law check: a directive of a year to come is not a reference', !isset($a['directive 2099/12']));
$sent = (string)file_get_contents($log);
check('law check: only the numbers go out, no word of the document', str_contains($sent, '1240') && !str_contains($sent, 'Durand') && !str_contains($sent, 'dossier'), mb_substr($sent, 0, 300));

// a source that fails, changes or answers half never makes a reference look invented (each on a day of its own: no proof kept)
$forget = fn() => $app->store->q("DELETE FROM kv WHERE k LIKE 'law_proof:%'");
$doubt = 'Article 9999 du code civil ; loi n° 2015-99999 ; Cass. com., 3 mars 2020, n° 18-99.999 ; n° 2011-999 QPC ; règlement (UE) 2019/9999 ; CJUE C-999/15';
foreach (['down' => LawCheck::NO_ANSWER, 'odd' => LawCheck::NO_ANSWER, 'partial' => LawCheck::UNSURE, 'renamed' => LawCheck::UNSURE] as $m => $reason) {
    $forget(); file_put_contents($mode, $m);
    $r = $answers($doubt);
    $french = array_filter($r, fn($k) => !str_contains($k, 'règlement') && !str_contains($k, 'CJUE'), ARRAY_FILTER_USE_KEY);
    check("law check: a source \"$m\" gives nothing as missing", count($r) === 6 && array_unique(array_column($french, 'verdict')) === [LawCheck::CHECK] && array_unique(array_column($french, 'reason')) === [$reason], json_encode(array_map(fn($x) => "$x[verdict]: $x[reason]", $r), JSON_UNESCAPED_UNICODE));
    if (in_array($m, ['down', 'renamed'], true)) check("law check: … nor on EUR-Lex ($m)", array_unique(array_column(array_diff_key($r, $french), 'verdict')) === [LawCheck::CHECK]);
}
file_put_contents($mode, ''); $forget();

// what may leave
$app->spaces()->save(['name' => 'Affaire', 'folder' => '/Affaire', 'privacy' => 'confidential']);
$app->spaces()->save(['name' => 'Coffre', 'folder' => '/Coffre', 'privacy' => 'secret']);
$is('it works from a Confidential space: the person asked for it', $answers('Article 1240 du code civil', '/Affaire')['art. 1240, Code civil'], LawCheck::FOUND, LawCheck::IN_FORCE);
file_put_contents($log, '');
$is('from a Secret space the reference is to check by hand', $answers('Article 1240 du code civil et RGPD', '/Coffre')['art. 1240, Code civil'], LawCheck::CHECK, LawCheck::SECRET);
check('law check: … and nothing left the server', file_get_contents($log) === '');
$id = $save('Article 1240 du code civil. RGPD.');
$app->cfg->pisteClientId = '';
$r = $app->lawCheck()->references($id);
check('law check: without a PISTE account the page is told so, and Europe still answers', $r['connected'] === false && $r['secret'] === false && $r['total'] === 2 && !isset($r['references'][0]['code']));
$r = array_column($app->lawCheck()->check($id, array_column($r['references'], 'id'))['results'], 'reason');
check('law check: … French references are to check by hand', $r === [LawCheck::NOT_CONNECTED, LawCheck::EXISTS], json_encode($r));
$app->cfg->pisteClientId = 'pcid';
$many = $save(implode("\n", array_map(fn($n) => "Article $n du code civil.", range(1, LawCheck::MAX + 5))));
$r = $app->lawCheck()->references($many);
check('law check: a very long list is cut, and says how many there are', count($r['references']) === LawCheck::MAX && $r['total'] === LawCheck::MAX + 5);
check('law check: a few at a time, whatever is asked', count($app->lawCheck()->check($many, array_column($r['references'], 'id'))['results']) === LawCheck::BATCH && $app->lawCheck()->check($many, ['nope'])['results'] === []);
$gone = null; try { $app->lawCheck()->references(999999); } catch (NotFound $e) { $gone = $e; }
check('law check: a file that is gone is said so', $gone !== null);
$out = with_env(['TALIXIO_FEATURES_WITHHELD' => 'law'], function () use ($app, $id) { try { $app->lawCheck()->references($id); } catch (NotFound $e) { return $e->getMessage(); } return ''; });
check('law check: an assistant sold without the law does not have it', str_contains($out, 'does not include'), $out);
$fr = (string)file_get_contents(dirname(__DIR__, 2) . '/web/public/i18n/fr.js');
$no = array_filter([...LawCheck::REASONS, LawReferences::NOT_READ], fn($s) => !str_contains($fr, json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ':'));
check('law check: every reason has its French', !$no, implode(' | ', $no));
