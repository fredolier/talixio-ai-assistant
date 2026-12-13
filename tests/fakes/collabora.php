<?php
// 1.96.0: a stand-in for Collabora Online, for the tests (php -S, this file as the router). It does what Collabora does
// with a host: its discovery (the addresses by extension), and the page the browser's form posts to, which calls the
// host back over WOPI from the server side (CheckFileInfo, GetFile; Save: Lock, PutFile, Unlock), as Collabora does.
$p = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$host = (string)($_SERVER['HTTP_HOST'] ?? '127.0.0.1');
$wopi = function (string $method, string $url, array $headers = [], ?string $body = null): array {
    $ch = curl_init($url); $h = [];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 20,
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$h) { if (str_contains($l, ':')) { [$k, $v] = explode(':', $l, 2); $h[strtolower(trim($k))] = trim($v); } return strlen($l); }]
        + ($body !== null ? [CURLOPT_POSTFIELDS => $body] : []));
    $out = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$code, $out, $h];
};
if ($p === '/hosting/discovery') {
    header('Content-Type: text/xml');
    $u = "http://$host/browser/f4ke/cool.html?";
    echo "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<wopi-discovery><net-zone name=\"external-http\">"
        . "<app name=\"writer\"><action default=\"true\" ext=\"docx\" name=\"edit\" urlsrc=\"$u&lt;ui=UI_LLCC&amp;&gt;\"/><action ext=\"odt\" name=\"edit\" urlsrc=\"$u\"/></app>"
        . "<app name=\"calc\"><action ext=\"xlsx\" name=\"edit\" urlsrc=\"$u\"/></app>"
        . "<app name=\"application/pdf\"><action ext=\"pdf\" name=\"view\" urlsrc=\"$u\"/></app>"
        . "<app name=\"evil\"><action ext=\"../x\" name=\"edit\" urlsrc=\"$u\"/><action ext=\"rtf\" name=\"edit\" urlsrc=\"javascript:alert(1)\"/></app>"
        . "</net-zone></wopi-discovery>";
    return;
}
if ($p === '/browser/f4ke/cool.html') {
    $src = (string)($_GET['WOPISrc'] ?? ''); $tok = (string)($_POST['access_token'] ?? '');
    [$c1, $info] = $wopi('GET', $src . '?access_token=' . rawurlencode($tok));
    [$c2, $bytes] = $wopi('GET', $src . '/contents?access_token=' . rawurlencode($tok));
    $i = json_decode($info, true) ?: [];
    header('Content-Type: text/html; charset=utf-8');
    $e = fn($s) => htmlspecialchars((string)$s);
    echo "<!doctype html><title>Fake Collabora</title><h1 id=\"name\">{$e($i['BaseFileName'] ?? "error $c1")}</h1>"
        . "<p id=\"info\">info {$c1}, content {$c2}, " . strlen($bytes) . " bytes, write " . (!empty($i['UserCanWrite']) ? 'yes' : 'no') . ", lang {$e($_GET['lang'] ?? '')}</p>"
        . "<form method=\"post\" action=\"/save\"><input type=\"hidden\" name=\"src\" value=\"{$e($src)}\"><input type=\"hidden\" name=\"t\" value=\"{$e($tok)}\">"
        . "<input type=\"hidden\" name=\"ts\" value=\"{$e($i['LastModifiedTime'] ?? '')}\"><button id=\"save\">Save</button></form>"
        // 1.107.0: as Collabora, it talks to the page named by PostMessageOrigin only (no name, no message), says when the
        // document has unsaved changes once the page said it listens (Host_PostmessageReady)
        . "<button id=\"type\" type=\"button\">Type</button><button id=\"clean\" type=\"button\">Saved</button><script>const to=" . json_encode((string)($i['PostMessageOrigin'] ?? '')) . ";"
        . "const say=m=>{if(to)parent.postMessage(JSON.stringify(m),to)};"
        . "addEventListener('message',e=>{try{if(JSON.parse(e.data).MessageId==='Host_PostmessageReady')document.body.dataset.ready='1'}catch{}});"
        . "const mod=v=>say({MessageId:'Doc_ModifiedStatus',Values:{Modified:v}});document.getElementById('type').onclick=()=>mod(true);document.getElementById('clean').onclick=()=>mod(false);"
        . "say({MessageId:'App_LoadingStatus',Values:{Status:'Frame_Ready'}});say({MessageId:'App_LoadingStatus',Values:{Status:'Document_Loaded'}})</script>";
    return;
}
if ($p === '/save') { // what Collabora does on save: lock, put the new content (with the time it started from), unlock
    $src = (string)($_POST['src'] ?? ''); $q = '?access_token=' . rawurlencode((string)($_POST['t'] ?? ''));
    [$l] = $wopi('POST', $src . $q, ['X-WOPI-Override: LOCK', 'X-WOPI-Lock: fake-lock-1']);
    [, $old] = $wopi('GET', $src . '/contents' . $q);
    [$pc, $pb] = $wopi('POST', $src . '/contents' . $q, ['X-WOPI-Override: PUT', 'X-WOPI-Lock: fake-lock-1', 'X-COOL-WOPI-Timestamp: ' . ($_POST['ts'] ?? ''), 'Content-Type: application/octet-stream'], $old . "\nsaved by the fake");
    [$u] = $wopi('POST', $src . $q, ['X-WOPI-Override: UNLOCK', 'X-WOPI-Lock: fake-lock-1']);
    header('Content-Type: text/html; charset=utf-8');
    echo "<!doctype html><title>Saved</title><p id=\"result\">lock $l put $pc unlock $u " . htmlspecialchars($pb) . "</p>";
    return;
}
http_response_code(404);
