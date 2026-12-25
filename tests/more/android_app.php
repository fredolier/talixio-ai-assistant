<?php
declare(strict_types=1);
// 1.123.0 (Talia, J6a): the Android app (android/) and the page it shows agree. The bridge's names are the same on both
// sides; the app shows only the assistant's own address (any other link opens in the browser, so no other site gets the
// bridge or the microphone); its version is the assistant's VERSION; no signing key in the repository.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$kt = (string)@file_get_contents("$root/android/app/src/main/java/com/talixio/talia/MainActivity.kt");
$js = Talixio\AppScript::source();
$gradle = (string)@file_get_contents("$root/android/app/build.gradle.kts");
$manifest = (string)@file_get_contents("$root/android/app/src/main/AndroidManifest.xml");
check('android: the app is there', $kt !== '' && $gradle !== '' && $manifest !== '');
foreach (['ready', 'speak', 'stop'] as $f)
    check("android: the bridge's $f() is offered by the app and used by the page", str_contains($kt, "@JavascriptInterface fun $f(") && (str_contains($js, "TaliaNative.$f(") || str_contains($js, "TaliaNative?.$f?.(")));
check('android: the page is told when the voice ends, under the name the app calls', str_contains($kt, 'taliaSpokenNative(') && str_contains($js, 'window.taliaSpokenNative ='));
check('android: the shortcut and the headset button call a global taliaToggle', str_contains($kt, 'taliaToggle()') && preg_match('/^async function taliaToggle\(/m', $js));
check('android: only the assistant\'s own https address inside; the microphone for it only', str_contains($kt, 'shouldOverrideUrlLoading') && str_contains($kt, 'u.scheme == "https"')
    && str_contains($kt, '!sameOrigin(request.origin)') && str_contains($manifest, 'android:usesCleartextTraffic="false"'));
check('android: its version is the assistant\'s VERSION', str_contains($gradle, 'rootProject.file("../VERSION")'));
$keys = array_merge(glob("$root/android/**/*.jks") ?: [], glob("$root/android/*.jks") ?: [], glob("$root/android/*.keystore") ?: [], glob("$root/android/app/*.keystore") ?: [], glob("$root/android/app/*.jks") ?: []);
check('android: no signing key in the repository (the owner signs in CI)', !$keys && !preg_match('/storePassword\s*=\s*"/', $gradle), implode(', ', $keys));
check('android: the permanent notification opens Talia listening, an immutable intent (1.124.0)', str_contains($kt, 'setOngoing(true)')
    && str_contains($kt, 'PendingIntent.FLAG_IMMUTABLE') && str_contains($kt, 'setAction(SPEAK)'));
// 1.164.0 (J6-1): one service only, the wake word's: not reachable by other apps, a microphone service, started only by
// the user's switch (or again at launch once they turned it on), shown by its notification with a way to stop it
$svc = (string)@file_get_contents("$root/android/app/src/main/java/com/talixio/talia/WakeService.kt");
preg_match_all('/<service\b[^>]*>/', $manifest, $services);
check('android: the only service is the wake word\'s, not exported, of the microphone type', count($services[0]) === 1 && str_contains($services[0][0], 'android:name=".WakeService"')
    && str_contains($services[0][0], 'android:exported="false"') && str_contains($services[0][0], 'android:foregroundServiceType="microphone"'));
check('android: the wake word starts from the user\'s switch only, in the foreground with a notice to stop it', substr_count($kt, 'WakeService.start(') === 2 && str_contains($kt, 'getBoolean("wake", false)')
    && str_contains($svc, 'startForeground(') && str_contains($svc, 'R.string.wake_stop') && !str_contains($svc, 'FileOutputStream') && !preg_match('/\bPOST\b|setDoOutput/', $svc));
foreach (['wakeSupported', 'wakeIsOn', 'wake', 'wakeIdle'] as $f)
    check("android: the bridge's $f() is offered by the app and used by the page", str_contains($kt, "@JavascriptInterface fun $f(") && preg_match('/\\b' . $f . '(\\?\\.)?\\(/', $js));

// 1.258.0: a WebView downloads nothing by itself: Talia's update and the documents go through Android's download manager,
// and the session's cookie is only ever sent to the assistant's own address
$dl = (string)strstr($kt, 'private fun download(');
check('android: the app downloads files, from the assistant only', str_contains($kt, 'web.setDownloadListener') && str_contains($dl, 'DownloadManager.Request(')
    && strpos($dl, 'if (!sameOrigin(u)) return') < strpos($dl, '"Cookie"'));

// 1.265.0: a wrong address kept the app on the server's root page, with no way back but to uninstall it
$ad = (string)@file_get_contents("$root/android/app/src/main/java/com/talixio/talia/AssistantAddress.kt");
$sc = (string)@file_get_contents("$root/android/app/src/main/res/xml/shortcuts.xml");
check('android: a typed address is kept only once an assistant answered there', substr_count($kt, 'keep(') === 3 && str_contains($kt, 'State.ASSISTANT -> { d.dismiss(); keep(found.address); open() }'));
check('android: what the app looks for is what the assistant says, and the server\'s root page does not', str_contains($ad, 'MARK = "talixio"') && str_contains($ad, 'MANIFEST = "/manifest.json"')
    && isset(json_decode((string)file_get_contents("$root/web/public/manifest.json"), true)['talixio']) && json_decode(Talixio\Fleet::portal(), true) === null);
check('android: a page that is no assistant\'s is recognised', str_contains($kt, "getElementById('talia-orb')") && str_contains((string)file_get_contents("$root/web/public/app.html"), 'id="talia-orb"') && !str_contains(Talixio\Fleet::portal(), 'talia-orb'));
check('android: the address the server writes is read by the app', Talixio\ApkSigner::ADDRESS === 'assets/assistant.txt' && str_contains($ad, 'WRITTEN = "assistant.txt"'));
check('android: the address can be changed from the page, the icon, and when nothing answers', str_contains($kt, '@JavascriptInterface fun changeAddress(') && str_contains($js, 'TaliaNative.changeAddress(')
    && str_contains($sc, 'com.talixio.talia.ADDRESS') && str_contains($kt, 'ADDRESS = "com.talixio.talia.ADDRESS"') && substr_count($kt, 'unreachable()') === 3 && str_contains($kt, 'R.string.server_change'));
foreach (['values', 'values-fr'] as $l) preg_match_all('/<string name="(\w+)"/', (string)file_get_contents("$root/android/app/src/main/res/$l/strings.xml"), $names[$l]);
check('android: every text of the app is in both languages', $names['values'][1] === $names['values-fr'][1], implode(', ', array_diff($names['values'][1], $names['values-fr'][1])));

// 1.131.0: a test build before the owner's key exists, beside the signed app; the workflow falls back to it, never a key in the repository
$wf = (string)@file_get_contents("$root/.github/workflows/android-release.yml");
check('android: the test build has its own id and version, so it installs beside the signed app', str_contains($gradle, 'applicationIdSuffix = ".test"') && str_contains($gradle, 'versionNameSuffix = "-test"'));
check('android: without the secrets, the release workflow makes a test pre-release, never a signed one', str_contains($wf, 'assembleDebug') && str_contains($wf, '--prerelease') && str_contains($wf, 'talia-$v-test')
    && !preg_match('/-----BEGIN|keystore.*=\s*[A-Za-z0-9+\/]{40,}/', $wf));
