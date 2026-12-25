<?php
// Fake PISTE (Légifrance + JudiLibre) for tests.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
parse_str((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $q);
$m = $_SERVER['REQUEST_METHOD'];
$body = (string)file_get_contents('php://input');
header('Content-Type: application/json');

if ($path === '/token') {
    parse_str($body, $p);
    if (($p['grant_type'] ?? '') === 'client_credentials' && ($p['client_id'] ?? '') === 'pcid' && ($p['client_secret'] ?? '') === 'psec') {
        echo json_encode(['access_token' => 'pat-1', 'expires_in' => 3600, 'token_type' => 'Bearer']); return;
    }
    http_response_code(400); echo '{"error":"invalid_client","error_description":"bad credentials"}'; return;
}
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer pat-1') { http_response_code(401); echo '{"error":"unauthorized"}'; return; }

// 1.260.0: the exact lookups of LawCheck. TALIXIO_FAKE_LAW names a file that changes the answers: "down" (HTTP 500), "odd" (another
// shape), "partial" (more results than given), "renamed" (nothing found, even what certainly exists).
$mode = trim((string)@file_get_contents(getenv('TALIXIO_FAKE_LAW') ?: '/dev/null'));
if ($log = getenv('TALIXIO_FAKE_LAW_LOG')) file_put_contents($log, $_SERVER['REQUEST_URI'] . ' ' . $body . "\n", FILE_APPEND);
$answer = function (array $results, string $total) use ($mode): void {
    if ($mode === 'down') { http_response_code(500); echo '{"error":"internal"}'; return; }
    if ($mode === 'odd') { echo '{"data":[]}'; return; }
    if ($mode === 'renamed') $results = [];
    echo json_encode([$total => count($results) + ($mode === 'partial' ? 60 : 0), 'results' => $results]);
};
$in = json_decode($body, true); $crit = $in['recherche']['champs'][0]['criteres'][0] ?? [];
if (($crit['typeRecherche'] ?? '') === 'EXACTE') {
    $filters = array_column($in['recherche']['filtres'], null, 'facette'); $code = $filters['NOM_CODE']['valeurs'][0] ?? '';
    $articles = ['Code civil' => ['1103' => 'VIGUEUR', '1240' => 'VIGUEUR', '1382-9' => 'ABROGE'], 'Code du travail' => ['L1221-1' => 'VIGUEUR', 'L1234-5' => 'VIGUEUR', 'L1232-1' => 'VIGUEUR', 'L1232-6' => 'VIGUEUR', 'L1234-9' => 'VIGUEUR', 'L1235-1' => 'VIGUEUR', 'L1235-3' => 'VIGUEUR'], 'Code de procédure civile' => ['700' => 'VIGUEUR']];
    $titles = [
        'LODA_ETAT' => ['78-17' => ['LEGITEXT000000000078', 'Loi n° 78-17 du 6 janvier 1978 relative à l\'informatique, aux fichiers et aux libertés']],
        'JORF' => ['2016-1321' => ['JORFTEXT000000001321', 'LOI n° 2016-1321 du 7 octobre 2016 pour une République numérique (1)']],
        'JURI' => ['05-13.255' => ['JURITEXT000000005132', 'Cour de cassation, Assemblée plénière, du 6 octobre 2006, 05-13.255, Publié au bulletin'], '19-10.001' => ['JURITEXT000000019100', 'Cour de cassation, civile, Chambre civile 2, 4 juin 2020, 19-10.001, Inédit']],
        'CETAT' => ['393099' => ['CETATEXT000000393099', 'Conseil d\'État, Assemblée, 21/04/2021, 393099, Publié au recueil Lebon']],
        'CONSTIT' => ['71-44 DC' => ['CONSTEXT000000000071', 'Décision n° 71-44 DC du 16 juillet 1971'], '2010-1 QPC' => ['CONSTEXT000000002010', 'Décision n° 2010-1 QPC du 28 mai 2010']],
    ];
    if ($code !== '') {
        $status = $articles[$code][$crit['valeur']] ?? null;
        $hit = $status && ($status === 'VIGUEUR' || $in['fond'] === 'CODE_ETAT');
        $answer($hit ? [['titles' => [['id' => 'LEGITEXT000000000001', 'title' => $code]], 'sections' => [['extracts' => [['id' => 'LEGIARTI0000' . crc32($code . $crit['valeur']), 'num' => $crit['valeur'], 'legalStatus' => $status]]]]]] : [], 'totalResultNumber'); return;
    }
    $t = $titles[$in['fond']][$crit['valeur']] ?? null;
    $answer($t ? [['titles' => [['id' => $t[0], 'title' => $t[1]]]]] : [], 'totalResultNumber'); return;
}
if ($path === '/cassation/judilibre/v1.0/search' && ($q['operator'] ?? '') === 'exact') {
    $of = ['cc' => [['id' => 'dec-1', 'number' => '21-12.345', 'decision_date' => '2022-03-15'], ['id' => 'dec-4', 'number' => '21-14.490', 'decision_date' => '2022-05-11'], ['id' => 'dec-2', 'number' => '05-13.255', 'decision_date' => '2006-10-06']],
        'ca' => [['id' => 'dec-3', 'number' => '21/01234', 'decision_date' => '2023-01-12']], 'tj' => []];
    $answer(array_values(array_filter($of[$q['jurisdiction'] ?? 'cc'] ?? [], fn($d) => $d['number'] === $q['query'])), 'total'); return;
}

switch ($path) {
    case '/dila/legifrance/lf-engine-app/search':
        $in = json_decode($body, true);
        $term = $in['recherche']['champs'][0]['criteres'][0]['valeur'] ?? '';
        echo json_encode(['totalResultNumber' => 2, 'results' => [
            ['titles' => [['id' => 'LEGIARTI000006419288', 'title' => 'Article 1382 du Code civil']], 'nature' => 'CODE', 'date' => '2024-01-01'],
            ['titles' => [['id' => 'JORFTEXT000000001', 'title' => "Résultat pour $term"]], 'nature' => 'LOI', 'date' => '2023-05-02'],
        ]]); return;
    case '/dila/legifrance/lf-engine-app/consult/getArticle':
        echo json_encode(['article' => ['titre' => 'Article 1382', 'texte' => '<p>Tout fait quelconque de l&#039;homme&nbsp;<br/>qui cause un dommage&hellip;</p>']]); return;
    case '/cassation/judilibre/v1.0/search':
        echo json_encode(['total' => 1, 'results' => [
            ['id' => 'dec-1', 'number' => '21-12.345', 'jurisdiction' => 'cc', 'decision_date' => '2022-03-15', 'summary' => 'Responsabilité du fait des choses.'],
        ]]); return;
    case '/cassation/judilibre/v1.0/decision':
        if (($q['id'] ?? '') !== 'dec-1') { http_response_code(404); echo '{}'; return; }
        echo json_encode(['id' => 'dec-1', 'number' => '21-12.345', 'jurisdiction' => 'cc', 'decision_date' => '2022-03-15', 'text' => 'LA COUR DE CASSATION… (texte intégral).']); return;
}
http_response_code(404); echo '{"error":"not found"}';
