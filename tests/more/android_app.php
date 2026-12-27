<?php
declare(strict_types=1);
// Talia for Android (android/): what the app and the assistant must agree on, read on both sides. Its own screens since
// 1.266.0; how it behaves is tested in Kotlin (android/core/src/test, android/app/src/test), run by the CI job « android app ».
require_once __DIR__ . '/../helpers.php';

use Talixio\{ApkSigner, AppScript, Fleet};

$root = dirname(__DIR__, 2);
$read = fn(string $f): string => (string)@file_get_contents("$root/$f");
$app = fn(string $f): string => $read("android/app/src/main/java/com/talixio/talia/$f.kt");
$shared = fn(string $f): string => $read("android/screens/com/talixio/talia/$f.kt"); // the PC's too (desktop/)
$core = fn(string $f): string => $read("android/core/src/main/kotlin/com/talixio/talia/core/$f.kt");
$main = $app('MainActivity');
$gradle = $read('android/app/build.gradle.kts');
$manifest = $read('android/app/src/main/AndroidManifest.xml');
check('android: the app is there', $main !== '' && $gradle !== '' && $manifest !== '');

// the app's own screens: no page of the assistant inside, so no page can reach the phone
$all = '';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/android", FilesystemIterator::SKIP_DOTS)) as $f)
    if ($f->getExtension() === 'kt' && preg_match('#/src/main/|/android/screens/#', $f->getPathname())) $all .= file_get_contents($f->getPathname());
check('android: no web page inside the app, no bridge offered to one', !str_contains($all, 'WebView(') && !str_contains($all, 'JavascriptInterface'));

// the session goes to the assistant's address only, over https
$api = $core('AssistantApi');
check('android: https only, and no redirect followed with the session', str_contains($manifest, 'android:usesCleartextTraffic="false"') && str_contains($core('AssistantAddress'), '!= "https"')
    && str_contains($api, 'instanceFollowRedirects = false') && substr_count($api, '"Cookie"') === 1);
check('android: the session is never backed up', str_contains($manifest, 'android:allowBackup="false"'));

// every address the app asks is one the assistant answers
$web = '';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/src", FilesystemIterator::SKIP_DOTS)) as $f) if ($f->getExtension() === 'php') $web .= file_get_contents($f->getPathname());
preg_match_all('#"(api/[a-z/]+[a-z])[/"]#', $api, $asked);
$unknown = array_filter(array_unique($asked[1]), fn($p) => !str_contains($web, "/$p"));
check('android: every address the app asks is known to the assistant', count($asked[1]) >= 10 && !$unknown, implode(', ', $unknown));

// the pairing: the code on the assistant's screen, the link on its page
$js = AppScript::source();
check('android: the page\'s « on this phone » link is the one the app takes', str_contains($manifest, 'android:scheme="talia" android:host="pair"') && str_contains($js, 'intent://pair#Intent;scheme=talia;package=com.talixio.talia;')
    && str_contains($js, "extra('address',") && str_contains($js, "extra('code',") && str_contains($main, 'getStringExtra("address")') && str_contains($main, 'getStringExtra("code")'));
check('android: a link never connects by itself, the person is asked first', str_contains($main, 'Intent.ACTION_VIEW -> talia.invited(') && preg_match('/fun invited\(.*?\n    }/s', $shared('Talk'), $m) && str_contains($m[0], 'Screen.CONFIRM') && !str_contains($m[0], 'pair('));
check('android: the QR code\'s mark is the same on both sides', str_contains($js, '#pair=') && str_contains($core('Pairing'), '#pair='));

// 1.265.0: a wrong address kept the app on the server's root page, with no way back but to uninstall it
$ad = $core('AssistantAddress');
check('android: what the app looks for is what the assistant says, and the server\'s root page does not', str_contains($ad, 'MARK = "talixio"') && str_contains($ad, 'MANIFEST = "/manifest.json"')
    && isset(json_decode($read('web/public/manifest.json'), true)['talixio']) && json_decode(Fleet::portal(), true) === null);
check('android: the address the server writes is read by the app', ApkSigner::ADDRESS === 'assets/assistant.txt' && str_contains($app('Session'), 'WRITTEN = "assistant.txt"'));
check('android: the address can be changed from the icon and from the settings', str_contains($read('android/app/src/main/res/xml/shortcuts.xml'), 'com.talixio.talia.ADDRESS') && str_contains($main, 'ADDRESS -> talia.go(Screen.ADDRESS)')
    && str_contains($app('ui/Settings'), 'm.go(Screen.SCAN)') && str_contains($app('ui/Welcome'), 'm.go(Screen.ADDRESS)'));

// 1.124.0: the permanent notification opens Talia listening, an immutable intent
$notices = $app('Notices');
check('android: the permanent notification opens Talia listening, an immutable intent', str_contains($notices, 'setOngoing(true)') && str_contains($notices, 'PendingIntent.FLAG_IMMUTABLE')
    && str_contains($notices, 'val open = open(c, MainActivity.SPEAK)') && !str_contains($all, 'FLAG_MUTABLE'));

// 1.164.0 (J6-1), 1.295.0: every service is out of reach of the other apps, or kept for Android itself by its own permission.
// The wake word's hears only, and starts by the person's switch (or again at launch once they turned it on), shown by its
// notification with a way to stop it
$svc = $app('WakeService');
preg_match_all('/<service\b[^>]*>/', $manifest, $found);
$services = [];
foreach ($found[0] as $tag) if (preg_match('/android:name="\.(\w+)"/', $tag, $n)) $services[$n[1]] = $tag;
$held = fn(string $tag) => str_contains($tag, 'android:exported="false"') || str_contains($tag, 'android:permission="android.permission.BIND_QUICK_SETTINGS_TILE"');
check('android: its services are the wake word, the meeting, the look at what waits and the tile, none open to other apps',
    count($found[0]) === 4 && !array_diff(['WakeService', 'MeetingService', 'Watch', 'SpeakTile'], array_keys($services)) && count(array_filter($services, $held)) === 4);
check('android: the wake word only uses the microphone', str_contains($services['WakeService'] ?? '', 'android:foregroundServiceType="microphone"'));
// 1.296.0: a model is published only when it holds the bar, French speech counted; learnt from voices that may be used in what is sold
$train = $read('.github/workflows/talia-wakeword.yml');
check('talia wake: below 80 % caught or over one false wake an hour, French readers included, nothing is published',
    str_contains($train, 'if not (caught >= 0.8 and r["false_wakes_per_hour"] <= 1.0 and r["false_wakes_per_hour_french"] <= 1.0):') && strpos($train, 'sys.exit("Below the bar') < strpos($train, 'gh release upload'));
[$fetches, $writes] = explode("\n  publish:\n", $train) + ['', ''];
check('talia wake: what runs fetched code can only read; the job that can write runs none of it, nor the repository\'s',
    substr_count($train, 'contents: write') === 1 && str_contains($writes, 'contents: write') && !str_contains($fetches, 'GH_TOKEN')
    && !preg_match('/pip |venv|checkout@|tools\//', $writes));
check('talia wake: a trial on fewer clips is never published, it could hold the bar by chance', str_contains($writes, "(github.event_name == 'push' || (inputs.publish && inputs.scale == '1'))"));
check('talia wake: what is fetched is pinned', str_contains($train, '--only-binary=:all: --require-hashes -r tools/wakeword/requirements.txt')
    && !preg_match('/^(?!#)(?!\S+==\S+ --hash=sha256:[0-9a-f]{64}$).+$/m', $read('tools/wakeword/requirements.txt'))
    && !str_contains($read('tools/wakeword/fetch_speech.py') . $read('tools/wakeword/fetch_negatives.py'), 'resolve/main'));
preg_match('/^THRESHOLDS = \(([^)]+)\)/m', $read('tools/wakeword/train.py'), $m);
$kept = new ReflectionMethod(Talixio\TaliaWake::class, 'threshold');
check('talia wake: the server keeps every threshold the training can choose', $m && array_filter(array_map('floatval', explode(',', $m[1])), fn(float $t) => $kept->invoke(null, $t) !== $t) === []);
check('talia wake: neither the voice under AGPL nor those that ramble', !preg_match('/fr_FR-(tom|gilles|mls)/', $train));
preg_match_all('/<receiver\b[^>]*>/', $manifest, $receivers);
check('android: the widget is the only receiver, not exported', count($receivers[0]) === 1 && str_contains($receivers[0][0], 'android:name=".Widget"') && str_contains($receivers[0][0], 'android:exported="false"'));
// over the lock screen, one rule: whatever the screen, only the light
check('android: a locked phone shows only the light, whatever the screen', str_contains($main, 'if (talia.covered) Covered(talia) else when (talia.screen)') && !preg_match('/m\.(shown|heard|held|hint|todo|goals|summary)\b/', $app('ui/Covered')));
// a meeting: recorded from one place, the touch that says the room knows; never by itself after Android stopped the app
$meeting = $app('MeetingService');
check('android: a meeting is recorded only by the touch that says the room was told', substr_count($all, 'MeetingService.record(') === 1 && substr_count($all, '::recordMeeting') === 1 && !str_contains($all, '.recordMeeting()')
    && str_contains($meeting, 'null -> if (!active) { if (left(this) && !elsewhere(this)) begin(record = false) else stopSelf() }'));
check('android: a meeting shows its notice the whole time, with a way to end it', str_contains($meeting, 'startForeground(') && str_contains($meeting, 'R.string.meeting_end'));
check('android: the wake word starts from the person\'s switch only, in the foreground with a notice to stop it', substr_count($all, 'WakeService.start(') === 2 && str_contains($main, 'talia.session.wake && !WakeService.running') && str_contains($app('Session'), 'Choice("wake", false)')
    && str_contains($svc, 'startForeground(') && str_contains($svc, 'R.string.wake_stop'));
check('android: what the wake word hears is neither recorded nor sent', !str_contains($svc, 'FileOutputStream') && !preg_match('/\bPOST\b|\.hear\(|\.chat\(/', $svc . $shared('WakeModels')) && preg_match_all('/\bapi\.(\w+)\(/', $svc . $shared('WakeModels'), $calls) && !array_diff($calls[1], ['wakeModels', 'wakeModel']));

// Talia looks the same on the phone and in the assistant: its colours are the dark theme's
preg_match('/^:root\[data-theme=dark\]\{\s*color-scheme:dark;(.*?)\n\}/ms', $read('web/public/app.css'), $dark);
preg_match_all('/<color name="(\w+)">(#[0-9a-f]{6})</', $read('android/app/src/main/res/values/colors.xml'), $colors, PREG_SET_ORDER);
$off = array_filter($colors, fn($c) => !str_contains($dark[1] ?? '', '--' . str_replace('_', '-', $c[1]) . ':' . $c[2] . ';'));
check('android: its colours are those of the assistant\'s dark theme', count($colors) >= 10 && !$off, implode(', ', array_column($off, 1)));

foreach (['values', 'values-fr'] as $l) {
    preg_match_all('/<string name="(\w+)"[^>]*>(.*?)<\/string>/s', $read("android/app/src/main/res/$l/strings.xml"), $found);
    $texts[$l] = array_combine($found[1], $found[2]);
}
check('android: every text of the app is in both languages', $texts['values'] && array_keys($texts['values']) === array_keys($texts['values-fr']), implode(', ', array_keys(array_diff_key($texts['values'], $texts['values-fr']))));
$holes = fn(string $s): array => preg_match_all('/%\d\$[sd]/', $s, $h) ? (sort($h[0]) ? $h[0] : []) : [];
check('android: a translation has the same blanks to fill', !array_filter(array_keys($texts['values']), fn($k) => $holes($texts['values'][$k]) !== $holes($texts['values-fr'][$k] ?? '')));

check('android: its version is the assistant\'s VERSION', str_contains($gradle, 'rootProject.file("../VERSION")'));
$keys = [];
foreach (['jks', 'keystore'] as $e) foreach (['', 'app/', 'core/'] as $d) $keys = array_merge($keys, glob("$root/android/$d*.$e") ?: []);
check('android: no signing key in the repository (the owner signs in CI)', !$keys && !preg_match('/storePassword\s*=\s*"/', $gradle), implode(', ', $keys));

// 1.297.0: a package fetched by a build cannot replace what is published: the build can only read, and the job that can write runs none of it
foreach (glob("$root/.github/workflows/*.yml") ?: [] as $f) {
    $jobs = preg_split('/^  (?=[\w-]+:$)/m', explode("\njobs:\n", (string)file_get_contents($f))[1] ?? '');
    $top = explode("\njobs:\n", (string)file_get_contents($f))[0];
    $loose = array_filter($jobs, fn($j) => str_contains($j, 'contents: write') && preg_match('/checkout@|setup-\w+@|\bpip |\bgradle |\bnpm |\bcomposer |secrets\./', $j));
    check('ci: ' . basename($f) . ' builds without the right to write, and publishes without building', !str_contains($top, 'contents: write') && !preg_match('/^\s*permissions:\s*write-all/m', (string)file_get_contents($f)) && str_contains($top, "\npermissions:") && !$loose);
}

// 1.131.0: a test build before the owner's key exists, beside the signed app; the workflow falls back to it, never a key in the repository
$wf = $read('.github/workflows/android-release.yml');
check('android: the test build has its own id and version, so it installs beside the signed app', str_contains($gradle, 'applicationIdSuffix = ".test"') && str_contains($gradle, 'versionNameSuffix = "-test"'));
check('android: without the secrets, the release workflow makes a test pre-release, never a signed one', str_contains($wf, 'assembleDebug') && str_contains($wf, '--prerelease') && str_contains($wf, 'talia-$v-test')
    && !preg_match('/-----BEGIN|keystore.*=\s*[A-Za-z0-9+\/]{40,}/', $wf));
check('android: the owner\'s key is never where fetched code runs', preg_match_all('/secrets\.TALIA_/', $wf) === 4
    && !preg_grep('/gradle --|checkout@/', array_filter(preg_split('/^  (?=\w+:$)/m', $wf) ?: [], fn($j) => str_contains($j, 'secrets.TALIA_'))));
check('android: the CI runs the app\'s own tests', str_contains($read('.github/workflows/tests.yml'), ':core:test :app:testDebugUnitTest'));
