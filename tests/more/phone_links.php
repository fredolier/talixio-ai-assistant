<?php
declare(strict_types=1);
// The buttons that open an app on the phone (src/Channels/PhoneLinks.php): one address per kind, nothing that escapes it.
require_once __DIR__ . '/../helpers.php';
use Talixio\PhoneLinks;

$cases = [
    'a known app' => [['app', 'Spotify'], '[▶ Open Spotify](spotify:)'],
    'an Android package' => [['app', 'org.example.app'], 'intent://#Intent;package=org.example.app;S.browser_fallback_url=https%3A%2F%2Fplay.google.com'],
    'an app looked for in the store' => [['app', 'my bank'], 'https://play.google.com/store/search?q=my%20bank&c=apps'],
    'music' => [['music', 'Bach & sons'], '(spotify:search:Bach%20%26%20sons)'],
    'music, no title' => [['music', ''], '[▶ Open Spotify](spotify:)'],
    'music elsewhere' => [['music', 'Bach', '', 'Deezer'], 'deezer://www.deezer.com/search/Bach'],
    'music on YouTube' => [['music', 'Bach', '', 'YouTube'], 'https://music.youtube.com/search?q=Bach'],
    'a route' => [['navigate', '1 rue X, Paris'], 'destination=1%20rue%20X%2C%20Paris'],
    'a route with Waze' => [['navigate', 'Paris', '', 'waze'], 'https://waze.com/ul?q=Paris&navigate=yes'],
    'a call' => [['call', '+33 (0)1.02'], '(tel:+330102)'],
    'a text message' => [['sms', '06 12', 'on my way'], '(sms:0612?body=on%20my%20way)'],
    'WhatsApp' => [['whatsapp', '+33 6 12', 'hi'], '(https://wa.me/33612?text=hi)'],
    'an email' => [['email', 'a@b.example', 'a?b&c'], '(mailto:a@b.example?body=a%3Fb%26c)'],
    'a video' => [['video', 'cats'], 'results?search_query=cats'],
    'a page' => [['web', 'https://a.example/x (1)'], '[▶ Open a.example](https://a.example/x%20%281%29)'],
];
foreach ($cases as $name => [$args, $want]) check("phone links: $name", str_contains($got = PhoneLinks::make(...$args), $want), $got);
check('phone links: a label cannot close the button', substr_count(PhoneLinks::make('video', 'x](javascript:alert(1))['), '](') === 1);
foreach (['a web address that is a script' => ['web', 'javascript:alert(1)'], 'no target' => ['call', ' '], 'an unknown kind' => ['fly', 'Paris']] as $name => $args) {
    $refused = false; try { PhoneLinks::make(...$args); } catch (\InvalidArgumentException) { $refused = true; }
    check("phone links: refused, $name", $refused);
}
