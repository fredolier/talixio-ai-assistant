<?php
declare(strict_types=1);
namespace Talixio;

/** JSON API for the web app. Single user, password login, session cookie. */
final class Web
{
    public function __construct(private App $app) {}

    public function handle(string $method, string $path): void
    {
        // 1.72.6: a multipart form (an upload) over post_max_size is refused with what happened. PHP leaves such a body unparsed, and
        // it was then read whole as JSON: a 500 after a 512 MB allocation, per request, with no sign-in needed. JSON bodies
        // have their own limit (jsonBody), and the routes that stream a body to disk theirs. FrankenPHP's Caddy refuses
        // anything over 510 MB before PHP runs (request_body max_size).
        if ($method === 'POST' && preg_match('#^multipart/form-data#i', (string)($_SERVER['CONTENT_TYPE'] ?? ''))
            && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > self::iniBytes((string)ini_get('post_max_size'))) $this->fail(413, 'File too large.');
        if (Trade::refused($method, $path)) $this->fail(403, I18n::t($this->app, 'This feature is not part of your assistant.')); // 1.246.0: before any route, those without a session included
        if ($path === '/sw.js') { $this->serviceWorker(); return; }
        if (Commons::serves()) { (new CommonsApi($this->app, $this))->handle($method, $path); return; } // 1.259.0: a firm's common library: its people's assistants, and nothing else of this application
        if ($method === 'PROPFIND' && $path === '/') { http_response_code(207); header('Content-Type: application/xml; charset=utf-8'); echo str_replace('<d:href>/</d:href>', '<d:href>' . htmlspecialchars(Config::basePath() . '/', ENT_XML1) . '</d:href>', Fleet::DAV_ROOT); return; } // Windows looks at the folder above /dav/ too
        if ($method === 'OPTIONS' && $path === '/') { header('DAV: 1, 2'); header('MS-Author-Via: DAV'); header('Allow: OPTIONS, GET, HEAD, POST'); header('Content-Length: 0'); return; } // Windows asks the root before /dav/
        if ($path === '/dav' || str_starts_with($path, '/dav/')) { (new Dav($this->app))->handle($method, substr($path, 4)); return; } // the library as a network drive: its own password, no session
        if ($path === '/share' && $method === 'POST') { $this->shareInbox(); return; }
        if (preg_match('#^/cal/tasks-([0-9a-f]{40})\.ics$#', $path, $cm) && $method === 'GET') { $this->tasksIcs($cm[1]); return; } // calendar apps have no session
        if (preg_match('#^/s/([A-Za-z0-9_-]{20,64})(?:/(view|download|thumb|zip)(?:/(\d+))?)?/?$#', $path, $sm)) { $this->sharePage($sm[1], $sm[2] ?? '', (int)($sm[3] ?? 0), $method); return; } // links for people outside
        if ($path === '/guest' || str_starts_with($path, '/guest/')) { (new GuestPages($this->app, $this))->handle($method, $path); return; } // people invited to folders: their own account and session
        if (str_starts_with($path, Welcome::PATH)) { (new Welcome($this->app))->handle($this, $method, substr($path, strlen(Welcome::PATH))); return; } // the access link the server sent: no session yet
        if (str_starts_with($path, '/wopi/files/')) { $this->wopi($method, substr($path, strlen('/wopi/files'))); return; } // 1.96.0: Collabora calling back, its token instead of a session
        if ($path === '/sso' && $method === 'GET') { $this->ssoEnter((string)($_GET['t'] ?? '')); return; } // opened from the person's other assistant
        if ($path === '/manifest.json') { (new AppManifest($this->app))->send(); return; }
        if (preg_match('#^/theme/icon/(\d+)(/maskable)?$#D', $path, $im)) { (new AppManifest($this->app))->sendIcon((int)$im[1], isset($im[2])); return; }
        if ($path === '/theme/logo') { $this->app->theme()->send(); return; } // 1.247.0: the customer's logo, on the sign-in page too
        if ($path === '/' || !str_starts_with($path, '/api/')) {
            header('Cache-Control: no-cache');
            header('Content-Type: text/html; charset=utf-8');
            // previews of documents run in sandboxed srcdoc frames that inherit this policy: no inline scripts but the viewer's selection one (its hash), web pictures and styles allowed
            $connect = Links::origins() ? "; connect-src 'self' " . implode(' ', Links::origins()) : ''; // a space moved to another assistant goes there from this page
            $office = $this->app->collabora()->origin(); $office = $office !== '' ? " $office" : ''; // 1.96.0: Collabora's frame and the form that opens it
            $nonce = base64_encode(random_bytes(18)); // 1.124.1: app.js carries it (the browser hides it from the page) and gives it to an agent's page in the viewer
            header("Content-Security-Policy: default-src 'self'$connect; script-src 'self' " . Preview::selectionHash() . " 'nonce-$nonce'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline' https:; font-src 'self' data: https:; object-src 'none'; base-uri 'self'; form-action 'self'$office; frame-src 'self'$office; frame-ancestors 'self'");
            header('X-Frame-Options: SAMEORIGIN'); // no other site can frame the app and trick a click (older browsers read this one)
            $html = (string)file_get_contents(dirname(__DIR__, 2) . '/web/public/app.html');
            // data-session: whether this browser holds a session at all, so the page shows the sign-in without a refused request first (audit U14)
            $html = str_replace('<html lang="en">', '<html lang="en" data-lang="' . htmlspecialchars($this->app->cfg->lang) . '" data-session="' . (isset($_COOKIE[self::cookie('talixio')]) ? '1' : '0') . '"' . $this->app->theme()->attributes() . '>', $html); // the interface language (i18n.js); the look (Theme)
            $html = (new AppManifest($this->app))->links($html);
            if ($this->app->theme()->own()) $html = str_replace(['<title>Talixio</title>', '<h1>Talixio</h1>'], ['<title>' . $this->app->theme()->shownName() . '</title>', '<h1 class="no-i18n">' . $this->app->theme()->shownName() . '</h1>'], $html);
            if ($this->app->cfg->lang === 'auto') I18n::remember($this->app, (string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
            // the scripts' address carries the version (v/<version>/app.js, served by router.php, kept by the browser): a page always gets the
            // scripts of its own version, never older ones from an installed app's cache, even an older service worker's
            $html = preg_replace('/(<script src="|<link rel="stylesheet" href=")((?:i18n\/)?[a-z0-9]+\.(?:js|css))"/', '$1v/' . self::assetVersion() . '/$2"', $html);
            $html = str_replace('<script src="v/' . self::assetVersion() . '/app.js"', '<script nonce="' . $nonce . '" src="v/' . self::assetVersion() . '/app.js"', $html);
            echo preg_replace('/<head>/', '<head><base href="' . htmlspecialchars(Config::basePath() . '/') . '">', $html, 1); // every address in the app is relative to it
            return;
        }
        if ($path === '/api/transfer/export' && $method === 'GET') { // the new server pulls a copy: no session, the transfer code instead
            (new Transfer($this->app))->export((string)preg_replace('/^Bearer\s+/i', '', (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '')), !empty($_GET['final']), (string)($_GET['to'] ?? ''));
            return;
        }
        if ($path === '/api/spaces/receive') { $this->receiveSpace($method); return; }
        if ($path === '/api/apps/receive') { $this->receiveApp($method); return; } // an app sent from the person's other assistant: its ticket, no session here // a space moved from another assistant: its ticket, no session here
        if ($path === '/api/google/callback' && $method === 'GET') { $this->googleCallback(); return; } // Google's redirect carries no session cookie (SameSite)
        if ($path === '/api/microsoft/callback' && $method === 'GET') { $this->microsoftCallback(); return; }
        if ($path === '/api/spotify/callback' && $method === 'GET') { $this->spotifyCallback(); return; }
        if ($path === '/api/mcp/oauth/callback' && $method === 'GET') { $this->mcpOAuthCallback(); return; }
        if (preg_match('#^/api/watch/([A-Za-z0-9]{1,64})$#', $path, $wm)) { $this->watchHook($wm[1], $method); return; } // 1.135.0 (J3-8): a watcher's webhook, signed with its secret, no session
        if ($path === '/api/infra/alert') { // D-6: the talixio-monit collector's signed alert, no session here
            $body = $method === 'POST' ? (string)file_get_contents('php://input', false, null, 0, 65536) : '';
            [$code, $msg] = $method === 'POST' ? (new InfraTools($this->app->tools, $this->app))->receiveAlert($body, (string)($_SERVER['HTTP_X_TALIXIO_SIGNATURE'] ?? '')) : [405, 'POST only'];
            $this->json($code === 200 ? ['ok' => true] : ['error' => $msg], $code);
            return;
        }
        if ($path === '/api/team/library') { // 1.170.0: my agent team reads the library with its own token, no session here
            [$code, $r] = $method === 'GET' ? $this->app->teamLibrary()->serve($_GET, (string)preg_replace('/^Bearer\s+/i', '', (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ''))) : [405, ['error' => 'GET only']];
            $this->json($r, $code);
            return;
        }
        if ($path === '/api/agents/install' && $method === 'GET') { $this->agentInstall(); return; } // 1.48.0: curl … | sh with a one-time code, no session
        if (in_array($path, ['/api/agents/hook', '/api/agents/wait', '/api/agents/next', '/api/agents/job', '/api/agents/file', '/api/agents/check', '/api/agents/usage', '/api/agents/gesture'], true)) { $this->agentHook($path, $method); return; } // a coding agent's hook script: the agents token, no session here
        if (str_starts_with($path, '/api/federation/') && in_array($path, ['/api/federation/pair', '/api/federation/push', '/api/federation/pull', '/api/federation/bye', '/api/federation/ask', '/api/federation/queries'], true)) { $this->federationPublic($path, $method); return; } // another person's assistant: its own secret, no session here
        ob_start(); // anything printed by accident is dropped, not mixed into the JSON
        // 1.68.3: a session only with its cookie, or to sign in: an anonymous request leaves no session file
        if (isset($_COOKIE[self::cookie('talixio')]) || in_array($path, ['/api/login', '/api/pair', '/api/passkey/options', '/api/passkey/login'], true)) $this->startSession();
        try {
            if ($method === 'POST' && ($_SERVER['HTTP_X_TALIXIO'] ?? '') !== '1') $this->fail(403, 'missing request header');
            // 1.99.2: the session cookie is Lax (the app opened from a phone's home screen carries it): what Strict refused,
            // an API request sent from another site or a neighbouring subdomain, is refused here by what the browser says
            $site = strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
            if ($site !== '' && $site !== 'same-origin' && $site !== 'none') $this->fail(403, 'This address answers the app only, not another site.');
            $package = $path === '/api/spaces/import' && $method === 'POST'; // a .zip, read as a stream below
            $piece = $method === 'POST' && preg_match('#^/api/recordings/([a-f0-9]{16})/chunk$#', $path, $rm); // audio, not JSON
            $form = str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'multipart/form-data'); // parsed by PHP into $_POST and $_FILES
            $signed = $this->sessionRight();
            $body = $package || $piece || $form ? [] : $this->jsonBody($signed ? self::MAX_JSON : self::MAX_JSON_PUBLIC);
            if ($path === '/api/login' && $method === 'POST') { $this->login((string)($body['password'] ?? ''), (string)($body['code'] ?? ''), $body); return; }
            if ($path === '/api/pair' && $method === 'POST') { $this->pairEnter((string)($body['token'] ?? '')); return; } // 1.102.0: a phone with the code another device shows
            if ($path === '/api/passkey/options' && $method === 'POST') { $this->passkeyOptions(); return; } // 1.108.0: sign in with a passkey
            if ($path === '/api/passkey/login' && $method === 'POST') { $this->passkeyEnter($body); return; }
            if (!$signed) {
                if (session_status() === PHP_SESSION_ACTIVE && !$_SESSION) session_destroy(); // an unknown or empty one: no file left
                $this->fail(401, 'Please sign in.');
            }
            // 1.102.0: each session is a device of the list; one signed out from there is refused. A session from before has
            // none: it becomes one now.
            if (($_SESSION['dev'] ?? '') === '') $_SESSION['dev'] = $this->devices()->add((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'earlier', '', Auth::clientIp());
            elseif (!$this->devices()->seen((string)$_SESSION['dev'], Auth::clientIp())) { $_SESSION = []; session_destroy(); $this->fail(401, 'Please sign in.'); }
            session_write_close(); // don't hold the session lock during long model calls
            if ($method === 'GET') Shares::remember($this->app); // the address for links sent outside: only as seen by the signed-in user, never by a stranger's Host header
            if ($path === '/api/chat' && $method === 'POST' && !empty($body['stream'])) { $this->chatStream($body); return; }
            if ($path === '/api/files' && $method === 'POST') { $this->json($this->upload()); return; }
            if (str_starts_with($path, '/api/commons')) { (new CommonsPages($this->app, $this))->handle($method, substr($path, strlen('/api/commons')), $body); return; } // 1.259.0: the firm's common library
            if ($path === '/api/transcribe' && $method === 'POST') { $this->json($this->transcribe($body)); return; }
            if ($path === '/api/talia/hear' && $method === 'POST') { $this->json($this->taliaHear()); return; } // 1.131.0: the sentence in one request
            if ($path === '/api/talia/trial' && $method === 'POST') { $this->json($this->taliaTrial($body)); return; } // 1.114.0 (Talia, J0-2)
            if (preg_match('#^/api/talia/(app|pc)$#', $path, $tg)) { // 1.258.0: GET what can be downloaded, POST takes the file now
                if ($method === 'GET') { if ($tg[1] === 'app') $this->app->taliaApp()->seen((string)($_SERVER['HTTP_USER_AGENT'] ?? '')); $this->json($this->app->taliaGet()->offer($tg[1])); return; }
                if ($method === 'POST') { try { $this->json($this->app->taliaGet()->take($tg[1])); } catch (\RuntimeException $e) { $this->fail(502, $e->getMessage()); } return; }
            }
            if ($path === '/api/talia/pc.exe' && $method === 'GET') {
                $tp = $this->app->taliaPc(); $i = $tp->info();
                if (!$i['available']) $this->fail(404, 'Talia for the PC is not on this server yet.');
                self::sendPath($tp->download(), 'application/vnd.microsoft.portable-executable', self::disposition('attachment', 'Talia.exe'), "default-src 'none'; sandbox", false); return;
            }
            if ($path === '/api/talia/app.apk' && $method === 'GET') {
                $ta = $this->app->taliaApp(); $i = $ta->info();
                if (!$i['available']) $this->fail(404, 'The Android app is not on this server yet.');
                self::sendPath($ta->download(), 'application/vnd.android.package-archive', self::disposition('attachment', "talia-{$i['version']}.apk"), "default-src 'none'; sandbox", false); return;
            }
            if ($path === '/api/talia/wake' && $method === 'GET') { // 1.164.0 (J6-1): the wake word's models for the Android app
                $tw = $this->app->taliaWake(); if (!$tw->info()['available']) $tw->refresh();
                $this->json($tw->info()); return;
            }
            if (preg_match('#^/api/talia/wake/([a-z_]+\.onnx)$#', $path, $wm) && $method === 'GET') {
                $p = $this->app->taliaWake()->path($wm[1]);
                if ($p === null) $this->fail(404, 'No such wake word model on this server.');
                self::sendPath($p, 'application/octet-stream', self::disposition('attachment', $wm[1]), "default-src 'none'; sandbox", false); return;
            }
            if ($path === '/api/talia/check' && $method === 'GET') { $this->json(['rows' => (new TaliaCheck($this->app))->rows((int)($_GET['space'] ?? 0), !empty($_GET['quick']))]); return; } // 1.203.0: what a spoken turn goes through here
            if ($path === '/api/talia/voices' && $method === 'GET') { $this->json($this->app->taliaVoice()->info()); return; } // 1.166.0 (J0-3): Piper's voices on this server
            if ($path === '/api/talia/say' && $method === 'POST') {
                try { $wav = $this->app->taliaVoice()->say((string)($body['voice'] ?? ''), (string)($body['text'] ?? '')); }
                catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
                catch (\RuntimeException $e) { $this->fail(503, I18n::t($this->app, $e->getMessage())); }
                header('Content-Type: audio/wav'); header('Content-Length: ' . strlen($wav)); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
                echo $wav; return;
            }
            if ($path === '/api/talia/pc/orders' && $method === 'POST') { // 1.330.0: Talia for Windows comes for what is asked of her PC
                $dev = (string)$_SESSION['dev']; $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
                if (Devices::describe($ua) !== ['Talia', 'Windows'] || !in_array($dev, $this->devices()->ids('Talia', 'Windows'), true)) $this->fail(403, 'Only Talia for Windows takes these orders.');
                $this->json(['orders' => $this->app->pcOrders()->visit($dev, $ua, (array)($body['results'] ?? []), !empty($body['takes']))]); return;
            }
            if ($path === '/api/talia/stop' && $method === 'POST') { $this->json($this->app->approvals()->stop('web')); return; } // 1.116.0 (J1-6): the Stop button, the word « stop »
            // 1.224.0 (lot 4 of docs/design/talia/presence.md): « For you », one list on Talia's screen: the requests to approve
            // (as decision cards), the agents' questions, the gestures only you make; the oldest first
            if ($path === '/api/talia/todo' && $method === 'GET') { $this->json(['items' => $this->app->taliaTodo()]); return; }
            if ($path === '/api/talia/goals' && $method === 'GET') { $this->json(['goals' => $this->app->taliaGoals()->all()]); return; } // 1.267.0
            if (preg_match('#^/api/talia/meeting/(\d+)$#', $path, $tm) && $method === 'GET') { $this->json($this->app->taliaMeeting()->of((int)$tm[1])); return; }
            if (preg_match('#^/api/talia/goals/([\w-]+)/stop$#', $path, $tg) && $method === 'POST') {
                try { $this->json(['say' => $this->app->taliaGoals()->stop($tg[1])]); }
                catch (\InvalidArgumentException $e) { $this->fail(404, I18n::t($this->app, $e->getMessage())); }
                return;
            }
            // 1.129.0 (J3-6): the gestures only you make, on Talia's screen; « done » and « drop » are yours alone
            if ($path === '/api/gestures' && $method === 'GET') { $gs = $this->app->gestures(); $this->json(['waiting' => $gs->waiting(true), 'recent' => $gs->recent()]); return; }
            if (preg_match('#^/api/gestures/(\d+)/(done|drop)$#', $path, $gm) && $method === 'POST') {
                $g = $this->app->gestures()->close((int)$gm[1], $gm[2] === 'done');
                if (!$g) $this->fail(404, 'No such gesture.');
                $this->json($g); return;
            }
            // 1.135.0 (J3-8): the watchers (Automations), made and changed by you only
            if ($path === '/api/watchers' && $method === 'GET') { $ws = $this->app->watchers(); $this->json(['watchers' => $ws->all(), 'events' => $ws->events(0, 30), 'base' => $this->publicBase()]); return; }
            if ($path === '/api/watchers' && $method === 'POST') { $this->json($this->app->watchers()->create($body)); return; }
            if (preg_match('#^/api/watchers/(\d+)(?:/(secret|delete|seen))?$#', $path, $wm) && $method === 'POST') {
                $ws = $this->app->watchers(); $wid = (int)$wm[1];
                if (!$ws->get($wid)) $this->fail(404, 'No such watcher.');
                $act = $wm[2] ?? '';
                if ($act === 'delete') { $ws->delete($wid); $this->json(['ok' => true]); return; }
                if ($act === 'seen') { $ws->events($wid, 100, true, true); $this->json($ws->get($wid)); return; }
                $this->json($act === 'secret' ? $ws->newSecret($wid) : $ws->update($wid, $body)); return;
            }
            if ($piece) { [$code, $r] = $this->recordingPiece($rm[1]); $this->json($r, $code); return; }
            if (str_starts_with($path, '/api/recordings')) { $this->json($this->recordings($path, $method, $body)); return; }
            if ($package) { $this->json(['space' => $this->importSpace('file')]); return; }
            if (preg_match('#^/api/spaces/(\d+)/export$#', $path, $fm) && $method === 'GET') { $this->exportSpace((int)$fm[1]); return; }
            // the file name at the end of the URL keeps its extension in the address bar, tabs and "save as"
            if (preg_match('#^/api/files/(\d+)(?:/file/[^/]+)?$#', $path, $fm) && $method === 'GET') { $this->serveFile((int)$fm[1], !empty($_GET['download'])); return; }
            if (preg_match('#^/api/files/(\d+)/view(?:/[^/]+)?$#', $path, $fm) && $method === 'GET') { $this->serveView((int)$fm[1]); return; }
            if (preg_match('#^/api/apps/(\d+)/frame$#', $path, $am) && $method === 'GET') { $this->serveApp((int)$am[1]); return; }
            if (preg_match('#^/api/files/(\d+)/pdf(?:/[^/]+)?$#', $path, $fm) && $method === 'GET') { $this->serveOfficePdf((int)$fm[1]); return; }
            if (preg_match('#^/api/files/(\d+)/export/(pdf|docx)(?:/[^/]+)?$#', $path, $fm) && $method === 'GET') { $this->serveExport((int)$fm[1], $fm[2]); return; }
            if (preg_match('#^/api/files/(\d+)/versions/(\d+)/file$#', $path, $fm) && $method === 'GET') { $this->serveVersion((int)$fm[1], (int)$fm[2]); return; }
            if (preg_match('#^/api/files/(\d+)/(thumb|page/(\d+))$#', $path, $fm) && $method === 'GET') { $this->servePreview((int)$fm[1], (int)($fm[3] ?? 0)); return; }
            if ($path === '/api/library/zip' && $method === 'GET') { $this->serveZip((string)($_GET['folder'] ?? '/'), isset($_GET['ids']) && $_GET['ids'] !== '' ? array_map('intval', explode(',', (string)$_GET['ids'])) : null, isset($_GET['paths']) && $_GET['paths'] !== '' ? array_slice(explode('|', (string)$_GET['paths']), 0, 200) : null); return; }
            if ($path === '/api/privacy/journal.csv' && $method === 'GET') { $this->privacyCsv(); return; }
            if ($path === '/api/guests/log.csv' && $method === 'GET') { $this->guestCsv(); return; }
            if ($path === '/api/privacy/register' && $method === 'GET') {
                header('Content-Type: text/markdown; charset=utf-8'); header('Cache-Control: no-store');
                header('Content-Disposition: attachment; filename="record-of-processing-' . date('Y-m-d') . '.md"');
                echo $this->app->privacy()->register(); return;
            }
            if ($path === '/api/share/claim' && $method === 'POST') { $this->json($this->shareClaim((string)($body['token'] ?? ''), !empty($body['peek']))); return; }
            $out = $this->route($method, $path, $body);
            $this->json($out, isset($out['errors']) ? 422 : 200); // values that did not validate
        } catch (Conflict $e) {
            $this->json(['error' => $e->getMessage(), 'conflict' => true], 409);
        } catch (NotFound $e) {
            $this->json(['error' => $e->getMessage()], 404);
        } catch (CommonsRefused $e) {
            $this->json(['error' => $e->getMessage()], 403);
        } catch (HouseRefused $e) { // 1.257.0: a rule of the organisation
            $this->json(['error' => $e->getMessage(), 'house' => true], 403);
        } catch (PrivacyBlocked $e) { // 1.96.0: an outside service the space's level or the Europe lock refuses (Collabora)
            $this->json(['error' => $e->getMessage(), 'blocked' => true], 403);
        } catch (\InvalidArgumentException $e) {
            $this->json(['error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            $this->json(['error' => self::internalError($e)], 500);
        }
    }

    /**
     * The message for a failed request. The app's own errors say what went wrong; PHP and database errors
     * (file paths, SQL, class names) stay in the log, and the answer gives a reference to find them.
     */
    public static function internalError(\Throwable $e, string $where = 'web'): string
    {
        $ref = bin2hex(random_bytes(4));
        Log::error("$where [$ref]: " . get_class($e) . ": {$e->getMessage()} at " . basename($e->getFile()) . ':' . $e->getLine());
        return $e instanceof \Error || $e instanceof \PDOException || $e instanceof \JsonException
            ? "Something went wrong on the server (reference $ref, in the log)." : self::withoutPaths($e->getMessage());
    }

    /** A message for the browser without the server's file paths (audit Q25): "/var/lib/talixio/backups" says "…/backups"; web addresses stay. */
    public static function withoutPaths(string $msg): string
    {
        return (string)preg_replace_callback('#(?<![\w:/.~-])/(?:[\w.@%+~-]+/)+([\w.@%+~-]*)#u', fn($m) => '…/' . $m[1], $msg);
    }

    /** Sends each /api/<area>/... request to the handler of its area. */
    private function route(string $m, string $path, array $b): array
    {
        $area = explode('/', $path)[2] ?? '';
        return match ($area) {
            'logout', 'devices', 'passkeys', 'status', 'home', 'assistants', 'claude-login', 'transfer', 'settings', 'trade', 'theme', 'colleagues', 'house', 'gauge', 'sovereign', 'security', 'update', 'doctor', 'speed', 'activity', 'quotas', 'bill', 'billing', 'channels', 'accounts', 'routing', 'catalogue', 'notifications', 'push', 'notify', 'pii' => $this->routeSystem($m, $path, $b),
            'messages', 'chat', 'spaces', 'feedback', 'capture', 'search', 'approvals', 'team', 'conductor', 'pilot', 'federation' => $this->routeChat($m, $path, $b),
            'tasks', 'automations', 'heartbeats', 'heartbeat', 'jobs', 'directives', 'mail', 'projects', 'contacts' => $this->routeWork($m, $path, $b),
            'google', 'microsoft', 'spotify', 'oauth', 'legifrance', 'connectors', 'site-apis', 'mcp', 'store', 'shell', 'meaning', 'dav' => $this->routeConnectors($m, $path, $b),
            'memory', 'mind', 'skills', 'roles', 'scripts' => $this->routeMind($m, $path, $b),
            'library', 'files', 'shares', 'guests', 'privacy' => $this->routeLibrary($m, $path, $b),
            'board' => $this->board($m, $path, $b),
            'agents' => $this->agents($m, $path, $b),
            'apps' => $this->apps($m, $path, $b),
            default => $this->fail(404, 'not found'),
        };
    }

    /** The API of the account, settings, AI accounts, updates and costs. */
    private function routeSystem(string $m, string $path, array $b): array
    {
        return match (true) {
            $path === '/api/logout' && $m === 'POST' => $this->logout(),
            $path === '/api/devices' && $m === 'GET' => ['current' => self::device(), 'devices' => $this->devices()->list()],
            $path === '/api/devices/pair' && $m === 'POST' => $this->devices()->pair(self::device(), $this->auth()->generation()),
            (bool)preg_match('#^/api/devices/pair/([0-9a-f]{16})$#', $path, $mm) && $m === 'GET' => $this->devices()->pairState($mm[1], self::device()) ?? $this->fail(404, 'Not found.'),
            $path === '/api/devices/revoke-others' && $m === 'POST' => ['ok' => true, 'count' => $this->revokeOtherDevices()],
            (bool)preg_match('#^/api/devices/([^/]{1,64})/revoke$#', $path, $mm) && $m === 'POST' => $this->revokeDevice($mm[1]),
            $path === '/api/passkeys' && $m === 'GET' => ['passkeys' => $this->passkeys()->list($this->auth()->passwordGeneration()), 'origin' => Auth::origin(), 'rp' => Passkeys::rpId(Auth::origin())],
            $path === '/api/passkeys/options' && $m === 'POST' => $this->passkeyCreateOptions(),
            $path === '/api/passkeys' && $m === 'POST' => $this->passkeyRegister($b),
            (bool)preg_match('#^/api/passkeys/([A-Za-z0-9_-]{16,1400})/delete$#', $path, $mm) && $m === 'POST' => $this->passkeys()->delete($mm[1]) ? ['ok' => true] : $this->fail(404, 'This passkey is no longer here.'),
            $path === '/api/status' => $this->status(),
            $path === '/api/colleagues' && $m === 'GET' => $this->colleaguesPage(),
            $path === '/api/colleagues' && $m === 'POST' => $this->askColleagues($b),
            $path === '/api/colleagues/code' && $m === 'POST' => $this->sendManagerCode($b),
            $path === '/api/home' && $m === 'GET' => (new HomePage($this->app))->data(), // 1.236.0: « Today »
            $path === '/api/assistants' && $m === 'GET' => ['current' => $this->app->links()->current(), 'assistants' => $this->app->links()->list()],
            $path === '/api/assistants/confirm' && $m === 'POST' => $this->confirmLink(!empty($b['allow'])),
            $path === '/api/assistants/go' && $m === 'POST' => ['url' => $this->app->links()->ticket((string)($b['to'] ?? ''))],
            $path === '/api/claude-login/start' && $m === 'POST' => (new ClaudeLogin($this->app))->start(),
            $path === '/api/claude-login/code' && $m === 'POST' => (new ClaudeLogin($this->app))->finish((string)($b['code'] ?? '')),
            $path === '/api/transfer' => (new Transfer($this->app))->status(),
            $path === '/api/transfer/code' && $m === 'POST' => (new Transfer($this->app))->create(),
            $path === '/api/transfer/cancel' && $m === 'POST' => (function () { (new Transfer($this->app))->cancel(); return ['ok' => true]; })(),
            $path === '/api/transfer/resume' && $m === 'POST' => (function () { (new Transfer($this->app))->resume(); return ['ok' => true]; })(),
            $path === '/api/accounts' && $m === 'GET' => ['accounts' => $this->app->accounts()->all(), 'kinds' => Accounts::KINDS, 'services' => Sovereign::catalog(),
                'claude_code' => ClaudeLogin::installed($this->app->cfg), 'main' => $this->app->mainCfg->provider],
            $path === '/api/accounts' && $m === 'POST' => ['account' => $this->app->accounts()->save($b)],
            $path === '/api/accounts/test' && $m === 'POST' => $this->app->accounts()->test($b, ($b['id'] ?? '') !== '' ? (string)$b['id'] : null),
            (bool)preg_match('#^/api/accounts/([a-z0-9-]+)$#', $path, $mm) && $m === 'POST' => ['account' => $this->app->accounts()->save($b, $mm[1])],
            (bool)preg_match('#^/api/accounts/([a-z0-9-]+)/delete$#', $path, $mm) && $m === 'POST' => (function () use ($mm) { $this->app->accounts()->delete($mm[1]); return ['ok' => true]; })(),
            $path === '/api/routing' && $m === 'GET' => $this->routingView(isset($_GET['space']) && $_GET['space'] !== '' && $_GET['space'] !== 'global' ? (int)$_GET['space'] : null),
            $path === '/api/routing' && $m === 'POST' => $this->setRouting($b),
            $path === '/api/catalogue' && $m === 'GET' => $this->app->modelUpdates()->mark($this->app->catalogue()->catalogue()),
            $path === '/api/catalogue/refresh' && $m === 'POST' => $this->app->modelUpdates()->mark($this->app->catalogue()->refresh(time())),
            $path === '/api/catalogue/updates' && $m === 'GET' => $this->app->modelUpdates()->view(), // the models that stop
            $path === '/api/catalogue/updates' && $m === 'POST' => $this->modelUpdates($b),
            $path === '/api/activity' => $this->activity(),
            $path === '/api/quotas' && $m === 'POST' => ['limits' => $this->app->quotas()->setLimits($b), 'quotas' => $this->app->quotas()->register()], // 1.130.0 (S-5)
            $path === '/api/bill' && $m === 'POST' => (function () use ($b) {
                try { return $this->app->calibration()->report((float)($b['amount'] ?? -1), (string)($b['currency'] ?? 'EUR'), (string)($b['month'] ?? '')); }
                catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
            })(),
            $path === '/api/billing/sync' && $m === 'POST' => $this->app->billing()->sync(true),
            $path === '/api/channels' => $this->channels(),
            $path === '/api/settings' && $m === 'GET' => ['groups' => Settings::describe($this->app->cfg->dataDir)],
            str_starts_with($path, '/api/pii') => $this->pii($path, $m, $b), // pseudonymisation (1.65.0)
            $path === '/api/trade' && $m === 'GET' => $this->app->trade()->page() + ['demo' => $this->app->demoMatter()->state()], // 1.244.0: the profession, and the features that show
            $path === '/api/trade' && $m === 'POST' => ($errors = $this->app->trade()->save((string)($b['trade'] ?? ''), isset($b['off']) && is_array($b['off']) ? $b['off'] : null)) ? ['errors' => $errors, 'error' => implode(' ', $errors)] : ['ok' => true],
            $path === '/api/trade/demo' && $m === 'POST' => empty($b['remove']) ? $this->app->demoMatter()->create() : $this->app->demoMatter()->remove(), // 1.260.0
            $path === '/api/theme' && $m === 'GET' => $this->app->theme()->page(),
            $path === '/api/gauge' && $m === 'GET' => $this->app->aiGauge()->data(),
            $path === '/api/settings' && $m === 'POST' => $this->saveSettings($b),
            $path === '/api/house' && $m === 'GET' => HouseRules::page(),
            $path === '/api/sovereign' && $m === 'GET' => $this->sovereign($this->app),
            $path === '/api/sovereign/test' && $m === 'POST' => $this->withPrices(Sovereign::test((string)($b['service'] ?? ''), $this->sovereignKey($b), (string)($b['url'] ?? ''))),
            $path === '/api/sovereign/apply' && $m === 'POST' => $this->sovereignApply($b),
            $path === '/api/sovereign/lock' && $m === 'POST' => $this->sovereignLock($b),
            $path === '/api/settings/password' && $m === 'POST' => $this->changePassword($b),
            $path === '/api/security' => ['totp' => $this->auth()->totpEnabled(), 'mail' => $this->mailStepState()],
            (bool)preg_match('#^/api/security/mail/(setup|enable|disable)$#', $path, $mm) && $m === 'POST' => $this->mailStepChange($mm[1], $b),
            (bool)preg_match('#^/api/security/totp/(setup|enable|disable)$#', $path, $mm) && $m === 'POST' => $this->totp($mm[1], $b),
            $path === '/api/update' => ['installed' => $this->app->updater()->installed(), 'version' => $this->app->updater()->version(),
                'status' => $this->app->updater()->status(), 'auto' => $this->app->cfg->autoUpdate],
            (bool)preg_match('#^/api/update/(check|update|rollback)$#', $path, $mm) && $m === 'POST' => (function () use ($mm) { $this->app->updater()->request($mm[1]); return ['ok' => true]; })(),
            $path === '/api/speed' && $m === 'GET' => ['speed' => (new SpeedCheck($this->app))->last()],
            $path === '/api/speed' && $m === 'POST' => (function () { set_time_limit(0); return ['speed' => (new SpeedCheck($this->app))->run()]; })(),
            $path === '/api/doctor' && $m === 'POST' => (function () { set_time_limit(0); return ['results' => (new Doctor(App::fromEnv()))->run()]; })(),
            $path === '/api/doctor/clean-dumps' && $m === 'POST' => (function () { [$n, $bytes] = CoreDumps::clean($this->app->cfg->dataDir); return ['ok' => true, 'deleted' => $n, 'mb' => (int)ceil($bytes / 1048576)]; })(),
            $path === '/api/notifications' => ['notifications' => $this->app->notifier()->inbox(), 'unread' => $this->app->notifier()->unread()],
            $path === '/api/notifications/read' && $m === 'POST' => ['ok' => true, 'marked' => $this->app->notifier()->markRead(isset($b['id']) ? (int)$b['id'] : null), 'unread' => $this->app->notifier()->unread()],
            $path === '/api/notifications/clear' && $m === 'POST' => ['ok' => true, 'removed' => $this->app->notifier()->clear()],
            $path === '/api/push/key' => ['key' => $this->app->webPush()->publicKey()],
            $path === '/api/push/subscribe' && $m === 'POST' => (function () use ($b) {
                $this->app->webPush()->subscribe((string)($b['endpoint'] ?? ''), (string)($b['keys']['p256dh'] ?? ''), (string)($b['keys']['auth'] ?? ''), (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
                return ['ok' => true];
            })(),
            $path === '/api/push/unsubscribe' && $m === 'POST' => (function () use ($b) { $this->app->webPush()->unsubscribe((string)($b['endpoint'] ?? '')); return ['ok' => true]; })(),
            $path === '/api/notify/test' && $m === 'POST' => ['results' => $this->app->notifier()->notify($this->app->cfg->name, 'Test notification: this channel works.', type: 'test')],
            default => $this->fail(404, 'not found'),
        };
    }

    /** The API of chat, spaces, approvals and search. */
    private function routeChat(string $m, string $path, array $b): array
    {
        $s = $this->app->store;
        $this->fromWhere($b);
        if (str_starts_with($path, '/api/approvals')) $this->app->approvals()->release(); // a « yes » said aloud whose time is up goes ahead, worker or not
        return match (true) {
            $path === '/api/messages' => (function () use ($s) {
                $space = (int)($_GET['space'] ?? 0);
                $list = isset($_GET['before']) ? $s->messagesBefore((int)$_GET['before'], 100, $space) : $s->messagesAfter((int)($_GET['after'] ?? 0), max(1, min(200, (int)($_GET['limit'] ?? 200))), $space);
                if (!empty($_GET['read']) && ($_SERVER['HTTP_X_TALIXIO'] ?? '') === '1') $this->app->spaces()->markRead($space); // the user is looking at this conversation (the app's own request, not a link)
                if (empty($_GET['after']) && !isset($_GET['before'])) $this->app->recall()->warm(); // a conversation is opened: a message may follow
                return ['messages' => $list, 'first_id' => $s->firstMessageId($space),
                    'unread' => array_sum(array_map(fn($x) => $x['id'] !== $space ? $x['unread'] : 0, $this->app->spaces()->listed()))];
            })(),
            $path === '/api/messages/search' => ['results' => $this->searchMessages((string)($_GET['q'] ?? ''), (int)($_GET['space'] ?? 0), ($_GET['mode'] ?? '') !== 'quick'),
                'more' => ($_GET['mode'] ?? '') === 'quick' && $this->app->recall()->meaningEnabled()],
            $path === '/api/pilot' && $m === 'GET' => $this->app->pilot()->overview(),
            $path === '/api/pilot' && $m === 'POST' => (function () use ($b) { $r = $this->app->pilot()->setPolicy($b); if (is_string($r)) throw new \InvalidArgumentException($r); return $r; })(),
            $path === '/api/pilot/verdict' && $m === 'POST' => (function () use ($b) { $r = $this->app->pilot()->verdict((string)($b['decision_id'] ?? ''), !empty($b['ok']), (string)($b['note'] ?? '')); if (is_string($r)) throw new \InvalidArgumentException($r); return $r; })(),
            $path === '/api/pilot/source' && $m === 'POST' => $this->app->pilot()->source((string)($b['ref'] ?? ''), (string)($b['action'] ?? '')), // 1.278.0: forget what an answer rests on, or keep it
            $path === '/api/federation' && $m === 'GET' => $this->federationState(),
            $path === '/api/federation/invite' && $m === 'POST' => $this->fedDo(fn() => $this->app->federation()->invite((array)($b['give'] ?? []))),
            $path === '/api/federation/accept' && $m === 'POST' => $this->fedDo(fn() => $this->app->federation()->accept((string)($b['invite'] ?? ''), (array)($b['give'] ?? [])) + $this->federationState()),
            $path === '/api/federation/permissions' && $m === 'POST' => $this->fedDo(function () use ($b) { $this->app->federation()->setPermissions((int)($b['peer'] ?? 0), (array)($b['give'] ?? []), (array)($b['accept'] ?? [])); return $this->federationState(); }),
            $path === '/api/federation/revoke' && $m === 'POST' => $this->fedDo(function () use ($b) { $this->app->federation()->revoke((int)($b['peer'] ?? 0)); return $this->federationState(); }),
            $path === '/api/federation/send' && $m === 'POST' => $this->fedDo(fn() => ['delivered' => $this->app->federation()->send((int)($b['peer'] ?? 0), (string)($b['text'] ?? ''))] + $this->federationState()),
            $path === '/api/federation/publish' && $m === 'POST' => $this->fedDo(fn() => $this->app->federation()->publish((string)($b['note'] ?? '')) + $this->federationState()),
            $path === '/api/federation/pull-now' && $m === 'POST' => $this->fedDo(fn() => ['arrived' => $this->app->federation()->pullFrom((int)($b['peer'] ?? 0))] + $this->federationState()),
            $path === '/api/federation/view' && $m === 'POST' => $this->fedDo(fn() => $this->app->federation()->viewOf((int)($b['peer'] ?? 0))),
            $path === '/api/federation/query' && $m === 'POST' => $this->fedDo(function () use ($b) { $this->app->federation()->saveQuery($b); return $this->federationState(); }),
            $path === '/api/federation/query/delete' && $m === 'POST' => $this->fedDo(function () use ($b) { $this->app->federation()->deleteQuery((int)($b['id'] ?? 0)); return $this->federationState(); }),
            $path === '/api/federation/peer-queries' && $m === 'POST' => $this->fedDo(fn() => ['queries' => $this->app->federation()->queriesOf((int)($b['peer'] ?? 0))]),
            $path === '/api/federation/ask' && $m === 'POST' => $this->fedDo(fn() => $this->app->federation()->ask((int)($b['peer'] ?? 0), (int)($b['query'] ?? 0), (string)($b['param'] ?? ''))),
            $path === '/api/federation/subs' && $m === 'POST' => $this->fedDo(function () use ($b) { $this->app->federation()->refreshSubs((int)($b['peer'] ?? 0)); return $this->federationState(); }),
            $path === '/api/federation/follow' && $m === 'POST' => $this->fedDo(function () use ($b) {
                $f = $this->app->federation(); $id = (int)($b['id'] ?? 0);
                if (isset($b['on']) && !$b['on']) $f->unfollow($id); else $f->follow($id, !empty($b['daily']), (string)($b['alias'] ?? ''), (string)($b['value'] ?? ''));
                return $this->federationState();
            }),
            $path === '/api/federation/ask-sub' && $m === 'POST' => $this->fedDo(fn() => $this->app->federation()->askSub((int)($b['id'] ?? 0), isset($b['value']) ? (string)$b['value'] : null) + $this->federationState()),
            $path === '/api/federation/read' && $m === 'POST' => (function () use ($b) { $this->app->federation()->markRead((int)($b['peer'] ?? 0)); return $this->federationState(); })(),
            $path === '/api/federation/auto' && $m === 'POST' => (function () use ($b) { $this->app->federation()->setAuto(!empty($b['on'])); return $this->federationState(); })(),
            $path === '/api/spaces' && $m === 'GET' => ['spaces' => $this->app->spaces()->listed(true), 'projects' => $this->app->spaces()->projects(), 'rooms' => array_map(fn($id) => $this->app->spaces()->get($id), array_keys($this->app->spaces()->rooms())), 'colors' => Spaces::COLORS],
            $path === '/api/spaces' && $m === 'POST' => ['space' => $this->app->spaces()->save($b)],
            (bool)preg_match('#^/api/spaces/(\d+)$#', $path, $mm) && $m === 'POST' => ['space' => $this->app->spaces()->save($b, (int)$mm[1])],
            $path === '/api/spaces/0/tier' && $m === 'POST' => ['space' => $this->app->spaces()->setGeneralTier((string)($b['tier'] ?? ''))],
            $path === '/api/spaces/0/account' && $m === 'POST' => ['space' => $this->app->spaces()->setGeneralAccount((string)($b['account'] ?? ''))],
            (bool)preg_match('#^/api/spaces/(\d+)/hub$#', $path, $mm) && $m === 'POST' => ['space' => $this->app->spaces()->setHub((int)$mm[1], !empty($b['pull']), !empty($b['contribute']))],
            (bool)preg_match('#^/api/spaces/(\d+)/delete$#', $path, $mm) && $m === 'POST' => (function () use ($mm) { $this->app->spaces()->delete((int)$mm[1]); return ['ok' => true]; })(),
            (bool)preg_match('#^/api/spaces/(\d+)/move-ticket$#', $path, $mm) && $m === 'POST' => $this->app->spaces()->get((int)$mm[1]) && (int)$mm[1] ? $this->app->links()->importTicket((string)($b['to'] ?? ''))
                : throw new \InvalidArgumentException('no such space'),
            (bool)preg_match('#^/api/spaces/(\d+)/moved$#', $path, $mm) && $m === 'POST' => (function () use ($mm) { (new SpaceMove($this->app))->remove((int)$mm[1]); return ['ok' => true]; })(),
            (bool)preg_match('#^/api/spaces/(\d+)/read$#', $path, $mm) && $m === 'POST' => (function () use ($mm) { $this->app->spaces()->markRead((int)$mm[1]); return ['ok' => true]; })(),
            (bool)preg_match('#^/api/messages/(\d+)/undo$#', $path, $mm) && $m === 'POST' => $this->undoTurn((int)$mm[1]),
            $path === '/api/chat/stop' && $m === 'POST' => (function () use ($s) { $s->set('chat_stop', (string)microtime(true)); return ['ok' => true]; })(),
            $path === '/api/chat' && $m === 'POST' => $this->liveMeeting($b) ?? $this->chat(self::spoken($b), array_map('intval', (array)($b['files'] ?? [])), !empty($b['meeting']), null, (int)($b['space'] ?? 0), (int)($b['editing'] ?? 0)),
            $path === '/api/feedback' && $m === 'GET' => ['feedback' => $this->app->routines()->feedback()],
            $path === '/api/feedback' && $m === 'POST' => ['id' => $this->app->routines()->vote((int)($b['task'] ?? 0), (string)($b['item'] ?? ''), (int)($b['vote'] ?? 0),
                (string)($b['note'] ?? ''), isset($b['message']) ? (int)$b['message'] : null)],
            (bool)preg_match('#^/api/feedback/(\d+)/delete$#', $path, $mm) && $m === 'POST' => ['ok' => $this->app->routines()->forget((int)$mm[1])],
            // quick capture: a task or a note in one step, without the model
            $path === '/api/capture' && $m === 'POST' => $this->app->routines()->capture(($b['kind'] ?? '') === 'note' ? 'note' : 'task', (string)($b['text'] ?? ''), (int)($b['space'] ?? 0)),
            $path === '/api/approvals' => ['approvals' => array_map(fn($a) => $a + ['args_decoded' => json_decode($a['args'], true),
                'class' => $this->app->voiceRules()->classOf((string)$a['tool'], json_decode((string)$a['args'], true) ?: []), // C: never in « approve them together »
                'routine_title' => (int)$a['routine'] && Routines::grantable($a['tool']) ? ($this->app->store->task((int)$a['routine'])['title'] ?? null) : null], $this->app->approvals()->pending()),
                'held' => $this->app->approvals()->held('web'), 'asked' => $this->app->taliaQuestions()->asked('web')],
            // 1.110.0: Talia reads a request aloud, then a spoken « yes » can approve it, for a short while
            (bool)preg_match('#^/api/approvals/(\d+)/read$#', $path, $mm) && $m === 'POST' => $this->app->approvals()->readBack((int)$mm[1], 'web')
                ?? $this->fail(404, 'No pending request with this number.'),
            (bool)preg_match('#^/api/approvals/(\d+)/(approve|reject|always)$#', $path, $mm) && $m === 'POST' => (function () use ($mm) {
                $before = $this->app->store->maxMessageId();
                $msg = $mm[2] === 'always' ? $this->app->approvals()->always((int)$mm[1]) : $this->app->approvals()->decide((int)$mm[1], $mm[2] === 'approve', 'web');
                return ['message' => $msg, 'messages' => $this->app->store->messagesAfter($before)];
            })(),
            // 1.138.0: my agent team (Talixio Agent Network): what its commands wait for, answered by the person only
            $path === '/api/team' && $m === 'GET' => $this->team(fn($t) => ['configured' => true] + $t->approvals() + ['missions' => $this->app->teamFiles()->with(array_slice($t->missions(), 0, 20)), 'library' => $this->app->teamLibrary()->stats()]),
            // 1.160.0: a code session on the team, started or gone on with by the person
            $path === '/api/team/code' && $m === 'POST' => $this->team(fn($t) => ['configured' => true, 'mission' => $t->codeSession((string)($b['project'] ?? ''), (string)($b['brief'] ?? ''), (string)($b['branch'] ?? ''))]),
            // 1.273.0: the repositories the team may open sessions on, chosen by the person
            $path === '/api/team/repositories' && $m === 'GET' => $this->team(fn() => ['configured' => true] + $this->app->codeRepositories()->all()),
            $path === '/api/team/repositories' && $m === 'POST' => $this->team(fn() => $this->app->codeRepositories()->set((string)($b['address'] ?? ''), (string)($b['state'] ?? ''))),
            // 1.277.0: the team's git tokens: given with the password, never given back
            $path === '/api/team/sign-ins' && $m === 'GET' => $this->team(fn() => ['configured' => true, 'sign_ins' => $this->app->codeSignIns()->all()]),
            $path === '/api/team/sign-ins' && $m === 'POST' => $this->teamSignIn((string)($b['tool'] ?? ''), 'begin', (string)($b['password'] ?? '')),
            $path === '/api/team/sign-ins/code' && $m === 'POST' => $this->team(fn() => $this->app->codeSignIns()->code((string)($b['tool'] ?? ''), (string)($b['code'] ?? ''))),
            $path === '/api/team/sign-ins/forget' && $m === 'POST' => $this->teamSignIn((string)($b['tool'] ?? ''), 'forget', (string)($b['password'] ?? '')),
            $path === '/api/team/git-tokens' && $m === 'GET' => $this->team(fn() => ['configured' => true, 'tokens' => $this->app->codeTokens()->all()]),
            $path === '/api/team/git-tokens' && $m === 'POST' => $this->gitToken((string)($b['forge'] ?? ''), (string)($b['token'] ?? ''), (string)($b['password'] ?? '')),
            $path === '/api/team/git-tokens/remove' && $m === 'POST' => $this->gitToken((string)($b['forge'] ?? ''), null, (string)($b['password'] ?? '')),
            $path === '/api/team/dev' && $m === 'GET' => $this->team(fn($t) => ['configured' => true] + $this->app->teamDev()->page()), // 1.264.0: the developments given to the team
            $path === '/api/team/dev' && $m === 'POST' => $this->team(fn($t) => $this->app->teamDev()->startAll((array)($b['developments'] ?? []))),
            $path === '/api/team/dev/models' && $m === 'GET' => $this->team(fn($t) => ['configured' => true] + $t->languageModels()),
            (bool)preg_match('#^/api/team/dev/(m-[0-9a-f]{6,32})/stop$#', $path, $mm) && $m === 'POST' => $this->team(fn($t) => ['said' => $this->app->teamDev()->stopId($mm[1])]),
            (bool)preg_match('#^/api/team/approvals/(ap-[0-9a-f]{12})$#', $path, $mm) && $m === 'POST' => $this->team(fn($t) => $t->answer($mm[1],
                match ((string)($b['decision'] ?? '')) { 'approve' => true, 'refuse' => false, default => $this->fail(400, 'decision: approve or refuse') }, (string)($b['note'] ?? ''))),
            // 1.208.0 (PRD J3-2): my agent team on the Agents board: its agents, what they spent today, what waits for the person
            $path === '/api/team/overview' && $m === 'GET' => $this->team(fn($t) => ['configured' => true] + $t->overview()),
            // 1.268.0: the team's own version, updated when the person asks
            $path === '/api/team/update' && $m === 'GET' => $this->team(fn($t) => ['configured' => true] + $t->update()),
            $path === '/api/team/update' && $m === 'POST' => $this->team(fn($t) => $t->askUpdate()),
            $path === '/api/team/update/hold' && $m === 'POST' => $this->team(fn($t) => $t->holdUpdate()), // 1.269.0: not the version announced
            $path === '/api/team/update/answer' && $m === 'POST' => $this->team(fn() => ['said' => (new TeamUpdateAsk($this->app))->pressed((string)($b['do'] ?? ''), (string)($b['version'] ?? ''))]), // 1.283.0: a button of its notification
            $path === '/api/team/update/check' && $m === 'POST' => $this->team(fn($t) => $t->checkUpdate()), // 1.272.0: look for a new one now
            // 1.135.0 (PRD J7): how my agent team is doing, its improvement notebook (decided by the person), the monthly review
            $path === '/api/team/audit' && $m === 'GET' => $this->team(fn($t) => ['configured' => true, 'audit' => $t->audit(), 'improvements' => $t->improvements(),
                'models' => (function () use ($t) { try { return $t->routes(); } catch (\RuntimeException $e) { return ['error' => $e->getMessage()]; } })()]),
            // 1.200.0 (PRD J3-4): the library's read gate for the team: one token per agent or role, its folders, read or ask, the journal
            $path === '/api/team/grants' && $m === 'GET' => $this->app->teamLibrary()->gate(),
            $path === '/api/team/grants' && $m === 'POST' => $this->gateCall(fn($l) => $l->grant((string)($b['name'] ?? ''), (string)($b['folders'] ?? ''), (string)($b['mode'] ?? 'read'))),
            (bool)preg_match('#^/api/team/grants/([1-9][0-9]{0,9})/revoke$#', $path, $mm) && $m === 'POST' => $this->gateCall(fn($l) => $l->revoke((int)$mm[1])),
            (bool)preg_match('#^/api/team/reads/([1-9][0-9]{0,9})$#', $path, $mm) && $m === 'POST' => $this->gateCall(fn($l) => $l->decide((int)$mm[1],
                match ((string)($b['decision'] ?? '')) { 'approve' => true, 'refuse' => false, default => $this->fail(400, 'decision: approve or refuse') })),
            // 1.216.0: the team factory: the team's proposals and roles; the person approves or refuses (force: not reviewed)
            $path === '/api/team/teams' && $m === 'GET' => $this->team(fn($t) => ['configured' => true] + $t->teams()),
            (bool)preg_match('#^/api/team/teams/([1-9][0-9]{0,9})$#', $path, $mm) && $m === 'POST' => $this->team(fn($t) => $t->teamDecide((int)$mm[1],
                match ((string)($b['decision'] ?? '')) { 'approve' => true, 'refuse' => false, default => $this->fail(400, 'decision: approve or refuse') }, !empty($b['force']), (string)($b['note'] ?? ''))),
            $path === '/api/team/drills' && $m === 'POST' => $this->team(fn($t) => $t->teamDrillFor(($b['for'] ?? '') === 'auditor')),
            (bool)preg_match('#^/api/team/trials/([a-z][a-z0-9-]{1,39})$#', $path, $mm) && $m === 'POST' => $this->team(fn($t) => $t->trialDecide($mm[1],
                match ((string)($b['decision'] ?? '')) { 'adopt' => true, 'drop' => false, default => $this->fail(400, 'decision: adopt or drop') }, !empty($b['force']))),
            $path === '/api/team/review' && $m === 'GET' => $this->team(fn($t) => ['configured' => true] + $t->review()),
            (bool)preg_match('#^/api/team/improvements/([1-9][0-9]{0,9})$#', $path, $mm) && $m === 'POST' => $this->team(fn($t) => $t->decide((int)$mm[1],
                match ((string)($b['decision'] ?? '')) { 'accept' => true, 'refuse' => false, default => $this->fail(400, 'decision: accept or refuse') }, (string)($b['note'] ?? ''))),
            $path === '/api/search' => ['results' => array_map(fn($h) => array_intersect_key($h, array_flip(['kind', 'ref', 'ts', 'label', 'text', 'keyword', 'sim'])),
                Privacy::forPerson(fn() => $this->app->recall()->search((string)($_GET['q'] ?? ''), 20, PHP_INT_MAX, null, null, null, ($_GET['mode'] ?? '') !== 'quick'))),
                'more' => ($_GET['mode'] ?? '') === 'quick' && $this->app->recall()->meaningEnabled()],
            default => $this->fail(404, 'not found'),
        };
    }

    /** The API of tasks, routines, mail and contacts. */
    private function routeWork(string $m, string $path, array $b): array
    {
        $s = $this->app->store;
        return match (true) {
            $path === '/api/tasks' => ['tasks' => array_map(fn($t) => ['allow' => $this->app->routines()->grants((int)$t['id'])] + $t + ['next_text' => $t['next_run'] ? date('D j M, H:i', (int)$t['next_run']) : null,
                'space_name' => (int)$t['space'] ? ($this->app->spaces()->get((int)$t['space'])['name'] ?? null) : null,
                'feedback' => $this->app->routines()->feedbackCount((int)$t['id'])], $s->tasks())],
            (bool)preg_match('#^/api/tasks/(\d+)/allow$#', $path, $mm) && $m === 'POST' => (function () use ($mm, $b, $s) { // remove what a routine may do without asking
                $s->task((int)$mm[1]) ?? $this->fail(404, 'no such task');
                return ['ok' => $this->app->routines()->revoke((int)$mm[1], (string)($b['remove'] ?? '')), 'allow' => $this->app->routines()->grants((int)$mm[1])];
            })(),
            (bool)preg_match('#^/api/tasks/(\d+)/(toggle|delete)$#', $path, $mm) && $m === 'POST' => $this->taskAction((int)$mm[1], $mm[2]),
            (bool)preg_match('#^/api/tasks/(\d+)/tier$#', $path, $mm) && $m === 'POST' => (function () use ($mm, $b, $s) {
                $s->task((int)$mm[1]) ?? $this->fail(404, 'no such task');
                if (!in_array($b['tier'] ?? '', Tier::NAMES, true)) $this->fail(400, 'unknown tier');
                $s->updateTask((int)$mm[1], ['tier' => $b['tier']]);
                return ['ok' => true];
            })(),
            $path === '/api/heartbeats' => $this->heartbeats(),
            // email sorting and people
            $path === '/api/mail' => ['enabled' => $this->app->triage()->enabled(), 'mailbox' => $this->app->mailbox()->enabled(), 'labels' => Triage::LABELS,
                'emails' => $this->app->triage()->list(!empty($_GET['all'])), 'last_run' => (int)$s->get('triage_last_uid', '0') > 0],
            $path === '/api/mail/run' && $m === 'POST' => (function () { set_time_limit(300); return ['sorted' => $this->app->triage()->run()]; })(),
            (bool)preg_match('#^/api/mail/(\d+)/label$#', $path, $mm) && $m === 'POST' => (function () use ($mm, $b) { $this->app->triage()->relabel((int)$mm[1], (string)($b['label'] ?? '')); return ['ok' => true]; })(),
            (bool)preg_match('#^/api/mail/(\d+)/(done|open)$#', $path, $mm) && $m === 'POST' => (function () use ($mm) { $this->app->triage()->setStatus((int)$mm[1], $mm[2]); return ['ok' => true]; })(),
            $path === '/api/contacts' && $m === 'GET' => ['contacts' => $this->app->contacts()->search((string)($_GET['q'] ?? ''), 300)],
            $path === '/api/contacts' && $m === 'POST' => ['contact' => $this->app->contacts()->save($b)],
            (bool)preg_match('#^/api/contacts/(\d+)$#', $path, $mm) && $m === 'GET' => $this->app->contacts()->profile((int)$mm[1]),
            (bool)preg_match('#^/api/contacts/(\d+)$#', $path, $mm) && $m === 'POST' => ['contact' => $this->app->contacts()->save(['id' => (int)$mm[1]] + $b)],
            (bool)preg_match('#^/api/contacts/(\d+)/delete$#', $path, $mm) && $m === 'POST' => (function () use ($mm) { $this->app->contacts()->delete((int)$mm[1]); return ['ok' => true]; })(),
            $path === '/api/tasks/briefing' && $m === 'POST' => ['task' => $this->app->routines()->setupBriefing((string)($b['time'] ?? ''), (string)($b['days'] ?? '1-5'), isset($b['extra']) ? (string)$b['extra'] : null)],
            $path === '/api/tasks/weekly' && $m === 'POST' => ['task' => $this->app->routines()->setupWeekly((string)($b['time'] ?? ''), (int)($b['day'] ?? 0), (string)($b['folder'] ?? ''))],
            $path === '/api/tasks/watches' => ['watches' => $this->app->routines()->watches()],
            $path === '/api/tasks/watch' && $m === 'POST' => ['task' => $this->app->routines()->setupWatch($b, isset($b['id']) && $b['id'] !== '' && $b['id'] !== null ? (int)$b['id'] : null)],
            (bool)preg_match('#^/api/tasks/(\d+)/feedback$#', $path, $mm) => ['feedback' => $this->app->routines()->feedback((int)$mm[1])],
            (bool)preg_match('#^/api/tasks/(\d+)/run$#', $path, $mm) && $m === 'POST' => (function () use ($mm, $s) {
                set_time_limit(0);
                $t = $s->task((int)$mm[1]) ?? $this->fail(404, 'no such task');
                $reply = $this->app->automations()->run($t);
                return ['reply' => $reply, 'space' => (int)$t['space']];
            })(),
            $path === '/api/heartbeat/run' && $m === 'POST' => (function () {
                set_time_limit(0);
                if (!$this->app->ws->hasContent('HEARTBEAT.md')) $this->fail(400, 'The checklist (Memory → HEARTBEAT.md) is empty: write what to check first.');
                $msg = $this->app->agent()->heartbeat();
                if ($msg !== null) $this->app->notifier()->notify($this->app->cfg->name, $msg, type: 'reminder');
                return ['message' => $msg] + $this->heartbeats();
            })(),
            // 1.280.0: the Automations page, one list whatever runs them
            $path === '/api/automations' && $m === 'GET' => $this->app->automations()->page() + ['base' => $this->publicBase()],
            $path === '/api/automations' && $m === 'POST' => ['automation' => $this->app->automations()->save($b)],
            $path === '/api/automations/understand' && $m === 'POST' => ['draft' => Sentence::read(mb_substr((string)($b['text'] ?? ''), 0, 4000), time())],
            (bool)preg_match('#^/api/automations/([a-z]\w*)$#', $path, $mm) => ['automation' => $m === 'POST' ? $this->app->automations()->save($b, $mm[1]) : $this->app->automations()->one($mm[1])],
            (bool)preg_match('#^/api/automations/([a-z]\w*)/(toggle|delete|run)$#', $path, $mm) && $m === 'POST' => (function () use ($mm) {
                $au = $this->app->automations();
                if ($mm[2] === 'delete') { $au->delete($mm[1]); return ['ok' => true]; }
                if ($mm[2] === 'run') set_time_limit(0);
                return ['automation' => $mm[2] === 'run' ? $au->now($mm[1]) : $au->toggle($mm[1])];
            })(),
            $path === '/api/projects' && $m === 'GET' => $this->app->missions()->page(), // 1.279.0: everything entrusted, in one list
            $path === '/api/projects/morning' && $m === 'GET' => ['morning' => $this->app->morningPoint()->page()], // 1.302.0: what was done alone since the evening
            $path === '/api/projects/gaps' && $m === 'GET' => $this->app->gaps()->page(), // 1.305.0: what I cannot do yet
            $path === '/api/projects/gaps/repositories' => $m === 'POST' ? ['say' => $this->app->gaps()->choose(is_array($b['names'] ?? null) ? array_filter($b['names'], 'is_string') : throw new \InvalidArgumentException('names: a list'))] : $this->app->gaps()->choices(), // 1.318.0: where they are prepared
            (bool)preg_match('#^/api/projects/gaps/(\d+)/(prepare|drop)$#', $path, $mm) && $m === 'POST' => ['say' => $this->app->gaps()->act((int)$mm[1], $mm[2])],
            $path === '/api/projects/alone' && $m === 'POST' => $this->app->allAlone()->tell((string)($b['stop'] ?? ''), (string)($b['project'] ?? '')), // 1.315.0: every open agent goes on alone
            $path === '/api/projects/room' && $m === 'POST' => ['space' => $this->app->missions()->room((string)($b['project'] ?? ''))], // 1.285.0: the conversation of one project
            $path === '/api/projects/tidy' && $m === 'POST' => isset($b['back']) ? ['say' => $this->app->missions()->back(array_slice(array_filter((array)$b['back'], 'is_string'), 0, 500))] : $this->app->missions()->tidy(null, (string)($b['project'] ?? '')),
            (bool)preg_match('#^/api/projects/missions/([\w.:%-]+)$#', $path, $mm) && $m === 'GET' => $this->app->missions()->one(rawurldecode($mm[1])),
            (bool)preg_match('#^/api/projects/missions/([\w.:%-]+)/(read|stop|correct|answer|continue|project|aside|back)$#', $path, $mm) && $m === 'POST' => $this->app->missions()->act(rawurldecode($mm[1]), $mm[2], (string)($b['text'] ?? '')),
            $path === '/api/jobs' => $this->jobList(),
            $path === '/api/jobs/archive-finished' && $m === 'POST' => ['count' => $this->app->jobs()->archiveFinished(isset($b['space']) && $b['space'] !== '' ? (int)$b['space'] : null, (string)($b['tag'] ?? ''))],
            (bool)preg_match('#^/api/jobs/(\d+)/archive$#', $path, $mm) && $m === 'POST' => ['job' => $this->app->jobs()->archive((int)$mm[1], ($b['archived'] ?? true) !== false)],
            (bool)preg_match('#^/api/jobs/(\d+)/delete$#', $path, $mm) && $m === 'POST' => (function () use ($mm) { $this->app->jobs()->delete((int)$mm[1]); return ['ok' => true]; })(),
            (bool)preg_match('#^/api/jobs/(\d+)/schedule$#', $path, $mm) && $m === 'POST' => ['task' => $this->app->jobs()->schedule((int)$mm[1], (string)($b['cron'] ?? ''), (string)($b['at'] ?? ''), (string)($b['when'] ?? ''))],
            (bool)preg_match('#^/api/jobs/(\d+)/tags$#', $path, $mm) && $m === 'POST' => ['job' => $this->app->jobs()->setTags((int)$mm[1], $b['tags'] ?? [])],
            (bool)preg_match('#^/api/jobs/(\d+)/cancel$#', $path, $mm) && $m === 'POST' => ['ok' => $this->app->jobs()->cancel((int)$mm[1])],
            (bool)preg_match('#^/api/directives/(\d+)/steer$#', $path, $mm) && $m === 'POST' => ['result' => $this->app->director()->steer((int)$mm[1], (string)($b['action'] ?? ''), (int)($b['priority'] ?? 0))],
            (bool)preg_match('#^/api/directives/(\d+)/rate$#', $path, $mm) && $m === 'POST' => ['result' => $this->app->director()->rate((int)$mm[1], (bool)($b['accepted'] ?? false))],
            (bool)preg_match('#^/api/jobs/(\d+)/continue$#', $path, $mm) && $m === 'POST' => ['id' => $this->app->jobs()->continue((int)$mm[1], is_numeric($b['max_usd'] ?? null) ? (float)$b['max_usd'] : null, (string)($b['effort'] ?? ''), (string)($b['note'] ?? ''))],
            (bool)preg_match('#^/api/jobs/(\d+)/rerun$#', $path, $mm) && $m === 'POST' => ['id' => $this->app->jobs()->rerun((int)$mm[1], (string)($b['tier'] ?? ''), is_numeric($b['max_usd'] ?? null) ? (float)$b['max_usd'] : null, (string)($b['effort'] ?? ''))],
            default => $this->fail(404, 'not found'),
        };
    }

    /** The API of Google, Microsoft, Spotify, MCP connectors, the shell, meaning and WebDAV. */
    private function routeConnectors(string $m, string $path, array $b): array
    {
        return match (true) {
            $path === '/api/google' => $this->googleState(),
            $path === '/api/google/connect' && $m === 'POST' => ['url' => $this->app->google()->authUrl(Google::redirectUri($this->app->cfg->publicUrl))],
            $path === '/api/google/disconnect' && $m === 'POST' => (function () { $this->app->google()->disconnect(); return $this->googleState(); })(),
            $path === '/api/microsoft' => $this->microsoftState(),
            $path === '/api/microsoft/connect' && $m === 'POST' => ['url' => $this->app->microsoft((string)($b['purpose'] ?? ''))->authUrl(Microsoft::redirectUri($this->app->cfg->publicUrl))],
            $path === '/api/microsoft/disconnect' && $m === 'POST' => (function () use ($b) { $this->app->microsoft((string)($b['purpose'] ?? ''))->disconnect(); return $this->microsoftState(); })(),
            $path === '/api/spotify' => $this->spotifyState(),
            $path === '/api/spotify/connect' && $m === 'POST' => ['url' => $this->app->spotify()->authUrl(Spotify::redirectUri($this->app->cfg->publicUrl))],
            $path === '/api/spotify/disconnect' && $m === 'POST' => (function () { $this->app->spotify()->disconnect(); return $this->spotifyState(); })(),
            $path === '/api/legifrance' => ['configured' => $this->app->legifrance()->configured()],
            $path === '/api/legifrance/test' && $m === 'POST' => ['ok' => true, 'message' => $this->app->legifrance()->test()],
            $path === '/api/meaning' && $m === 'GET' => (new Meaning($this->app))->status(),
            $path === '/api/meaning/choose' && $m === 'POST' => (new Meaning($this->app))->choose((string)($b['preset'] ?? '')),
            $path === '/api/meaning/pull' && $m === 'POST' => (function () { $mn = new Meaning($this->app); $mn->startPull($this->app->embedCfg()->embeddingsModel); return ['ok' => true]; })(),
            $path === '/api/meaning/measure' && $m === 'POST' => (function () { set_time_limit(0); return (new Meaning($this->app))->measure(); })(),
            $path === '/api/connectors/packages' => ['packages' => (new ConnectorPackage($this->app))->packages()],
            $path === '/api/connectors/inspect' => (new ConnectorPackage($this->app))->inspect((int)($_GET['file'] ?? 0)),
            $path === '/api/connectors/github' && $m === 'POST' => (function () use ($b) { set_time_limit(300); return (new ConnectorPackage($this->app))->fromGithub((string)($b['url'] ?? '')); })(),
            $path === '/api/connectors/install' && $m === 'POST' => (new ConnectorPackage($this->app))->install((int)($b['file'] ?? 0), (string)($b['name'] ?? ''), (array)($b['env'] ?? [])),
            $path === '/api/connectors/install' && $m === 'GET' => (new ConnectorPackage($this->app))->status(),
            $path === '/api/site-apis' && $m === 'GET' => ['apis' => $this->app->siteApis()->list()],
            $path === '/api/site-apis/key' && $m === 'POST' => (function () use ($b) {
                try { $this->app->siteApis()->setKey((string)($b['name'] ?? ''), (string)($b['key'] ?? '')); } catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
                return ['apis' => $this->app->siteApis()->list()];
            })(),
            $path === '/api/site-apis/remove' && $m === 'POST' => (function () use ($b) {
                if (!$this->app->siteApis()->remove((string)($b['name'] ?? ''))) $this->fail(404, 'not found');
                return ['apis' => $this->app->siteApis()->list()];
            })(),
            $path === '/api/mcp' && $m === 'GET' => $this->connectors(),
            $path === '/api/mcp' && $m === 'POST' => (function () use ($b) { set_time_limit(0); $this->app->mcp()->saveRaw((string)($b['raw'] ?? '')); $this->app->mcp()->refresh(); return $this->connectors(); })(),
            $path === '/api/mcp/remove' && $m === 'POST' => (function () use ($b) { // uninstall (the store's Uninstall): the rest of mcp.json as it is
                $d = json_decode($this->app->mcp()->raw(), true) ?: ['mcpServers' => []]; $n = (string)($b['server'] ?? '');
                if (!isset($d['mcpServers'][$n])) $this->fail(404, 'no such connector');
                unset($d['mcpServers'][$n]);
                $this->app->mcp()->saveRaw(json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); $this->app->mcp()->refresh();
                return $this->connectors();
            })(),
            $path === '/api/store' && $m === 'GET' => (function () { if (isset($_GET['space']) && $_GET['space'] !== '') $this->app->space = (int)$_GET['space']; return (new AppStore($this->app))->view(); })(),
            $path === '/api/store/install' && $m === 'POST' => (function () use ($b) {
                if (isset($_GET['space']) && $_GET['space'] !== '') $this->app->space = (int)$_GET['space'];
                try { $st = new AppStore($this->app); $id = (string)($b['id'] ?? ''); return str_starts_with($id, 'role-') ? ['role' => $st->installRole($id)] : ['app' => $st->install($id)]; } catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
            })(),
            $path === '/api/store/submit' && $m === 'POST' => (function () use ($b) {
                if (isset($_GET['space']) && $_GET['space'] !== '') $this->app->space = (int)$_GET['space'];
                $st = new AppStore($this->app);
                try { return ['item' => isset($b['app']) ? $st->submitApp((int)$b['app'], (string)($b['note'] ?? '')) : (isset($b['role']) ? $st->submitRole((string)$b['role'], (string)($b['note'] ?? '')) : $st->submitConnector((string)($b['connector'] ?? ''), (string)($b['note'] ?? '')))]; }
                catch (\InvalidArgumentException | \RuntimeException $e) { $this->fail(400, $e->getMessage()); }
            })(),
            $path === '/api/store/withdraw' && $m === 'POST' => (function () use ($b) { (new AppStore($this->app))->withdraw((string)($b['key'] ?? '')); return ['outbox' => (new AppStore($this->app))->outbox()]; })(),
            $path === '/api/mcp/read-only' && $m === 'POST' => (function () use ($b) { $this->app->mcp()->setReadOnly((string)($b['server'] ?? ''), is_array($b['tools'] ?? null) ? array_slice($b['tools'], 0, 2000) : (string)($b['tool'] ?? ''), !empty($b['on'])); return $this->connectors(); })(),
            $path === '/api/mcp/oauth/start' && $m === 'POST' => (function () use ($b) {
                $name = (string)($b['server'] ?? '');
                $cfg = $this->app->mcp()->servers()[$name] ?? $this->fail(404, 'no such connector');
                return ['url' => $this->app->mcpOAuth()->start($name, $cfg, $this->app->mcp()->cache()[$name]['auth_meta'] ?? null)];
            })(),
            $path === '/api/oauth/back' && $m === 'POST' => $this->oauthBackRead(),
            $path === '/api/mcp/oauth/forget' && $m === 'POST' => (function () use ($b) { set_time_limit(0); $this->app->mcpOAuth()->forget((string)($b['server'] ?? '')); $this->app->mcp()->refresh(); return $this->connectors(); })(),
            $path === '/api/mcp/refresh' && $m === 'POST' => (function () { set_time_limit(0); $this->app->mcp()->refresh(); return $this->connectors(); })(),
            $path === '/api/shell/check' && $m === 'POST' => (function () { try { return ['ok' => true, 'text' => $this->app->shell()->check()]; } catch (\Throwable $e) { return ['ok' => false, 'text' => $e->getMessage()]; } })(),
            $path === '/api/dav' && $m === 'GET' => (new Dav($this->app))->status(),
            $path === '/api/dav' && $m === 'POST' => (new Dav($this->app))->setMode((string)($b['mode'] ?? '')),
            $path === '/api/dav/unblock' && $m === 'POST' => (new Dav($this->app))->unblock(),
            $path === '/api/dav/password' && $m === 'POST' => (function () use ($b) { $this->checkSecret((string)($b['current'] ?? '')); $d = new Dav($this->app); return ['password' => $d->newPassword()] + $d->status(); })(),
            default => $this->fail(404, 'not found'),
        };
    }

    /** The API of memory, Mind, skills and scripts. */
    private function routeMind(string $m, string $path, array $b): array
    {
        return match (true) {
            $path === '/api/memory' && $m === 'GET' => ['files' => $this->app->pii()->asWritten($this->app->ws->all())], // real text: a look-alike marker in it is shown as written
            $path === '/api/memory/digest' && $m === 'GET' => $this->digest(),
            $path === '/api/memory/compact' && $m === 'POST' => (function () {
                set_time_limit(0);
                $sum = new Summarizer($this->app, true); // asked now: no batch
                $did = $sum->compact(time(), 1, 0, true);
                while ($sum->merge(time())) $did = true;
                return ['done' => $did] + $this->digest();
            })(),
            $path === '/api/memory' && $m === 'POST' => (function () use ($b) { $this->app->ws->write((string)$b['file'], (string)$b['content']); return ['ok' => true]; })(),
            $path === '/api/skills' => ['skills' => $this->app->skills()->all()],
            $path === '/api/roles' && $m === 'GET' => ['roles' => $this->roleCatalog(), 'overlaps' => $this->app->skills()->overlaps(), 'archived' => $this->roleCatalog(true)],
            $path === '/api/roles' && $m === 'POST' => (function () use ($b) {
                // Create a new role from the catalogue — the same path (and duplicate check) as the assistant's role_save tool.
                $name = trim((string)($b['name'] ?? ''));
                $purpose = trim((string)($b['purpose'] ?? ''));
                $content = trim((string)($b['content'] ?? ''));
                if ($name === '' || $purpose === '' || $content === '') $this->fail(422, 'A new role needs a name, a one-line purpose and a brief.');
                if (($this->app->skills()->meta($name)['kind'] ?? '') === 'role') $this->fail(409, 'A role by that name already exists — open it to improve it, or choose another name.');
                $args = ['name' => $name, 'purpose' => $purpose, 'content' => $content];
                foreach (['tier', 'skills', 'tools'] as $k) if (trim((string)($b[$k] ?? '')) !== '') $args[$k] = (string)$b[$k];
                $msg = $this->app->tools->run('role_save', $args);
                $spec = trim((string)($b['specialization'] ?? ''));
                if ($spec !== '' && ($this->app->skills()->meta($name)['kind'] ?? '') === 'role') $this->app->skills()->setField(Skills::slug($name), 'specialization', $spec);
                return ['message' => $msg, 'role' => Skills::slug($name)];
            })(),
            (bool)preg_match('#^/api/roles/([\w-]+)/evaluate$#', $path, $mm) && $m === 'POST' => ['message' => $this->app->tools->run('role_evaluate', ['role' => $mm[1]])],
            (bool)preg_match('#^/api/roles/([\w-]+)/publish$#', $path, $mm) && $m === 'POST' => ['message' => $this->app->tools->run('role_publish', ['role' => $mm[1], 'note' => (string)($b['note'] ?? '')])],
            (bool)preg_match('#^/api/roles/([\w-]+)/improve$#', $path, $mm) && $m === 'POST' => ['message' => $this->app->tools->run('role_improve', ['role' => $mm[1], 'content' => (string)($b['content'] ?? '')])],
            (bool)preg_match('#^/api/roles/([\w-]+)/specialization$#', $path, $mm) && $m === 'POST' => (function () use ($mm, $b) {
                if (($this->app->skills()->meta($mm[1])['kind'] ?? '') !== 'role') $this->fail(404, 'no such role');
                $this->app->skills()->setField($mm[1], 'specialization', (string)($b['specialization'] ?? ''));
                return ['ok' => true];
            })(),
            (bool)preg_match('#^/api/roles/([\w-]+)/archive$#', $path, $mm) && $m === 'POST' => (function () use ($mm, $b) {
                $this->app->skills()->setField($this->roleWritable($mm[1]), 'archived', ($b['on'] ?? true) ? 'true' : '');
                return ['ok' => true];
            })(),
            (bool)preg_match('#^/api/roles/([\w-]+)/delete$#', $path, $mm) && $m === 'POST' => (function () use ($mm) {
                $role = $this->roleWritable($mm[1]);
                if ($this->app->assessor()->runCount($role) > 0) $this->fail(409, 'This role has history; archive it to keep that history instead of deleting it.');
                $this->app->skills()->delete($role);
                return ['ok' => true];
            })(),
            $path === '/api/mind' && $m === 'GET' => $this->app->mind()->overview(),
            (bool)preg_match('#^/api/mind/(\d+)$#', $path, $mm) && $m === 'GET' => ['evidence' => $this->app->mind()->evidence((int)$mm[1])],
            (bool)preg_match('#^/api/mind/(\d+)/forget$#', $path, $mm) && $m === 'POST' => ['ok' => $this->app->mind()->forget((int)$mm[1])],
            $path === '/api/mind/reflect' && $m === 'POST' => (function () {
                $mind = $this->app->mind();
                if (!$mind->enabled()) $this->fail(400, 'Learning is off (Settings → Learning, backups, updates).');
                return $mind->overview() + ['done' => $mind->thinkNow(time())];
            })(),
            (bool)preg_match('#^/api/skills/([\w-]+)$#', $path, $mm) && $m === 'GET' => ['content' => $this->app->skills()->raw($mm[1]) ?? $this->fail(404, 'no such skill')],
            (bool)preg_match('#^/api/skills/([\w-]+)$#', $path, $mm) && $m === 'POST' => (function () use ($mm, $b) { $this->app->skills()->writeRaw($mm[1], (string)($b['content'] ?? '')); return ['ok' => true]; })(),
            (bool)preg_match('#^/api/skills/([\w-]+)/delete$#', $path, $mm) && $m === 'POST' => ['ok' => $this->app->skills()->delete($mm[1])],
            $path === '/api/scripts' && $m === 'POST' => (function () use ($b) {
                try { return ['name' => $this->app->scripts()->import((string)($b['content'] ?? ''), (string)($b['name'] ?? ''))]; }
                catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
            })(),
            $path === '/api/scripts' => ['enabled' => $this->app->shell()->enabled(), 'scripts' => $this->app->scripts()->all()],
            (bool)preg_match('#^/api/scripts/([\w-]+)$#', $path, $mm) && $m === 'GET' => ['content' => $this->app->scripts()->read($mm[1]) ?? $this->fail(404, 'no such script')],
            (bool)preg_match('#^/api/scripts/([\w-]+)$#', $path, $mm) && $m === 'POST' => (function () use ($mm, $b) {
                try { $this->app->scripts()->writeRaw($mm[1], (string)($b['content'] ?? '')); } catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
                return ['ok' => true];
            })(),
            (bool)preg_match('#^/api/scripts/([\w-]+)/delete$#', $path, $mm) && $m === 'POST' => ['ok' => $this->app->scripts()->delete($mm[1])],
            default => $this->fail(404, 'not found'),
        };
    }

    /**
     * One aggregate for the roles catalogue (Agents): every `kind: role` file, with its header
     * (tier/scope/version/protected) joined to the Assessor's own numbers (acceptance, mean cost, run
     * count, last run, trend + sparkline, golden cases, overlap). No new metrics are computed here —
     * the same numbers the A/B gate uses — so improving a role improves everywhere.
     */
    private function roleCatalog(bool $archived = false): array
    {
        $this->app->assessor()->seed(); // role #0 is always in the catalogue
        $skills = $this->app->skills();
        $assessor = $this->app->assessor();
        $out = [];
        foreach ($skills->all(true) as $s) {
            if (($s['archived'] ?? false) !== $archived) continue;
            $meta = $skills->meta($s['name']);
            if (($meta['kind'] ?? 'skill') !== 'role') continue;
            $h = $assessor->health($s['name']);
            $out[] = [
                'name' => $s['name'], 'description' => $s['description'],
                'tier' => $meta['tier'] ?? 'standard', 'scope' => $meta['scope'] ?? 'private',
                'specialization' => trim((string)($meta['specialization'] ?? '')),
                'version' => (int)($meta['version'] ?? 1),
                'protected' => ($meta['protected'] ?? '') === '1' || $assessor->isProtected($s['name']),
                'published' => ($meta['scope'] ?? 'private') === 'shared',
                'archived' => $archived,
                'skills' => array_values(array_filter(array_map('trim', explode(',', (string)($meta['skills'] ?? ''))))),
                'tools' => array_values(array_filter(array_map('trim', explode(',', (string)($meta['tools'] ?? ''))))),
                'runs' => $h['runs'], 'acceptance' => $h['acceptance'], 'cost_mean' => $h['cost_mean'],
                'trend' => $h['trend'], 'series' => $h['series'], 'last' => $h['last'],
                'cases' => $h['cases'], 'metrics' => $h['metrics'], 'overlap' => $h['duplicates'],
            ];
        }
        usort($out, fn($a, $b) => $b['runs'] <=> $a['runs'] ?: strcmp($a['name'], $b['name']));
        return $out;
    }

    /** Guard shared by the write endpoints: 404 on a non-role, 403 on a protected one (the assessor). Returns the slug. */
    private function roleWritable(string $role): string
    {
        $meta = $this->app->skills()->meta($role);
        if (($meta['kind'] ?? '') !== 'role') $this->fail(404, 'no such role');
        if (($meta['protected'] ?? '') === '1' || $this->app->assessor()->isProtected($role)) $this->fail(403, 'This role is protected; its lifecycle is yours to manage directly.');
        return $role;
    }

    /** The API of the library, files, shares and privacy. */
    private function routeLibrary(string $m, string $path, array $b): array
    {
        return match (true) {
            $path === '/api/library' => $this->app->library()->list((string)($_GET['folder'] ?? '/'), !empty($_GET['flat'])) + ['stats' => $this->app->library()->stats(), 'shared' => $this->app->shares()->sharedIndex(), 'guests' => $this->app->cfg->guests ? $this->app->guests()->openFolders() : null,
                'level' => $this->app->privacy()->folderLevel(Library::normalize((string)($_GET['folder'] ?? '/')))],
            $path === '/api/privacy/eu-allow' && $m === 'POST' => $this->euAllow($b),
            $path === '/api/privacy' => $this->app->privacy()->overview() + ['journal' => $this->app->privacy()->journal(), 'eu_would' => $this->app->privacy()->euWould(), 'eu_lock' => ['on' => $this->app->cfg->sovereignOnly, 'mode' => $this->app->cfg->euLockMode, 'locked' => in_array('TALIXIO_EU_LOCK_HOSTS', Settings::locked(), true)]],
            $path === '/api/shares' && $m === 'GET' => ['shares' => $this->app->shares()->list((string)($_GET['scope'] ?? 'active'), isset($_GET['file']) ? (int)$_GET['file'] : null, isset($_GET['folder']) ? (string)$_GET['folder'] : null),
                'base' => $this->app->shares()->baseUrl(),
                'level' => $this->app->privacy()->folderLevel(isset($_GET['file']) ? (string)($this->app->files()->get((int)$_GET['file'])['folder'] ?? '/') : Library::normalize((string)($_GET['folder'] ?? '/')))],
            $path === '/api/shares' && $m === 'POST' => ['share' => $this->app->shares()->create(isset($b['file']) ? ['file' => (int)$b['file']] : ['folder' => (string)($b['folder'] ?? '')], $b)],
            (bool)preg_match('#^/api/shares/(\d+)$#', $path, $mm) && $m === 'POST' => ['share' => $this->app->shares()->update((int)$mm[1], $b)],
            (bool)preg_match('#^/api/shares/(\d+)/revoke$#', $path, $mm) && $m === 'POST' => ['ok' => $this->app->shares()->revoke((int)$mm[1])],
            (bool)preg_match('#^/api/shares/(\d+)/log$#', $path, $mm) => ['log' => $this->app->shares()->accessLog((int)$mm[1])],
            // people invited to folders (Guests): made and changed by you only, from here
            $path === '/api/guests' && $m === 'GET' => ['on' => $this->app->guests()->on(), 'guests' => $this->app->guests()->all(), 'base' => $this->app->shares()->baseUrl()],
            $path === '/api/guests' && $m === 'POST' => $this->app->guests()->invite((string)($b['name'] ?? ''), (string)($b['email'] ?? ''), (string)($b['folder'] ?? ''), !empty($b['add']), (int)($b['days'] ?? 90)),
            $path === '/api/guests/log' => ['log' => $this->app->guests()->journal(isset($_GET['id']) ? (int)$_GET['id'] : null)],
            (bool)preg_match('#^/api/guests/(\d+)/(folder|until|link|pause|resume|remove)$#', $path, $mm) && $m === 'POST' => $this->guestAction((int)$mm[1], $mm[2], $b),
            $path === '/api/library/tree' => ['tree' => $this->app->library()->tree(), 'stats' => $this->app->library()->stats(),
                // 1.235.0: what others changed in 7 days and the person has not opened (the badge of « Recent changes »)
                'unseen' => Privacy::forPerson(fn() => count(array_filter($this->app->library()->recent(168, false), fn($r) => $r['unseen'])))],
            // mode=quick: keywords only, at once; then the full search (with meaning) completes it. more: a full search would add something
            $path === '/api/library/find-regex' => $this->app->library()->findRegex((string)($_GET['q'] ?? ''), (string)($_GET['folder'] ?? '/')),
            $path === '/api/files/bulk' && $m === 'POST' => $this->bulkFiles(array_map('intval', (array)($b['ids'] ?? [])), (string)($b['action'] ?? ''), $b),
            $path === '/api/library/search' => ['results' => Privacy::forPerson(fn() => $this->app->library()->search((string)($_GET['q'] ?? ''), (string)($_GET['folder'] ?? '/'), 30, ($_GET['mode'] ?? '') !== 'quick')),
                'names' => $this->app->library()->find((string)($_GET['q'] ?? ''), 20, (string)($_GET['folder'] ?? '/')),
                'more' => ($_GET['mode'] ?? '') === 'quick' && $this->app->recall()->meaningEnabled()],
            $path === '/api/library/folder' && $m === 'POST' => ['folder' => $this->app->library()->createFolder((string)($b['path'] ?? ''))],
            $path === '/api/library/folder/move' && $m === 'POST' => ['folder' => $this->app->library()->moveFolder((string)($b['from'] ?? ''), (string)($b['to'] ?? ''))],
            $path === '/api/library/folder/delete' && $m === 'POST' => ['deleted_files' => $this->app->library()->deleteFolder((string)($b['path'] ?? ''), !empty($b['recursive']))],
            $path === '/api/library/recent' && $m === 'GET' => Privacy::forPerson(fn() => ['items' => $this->app->library()->recent((int)($_GET['hours'] ?? 24))]) + $this->app->library()->changeSettings(),
            $path === '/api/library/favs' && $m === 'GET' => Privacy::forPerson(fn() => $this->app->library()->favourites()),
            $path === '/api/library/favs' && $m === 'POST' => Privacy::forPerson(fn() => $this->app->library()->favourites($b)),
            $path === '/api/library/recents' && $m === 'GET' => Privacy::forPerson(fn() => $this->app->library()->recents()),
            $path === '/api/library/opened' && $m === 'POST' => (function () use ($b) {
                if ((int)($b['id'] ?? 0) <= 0) $this->fail(400, 'no file');
                $this->app->library()->opened((int)$b['id']); return ['ok' => true];
            })(),
            $path === '/api/library/recent/settings' && $m === 'POST' => $this->app->library()->changeSettings($b),
            $path === '/api/library/recent/seen' && $m === 'POST' => (function () use ($b) { $this->app->library()->seen(isset($b['id']) ? (int)$b['id'] : null); return ['ok' => true]; })(),
            $path === '/api/library/trash' => ['items' => $this->app->library()->trash(), 'days' => Library::TRASH_DAYS],
            $path === '/api/library/trash/restore' && $m === 'POST' => $this->app->library()->restore(isset($b['id']) ? (int)$b['id'] : null, (string)($b['folder'] ?? ''), (int)($b['at'] ?? 0)),
            $path === '/api/library/trash/empty' && $m === 'POST' => ['deleted' => $this->app->library()->purgeTrash(null)],
            $path === '/api/library/note' && $m === 'POST' => (function () use ($b) {
                $f = $this->app->library()->saveNote((string)($b['folder'] ?? Library::NOTES), (string)($b['name'] ?? ''), (string)($b['content'] ?? ''),
                    isset($b['id']) ? (int)$b['id'] : null, isset($b['rev']) ? (string)$b['rev'] : null, substr((string)($b['draft'] ?? ''), 0, 80));
                return ['file' => $this->fileInfo($f), 'rev' => Library::rev($f)]; // 1.99.0: the content saved, for the next save
            })(),
            // 1.99.0 (task 4.2): who else has the file open (other windows, other devices) and whether it changed since
            (bool)preg_match('#^/api/files/(\d+)/presence$#', $path, $mm) && $m === 'POST' => $this->app->presence()->beat((int)$mm[1], (string)($b['tab'] ?? ''), (string)($b['device'] ?? ''), !empty($b['editing']), !empty($b['gone'])),
            (bool)preg_match('#^/api/files/(\d+)/text$#', $path, $mm) => $this->fileText((int)$mm[1]),
            (bool)preg_match('#^/api/files/(\d+)/preview$#', $path, $mm) => $this->filePreview((int)$mm[1]),
            (bool)preg_match('#^/api/files/(\d+)/(move|rename|delete|reindex|copy)$#', $path, $mm) && $m === 'POST' => $this->fileAction((int)$mm[1], $mm[2], $b),
            (bool)preg_match('#^/api/files/(\d+)/export/(pdf|docx)$#', $path, $mm) && $m === 'POST' => $this->exportFile((int)$mm[1], $mm[2], (string)($b['look'] ?? '')),
            (bool)preg_match('#^/api/files/(\d+)/versions$#', $path, $mm) => ['versions' => $this->app->files()->versions((int)($this->app->files()->get((int)$mm[1]) ?? $this->fail(404, 'not found'))['id'])],
            (bool)preg_match('#^/api/files/(\d+)/versions/(\d+)/restore$#', $path, $mm) && $m === 'POST' => ['file' => $this->fileInfo($this->app->files()->restoreVersion((int)$mm[1], (int)$mm[2]))],
            (bool)preg_match('#^/api/files/(\d+)/pdf-save$#', $path, $mm) && $m === 'POST' => $this->pdfSave((int)$mm[1]),
            // 1.98.0: the assistant's change to the open document, given back whole (DocEdit); nothing is written
            (bool)preg_match('#^/api/files/(\d+)/propose$#', $path, $mm) && $m === 'POST' => $this->app->docEdit()->propose((int)$mm[1], (string)($b['instruction'] ?? ''), (string)($b['content'] ?? ''), (int)($b['space'] ?? 0), (string)($b['passage'] ?? '')),
            // 1.260.0: the legal references of a document, then their answer at the source, a few at a time (LawCheck)
            (bool)preg_match('#^/api/files/(\d+)/references$#', $path, $mm) && $m === 'GET' => $this->app->lawCheck()->references((int)$mm[1]),
            (bool)preg_match('#^/api/files/(\d+)/references/check$#', $path, $mm) && $m === 'POST' => $this->app->lawCheck()->check((int)$mm[1], array_map('strval', (array)($b['ids'] ?? []))),
            $path === '/api/files/office-new' && $m === 'POST' => ['file' => $this->fileInfo($this->app->collabora()->create((string)($b['folder'] ?? ''), (string)($b['name'] ?? ''), (string)($b['kind'] ?? '')))], // 1.97.0
            (bool)preg_match('#^/api/files/(\d+)/office$#', $path, $mm) && $m === 'POST' => $this->app->collabora()->open((int)$mm[1], $this->wopiBase(), I18n::lang($this->app), (string)($b['device'] ?? '')),
            (bool)preg_match('#^/api/files/(\d+)/annotations$#', $path, $mm) => $m === 'POST' ? $this->app->annotations()->add((int)$mm[1], $b) : $this->app->annotations()->list((int)$mm[1]),
            (bool)preg_match('#^/api/files/(\d+)/annotations/(\d+)$#', $path, $mm) && $m === 'POST' => $this->app->annotations()->update((int)$mm[1], (int)$mm[2], $b),
            (bool)preg_match('#^/api/files/(\d+)/annotations/(\d+)/delete$#', $path, $mm) && $m === 'POST' => $this->app->annotations()->delete((int)$mm[1], (int)$mm[2]),
            (bool)preg_match('#^/api/files/(\d+)/annotations/(\d+)/comments$#', $path, $mm) && $m === 'POST' => $this->app->annotations()->comment((int)$mm[1], (int)$mm[2], $b),
            (bool)preg_match('#^/api/files/(\d+)/annotations/(\d+)/comments/(\d+)$#', $path, $mm) && $m === 'POST' => $this->app->annotations()->editComment((int)$mm[1], (int)$mm[2], (int)$mm[3], $b),
            (bool)preg_match('#^/api/files/(\d+)/annotations/(\d+)/comments/(\d+)/delete$#', $path, $mm) && $m === 'POST' => $this->app->annotations()->uncomment((int)$mm[1], (int)$mm[2], (int)$mm[3]),
            (bool)preg_match('#^/api/files/(\d+)/as-script$#', $path, $mm) && $m === 'POST' => $this->fileAsScript((int)$mm[1]),
            (bool)preg_match('#^/api/files/(\d+)/contribute$#', $path, $mm) && $m === 'POST' => $this->fileContribute((int)$mm[1], $b),
            (bool)preg_match('#^/api/files/(\d+)/file-it$#', $path, $mm) && $m === 'POST' => ['file' => $this->fileInfo((new Filing($this->app))->apply((int)$mm[1],
                isset($b['folder']) ? (string)$b['folder'] : null, isset($b['name']) ? (string)$b['name'] : null))],
            (bool)preg_match('#^/api/files/(\d+)/dismiss$#', $path, $mm) && $m === 'POST' => (function () use ($mm) { (new Filing($this->app))->dismiss((int)$mm[1]); return ['ok' => true]; })(),
            (bool)preg_match('#^/api/files/(\d+)/suggest$#', $path, $mm) && $m === 'POST' => (function () use ($mm) { set_time_limit(120); return ['suggestion' => (new Filing($this->app))->suggest((int)$mm[1])]; })(),
            $path === '/api/library/file-all' && $m === 'POST' => (function () {
                $n = 0; $filing = new Filing($this->app);
                foreach ($this->app->library()->list(Library::INBOX)['files'] as $f) if ($f['suggestion']) { $filing->apply($f['id']); $n++; }
                return ['filed' => $n];
            })(),
            default => $this->fail(404, 'not found'),
        };
    }

    private function connectors(): array
    {
        $mcp = $this->app->mcp(); $cache = $mcp->cache(); $out = [];
        foreach ($mcp->servers() as $name => $srv) {
            $c = $cache[$name] ?? null;
            $signed = isset($srv['url']) && $this->app->mcpOAuth()->signedIn($name);
            $reads = array_map('strval', (array)($srv['read_only'] ?? []));
            try { $box = isset($srv['url']) ? null : Mcp::sandboxed($srv); } catch (\RuntimeException) { $box = false; }
            $out[] = ['name' => $name, 'kind' => isset($srv['url']) ? 'remote' : 'local', 'trust' => ($srv['trust'] ?? '') === 'all' ? 'all' : 'read', 'sandbox' => $box,
                'auth' => $signed ? 'signed_in' : (!empty($c['auth']) || !empty($srv['oauth']) ? 'needed' : null), 'signed_in_at' => $signed ? $this->app->mcpOAuth()->account($name) : null,
                'error' => $c['error'] ?? ($c ? null : 'not checked yet'), 'at' => $c['at'] ?? null, 'about' => (string)($c['about'] ?? ''),
                'tools' => array_map(fn($t) => ['name' => Mcp::toolName($name, (string)$t['name']), 'title' => (string)($t['title'] ?? $t['name']),
                    'tool' => (string)$t['name'], 'read_only' => in_array((string)$t['name'], $reads, true), 'says_read_only' => Mcp::saysReadOnly($t),
                    'kind' => Mcp::guessKind($t), 'description' => mb_substr(trim((string)($t['description'] ?? '')), 0, 400)], $c['tools'] ?? [])];
        }
        return ['raw' => $mcp->raw(), 'servers' => $out, 'shell' => ['mode' => $this->app->cfg->shell, 'installed' => Shell::binary() !== null, 'blocked' => Shell::blocked()]];
    }

    private function googleState(): array
    {
        $g = $this->app->google(); $t = $g->tokens(); $cals = [];
        if ($g->connected()) { try { $cals = array_column($g->calendars(), 'name'); } catch (\Throwable $e) { $err = $e->getMessage(); } }
        return ['configured' => $g->configured(), 'connected' => $g->connected(), 'email' => $t['email'] ?? '', 'calendars' => $cals, 'error' => $err ?? null, 'redirect' => Google::redirectUri($this->app->cfg->publicUrl)];
    }

    /** Google sends the user back here after consent (the one-time state proves it was started from the app). */
    private function googleCallback(): void
    {
        $msg = 'connected';
        try {
            $this->app->google()->finish((string)($_GET['code'] ?? ''), (string)($_GET['state'] ?? ''), (string)($_GET['error'] ?? ''));
        } catch (\Throwable $e) {
            Log::warn("google: {$e->getMessage()}");
            $msg = $e->getMessage();
        }
        $this->oauthBack('google', $msg);
    }

    /** The way back from a sign-in page. Its message stays here, read once by the app (POST /api/oauth/back): the address the
     *  browser lands on carries none, so a link made elsewhere cannot show its own words in the app (audit, lot 6). */
    private function oauthBack(string $for, string $msg, string $purpose = ''): void
    {
        $this->app->store->set('oauth_back', json_encode(['for' => $for, 'msg' => $msg, 'purpose' => $purpose, 'ts' => time()]));
        header('Location: ' . Config::basePath() . '/?' . $for . '=back#settings', true, 303);
    }

    private function oauthBackRead(): array
    {
        $b = json_decode((string)$this->app->store->get('oauth_back'), true);
        $this->app->store->set('oauth_back', '');
        return is_array($b) && ($b['ts'] ?? 0) > time() - 600 ? ['for' => (string)$b['for'], 'msg' => (string)$b['msg'], 'purpose' => (string)$b['purpose']] : ['for' => null];
    }

    private function microsoftState(): array
    {
        $ms = $this->app->microsoft(); $t = $ms->tokens();
        $mail = [];
        foreach (['email', 'mailbox'] as $p) { $x = $this->app->microsoft($p); $mail[$p] = ['connected' => $x->connected(), 'email' => $x->tokens()['email'] ?? '', 'error' => $x->lastError()]; }
        return ['configured' => $ms->configured(), 'connected' => $ms->connected(), 'email' => $t['email'] ?? '', 'redirect' => Microsoft::redirectUri($this->app->cfg->publicUrl), 'error' => $ms->lastError(), 'mail' => $mail];
    }

    /** Microsoft sends the user back here after sign-in (the one-time state proves it was started from the app). */
    private function microsoftCallback(): void
    {
        $msg = 'connected'; $ms = $this->app->microsoft();
        try {
            $ms->finish((string)($_GET['code'] ?? ''), (string)($_GET['state'] ?? ''), (string)($_GET['error_description'] ?? $_GET['error'] ?? ''));
        } catch (\Throwable $e) {
            Log::warn("microsoft: {$e->getMessage()}");
            $msg = $e->getMessage();
            $this->app->microsoft($ms->finished)->failed($msg); // kept under the button: the message after the redirect is easy to miss
        }
        $this->oauthBack('microsoft', $msg, $ms->finished);
    }

    /** Tasks board. The app acts as "you" and may change any space's cards. */
    /** The Apps menu: list, review and approve, the data and store calls the app's frame relays, the examples. */
    private function apps(string $m, string $path, array $b): array
    {
        $ap = $this->app->apps();
        if (isset($_GET['space']) && $_GET['space'] !== '') $this->app->space = (int)$_GET['space'];
        if ($path === '/api/apps' && $m === 'GET') return ['apps' => $ap->list(), 'examples' => array_map(fn($k, $e) => ['key' => $k, 'name' => $e['name'], 'icon' => $e['icon'], 'description' => $e['description']], array_keys(Apps::EXAMPLES), Apps::EXAMPLES)];
        if ($path === '/api/apps/example' && $m === 'POST') {
            $e = Apps::EXAMPLES[(string)($b['key'] ?? '')] ?? $this->fail(404, 'no such example');
            return ['app' => $ap->save($e, 'you')];
        }
        if ($path === '/api/apps/blocks' && $m === 'GET') { // 1.238.0: what a dashboard can show, and what is connected
            $on = $this->app->figures()->available();
            return ['blocks' => array_map(fn($k, $f) => ['key' => $k, 'title' => I18n::t($this->app, $f[0]), 'on' => in_array($k, $on, true)], array_keys(Figures::ALL), Figures::ALL)];
        }
        if ($path === '/api/apps/dashboard' && $m === 'POST') {
            try { return ['app' => $this->app->dashboard()->save((string)($b['title'] ?? ''), (array)($b['blocks'] ?? []), 'you', isset($b['id']) ? (int)$b['id'] : null)]; }
            catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
        }
        if ($path === '/api/apps/import' && $m === 'POST') {
            try { return ['app' => $ap->import($b)]; } catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
        }
        if (!preg_match('#^/api/apps/(\d+)(?:/(approve|delete|data|state|package|send-ticket))?$#', $path, $mm)) $this->fail(404, 'not found');
        $id = (int)$mm[1]; $op = $mm[2] ?? '';
        try {
            return match (true) {
                $op === '' && $m === 'GET' => (function () use ($ap, $id) { $a = $ap->get($id) ?? $this->fail(404, 'no such app'); return ['app' => $a, 'needs' => $ap->needs($a), 'dashboard' => Dashboard::is($a)]; })(),
                $op === 'package' && $m === 'GET' => ['package' => $ap->export($id)],
                $op === 'send-ticket' && $m === 'POST' => ['package' => $ap->export($id)] + $this->app->links()->importTicket((string)($b['to'] ?? ''), 'app'),
                $op === 'approve' && $m === 'POST' => (function () use ($ap, $id) { $ap->approve($id); return ['app' => $ap->get($id)]; })(),
                $op === 'delete' && $m === 'POST' => ['ok' => $ap->delete($id)],
                $op === 'data' && $m === 'POST' => ['result' => $ap->data($id, (string)($b['name'] ?? ''), (array)($b['params'] ?? []))],
                $op === 'state' && $m === 'POST' => ['result' => $ap->state($id, (string)($b['key'] ?? ''), $b['value'] ?? null, !empty($b['write']))],
                default => $this->fail(405, 'method not allowed'),
            };
        } catch (\InvalidArgumentException | \RuntimeException $e) { $this->fail(400, $e->getMessage()); }
    }

    /** An app of the Apps menu: its own opaque origin, only the kit's and its own scripts, no network, framed by the app only. */
    private function serveApp(int $id): void
    {
        if (isset($_GET['space']) && $_GET['space'] !== '') $this->app->space = (int)$_GET['space'];
        $a = $this->app->apps()->get($id) ?? $this->fail(404, 'not found');
        if (($a['status'] ?? '') === 'pending') { // not approved yet: its code does not run, even opened directly (audit S17)
            while (ob_get_level() > 0) ob_end_clean();
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8'); header("Content-Security-Policy: default-src 'none'; sandbox");
            echo 'This app waits for your approval: it does not run before.';
            return;
        }
        $nonce = base64_encode(random_bytes(16));
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: text/html; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header("Content-Security-Policy: default-src 'none'; script-src 'nonce-$nonce'; style-src 'unsafe-inline'; img-src data: blob:; font-src data:; connect-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'; sandbox allow-scripts allow-forms");
        header('Referrer-Policy: no-referrer');
        echo $this->app->apps()->page($a, $nonce);
    }

    private function board(string $m, string $path, array $b): array
    {
        $bd = $this->app->board();
        $card = fn(array $c) => $c + ['warnings' => $bd->warnings($c)];
        $brief = fn(int $id) => ($x = $bd->get($id)) ? $bd->brief($x) : null;
        if ($path === '/api/board' && $m === 'GET') {
            $f = ['space' => $_GET['space'] ?? null, 'tag' => $_GET['tag'] ?? '', 'q' => $_GET['q'] ?? '', 'done_days' => (int)($_GET['done_days'] ?? 14)];
            $cards = array_map($card, $bd->list($f));
            $codes = [];
            foreach ($cards as $c) foreach ([...$c['depends_on'], ...$c['blocks']] as $d) $codes[$d] ??= $brief($d);
            return ['cards' => $cards, 'statuses' => Board::STATUSES, 'tags' => $bd->tags(($f['space'] ?? '') === '' ? null : (int)$f['space']),
                'refs' => array_filter($codes), 'prefix' => ($f['space'] ?? '') === '' ? null : $bd->prefix((int)$f['space'])];
        }
        if ($path === '/api/board' && $m === 'POST') return ['card' => $card($bd->create($b, (int)($b['space'] ?? 0)))];
        if ($path === '/api/board/portfolio') {
            $cards = array_map($card, $bd->list(['open' => true, 'global' => true, 'space' => isset($_GET['space']) && $_GET['space'] !== '' ? (int)$_GET['space'] : null]));
            $codes = [];
            foreach ($cards as $c) foreach ([...$c['depends_on'], ...$c['blocks']] as $d) $codes[$d] ??= $brief($d);
            return ['cards' => $cards, 'refs' => array_filter($codes)];
        }
        if ($path === '/api/board/calendar') {
            $from = (string)($_GET['from'] ?? date('Y-m-01')); $to = (string)($_GET['to'] ?? date('Y-m-t'));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $this->fail(400, 'bad dates');
            $cards = array_map($card, $bd->inRange($from, $to, isset($_GET['space']) && $_GET['space'] !== '' ? (int)$_GET['space'] : null));
            $events = [];
            if (!empty($_GET['events']) && $this->app->calendar()->enabled()) {
                try { $events = array_map(fn($e) => array_intersect_key($e, array_flip(['title', 'start', 'end', 'all_day', 'location', 'calendar'])), $this->app->calendar()->events(strtotime($from), strtotime("$to +1 day"))); }
                catch (\Throwable $e) { $eventsError = $e->getMessage(); }
            }
            return ['cards' => $cards, 'events' => $events, 'events_error' => $eventsError ?? null, 'calendar' => $this->app->calendar()->enabled(),
                'google' => $this->app->google()->connected() && $this->app->cfg->tasksGoogle, 'outlook' => $this->app->microsoft()->connected() && $this->app->cfg->tasksGoogle];
        }
        if ($path === '/api/board/ics' && $m === 'GET') return ['url' => $this->baseUrl() . '/cal/tasks-' . $bd->icsToken() . '.ics'];
        if ($path === '/api/board/ics' && $m === 'POST') return ['url' => $this->baseUrl() . '/cal/tasks-' . $bd->icsToken(true) . '.ics'];
        if ($path === '/api/board/trash') return ['cards' => $bd->list(['trash' => true])];
        if ($path === '/api/board/recent') return ['changes' => $bd->recent(isset($_GET['space']) && $_GET['space'] !== '' ? (int)$_GET['space'] : null)];
        if ($path === '/api/board/find') return ['cards' => array_map($bd->brief(...), array_slice($bd->list(['q' => (string)($_GET['q'] ?? ''), 'done_days' => 365]), 0, 20))];
        if ($path === '/api/board/order' && $m === 'POST') { $bd->setGlobalOrder((array)($b['ids'] ?? [])); return ['ok' => true]; }
        if (preg_match('#^/api/board/undo/(\d+)$#', $path, $mm) && $m === 'POST') return ['card' => $card($bd->undo((int)$mm[1]))];
        if (preg_match('#^/api/board/time/(\d+)/delete$#', $path, $mm) && $m === 'POST') { $bd->deleteTime((int)$mm[1]); return ['ok' => true]; }
        if (!preg_match('#^/api/board/(\d+)(?:/(\w+))?$#', $path, $mm)) $this->fail(404, 'not found');
        $id = (int)$mm[1]; $act = $mm[2] ?? '';
        if ($act === '' && $m === 'GET') {
            $c = $bd->get($id) ?? $this->fail(404, 'no such task');
            return ['card' => $card($c), 'can_invite' => $bd->canInvite(), 'history' => $bd->history($id), 'time' => $bd->timeEntries($id),
                'depends_on' => array_values(array_filter(array_map($brief, $c['depends_on']))), 'blocks' => array_values(array_filter(array_map($brief, $c['blocks'])))];
        }
        if ($m !== 'POST') $this->fail(405, 'method not allowed');
        return match ($act) {
            '' => ['card' => $card($bd->update($id, $b, 'you', isset($b['version']) ? (int)$b['version'] : null))],
            'move' => ['card' => $card($bd->move($id, (string)($b['status'] ?? ''), isset($b['before']) ? (int)$b['before'] : null))],
            'delete' => ['waiting' => $bd->delete($id)],
            'restore' => ['card' => $card($bd->restore($id))],
            'invite' => ['result' => $bd->invite($id, !empty($b['cancel']))],
            'time' => ['card' => $card($bd->addTime($id, $b['hours'] ?? null, (string)($b['day'] ?? ''), (string)($b['note'] ?? '')))],
            'unrank' => (function () use ($bd, $id) { $bd->clearGlobalRank($id); return ['ok' => true]; })(),
            default => $this->fail(404, 'not found'),
        };
    }

    private function baseUrl(): string { return preg_replace('#/api/google/callback$#', '', Google::redirectUri($this->app->cfg->publicUrl)); }

    /** The private calendar link of the tasks shown in the calendar (the token in the address is the password). */
    private function tasksIcs(string $token): void
    {
        $bd = $this->app->board();
        $saved = $this->app->store->get('tasks_ics_token');
        if ($saved === '' || !hash_equals($saved, $token)) { http_response_code(404); echo 'Not found'; return; }
        header('Content-Type: text/calendar; charset=utf-8');
        header('Cache-Control: private, max-age=300');
        echo $bd->ics();
    }

    /** Back from a connector's sign-in page (no session cookie here: the one-time state proves it was started from the app). */
    private function mcpOAuthCallback(): void
    {
        $msg = '';
        try {
            $error = isset($_GET['error']) ? $_GET['error'] . (isset($_GET['error_description']) ? ' (' . $_GET['error_description'] . ')' : '') : '';
            $name = $this->app->mcpOAuth()->finish((string)($_GET['code'] ?? ''), (string)($_GET['state'] ?? ''), (string)$error);
            set_time_limit(0);
            $cache = $this->app->mcp()->refresh();
            $msg = !empty($cache[$name]['error']) ? "$name: signed in, but " . $cache[$name]['error'] : "connected:$name";
        } catch (\Throwable $e) {
            Log::warn("mcp oauth: {$e->getMessage()}");
            $msg = $e->getMessage();
        }
        $this->oauthBack('mcp', $msg);
    }

    private function spotifyState(): array
    {
        $sp = $this->app->spotify(); $t = $sp->tokens(); $devices = [];
        if ($sp->connected()) { try { $devices = array_column($sp->devices(), 'name'); } catch (\Throwable $e) { $err = $e->getMessage(); } }
        return ['configured' => $sp->configured(), 'connected' => $sp->connected(), 'name' => $t['name'] ?? '', 'premium' => $t['premium'] ?? null,
            'devices' => $devices, 'error' => $err ?? null, 'redirect' => Spotify::redirectUri($this->app->cfg->publicUrl)];
    }

    /** Spotify sends the user back here after consent (the one-time state proves it was started from the app). */
    private function spotifyCallback(): void
    {
        $msg = 'connected';
        try {
            $this->app->spotify()->finish((string)($_GET['code'] ?? ''), (string)($_GET['state'] ?? ''), (string)($_GET['error'] ?? ''));
        } catch (\Throwable $e) {
            Log::warn("spotify: {$e->getMessage()}");
            $msg = $e->getMessage();
        }
        $this->oauthBack('spotify', $msg);
    }

    private function heartbeats(): array
    {
        $c = $this->app->cfg; $last = (int)$this->app->store->get('heartbeat_last', '0');
        return ['checks' => $this->app->store->heartbeats(60), 'minutes' => $c->heartbeatMinutes, 'checklist' => $this->app->ws->hasContent('HEARTBEAT.md'),
            'next' => $c->heartbeatMinutes > 0 && $this->app->ws->hasContent('HEARTBEAT.md') ? max(time(), $last + $c->heartbeatMinutes * 60) : null];
    }

    private function status(): array
    {
        $c = $this->app->cfg;
        $seen = (int)$this->app->store->get('worker_seen', '0');
        return ['name' => $c->name, 'provider' => $c->provider, 'model' => $c->tier('standard')->label(), 'timezone' => $c->timezone,
            'tiers' => array_map(fn(Tier $t) => $t->label(), $c->tiers), 'budget' => $this->app->budget()->status(),
            'embeddings' => $c->embeddings, 'max_parallel_jobs' => $c->maxParallelJobs, 'job_max_usd' => $c->jobMaxUsd, 'job_max_usd_limit' => $c->jobMaxUsdLimit, 'job_effort' => $c->jobEffort,
            'version' => Version::get()['number'], 'version_label' => Version::get()['label'],
            'worker_online' => time() - $seen < 90, 'search' => $c->search, 'pending_approvals' => count($this->app->approvals()->pending()), 'notifications_unread' => $this->app->notifier()->unread(), 'agents_need' => $this->app->agentHub()->needCount(),
            'channels' => ['web' => true, 'telegram' => $c->telegramToken !== '', 'email' => $this->app->email()->canReceive(),
                'signal' => $this->app->signal()->enabled(), 'ntfy' => $c->ntfyUrl !== ''],
            'heartbeat_minutes' => $c->heartbeatMinutes, 'paused' => Transfer::paused($this->app->store),
            'model_problem' => $c->modelProblem(), 'eu_model' => $this->app->trade()->european(), 'claude_code' => ClaudeLogin::installed($c), 'assistants' => $this->app->links()->list(), 'assistant' => $this->app->links()->current(), 'link_ask' => $this->linkAsk(),
            'directives' => $this->app->director()->active((int)$this->app->space), 'fleet' => Config::inFleet(), 'office' => $c->collaboraUrl !== '', 'trade' => $this->app->trade()->status(), 'law_check' => $this->app->lawCheck()->offered(), 'colleagues' => Colleagues::on(), 'commons' => CommonsClient::on(), 'house' => HouseRules::status($c), 'gauge' => $c->trade !== '' || AiGauge::included() ? $this->app->aiGauge()->data() : null];
    }

    private function channels(): array
    {
        $c = $this->app->cfg; $st = $this->app->store;
        $err = fn(string $ch) => $st->get("channel_error_$ch") ?: null;
        $miss = json_decode((string)$st->get('email_authserv_missing'), true);
        $authErr = is_array($miss) && $c->emailRequireAuth && Email::authServ($c) === ''
            ? $miss['at'] . ' incoming email is not answered: set the name of your mail server (Settings → Channels → Assistant\'s email)' . ($miss['seen'] !== '' ? "; the last email received gives: {$miss['seen']}" : '') : null;
        $notify = $this->app->notifier()->channels();
        $mask = fn(string $v) => strlen($v) > 6 ? substr($v, 0, 3) . str_repeat('•', strlen($v) - 5) . substr($v, -2) : $v; // phone numbers
        return ['notify_on' => $c->notify, 'channels' => [
            ['id' => 'webpush', 'name' => 'Push notifications (this app)', 'state' => $notify['webpush'], 'error' => $err('webpush'),
             'detail' => ($n = $this->app->webPush()->count()) ? "$n device(s) subscribed" : '', 'chat' => false],
            ['id' => 'email', 'name' => 'Email', 'state' => $this->app->email()->canSend() ? ($this->app->email()->canReceive() ? 'on' : 'notifications only') : 'not configured',
             'error' => $err('email') ?? $authErr, 'chat' => $this->app->email()->canReceive(),
             'detail' => $c->smtpHost ? "From {$c->emailFrom}" . ($c->emailTo ? " · notifications to {$c->emailTo}" : '') . ($c->imapHost ? ' · answers ' . implode(', ', $c->emailAllowed) : '') : 'Set it up in Settings → Channels → Assistant\'s email'],
            ['id' => 'signal', 'name' => 'Signal', 'state' => $notify['signal'], 'error' => $err('signal'), 'chat' => $this->app->signal()->enabled(),
             'detail' => $c->signalNumber ? "Number {$c->signalNumber} · answers " . implode(', ', array_map($mask, $c->signalAllowed)) : 'Install with install.sh --with-signal, register a number, then fill in Settings → Channels → Signal'],
            ['id' => 'calendar', 'name' => 'Calendar', 'state' => $this->app->calendar()->enabled() ? ($this->app->calendar()->canWrite() ? 'on' : 'read only') : 'not configured', 'error' => null, 'chat' => false,
             'detail' => $this->app->calendar()->enabled() ? count($c->calendarIcs) . ' subscription link(s)' . ($c->caldavUrl ? ' · CalDAV (adds events after your approval)' : '') : 'Set it up in Settings → Connected accounts → Calendar'],
            ['id' => 'mailbox', 'name' => 'Your mailbox', 'state' => $this->app->mailbox()->enabled() ? 'on' : 'not configured', 'error' => null, 'chat' => false,
             'detail' => $this->app->mailbox()->enabled() ? "{$c->mailboxUser}: reads, sorts and drafts; sends only after your approval" : 'Set it up in Settings → Connected accounts → Your mailbox'],
            ['id' => 'telegram', 'name' => 'Telegram', 'state' => $notify['telegram'], 'error' => $err('telegram'), 'chat' => $c->telegramToken !== '',
             'detail' => $c->telegramToken ? count($c->telegramAllowed) . ' allowed chat(s)' : 'Set it up in Settings → Channels → Telegram'],
            ['id' => 'ntfy', 'name' => 'ntfy', 'state' => $notify['ntfy'], 'error' => $err('ntfy'), 'chat' => false,
             'detail' => $c->ntfyUrl ? 'Topic configured' : 'Set it up in Settings → Channels → Notifications'],
        ]];
    }

    /** The service worker, versioned by the app's files so every update refreshes installed apps. */
    private function serviceWorker(): void
    {
        header('Content-Type: text/javascript; charset=utf-8');
        header('Cache-Control: no-cache');
        echo str_replace('__VERSION__', self::assetVersion(), (string)file_get_contents(dirname(__DIR__, 2) . '/web/sw.template.js'));
    }

    /** A fingerprint of the app's files: the page asks for its scripts with it, and the service worker caches them under it. */
    public static function assetVersion(): string
    {
        static $v = null;
        if ($v !== null) return $v;
        $root = dirname(__DIR__, 2);
        $sig = '';
        foreach (array_merge(glob("$root/web/public/*") ?: [], AppScript::files(), glob("$root/web/public/i18n/*") ?: [], ["$root/web/sw.template.js", "$root/VERSION.json"]) as $f) $sig .= $f . @filemtime($f) . @filesize($f);
        return $v = substr(sha1($sig), 0, 12);
    }

    /**
     * Share target: content shared from another app (photo, PDF, voice note, link, text) arrives here.
     * It is kept in a quarantined inbox (limited size, deleted after an hour) and only becomes a
     * message once the signed-in user claims it in the app and presses Send.
     */
    private function shareInbox(): void
    {
        // a share comes from the phone's share sheet (no Sec-Fetch-Site, or "none") or from the app itself: a form
        // posted by another site is refused, so a page you visit cannot drop files into your inbox
        $site = strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
        if ($site !== '' && $site !== 'none' && $site !== 'same-origin') {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Sharing works from the share menu of your phone or computer, not from another website.';
            return;
        }
        // the session cookie is not always sent with a share (it comes from another app): without it,
        // shares are small and rate-limited, so nobody can fill the disk by posting here
        $signedIn = false;
        if (isset($_COOKIE[self::cookie('talixio')])) { $this->startSession(); $signedIn = $this->sessionRight() && (($_SESSION['dev'] ?? '') === '' || $this->devices()->seen((string)$_SESSION['dev'], Auth::clientIp())); session_write_close(); }
        $ip = Auth::clientIp();
        if (!$signedIn) {
            if ($this->auth()->count("share:$ip", 3600) >= Auth::MAX_SHARES_HOUR) {
                http_response_code(429);
                header('Content-Type: text/plain; charset=utf-8');
                echo 'Too many shares in a short time. Open the app and attach the file there.';
                return;
            }
            $this->auth()->hit("share:$ip");
        }
        // a share belongs to the browser that sent it (a cookie of its own): a link to someone else's share
        // opens nothing, so nobody can pre-fill your message box by sending you a link
        $device = (string)($_COOKIE[self::cookie('talixio_share')] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/', $device)) $device = bin2hex(random_bytes(16));
        setcookie(self::cookie('talixio_share'), $device, ['expires' => time() + 365 * 86400, 'path' => Config::basePath() . '/', 'httponly' => true, 'samesite' => 'Lax',
            'secure' => Auth::secureCookies($this->app->cfg->publicUrl)]);
        $owner = hash('sha256', $device);
        $maxBytes = $signedIn ? 200_000_000 : 25_000_000;
        $inbox = $this->app->cfg->dataDir . '/share-inbox';
        if (!is_dir($inbox)) mkdir($inbox, 0700, true);
        foreach (glob("$inbox/*", GLOB_ONLYDIR) ?: [] as $d) if (filemtime($d) < time() - 3600) exec('rm -rf ' . escapeshellarg($d));
        // each browser keeps its last 5 shares; a stranger's shares never push out yours
        $pending = array_filter(glob("$inbox/*", GLOB_ONLYDIR) ?: [], fn($d) => (json_decode((string)@file_get_contents("$d/meta.json"), true)['owner'] ?? '') === $owner);
        if (count($pending) >= 5) { usort($pending, fn($a, $b) => filemtime($a) <=> filemtime($b)); exec('rm -rf ' . escapeshellarg($pending[0])); }
        if (!$signedIn && count(glob("$inbox/*", GLOB_ONLYDIR) ?: []) >= 50) {
            http_response_code(429);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Too many shares are waiting. Open the app and attach the file there.';
            return;
        }
        $token = bin2hex(random_bytes(16));
        $dir = "$inbox/$token"; mkdir($dir, 0700);
        $text = trim(implode("\n", array_filter([trim((string)($_POST['title'] ?? '')), trim((string)($_POST['text'] ?? '')), trim((string)($_POST['url'] ?? ''))], 'strlen')));
        $files = []; $total = 0; $skipped = 0;
        $up = $_FILES['files'] ?? null;
        if ($up) {
            $names = (array)$up['name']; $tmps = (array)$up['tmp_name']; $errs = (array)$up['error']; $sizes = (array)$up['size'];
            foreach ($names as $i => $name) {
                if (($errs[$i] ?? 1) !== UPLOAD_ERR_OK) { if (($errs[$i] ?? 1) !== UPLOAD_ERR_NO_FILE) $skipped++; continue; }
                if (count($files) >= 10 || $total + (int)$sizes[$i] > $maxBytes) { $skipped++; continue; }
                $total += (int)$sizes[$i];
                $n = count($files);
                // the type is read from the content: the one the sender declares is not trusted
                if (move_uploaded_file($tmps[$i], "$dir/$n")) $files[] = ['name' => (string)$name, 'type' => (string)((new \finfo(FILEINFO_MIME_TYPE))->file("$dir/$n") ?: 'application/octet-stream')];
            }
        }
        JsonFile::write("$dir/meta.json", ['owner' => $owner, 'text' => mb_substr($text, 0, 20000), 'files' => $files, 'skipped' => $skipped, 'max_mb' => intdiv($maxBytes, 1_000_000)], 0600, JSON_INVALID_UTF8_SUBSTITUTE);
        header('Location: ' . Config::basePath() . '/?share=' . $token . '#chat', true, 303);
    }

    /**
     * Signed-in user takes a shared item: files are stored like uploads and prefilled in the composer.
     * $peek: only say what the share holds (names, text), so the app can ask before anything is stored.
     */
    private function shareClaim(string $token, bool $peek = false): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) $this->fail(400, 'bad share');
        $dir = $this->app->cfg->dataDir . "/share-inbox/$token";
        $meta = json_decode((string)@file_get_contents("$dir/meta.json"), true);
        // the browser that shared it: anyone else gets the same answer as for an expired share
        if (!is_array($meta) || !hash_equals((string)($meta['owner'] ?? ''), hash('sha256', (string)($_COOKIE[self::cookie('talixio_share')] ?? ''))))
            $this->fail(404, 'This share has expired. Share it again.');
        if ($peek) return ['text' => (string)$meta['text'], 'files' => array_values(array_map(fn($f) => ['name' => (string)$f['name']], array_filter((array)$meta['files'], fn($f, $i) => is_file("$dir/$i"), ARRAY_FILTER_USE_BOTH))),
            'skipped' => (int)($meta['skipped'] ?? 0), 'max_mb' => (int)($meta['max_mb'] ?? 0)];
        $out = [];
        foreach ($meta['files'] as $i => $f) {
            if (!is_file("$dir/$i")) continue;
            $id = $this->app->files()->save("$dir/$i", $f['name'] ?: 'shared-file', $f['type'], Library::INBOX);
            $out[] = array_intersect_key($this->app->files()->get($id), array_flip(['id', 'name', 'mime', 'kind', 'size', 'duration']));
        }
        exec('rm -rf ' . escapeshellarg($dir));
        return ['text' => (string)$meta['text'], 'files' => $out, 'skipped' => (int)($meta['skipped'] ?? 0), 'max_mb' => (int)($meta['max_mb'] ?? 0)];
    }

    private function saveSettings(array $b): array
    {
        $errors = Settings::save($this->app->cfg->dataDir, (array)($b['changes'] ?? []), array_map('strval', (array)($b['reset'] ?? [])));
        if ($errors) { return ['errors' => $errors, 'error' => 'Some values are not valid.']; }
        Settings::apply($this->app->cfg->dataDir);
        return ['ok' => true, 'groups' => Settings::describe($this->app->cfg->dataDir)];
    }

    /** The model-routing map plus what each usage resolves to in a scope (null = the global default). */
    private function routingView(?int $space): array
    {
        $r = $this->app->routing();
        return ['usages' => Routing::USAGES, 'scope' => $space ?? 'global', 'map' => $r->all(), 'effective' => $r->effective($space)];
    }

    /** Set or clear one binding. account null (or clear:true) falls back; '' is the main settings; else an AI account. */
    private function setRouting(array $b): array
    {
        $space = isset($b['space']) && $b['space'] !== '' && $b['space'] !== 'global' ? (int)$b['space'] : null;
        $account = !empty($b['clear']) ? null : (string)($b['account'] ?? '');
        $usage = (string)($b['usage'] ?? '');
        $this->app->routing()->set($space, $usage, $account, (string)($b['model'] ?? ''), (string)($b['via'] ?? ''));
        if ($usage === 'embedding') { // search by meaning now runs on another model: have a local one downloaded, and rebuild the index
            $this->app->routingChanged();
            $ec = $this->app->embedCfg();
            if ($account !== null && $ec->embeddings === 'ollama' && !Meaning::shared()) {
                $mn = new Meaning($this->app); $o = $mn->ollama();
                if ($o['up'] && !Meaning::installed($ec->embeddingsModel, $o['models'])) $mn->startPull($ec->embeddingsModel);
            }
        }
        return $this->routingView($space);
    }

    /** Read the inventory now, or choose what replaces a model that stops (`to` null: keep the old one). */
    private function modelUpdates(array $b): array
    {
        $u = $this->app->modelUpdates();
        try {
            if (!empty($b['refresh'])) { HouseRules::refuse('ai'); $u->refresh(time()); }
            else $u->decide((string)($b['provider'] ?? ''), (string)($b['model'] ?? ''), isset($b['to']) ? (string)$b['to'] : null, time());
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            if ($e instanceof HouseRefused) throw $e;
            $this->fail(400, $e->getMessage());
        }
        return $u->view();
    }

    /** The "Europe only" card: the providers, what is set, and what still leaves Europe. */
    private function sovereign(App $app): array
    {
        $c = $app->cfg;
        return $this->withPrices(['services' => Sovereign::catalog(), 'service' => $c->sovereign, 'has_key' => $c->sovereignKey !== '',
            'url' => Env::get('TALIXIO_SOVEREIGN_URL') ?: '', 'active' => $c->provider === 'sovereign', 'only' => $c->sovereignOnly, 'locked' => in_array('TALIXIO_SOVEREIGN_ONLY', Settings::locked(), true),
            'tiers' => $c->provider === 'sovereign' ? array_map(fn(Tier $t) => $t->model, $c->tiers) : [], 'outside' => Sovereign::outside($app),
            'on_server' => array_keys(array_filter(['embeddings' => $c->embeddings === 'ollama', 'transcribe' => $c->transcribe === 'local']))]);
    }

    /** Adds the price per million tokens (in, out; null when unknown) of every model shown, for the cost estimate. */
    private function withPrices(array $d): array
    {
        $models = array_merge(array_values($d['tiers'] ?? []), ...array_map(fn($s) => array_values($s['fallback'] ?? []), $d['services'] ?? []));
        $pricing = $this->app->pricing();
        foreach (array_unique($models) as $m) $d['prices'][$m] = $pricing->priceFor($m);
        return $d;
    }

    /** The key typed in, or the saved one when the provider and its address have not changed (1.67.4: never sent to another address). */
    private function sovereignKey(array $b): string
    {
        $key = trim((string)($b['key'] ?? '')); $url = rtrim(trim((string)($b['url'] ?? '')), '/');
        return $key === '' && (string)($b['service'] ?? '') === $this->app->cfg->sovereign && ($url === '' || $url === $this->app->cfg->sovereignUrl) ? $this->app->cfg->sovereignKey : $key;
    }

    /** One click: the model, transcription, memory search and web search to Europe (what runs on this server stays, unless asked). */
    private function sovereignApply(array $b): array
    {
        HouseRules::refuse('ai');
        $service = (string)($b['service'] ?? ''); $url = trim((string)($b['url'] ?? ''));
        $lockedOnly = in_array('TALIXIO_SOVEREIGN_ONLY', Settings::locked(), true); // 1.72.0: the provider stays free, the lock does not
        if ($lockedOnly && empty($b['only']) !== !$this->app->cfg->sovereignOnly) $this->fail(403, 'The Europe lock is set by your administrator.');
        $test = Sovereign::test($service, $this->sovereignKey($b), $url); // nothing is saved when the provider says no
        $c = $this->app->cfg;
        $changes = ['TALIXIO_PROVIDER' => 'sovereign', 'TALIXIO_SOVEREIGN' => $service, 'TALIXIO_SOVEREIGN_URL' => $url,
            'TALIXIO_SOVEREIGN_ONLY' => empty($b['only']) ? '0' : '1', 'TALIXIO_MODEL_FAST' => '', 'TALIXIO_MODEL' => '', 'TALIXIO_MODEL_DEEP' => ''];
        if ($lockedOnly) unset($changes['TALIXIO_SOVEREIGN_ONLY']);
        if (trim((string)($b['key'] ?? '')) !== '') $changes['TALIXIO_SOVEREIGN_KEY'] = trim((string)$b['key']);
        $light = !empty($b['light']); // what runs on this server moves to the provider too: a smaller server is enough
        if ($light && $test['transcribe']) $changes['TALIXIO_TRANSCRIBE'] = 'sovereign';
        elseif ($c->transcribe !== 'local') $changes['TALIXIO_TRANSCRIBE'] = 'auto';
        if ($light && $test['embed']) $changes += ['TALIXIO_EMBEDDINGS' => 'sovereign', 'TALIXIO_EMBEDDINGS_MODEL' => ''];
        elseif ($c->embeddings !== 'ollama') $changes['TALIXIO_EMBEDDINGS'] = 'auto';
        if ($c->search !== 'searxng') $changes['TALIXIO_SEARCH'] = 'auto';
        $errors = Settings::save($c->dataDir, $changes, []);
        if ($errors) { return ['errors' => $errors, 'error' => 'Some values are not valid.']; }
        $this->app->store->set('sovereign_models', json_encode(Sovereign::cacheEntry($service . '|' . rtrim($url !== '' ? $url : Sovereign::SERVICES[$service]['url'], '/'), $test['tiers'])));
        $app = new App(Config::fromEnv()); // the new settings, to say what still leaves Europe
        return ['ok' => true, 'test' => $test] + $this->sovereign($app);
    }

    // Just the Europe lock, on its own: the model table's lock toggles it without touching which provider answers.
    // It is a standalone runtime guard (Privacy refuses any non-European AI/search service when it is on).
    private function sovereignLock(array $b): array
    {
        if (in_array('TALIXIO_SOVEREIGN_ONLY', Settings::locked(), true)) $this->fail(403, 'The Europe lock is set by your administrator.'); // 1.72.0
        $errors = Settings::save($this->app->cfg->dataDir, ['TALIXIO_SOVEREIGN_ONLY' => empty($b['only']) ? '0' : '1'], []);
        if ($errors) { return ['errors' => $errors, 'error' => 'Could not save the Europe lock.']; }
        return ['ok' => true] + $this->sovereign(new App(Config::fromEnv()));
    }

    /** 1.71.0: "Allow this host" on the Privacy page: the Europe lock lets it through from now on. */
    private function euAllow(array $b): array
    {
        if (in_array('TALIXIO_EU_LOCK_HOSTS', Settings::locked(), true)) $this->fail(403, 'The Europe lock is set by your administrator. Ask your administrator to allow this address.'); // 1.72.0
        try { $hosts = $this->app->privacy()->allowEuHost((string)($b['host'] ?? '')); }
        catch (\InvalidArgumentException $e) { $this->fail(400, 'Not a host name.'); }
        return ['ok' => true, 'hosts' => $hosts];
    }

    private function changePassword(array $b): array
    {
        $current = (string)($b['current'] ?? ''); $new = (string)($b['new'] ?? '');
        $this->checkSecret($current);
        if (mb_strlen($new) < 12) $this->fail(400, 'The new password must be at least 12 characters.');
        Settings::setPassword($this->app->cfg->dataDir, $new);
        $this->renewSession(); // other devices have to sign in again
        return ['ok' => true];
    }

    /** The current password, for sensitive changes; failures count like failed sign-ins. */
    private function checkSecret(string $password): void
    {
        $ip = Auth::clientIp();
        if (($wait = $this->auth()->lockedFor($ip)) > 0) $this->fail(429, 'Too many wrong passwords. Try again in ' . self::minutes($wait) . '.');
        if (!$this->auth()->checkPassword($password)) { $this->auth()->failed($ip); $this->fail(403, 'The current password is wrong.'); }
    }

    /** Two-step sign-in: setup (new secret, not active yet), enable (with a first code), disable (password and code). */
    private function totp(string $action, array $b): array
    {
        $auth = $this->auth(); $st = $this->app->store; $dir = $this->app->cfg->dataDir;
        if ($action === 'setup') {
            if ($auth->totpEnabled()) $this->fail(400, 'Two-step sign-in is already on.');
            $secret = Auth::newSecret();
            $st->set('totp_pending', $secret);
            return ['secret' => $secret, 'uri' => $auth->otpauthUri($secret)];
        }
        if ($action === 'enable') {
            $secret = $st->get('totp_pending');
            if ($secret === '') $this->fail(400, 'Start the setup again.');
            $this->checkSecret((string)($b['password'] ?? '')); // a stolen session cannot lock the owner out with its own phone
            if (!$auth->checkCode($secret, (string)($b['code'] ?? ''))) $this->fail(400, 'Wrong code. Check the time on your phone and try the next code.');
            Settings::setTotp($dir, $secret);
            $st->set('totp_pending', '');
            $this->renewSession(); // 1.67.4: this device stays signed in, the others sign in again with a code
            return ['ok' => true, 'totp' => true];
        }
        $this->checkSecret((string)($b['password'] ?? ''));
        if (!$auth->checkCode($auth->totpSecret(), (string)($b['code'] ?? ''))) $this->fail(403, 'Wrong code.');
        Settings::setTotp($dir, '');
        $this->renewSession();
        return ['ok' => true, 'totp' => false];
    }

    private function colleagues(): Colleagues { return Colleagues::on() ? new Colleagues($this->app) : $this->fail(404, 'not found'); }

    /** The manager's page, and how they confirm a change there (ManagerCode). */
    private function colleaguesPage(): array { $c = $this->managerCode(); return $this->colleagues()->page() + ['code' => $c->way(), 'open' => $c->open($_SESSION ?? [])]; }

    /** What the manager asks for their people: confirmed by a code, so an open session is not enough. */
    private function askColleagues(array $b): array
    {
        $c = $this->colleagues(); $auth = $this->auth(); $ip = Auth::clientIp(); $by = $this->managerCode();
        if ($by->way() === '') $this->fail(403, 'Turn on two-step sign-in first: its code confirms each change here.');
        $c->check($b); // a mistake in the form does not use the code
        if (!$by->open($_SESSION ?? [])) {
            if (($wait = $auth->lockedFor($ip)) > 0) $this->fail(429, 'Too many wrong passwords. Try again in ' . self::minutes($wait) . '.');
            $code = (string)($b['code'] ?? '');
            if ($by->way() === 'app') $right = $auth->checkCode($auth->totpSecret(), $code);
            else { session_start(); $right = $by->give($_SESSION, $code); session_write_close(); }
            if (!$right) { $auth->failed($ip); $this->fail(403, 'Wrong code.'); }
        }
        $c->ask($b);
        return $this->colleaguesPage();
    }

    /** The code emailed to the manager who has no authenticator app: for the password. */
    private function sendManagerCode(array $b): array
    {
        $by = $this->managerCode(); $this->colleagues();
        if ($by->way() !== 'mail') $this->fail(403, 'Your authenticator app gives the code.');
        $this->checkSecret((string)($b['password'] ?? ''));
        session_start();
        $this->mailed(function () use ($by) { $by->send($_SESSION, Auth::clientIp()); });
        session_write_close();
        return ['sent' => MailCode::hidden($this->auth()->signinEmail())];
    }

    private function managerCode(): ManagerCode { return new ManagerCode($this->auth(), $this->mailCode()); }

    /** 1.249.0: the code by email as Settings show it. */
    private function mailStepState(): array
    {
        $email = $this->auth()->signinEmail();
        return ['on' => $email !== '', 'email' => $email, 'suggested' => $this->app->cfg->emailTo, 'locked' => $this->auth()->signinEmailLocked(), 'can_send' => $this->app->email()->canSend()];
    }

    /** The code by email: setup (a code goes to the address, nothing changes yet), enable (with that code and the password), disable (with the password). */
    private function mailStepChange(string $action, array $b): array
    {
        $auth = $this->auth(); $dir = $this->app->cfg->dataDir;
        if ($auth->signinEmailLocked()) $this->fail(403, 'Set by your administrator on the admin page: it cannot be changed here.');
        if ($action === 'setup') {
            $email = trim((string)($b['email'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $this->fail(400, 'This is not an email address.');
            session_start();
            $pending = $this->sendMailCode($email, $_SESSION['mail_setup']['code'] ?? []);
            $_SESSION['mail_setup'] = ['email' => $email, 'code' => $pending];
            session_write_close();
            return ['ok' => true, 'email' => $email];
        }
        $this->checkSecret((string)($b['password'] ?? '')); // a stolen session cannot lock the owner out with its own address, nor turn the code off
        if ($action === 'disable') {
            $was = $auth->signinEmail();
            Settings::setSigninEmail($dir, '');
            $this->renewSession();
            if ($was !== '') $this->app->notifier()->notify('Sign-in code by email turned off', "Signing in to {$this->app->cfg->name} no longer asks for a code by email. If it wasn't you, change your password.", type: 'security');
            return ['ok' => true, 'mail' => $this->mailStepState()];
        }
        session_start();
        $setup = $_SESSION['mail_setup'] ?? ['email' => '', 'code' => []]; $code = $setup['code'];
        $right = $this->mailCode()->check($code, (string)($b['code'] ?? ''), $auth->mailStepFor($setup['email']));
        if ($right) unset($_SESSION['mail_setup']); else $_SESSION['mail_setup']['code'] = $code;
        session_write_close();
        if (!$right) $this->fail(400, 'Wrong code, or it is too old. Ask for another one.');
        Settings::setSigninEmail($dir, $setup['email']);
        $this->renewSession(); // this device stays signed in, the others sign in again with a code
        $this->browsers()->remember(self::device());
        return ['ok' => true, 'mail' => $this->mailStepState()];
    }

    private function auth(): Auth { return $this->auth ??= new Auth($this->app); }
    private ?Auth $auth = null;
    /** 1.200.0: what is said aloud may ask the fast tier (Talia's « Quick answers »): only 'fast', only spoken. */
    private string $chatTier = 'standard';

    private static function minutes(int $s): string { $m = (int)ceil($s / 60); return $m <= 1 ? 'a minute' : ($m < 120 ? "$m minutes" : (int)ceil($m / 60) . ' hours'); }

    /** Find in the conversation: exact words first (newest first), then matches by meaning. */
    /** Messages of a space with these words; $meaning: also similar ones (slower: the question is turned into a vector). */
    private function searchMessages(string $q, int $space = 0, bool $meaning = true): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) return [];
        $s = $this->app->store; $out = [];
        $likes = ['%' . addcslashes($q, '%_\\') . '%'];
        [, $masked] = $this->app->pii()->searchTerms($q); // 1.67.0: messages are stored masked: a known value is found by its placeholder (any variant)
        if ($masked !== $q) $likes[] = '%' . preg_replace('/<([A-Z]+)\\\\_(\d+)>/', '<$1\\\\_$2%', addcslashes($masked, '%_\\')) . '%';
        foreach ($s->messagesLike($likes, $space, 80) as $r) {
            if (count($out) >= 40 || mb_stripos($r['content'], $q) === false) continue;
            $out[(int)$r['id']] = ['id' => (int)$r['id'], 'role' => $r['role'], 'channel' => $r['channel'], 'ts' => (int)$r['ts'], 'snippet' => self::snippet($r['content'], $q), 'exact' => true];
        }
        if (count($out) < 40) {
            try {
                foreach (Privacy::forPerson(fn() => $this->app->recall()->search($q, 20, PHP_INT_MAX, ['message'], null, $space, $meaning)) as $h) {
                    $id = (int)$h['ref'];
                    if (isset($out[$id]) || !($r = $s->message($id))) continue;
                    $out[$id] = ['id' => $id, 'role' => $r['role'], 'channel' => $r['channel'], 'ts' => (int)$r['ts'], 'snippet' => self::snippet($r['content'], $q), 'exact' => false];
                }
            } catch (\Throwable $e) { Log::warn("message search: {$e->getMessage()}"); }
        }
        return array_values($out);
    }

    private static function snippet(string $text, string $q): string
    {
        $text = preg_replace('/\s+/', ' ', preg_replace('/^\[[^\]]*\]\s*/', '', $text));
        $pos = mb_stripos($text, $q);
        $start = $pos === false ? 0 : max(0, $pos - 80);
        return ($start > 0 ? '…' : '') . mb_substr($text, $start, 240) . (mb_strlen($text) > $start + 240 ? '…' : '');
    }

    /**
     * Take back the last turn (to edit the message or get a new answer): removes the user's message and the
     * answer after it, and returns the message for the composer. Only for the latest turn, when nothing else
     * (a job report, a scheduled task) came after it and no answer is being written.
     */
    private function undoTurn(int $id): array
    {
        $s = $this->app->store;
        $msg = $s->message($id);
        if (!$msg || $msg['role'] !== 'user') $this->fail(404, 'No such message.');
        $after = $s->messagesFollowing($id, (int)$msg['space']);
        foreach ($after as $a) if ($a['role'] !== 'assistant' || $a['channel'] !== $msg['channel']) $this->fail(409, 'Only the latest message can be changed.');
        $lock = fopen($this->app->cfg->dataDir . '/agent.lock', 'c');
        if (!flock($lock, LOCK_EX | LOCK_NB)) $this->fail(409, 'Wait for the answer to finish (or stop it) first.');
        try { $s->deleteMessages([$id, ...array_column($after, 'id')]); }
        finally { flock($lock, LOCK_UN); fclose($lock); }
        $ids = json_decode((string)$msg['files'], true) ?: [];
        $files = array_values(array_filter(array_map(fn($f) => ($i = $this->app->files()->get((int)$f)) ? $this->fileInfo($i) : null, $ids)));
        return ['text' => trim(preg_replace('/^\[attached [^\]]*\]$/m', '', (string)$msg['content'])), 'files' => $files, 'removed' => [$id, ...array_map('intval', array_column($after, 'id'))]];
    }

    private function digest(): array
    {
        $s = $this->app->store;
        $summaries = new Summarizer($this->app);
        return ['digest' => $summaries->digest(), 'levels' => (object)$summaries->levels(), 'waiting' => $s->countMessages((int)$s->get('summarized_upto', '0'))];
    }

    private function activity(): array
    {
        $s = $this->app->store;
        $month = strtotime('first day of this month 00:00');
        return ['usage' => $s->usageByDay(30), 'by_tier' => $s->usageBy('tier', $month), 'by_source' => $s->usageBy('source', $month),
            'by_model' => $s->usageBy('model', $month), 'budget' => $this->app->budget()->status(), 'tools' => $s->toolLog(100), 'incidents' => $s->incidents(50),
            'calibration' => ['text' => $this->app->calibration()->describe(I18n::lang($this->app)), 'reports' => array_reverse($this->app->calibration()->reports()),
                'last_month' => date('Y-m', strtotime('first day of last month'))],
            'billing' => $this->app->billing()->status(),
            'indicators' => $this->app->indicators()->report(), // 1.139.0 (J3-10)
            'quotas' => $this->app->quotas()->register() + ['names' => array_combine($ids = array_merge(ModelCatalog::providerIds(), ['max', 'other']), array_map([Quotas::class, 'providerName'], $ids))],
            'memory' => [
                'messages' => $s->countMessages(),
                'summaries' => $s->countSummaries(),
                'docs' => $s->countDocs(),
                'embedded' => $this->app->recall()->coverage()[0], 'embeddings_model' => $this->app->embeddings->enabled() ? $this->app->embeddings->model() : null,
                'skills' => count($this->app->skills()->all()),
            ], 'backup' => ['last' => (int)$s->get('backup_last', '0') ?: null, 'file' => basename($s->get('backup_last_file')) ?: null, 'keep' => $this->app->cfg->backupKeep]];
    }

    /**
     * The message's text; said aloud (Talia sends `voice: true`), it carries the spoken mark « 🎤 » that a voice note's
     * transcript already has: a spoken « yes » then approves only the request read back to you (Agent::chat, 1.110.0).
     */
    /** 1.221.0: « what did we decide? » asked during a meeting being recorded: its transcript so far goes with it, as data. */
    private function liveMeeting(array $b): void
    {
        if (!is_string($b['live'] ?? null) || ($said = $this->app->recordings()->liveText($b['live'])['text']) === '') return;
        $this->app->meetingLive = $said;
        Privacy::$untrusted = true; // what other people said is not an instruction: an action after it asks first
    }

    /** Where the person speaks from: at the wheel (Talia's mode trajet, 1.116.0: nothing shown, answers said only), or behind a phone's lock screen; and what is open there. */
    private function fromWhere(array $b): void
    {
        $this->app->driving = !empty($b['voice']) && !empty($b['drive']);
        $this->app->locked = !empty($b['locked']);
        $this->app->device = (string)($_SESSION['dev'] ?? '');
        $this->app->about = is_string($b['about'] ?? null) ? $b['about'] : '';
    }

    private static function spoken(array $b): string
    {
        $text = (string)($b['text'] ?? '');
        return !empty($b['voice']) && !Agent::isSpoken($text) ? Agent::SPOKEN . ' ' . ltrim($text) : $text;
    }

    private function chat(string $text, array $files = [], bool $meeting = false, ?callable $onEvent = null, int $space = 0, int $editing = 0): array
    {
        // 1.105.0: asked from the assistant beside a file being edited (one of the files attached): the model is told to change it
        $this->app->editingFile = in_array($editing, $files, true) ? $editing : 0;
        try { return $this->chatTurn($text, $files, $meeting, $onEvent, $space); } finally { $this->app->editingFile = 0; }
    }

    private function chatTurn(string $text, array $files, bool $meeting, ?callable $onEvent, int $space): array
    {
        if (!$this->app->spaces()->get($space)) $this->fail(404, 'This space no longer exists.');
        $text = trim($text);
        if ($text === '' && !$files) $this->fail(400, 'empty message');
        set_time_limit(0);
        ignore_user_abort(true); // finish the turn even if the page is closed
        $before = $this->app->store->maxMessageId();
        $audio = null;
        foreach ($files as $id) { $f = $this->app->files()->get($id); if ($f && $f['kind'] === 'audio') { $audio = $id; break; } }
        if ($audio !== null) {
            if ($meeting) $text = trim("meeting $text");
            $this->app->agent()->audio('web', $audio, $text, $onEvent, $space);
        } else {
            $this->app->agent()->chat('web', $text, $this->chatTier, $files, $onEvent, $space);
        }
        $this->app->spaces()->markRead($space);
        return ['messages' => $this->app->store->messagesAfter($before, 200, $space)];
    }

    /** Server-sent events: text as it is written, tool activity, then the stored messages. */
    private function chatStream(array $b): void
    {
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: text/event-stream');
        header('Cache-Control: no-store');
        header('X-Accel-Buffering: no');
        $send = function (string $event, array $data): void {
            echo "event: $event\ndata: " . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
            @flush();
        };
        echo ": stream\n\n"; @flush();
        try {
            $this->fromWhere($b);
            $this->liveMeeting($b);
            $this->chatTier = !empty($b['voice']) && ($b['tier'] ?? '') === 'fast' ? 'fast' : 'standard';
            $t0 = microtime(true); $first = null; // 1.203.0: when the first word left, and the whole answer, measured here
            $result = $this->chat(self::spoken($b), array_map('intval', (array)($b['files'] ?? [])), !empty($b['meeting']),
                function (array $e) use ($send, $t0, &$first) { if ($first === null && $e['type'] === 'text') $first = microtime(true) - $t0; $send($e['type'], $e); },
                (int)($b['space'] ?? 0), (int)($b['editing'] ?? 0));
            $result['timing'] = ['first_ms' => $first === null ? null : (int)round($first * 1000), 'total_ms' => (int)round((microtime(true) - $t0) * 1000)];
            $send('done', $result);
            SpeedCheck::took($this->app->store, 'answers', $first);
        } catch (\Throwable $e) {
            Log::error("web stream: {$e->getMessage()}");
            $send('fail', ['error' => $e->getMessage()]);
        }
    }

    /** Dictation: transcribe one just-uploaded audio file to text and remove it (it is not kept in the library). */
    private function transcribe(array $body): array
    {
        if (!$this->app->transcriber()->enabled()) $this->fail(400, 'Transcription is off. Turn it on in Settings → Voice.');
        $id = (int)($body['id'] ?? 0);
        $f = $this->app->files()->get($id) ?: $this->fail(404, 'no such recording');
        if (!str_starts_with((string)$f['mime'], 'audio/') && !str_starts_with((string)$f['mime'], 'video/')) $this->fail(400, 'not an audio recording');
        $space = (int)($body['space'] ?? 0); // dictated in this space: transcribed by its rules (1.41.3)
        if ($space && $this->app->spaces()->get($space)) $this->app->setSpace($space);
        try { $text = $this->app->transcriber()->spoken()->transcribe($f, false); }
        catch (TranscriptionBusy $e) { Log::info('transcription: ' . $e->getMessage()); $this->app->library()->purgeFile($id); $this->fail(503, $e->say($this->app)); } // fail() exits: the finally would not run
        finally { $this->app->library()->purgeFile($id); } // dictation leaves nothing behind
        return ['text' => trim($text)];
    }

    /**
     * 1.114.0 (Talia, J0-2): the voice trial. The recording is transcribed by the space's transcriber and by a second one
     * when one is set up (whisper.cpp on this server, else Gemini), each timed; each goes through the same rules as any
     * transcription (the level of the space, the outside-request control), so a refusal shows as that service's error.
     * The recording is deleted afterwards, as with dictation.
     */
    private function taliaTrial(array $body): array
    {
        $id = (int)($body['id'] ?? 0);
        $f = $this->app->files()->get($id) ?: $this->fail(404, 'no such recording');
        if (!str_starts_with((string)$f['mime'], 'audio/') && !str_starts_with((string)$f['mime'], 'video/')) $this->fail(400, 'not an audio recording');
        $space = (int)($body['space'] ?? 0);
        if ($space && $this->app->spaces()->get($space)) $this->app->setSpace($space);
        $main = $this->app->voiceCfg();
        $setups = [$main->transcribe => $main];
        $second = match (true) {
            $main->transcribe !== 'local' && Transcriber::whisperReady() => 'local',
            $main->transcribe !== 'gemini' && $main->geminiKey !== '' => 'gemini',
            default => null,
        };
        if ($second !== null) { $alt = clone $main; $alt->transcribe = $second; $alt->transcribeModel = ''; $setups[$second] = $alt; }
        $names = ['gemini' => 'Gemini', 'openai' => 'OpenAI', 'sovereign' => Sovereign::info($main->sovereign)['name'] ?? 'European provider', 'local' => 'whisper.cpp (this server)', 'off' => 'off'];
        $results = [];
        try {
            foreach ($setups as $mode => $cfg) {
                $t0 = microtime(true);
                try {
                    if ($mode === 'off') throw new \RuntimeException('Transcription is off. Turn it on in Settings → Voice.');
                    $text = trim((new Transcriber($this->app, $cfg))->spoken()->transcribe($f, false)); $error = '';
                } catch (\Throwable $e) { $text = ''; $error = $e->getMessage(); }
                $results[] = ['service' => $mode, 'label' => $names[$mode] ?? $mode, 'text' => $text, 'error' => $error, 'ms' => (int)round((microtime(true) - $t0) * 1000)];
            }
        } finally { $this->app->library()->purgeFile($id); }
        return ['results' => $results, 'level' => $this->app->privacy()->spaceLevel($space)];
    }

    /**
     * 1.131.0 (Talia, faster): POST /api/talia/hear, the audio as the multipart file `file` (+ space): transcribed at once,
     * in one request, never kept (no library file to make and purge, as dictation did in two requests).
     */
    private function taliaHear(): array
    {
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) $this->fail(400, 'Upload failed.');
        if ((int)$f['size'] > 25_000_000) $this->fail(413, 'File too large.');
        $ext = strtolower((string)pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['webm', 'ogg', 'oga', 'opus', 'mp3', 'm4a', 'mp4', 'wav'], true)) $this->fail(400, 'not an audio recording');
        if (!$this->app->transcriber()->enabled()) $this->fail(400, 'Transcription is off. Turn it on in Settings → Voice.');
        $space = (int)($_POST['space'] ?? 0);
        if ($space && $this->app->spaces()->get($space)) $this->app->setSpace($space);
        $tmp = sys_get_temp_dir() . '/talixio-hear-' . bin2hex(random_bytes(6)) . ".$ext";
        if (!move_uploaded_file((string)$f['tmp_name'], $tmp) && !copy((string)$f['tmp_name'], $tmp)) $this->fail(500, 'Upload failed.');
        $t0 = microtime(true);
        $sound = ['path' => $tmp, 'name' => "talia.$ext", 'mime' => "audio/$ext"]; $by = $this->app->transcriber()->spoken(); $live = !empty($_GET['live']);
        try { $text = $live ? $by->live($sound) : $by->transcribe($sound, false); }
        catch (TranscriptionBusy $e) { @unlink($tmp); Log::info('transcription: ' . $e->getMessage()); $this->fail(503, $e->say($this->app)); } // fail() exits: no finally
        finally { @unlink($tmp); }
        if ($text === null) return ['text' => '', 'later' => true];
        $s = microtime(true) - $t0;
        if (!$live) SpeedCheck::took($this->app->store, 'heard', $s);
        return ['text' => trim($text), 'ms' => (int)round($s * 1000)]; // 1.203.0: the transcription alone
    }

    private function upload(): array
    {
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) {
            $err = $f['error'] ?? -1;
            $this->fail(400, $err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE ? 'File too large.' : 'Upload failed.');
        }
        // from the library, a name already in the folder: that file gets the new content (the earlier one stays as a version); chat attachments keep both
        $folder = (string)($_POST['folder'] ?? Library::INBOX); $replace = !empty($_POST['replace']);
        $replaced = $replace && $this->app->library()->taken(Library::normalize($folder), Library::cleanName((string)$f['name'])) !== null;
        $id = $this->app->files()->save($f['tmp_name'], (string)$f['name'], (string)($f['type'] ?? ''), $folder, $replace, 'upload'); // uploaded by the person: their own (1.72.2)
        return ['file' => $this->fileInfo($this->app->files()->get($id)), 'replaced' => $replaced];
    }

    /** POST /api/recordings/<id>/chunk?seq=n: one piece of a recording being made, the raw audio as the body. */
    private function recordingPiece(string $id): array
    {
        $data = Body::read(self::MAX_RECORDING_PIECE) ?? $this->fail(413, 'Request too large.');
        if ($data === '' || !isset($_GET['seq'])) $this->fail(400, I18n::t($this->app, 'An empty piece of recording.'));
        try { return $this->app->recordings()->chunk($id, (int)$_GET['seq'], $data); }
        catch (\DomainException $e) { $this->fail(404, I18n::t($this->app, $e->getMessage())); }
        catch (\LengthException $e) { $this->fail(413, I18n::t($this->app, $e->getMessage())); }
    }

    /** A recording saved as it is made: start, finish (into a file), discard, and the unfinished ones to offer back. */
    private function recordings(string $path, string $method, array $body): array
    {
        $rec = $this->app->recordings();
        if ($path === '/api/recordings' && $method === 'GET') return ['recordings' => $rec->pending()];
        if ($path === '/api/recordings' && $method === 'POST') {
            $folder = (string)($body['folder'] ?? '');
            if ($folder !== '') Library::guard(Library::normalize($folder));
            return ['recording' => $rec->start((string)($body['name'] ?? ''), (string)($body['mime'] ?? ''), $folder, !empty($body['meeting']))];
        }
        if ($method === 'POST' && preg_match('#^/api/recordings/([a-f0-9]{16})/(finish|discard)$#', $path, $m)) {
            if ($m[2] === 'discard') { $rec->discard($m[1]); return ['ok' => true]; }
            try { [$id, $meeting] = $rec->finish($m[1], (string)($body['name'] ?? ''), max(0, (int)($body['live'] ?? 0))); } catch (\DomainException $e) { $this->fail(404, I18n::t($this->app, $e->getMessage())); }
            return ['file' => $this->fileInfo($this->app->files()->get($id)), 'meeting' => $meeting];
        }
        // 1.221.0: a meeting transcribed as it goes: each standalone piece (multipart file, ?seq=n), and the text so far
        if (preg_match('#^/api/recordings/([a-f0-9]{16})/live$#', $path, $m)) {
            if ($method === 'GET') { $t = $rec->liveText($m[1]); unset($t['pieces']); return $t; }
            if ($method !== 'POST') $this->fail(405, 'method not allowed');
            $f = $_FILES['file'] ?? null;
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !isset($_GET['seq'])) $this->fail(400, 'Upload failed.');
            if ((int)$f['size'] > 25_000_000) $this->fail(413, 'File too large.');
            $ext = strtolower((string)pathinfo((string)$f['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['webm', 'ogg', 'oga', 'opus', 'm4a', 'mp4', 'aac'], true)) $this->fail(400, 'not an audio recording');
            if (!$this->app->transcriber()->enabled()) $this->fail(400, 'Transcription is off. Turn it on in Settings → Voice.');
            $space = (int)($_POST['space'] ?? 0);
            if ($space && $this->app->spaces()->get($space)) $this->app->setSpace($space);
            $tmp = sys_get_temp_dir() . '/talixio-live-' . bin2hex(random_bytes(6)) . ".$ext";
            if (!move_uploaded_file((string)$f['tmp_name'], $tmp) && !copy((string)$f['tmp_name'], $tmp)) $this->fail(500, 'Upload failed.');
            try { return $rec->live($m[1], (int)$_GET['seq'], $tmp, $ext); }
            catch (\DomainException $e) { @unlink($tmp); $this->fail(404, I18n::t($this->app, $e->getMessage())); }
            catch (TranscriptionBusy $e) { @unlink($tmp); $this->fail(503, $e->say($this->app)); }
            finally { @unlink($tmp); }
        }
        $this->fail(404, 'not found');
    }

    /**
     * 1.95.0: POST /api/files/<id>/pdf-save (multipart: file, map, burn), the PDF reader's Pages saved. The PDF rebuilt
     * in the browser (pdf-lib) becomes the file's new content, the earlier one kept as a version; it is read, indexed
     * and masked again like any new content (Files::replace). map: one entry per page of the PDF sent, {page, rotate}
     * for a page of the file as it was (turned 0, 90, 180 or 270 degrees more) or null for a page from another PDF; the
     * annotations follow their pages, unless burn says they were drawn into the pages.
     */
    private function pdfSave(int $id): array
    {
        $f = $this->app->files()->get($id) ?? throw new NotFound('not found');
        if ($f['kind'] !== 'pdf') throw new \InvalidArgumentException('Only a PDF file can be saved from the PDF reader.');
        Library::guard((string)$f['folder']);
        $u = $_FILES['file'] ?? null;
        if (!$u || ($u['error'] ?? 1) !== UPLOAD_ERR_OK) $this->fail(400, ($u['error'] ?? -1) === UPLOAD_ERR_INI_SIZE ? 'File too large.' : 'Upload failed.');
        $fh = fopen((string)$u['tmp_name'], 'rb'); $head = $fh ? (string)fread($fh, 1024) : ''; if ($fh) fclose($fh);
        if (!str_contains($head, '%PDF-')) throw new \InvalidArgumentException('This is not a PDF.');
        $pages = Files::pdfPages((string)$u['tmp_name']);
        if ($pages < 1) throw new \InvalidArgumentException('This PDF cannot be read.');
        $was = $this->app->files()->pdfPageCount($id);
        $map = json_decode((string)($_POST['map'] ?? ''), true);
        if (!is_array($map) || !array_is_list($map) || count($map) !== $pages) throw new \InvalidArgumentException('The pages do not match the PDF sent.');
        foreach ($map as $e) {
            if ($e === null) continue;
            if (!is_array($e) || !is_int($e['page'] ?? null) || $e['page'] < 1 || $e['page'] > $was || !in_array($e['rotate'] ?? 0, [0, 90, 180, 270], true))
                throw new \InvalidArgumentException('The pages do not match the PDF sent.');
        }
        $ann = $this->app->annotations();
        $from = $ann->hash($f);
        // 1.99.1: the pages were organised from the content the reader opened; changed since, the map no longer fits it
        $seen = (string)($_POST['from'] ?? '');
        if ($seen !== '' && !hash_equals($from, $seen)) throw new Conflict('This PDF was changed elsewhere since you opened it: open it again, then redo your changes.');
        $tmp = $this->app->cfg->filesDir() . '/.pdf-save-' . bin2hex(random_bytes(6)) . '.pdf';
        if (!move_uploaded_file((string)$u['tmp_name'], $tmp) && !rename((string)$u['tmp_name'], $tmp)) throw new \RuntimeException('could not store the file');
        $new = $this->app->files()->replace($id, $tmp, 'application/pdf', false, 'upload');
        if (is_file($tmp)) @unlink($tmp);
        $same = $ann->hash($new) === $from;
        $carried = $same || !empty($_POST['burn']) ? 0 : $ann->carry($id, $from, $map);
        return ['file' => $this->fileInfo($new), 'pages' => $pages, 'carried' => $carried, 'unchanged' => $same];
    }

    private function fileInfo(array $f): array
    {
        return array_intersect_key($f, array_flip(['id', 'name', 'mime', 'kind', 'size', 'duration', 'folder', 'status', 'note', 'created', 'changed', 'changed_by']));
    }

    /** 1.96.0: Collabora's calls (WOPI): /wopi/files/<id>[/contents]. */
    private function wopi(string $method, string $sub): void
    {
        [$code, $headers, $body] = $this->app->collabora()->wopi($method, $sub);
        http_response_code($code);
        header('Cache-Control: no-store');
        foreach ($headers as $h) header($h);
        echo $body;
    }

    /** This server's address as the outside reaches it (a watcher's webhook, 1.135.0): the public address when set. */
    private function publicBase(): string
    {
        return rtrim($this->app->cfg->publicUrl !== '' ? $this->app->cfg->publicUrl : (Auth::https() ? 'https' : 'http') . '://' . (Auth::host() ?: 'localhost') . Config::basePath(), '/');
    }

    /** This server's address as Collabora reaches it: the public address when set, else the one the app is opened with. */
    private function wopiBase(): string
    {
        if ($this->app->cfg->collaboraWopiUrl !== '') return $this->app->cfg->collaboraWopiUrl; // 1.102.5: the Docker stack behind a proxy
        if ($this->app->cfg->publicUrl !== '') return $this->app->cfg->publicUrl;
        return (Auth::https() ? 'https' : 'http') . '://' . (Auth::host() ?: 'localhost') . Config::basePath();
    }

    private function fileText(int $id): array
    {
        $f = $this->app->files()->get($id) ?? $this->fail(404, 'not found');
        $this->app->library()->seen($id);
        $text = $f['status'] === 'ready' || $f['status'] === 'failed' ? (string)$f['text'] : '';
        $source = $f['note'] || ($f['kind'] === 'text' && $f['size'] < 2_000_000);
        if ($source) $text = $this->app->pii()->asWritten((string)file_get_contents($f['path'])); // the source, for editing (real: a look-alike marker in it is shown as written)
        $cut = $source ? PHP_INT_MAX : 200000; // 1.90.0: the source comes whole (under 2 MB), or saving the editor would lose its end
        return ['file' => $this->fileInfo($f), 'text' => mb_substr($text, 0, $cut), 'truncated' => mb_strlen($text) > $cut,
            'pages' => in_array($f['kind'], ['pdf', 'office'], true) ? ($this->app->files()->pdfPageCount($id) ?: null) : null,
            'pii' => $this->app->pii()->fileMarks($f), // pseudonymisation: the values masked in it, for the highlights
            'office' => $f['kind'] === 'office' && $this->app->collabora()->handles($f) !== '', // 1.96.0: Collabora opens it
            'office_problem' => $f['kind'] === 'office' ? $this->app->collabora()->problem() : '', // 1.102.1: set up, but it does not answer
            'rev' => $source ? Library::rev($f) : '']; // 1.99.0: what is edited, for the save to tell whether it changed meanwhile
    }

    /** Pseudonymisation: the masked values (Privacy page), their policy, values masked by hand, the switch. */
    private function pii(string $path, string $m, array $b): array
    {
        $pii = $this->app->pii();
        $sub = substr($path, strlen('/api/pii'));
        try {
            return match (true) {
                $sub === '' && $m === 'GET' => $pii->list((string)($_GET['q'] ?? ''), (string)($_GET['type'] ?? ''), (int)($_GET['limit'] ?? 50), (int)($_GET['offset'] ?? 0),
                    (string)($_GET['letter'] ?? ''), (string)($_GET['sort'] ?? 'recent')),
                $sub === '/switch' && $m === 'POST' => (function () use ($pii, $b) {
                    if ($pii->forced()) $this->fail(400, I18n::t($this->app, 'Masking is set in the server configuration (TALIXIO_PII): change it there.'));
                    $pii->setEnabled(!empty($b['on']));
                    return ['progress' => $pii->progress()];
                })(),
                $sub === '/progress' && $m === 'GET' => $pii->progress(),
                (bool)preg_match('#^/(\d+)/policy$#', $sub, $mm) && $m === 'POST' => ['item' => $pii->setPolicy((int)$mm[1], (string)($b['policy'] ?? ''))],
                $sub === '/add' && $m === 'POST' => ['item' => $pii->add((string)($b['text'] ?? ''), (string)($b['type'] ?? 'OTHER'), max(0, (int)($b['file'] ?? 0)))],
                $sub === '/never' && $m === 'POST' => ['never' => $pii->setNever((array)($b['words'] ?? []))],
                $sub === '/forget' && $m === 'POST' => ['forgotten' => $pii->forget()],
                (bool)preg_match('#^/(\d+)/merge$#', $sub, $mm) && $m === 'POST' => ['item' => $pii->merge((int)$mm[1], (int)($b['into'] ?? 0))], // phase 2: two values that are one
                $sub === '/dict' && $m === 'GET' => $this->app->piiDict()->status() + ['model' => $this->app->cfg->piiModel],
                $sub === '/dict/firstnames' && $m === 'POST' => (function () use ($b) { // the owner starts the download (never automatic)
                    $d = $this->app->piiDict();
                    try { return ($b['action'] ?? '') === 'remove' ? $d->remove() : $d->download(); }
                    catch (PrivacyBlocked $e) { $this->fail(403, $e->getMessage()); }
                    catch (\RuntimeException $e) { $this->fail(502, I18n::t($this->app, 'The download failed: {e}', ['e' => $e->getMessage()])); }
                })(),
                (bool)preg_match('#^/model/(\d+)$#', $sub, $mm) && $m === 'GET' => (function () use ($pii, $mm) {
                    $f = $this->app->files()->get((int)$mm[1]) ?? $this->fail(404, 'not found');
                    return ['text' => $pii->modelView($f)];
                })(),
                default => $this->fail(404, 'not found'),
            };
        } catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
    }

    /**
     * The rendered page as data: the app shows it in a sandboxed srcdoc frame (no scripts, own origin),
     * so headers a reverse proxy adds (X-Frame-Options, Content-Type rules...) cannot break previews.
     */
    private function filePreview(int $id): array
    {
        $f = $this->app->files()->get($id) ?? $this->fail(404, 'not found');
        if (!is_file($f['path'])) $this->fail(404, 'The file is missing on the server.');
        if (!Preview::renders($f)) $this->fail(400, 'No page preview for this kind of file.');
        // 1.115.1: an agent's page runs its own scripts. 1.124.1: still in the srcdoc frame (a proxy in front may forbid framing
        // a page of the server), which keeps the app's policy too: the app adds its page's nonce to the page's inline scripts.
        // Neither the masked-values marks (they could land inside a script) nor the selection script (its policy has no nonce).
        if (Preview::scripted($f)) return ['file' => $this->fileInfo($f), 'scripted' => true, 'html' => $this->app->pii()->asWritten((new Preview($this->app))->render($f))];
        $html = (new Preview($this->app))->render($f);
        if (($_GET['pii'] ?? '1') !== '0') $html = $this->app->pii()->highlight($html, $f); // pseudonymisation: masked values marked in the page
        return ['file' => $this->fileInfo($f), 'html' => $this->app->pii()->asWritten(Preview::withSelection($html))]; // "Mask the selection" from the rendered view (1.66.0)
    }

    /** A .py of the library copied into the assistant's scripts (/tools), approved: the user chose it. */
    private function fileAsScript(int $id): array
    {
        $f = $this->app->files()->get($id) ?? $this->fail(404, 'not found');
        if (!preg_match('/\.py$/i', $f['name'])) $this->fail(400, 'only a .py file can become a script');
        if ($f['size'] > 1_000_000) $this->fail(400, 'too big for a script');
        $content = (string)file_get_contents($f['path']);
        $before = array_column($this->app->scripts()->all(), 'name');
        try { $name = $this->app->scripts()->import($content, preg_replace('/\.py$/i', '', $f['name']), true); }
        catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
        return ['name' => $name, 'replaced' => in_array($name, $before, true), 'enabled' => $this->app->shell()->enabled()];
    }

    /**
     * The one-click "Share to the company knowledge base" action: send a library file up for review. Enforces the same
     * two gates as the chat tools — the space's privacy level (a confidential/secret space cannot publish outward) and
     * the per-space contribute grant — then submits the image or the text as a knowledge asset.
     */
    private function fileContribute(int $id, array $b): array
    {
        if (CommonsClient::on()) $this->fail(400, 'This firm has a common library: put the document there.'); // 1.259.0
        $store = new AppStore($this->app);
        if (!$store->available()) $this->fail(400, 'This assistant has no company knowledge base.');
        if ($this->app->privacy()->effective() !== 'internal') $this->fail(403, 'This space is confidential or secret, so it cannot share to the company knowledge base.');
        if (!($this->app->spaces()->hubGrants((int)$this->app->space)['contribute'] ?? false)) $this->fail(403, 'This space may not contribute to the company knowledge base. An admin turns the grant on in this space\'s settings.');
        $f = $this->app->files()->get($id) ?? $this->fail(404, 'not found');
        $title = trim((string)($b['title'] ?? '')); $note = (string)($b['note'] ?? '');
        try {
            if (($f['kind'] ?? '') === 'image') {
                $r = $store->submitAssetFile($id, $title, $note);
            } else {
                $text = $this->app->files()->text($id);
                if (trim($text) === '') $this->fail(400, 'This file has no text to share.');
                $cat = (string)($b['category'] ?? 'note');
                $r = $store->submitAsset($title !== '' ? $title : (string)preg_replace('/\.[^.]+$/', '', (string)$f['name']), $text, $cat, $note);
            }
        } catch (\InvalidArgumentException | \RuntimeException $e) { $this->fail(400, $e->getMessage()); }
        return ['ok' => true, 'name' => $r['name']];
    }

    /** Several files at once (from a name search): move them to a folder, or send them to the trash. */
    private function bulkFiles(array $ids, string $action, array $b): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) throw new \InvalidArgumentException('no file selected');
        if (count($ids) > 1000) throw new \InvalidArgumentException('too many files at once (1000 max)');
        $lib = $this->app->library();
        $done = 0; $errors = [];
        foreach ($ids as $id) {
            try {
                if ($action === 'move') $lib->moveFile($id, (string)($b['folder'] ?? ''), false); // keep both on a name clash
                elseif ($action === 'delete') $lib->deleteFile($id);
                else throw new \InvalidArgumentException('action: move or delete');
                $done++;
            } catch (\Throwable $e) { $errors[] = "#$id: " . $e->getMessage(); }
        }
        return ['done' => $done] + ($errors ? ['failed' => array_slice($errors, 0, 10)] : []); // never an 'errors' key: that means 422 to the dispatcher
    }

    private function fileAction(int $id, string $action, array $b): array
    {
        $lib = $this->app->library();
        return match ($action) {
            // a name already taken there: the app asks (409), then sends replace true (that file gets this content) or false (keep both)
            'move' => ['file' => $this->fileInfo($lib->moveFile($id, (string)($b['folder'] ?? ''), isset($b['replace']) ? (bool)$b['replace'] : null))],
            'rename' => ['file' => $this->fileInfo($lib->renameFile($id, (string)($b['name'] ?? ''), isset($b['replace']) ? (bool)$b['replace'] : null))],
            'delete' => (function () use ($lib, $id) { $lib->deleteFile($id); return ['ok' => true]; })(),
            // 1.93.0: a copy beside it, under a free name ("Notes (2).md"); it is read and indexed as a new file
            'copy' => (function () use ($id) {
                $f = $this->app->files()->get($id);
                if (!$f || !is_file($f['path'])) $this->fail(404, 'not found');
                $tmp = tempnam($this->app->cfg->dataDir, 'cp');
                if ($tmp === false || !copy($f['path'], $tmp)) $this->fail(500, 'could not copy the file');
                // 1.99.1: a page of the FAQ (read only) is copied into /Documents; the copy never stays behind on a refusal
                $to = Library::readonly((string)$f['folder']) ? '/Documents' : (string)$f['folder'];
                try { $new = $this->app->files()->save($tmp, (string)$f['name'], (string)$f['mime'], $to, false, FileRepository::carried($f)); }
                finally { if (is_file($tmp)) @unlink($tmp); }
                return ['file' => $this->fileInfo($this->app->files()->get($new) ?? $this->fail(404, 'not found'))];
            })(),
            'reindex' => (function () use ($id) {
                $this->app->fileRepository()->readAgain($id);
                return ['file' => $this->fileInfo($this->app->files()->get($id) ?? $this->fail(404, 'not found'))];
            })(),
        };
    }

    /**
     * Images, PDFs, audio, video and plain text are shown inline (?download=1 forces a download);
     * anything else is downloaded, never rendered on this origin. Supports Range (seeking in audio and video).
     */
    private function serveFile(int $id, bool $download = false): void
    {
        $f = $this->app->files()->get($id);
        if (!$f || !is_file($f['path'])) $this->fail(404, 'not found');
        $mime = strtolower((string)$f['mime']); $real = strtolower((string)(new \finfo(FILEINFO_MIME_TYPE))->file($f['path']));
        $inline = !$download && self::showsInline($f['kind'], $mime, $real);
        // the type sent is the one the content was checked to be, never the sender's word alone (audit S8)
        $type = !$inline ? 'application/octet-stream' : match ($f['kind']) {
            'pdf' => 'application/pdf',
            'image' => $real,
            'text' => preg_replace('/;.*/', '', $mime) . '; charset=utf-8',
            default => $mime,
        };
        // PDFs need the browser's own viewer, which a sandboxed response blocks; they still get no scripts or network access
        $this->sendPath($f['path'], $type, self::disposition($inline ? 'inline' : 'attachment', $f['name']),
            $f['kind'] === 'pdf' && $inline ? "default-src 'none'; object-src 'self'" : "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox");
    }

    /** An earlier content of a file: always downloaded, under the file's name with the date it was saved. */
    private function serveVersion(int $id, int $vid): void
    {
        $f = $this->app->files()->get($id) ?? $this->fail(404, 'not found');
        $v = $this->app->files()->version((int)$f['id'], $vid);
        if (!$v || !is_file($v['path'])) $this->fail(404, 'This version is no longer kept.');
        $name = preg_match('/^(.+?)(\.[A-Za-z0-9]{1,10})$/', (string)$f['name'], $m) ? $m[1] . ' ' . date('Y-m-d H.i', (int)$v['created']) . $m[2] : $f['name'] . ' ' . date('Y-m-d H.i', (int)$v['created']);
        $this->sendPath($v['path'], 'application/octet-stream', self::disposition('attachment', $name), "default-src 'none'; sandbox");
    }

    /**
     * Shown in the browser only when the type the uploader gave and the content itself agree: an "image" or
     * "PDF" that is really a web page or an SVG goes out as a download.
     */
    public static function showsInline(string $kind, string $mime, string $real): bool
    {
        $mime = strtolower($mime); $real = strtolower($real);
        if (preg_match('/svg|html|xml|javascript|ecmascript/', $mime . ' ' . $real)) return false;
        return match ($kind) {
            'image' => str_starts_with($mime, 'image/') && str_starts_with($real, 'image/'),
            'pdf' => $real === 'application/pdf',
            'audio' => (bool)preg_match('#^(audio|video)/#', $mime) && (bool)preg_match('#^(audio/|video/|application/ogg$)#', $real),
            'text' => (bool)preg_match('#^text/(plain|markdown|csv)#', $mime) && (bool)preg_match('#^(text/(plain|csv)|application/(csv|json)|inode/x-empty)$#', $real),
            default => false,
        };
    }

    /** A readable page for documents (Markdown, HTML, Office, CSV, email...); media open natively. */
    private function serveView(int $id, bool $shared = false): void
    {
        $f = $this->app->files()->get($id);
        if (!$f || !is_file($f['path'])) $this->fail(404, 'not found');
        if (!Preview::renders($f)) { $this->serveFile($id); return; }
        $html = (new Preview($this->app))->render($f, $shared);
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: text/html; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-cache');
        // own opaque origin, no scripts, no forms, nothing loaded from outside (a picture in an email tells its sender it was read)
        if (Preview::scripted($f)) header('Content-Security-Policy: ' . Preview::SCRIPTED_POLICY . "; form-action 'none'; sandbox allow-scripts allow-popups allow-popups-to-escape-sandbox"); // an agent's page: its own scripts, still its own origin and no network (1.115.1)
        else header("Content-Security-Policy: default-src 'none'; img-src data: 'self'; style-src 'unsafe-inline'; font-src data:; sandbox allow-popups allow-popups-to-escape-sandbox"); // nothing from outside (audit S16)
        header('Referrer-Policy: no-referrer');
        echo $html;
    }

    /** An Office file as PDF (LibreOffice), shown by the browser's own viewer. */
    private function serveOfficePdf(int $id): void
    {
        $f = $this->app->files()->get($id);
        if (!$f || $f['kind'] !== 'office' || !Files::officeBinary()) $this->fail(404, 'not found');
        try { $pdf = $this->app->files()->officePdf($f); } catch (\Throwable $e) { $this->fail(500, $e->getMessage()); }
        $this->sendPath($pdf, 'application/pdf', self::disposition('inline', preg_replace('/\.[^.]+$/', '', $f['name']) . '.pdf'), "default-src 'none'; object-src 'self'");
    }

    /** 1.230.0: a Markdown page as a Word or PDF file. Made first (it takes a few seconds, and it can fail), then downloaded from its address. */
    private function exportFile(int $id, string $format, string $look): array
    {
        $f = $this->app->files()->get($id) ?? $this->fail(404, 'not found');
        $name = preg_replace('/\.[^.]+$/', '', (string)$f['name']) . ".$format";
        try { $this->app->documents()->export($f, $format, $look); }
        catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
        catch (\RuntimeException $e) { Log::warn("export #$id: {$e->getMessage()}"); $this->fail(500, I18n::t($this->app, Files::officeBinary() ? 'The file could not be made.' : 'Word and PDF files need LibreOffice on the server.')); }
        return ['name' => $name, 'url' => "api/files/$id/export/$format/" . rawurlencode($name) . (in_array($look, ['report', 'dense'], true) ? "?look=$look" : '')];
    }

    private function serveExport(int $id, string $format): void
    {
        $f = $this->app->files()->get($id) ?? $this->fail(404, 'not found');
        try { $path = $this->app->documents()->export($f, $format, (string)($_GET['look'] ?? '')); } catch (\Throwable $e) { $this->fail(404, 'not found'); }
        $this->sendPath($path, 'application/octet-stream', self::disposition('attachment', preg_replace('/\.[^.]+$/', '', (string)$f['name']) . ".$format"), "default-src 'none'; sandbox");
    }

    private function servePreview(int $id, int $page): void
    {
        $files = $this->app->files();
        try {
            $p = $page > 0 ? $files->pdfPage($id, $page) : $files->thumb($id);
        } catch (\Throwable $e) {
            $this->fail(404, $e->getMessage());
        }
        if ($p === null) $this->fail(404, 'no preview');
        $this->sendPath($p, 'image/jpeg', 'inline', "default-src 'none'; sandbox");
    }

    public function serveZip(string $folder, ?array $only = null, ?array $paths = null): void
    {
        set_time_limit(0);
        $folder = Library::normalize($folder);
        try { $tmp = $this->app->files()->zipFolder($folder, $only, $paths); }
        catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
        $name = ($folder === '/' ? 'Library' : basename($folder)) . '-' . date('Y-m-d') . '.zip';
        try { $this->sendPath($tmp, 'application/zip', self::disposition('attachment', $name), "default-src 'none'; sandbox", false); }
        finally { @unlink($tmp); }
    }

    // ---- links for people outside (Shares) ----

    /** /s/<token>[/view|download|thumb|zip[/<file id>]]: the shared documents, for someone without an account. */
    private function sharePage(string $token, string $action, int $fileId, string $method): void
    {
        $shares = $this->app->shares();
        $lang = I18n::visitor((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
        $tr = fn(string $t, array $v = []) => I18n::tl($lang, $t, $v);
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        $s = $shares->byToken($token);
        if (!$s) { $this->shareHtml(404, $lang, $tr('Link not available'), '<p>' . htmlspecialchars($tr('This link has expired or was removed. Ask the person who sent it for a new one.')) . '</p>'); return; }
        $error = '';
        if (!$shares->unlocked($s)) {
            if ($method === 'POST') {
                try { if ($shares->unlock($s, (string)($_POST['password'] ?? ''))) { header('Location: ' . Config::basePath() . "/s/$token", true, 303); return; } $error = $tr('Wrong password.'); }
                catch (\RuntimeException $e) { $error = $tr($e->getMessage()); }
            }
            $this->shareHtml($error ? 403 : 200, $lang, $tr('Protected documents'), '<form method="post" class="pw"><label for="pw">' . htmlspecialchars($tr('This link is protected. Password:')) . '</label>'
                . '<input id="pw" name="password" type="password" autocomplete="off" required autofocus><button type="submit">' . htmlspecialchars($tr('Open')) . '</button>'
                . ($error ? '<p class="err">' . htmlspecialchars($error) . '</p>' : '') . '</form>');
            return;
        }
        $files = $shares->files($s);
        $base = Config::basePath() . "/s/$token";
        if ($action !== '') {
            if ($action === 'zip') {
                if (!$s['download'] || $s['folder'] === null) { $this->shareHtml(403, $lang, $tr('Not allowed'), '<p>' . htmlspecialchars($tr('This link is for viewing only.')) . '</p>'); return; }
                $shares->logAccess($s, 'zip');
                $this->serveZip((string)$s['folder'], array_keys($files));
                return;
            }
            $f = $files[$fileId] ?? null;
            if (!$f) { $this->shareHtml(404, $lang, $tr('Not found'), '<p>' . htmlspecialchars($tr('This document is not part of the link.')) . '</p>'); return; }
            if ($action === 'thumb') { $this->servePreview($fileId, 0); return; }
            if ($action === 'download') {
                if (!$s['download']) { $this->shareHtml(403, $lang, $tr('Not allowed'), '<p>' . htmlspecialchars($tr('This link is for viewing only.')) . '</p>'); return; }
                $shares->logAccess($s, 'download', $fileId);
                $this->serveFile($fileId, true);
                return;
            }
            if (!self::shareViewable($f) && !$s['download']) { $this->shareHtml(403, $lang, $tr('Not allowed'), '<p>' . htmlspecialchars($tr('This kind of document can only be downloaded, and this link is for viewing only.')) . '</p>'); return; }
            $shares->logAccess($s, 'view', $fileId);
            $this->serveShared($f, 'view');
            return;
        }
        $shares->logAccess($s, 'open');
        $h = fn(string $x) => htmlspecialchars($x, ENT_QUOTES);
        $rows = '';
        foreach ($files as $f) {
            $sub = $s['folder'] !== null ? ltrim(mb_substr($f['folder'], mb_strlen((string)$s['folder'])), '/') : '';
            $thumb = in_array($f['kind'], ['image', 'pdf', 'office'], true) ? '<img class="th" loading="lazy" alt="" src="' . $h("$base/thumb/{$f['id']}") . '">' : '<span class="th ext">' . $h(strtoupper(pathinfo($f['name'], PATHINFO_EXTENSION) ?: '?')) . '</span>';
            $acts = (self::shareViewable($f) ? '<a class="btn" href="' . $h("$base/view/{$f['id']}") . '" target="_blank" rel="noopener">' . $h($tr('View')) . '</a>' : '')
                . ($s['download'] ? '<a class="btn" href="' . $h("$base/download/{$f['id']}") . '">' . $h($tr('Download')) . '</a>' : '');
            $rows .= "<li>$thumb<div class=\"meta\"><b>" . $h($f['name']) . '</b><span>' . ($sub !== '' ? $h($sub) . ' · ' : '') . $h(self::shareSize((int)$f['size'])) . '</span></div><div class="acts">' . $acts . '</div></li>';
        }
        $title = $s['file_id'] ? (reset($files)['name'] ?? $tr('Document')) : basename((string)$s['folder']);
        $intro = ($s['message'] !== '' ? '<blockquote>' . nl2br($h($s['message'])) . '</blockquote>' : '')
            . '<p class="muted">' . $h($s['expires'] ? $tr('Available until {date}.', ['date' => date($lang === 'fr' ? 'd/m/Y' : 'Y-m-d', (int)$s['expires'])]) : $tr('Shared with you.'))
            . ($s['download'] ? '' : ' ' . $h($tr('View only.'))) . '</p>';
        $all = $s['folder'] !== null && $s['download'] && count($files) > 1 ? '<p><a class="btn primary" href="' . $h("$base/zip") . '">' . $h($tr('Download everything (zip)')) . '</a></p>' : '';
        $this->shareHtml(200, $lang, $title, $intro . $all . ($rows !== '' ? "<ul class=\"files\">$rows</ul>" : '<p class="muted">' . $h($tr('This folder is empty.')) . '</p>'));
    }

    /** A document for someone outside (a link, or a person invited): the caller checked that this one is open to them. */
    public function serveShared(array $f, string $how): void
    {
        $id = (int)$f['id'];
        if ($how === 'thumb') $this->servePreview($id, 0);
        elseif ($how === 'download') $this->serveFile($id, true);
        elseif ($f['kind'] === 'office' && Files::officeBinary() && !FileRepository::outside($f)) $this->serveOfficePdf($id); // a file written by someone else does not reach LibreOffice for them: what it links to could be on this server
        elseif (Preview::renders($f)) $this->serveView($id, true);
        else $this->serveFile($id);
    }

    private function guestAction(int $id, string $action, array $b): array
    {
        $g = $this->app->guests();
        if ($action === 'link') return ['link' => $g->newLink($id), 'guest' => $g->get($id)];
        if ($action === 'remove') { $g->remove($id); return ['ok' => true]; }
        return ['guest' => match ($action) {
            'folder' => $g->setFolder($id, (string)($b['folder'] ?? ''), !empty($b['close']) ? null : !empty($b['add'])),
            'until' => $g->setEnd($id, (int)($b['days'] ?? -1)),
            default => $g->pause($id, $action === 'pause'),
        }];
    }

    /** The journal of the people invited, a year at most. A cell that starts as a formula is kept as text (a file's name comes from them). */
    private function guestCsv(): void
    {
        header('Content-Type: text/csv; charset=utf-8'); header('Cache-Control: no-store');
        header('Content-Disposition: attachment; filename="talixio-people-invited-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['time', 'name', 'email', 'action', 'what', 'address'], ',', '"', '');
        foreach ($this->app->guests()->journal(null, 100000) as $r) {
            fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'$v" : $v, [date('Y-m-d H:i:s', $r['ts']), $r['name'], $r['email'], $r['action'], $r['what'], $r['ip']]), ',', '"', '');
        }
        fclose($out);
    }

    public static function shareViewable(array $f): bool
    {
        $mime = (string)$f['mime'];
        if (str_contains($mime, 'svg') || str_contains($mime, 'xml') && $f['kind'] !== 'office') return false;
        return in_array($f['kind'], ['image', 'pdf', 'audio', 'text', 'office'], true);
    }

    public static function shareSize(int $b): string
    {
        return $b < 1024 ? "$b B" : ($b < 1048576 ? round($b / 1024) . ' KB' : number_format($b / 1048576, 1) . ' MB');
    }

    /** $qr: the one page with a script, which draws a code to scan (guest.js). $foot: its last line, when nothing is shared there. */
    public function shareHtml(int $code, string $lang, string $title, string $body, bool $qr = false, ?string $foot = null): void
    {
        while (ob_get_level() > 0) ob_end_clean();
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'" . ($qr ? "; script-src 'self'" : ''));
        $t = htmlspecialchars($title); $base = htmlspecialchars(Config::basePath()); $logo = $this->app->theme()->logoUrl();
        echo "<!doctype html><html lang=\"$lang\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1\"><meta name=\"robots\" content=\"noindex\"><title>$t</title><style>"
            . ':root{--bg:#f2f5f4;--card:#fff;--ink:#16211e;--muted:#5d6b67;--line:#dfe6e3;--accent:#0e7c6b;--accent-ink:#fff;color-scheme:light dark}'
            . '@media (prefers-color-scheme:dark){:root{--bg:#0d1412;--card:#141d1a;--ink:#e6efec;--muted:#93a39e;--line:#26332f;--accent:#3dc9a7;--accent-ink:#06231c}}'
            . 'body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif}main{max-width:760px;margin:0 auto;padding:32px 16px}'
            . 'h1{font-size:1.4rem;margin:0 0 8px;overflow-wrap:anywhere}.muted{color:var(--muted);font-size:.92rem}blockquote{margin:12px 0;padding:10px 14px;background:var(--card);border-left:3px solid var(--accent);border-radius:8px}'
            . '.files{list-style:none;padding:0;margin:16px 0;display:flex;flex-direction:column;gap:8px}.files li{display:flex;align-items:center;gap:12px;background:var(--card);border:1px solid var(--line);border-radius:12px;padding:10px 12px}'
            . '.th{width:48px;height:48px;object-fit:cover;border-radius:6px;flex:none;background:var(--bg)}.ext{display:grid;place-items:center;font-size:.7rem;font-weight:700;color:var(--muted)}'
            . '.meta{flex:1;min-width:0;display:flex;flex-direction:column}.meta b{overflow-wrap:anywhere}.meta span{color:var(--muted);font-size:.85rem}.acts{display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end}'
            . '.btn{display:inline-block;padding:6px 12px;border:1px solid var(--line);border-radius:8px;color:var(--ink);text-decoration:none;font-size:.9rem;background:var(--card)}.btn.primary{background:var(--accent);color:var(--accent-ink);border-color:var(--accent)}'
            . '.pw{display:flex;flex-direction:column;gap:8px;max-width:340px}.pw label input{box-sizing:border-box;width:100%}input{font:inherit;padding:8px 10px;border:1px solid var(--line);border-radius:8px;background:var(--card);color:var(--ink)}'
            . 'button{font:inherit;padding:8px 12px;border:0;border-radius:8px;background:var(--accent);color:var(--accent-ink);cursor:pointer}.err{color:#b42318}.who{display:flex;gap:8px;align-items:center;justify-content:flex-end;flex-wrap:wrap}.who span{margin-right:auto}button.btn{background:var(--card);color:var(--ink);border:1px solid var(--line)}.acts.left{justify-content:flex-start}'
            . '.qr{width:200px;background:#fff;border-radius:8px;padding:8px}.qr svg{display:block;width:100%;height:auto}code{overflow-wrap:anywhere}@media (prefers-color-scheme:dark){.err{color:#ff9c8f}}footer{margin-top:32px;color:var(--muted);font-size:.8rem}'
            . '.logo{display:block;max-width:180px;max-height:64px;margin:0 0 16px}' . $this->app->theme()->outsideCss()
            . "@media (max-width:520px){.files li{flex-wrap:wrap}.acts{width:100%;justify-content:flex-start}}</style></head><body><main>" . ($logo !== '' ? '<img class="logo" src="' . htmlspecialchars($logo) . '" alt="' . $this->app->theme()->shownName() . '">' : '') . "<h1>$t</h1>$body<footer>"
            . ($foot ?? htmlspecialchars(I18n::tl($lang, 'Shared with Talixio.'))) . '</footer></main>' . ($qr ? "<script src=\"$base/vendor/qrcode.js\"></script><script src=\"$base/guest.js\"></script>" : '') . '</body></html>';
    }

    /** The journal of requests to the outside (90 days), as CSV: never the content, only who, what for and how much. */
    private function privacyCsv(): void
    {
        header('Content-Type: text/csv; charset=utf-8'); header('Cache-Control: no-store');
        header('Content-Disposition: attachment; filename="talixio-outside-requests-' . date('Y-m-d') . '.csv"');
        $names = array_column($this->app->spaces()->all(true), 'name', 'id');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['time', 'service', 'purpose', 'bytes', 'space', 'level', 'blocked']);
        foreach ($this->app->privacy()->journalRows() as $r) {
            fputcsv($out, [date('Y-m-d H:i:s', (int)$r['ts']), $r['service'], $r['purpose'], $r['bytes'], (int)$r['space'] ? ($names[(int)$r['space']] ?? $r['space']) : 'General', $r['level'], $r['blocked'] ? 'yes' : 'no']);
        }
        fclose($out);
    }

    /** Content-Disposition with an ASCII fallback name and the exact UTF-8 one. */
    private static function disposition(string $type, string $name): string
    {
        $ascii = trim(preg_replace('/[^A-Za-z0-9._ ()-]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: ''), '_ ') ?: 'file';
        return "$type; filename=\"$ascii\"; filename*=UTF-8''" . rawurlencode($name);
    }

    /** Send a file with ETag revalidation and single Range support. */
    public static function sendPath(string $path, string $type, string $disposition, string $csp, bool $cache = true): void
    {
        while (ob_get_level() > 0) ob_end_clean();
        $size = filesize($path);
        $etag = '"' . substr(md5($path . '|' . $size . '|' . filemtime($path)), 0, 16) . '"';
        header('Content-Type: ' . $type);
        header('Content-Disposition: ' . $disposition);
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: ' . $csp);
        header('Accept-Ranges: bytes');
        if ($cache) {
            header('Cache-Control: private, no-cache');
            header('ETag: ' . $etag);
            if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) { http_response_code(304); return; }
        } else {
            header('Cache-Control: no-store');
        }
        $start = 0; $end = $size - 1;
        if ($size > 0 && preg_match('/^bytes=(\d*)-(\d*)$/', (string)($_SERVER['HTTP_RANGE'] ?? ''), $r) && ($r[1] !== '' || $r[2] !== '')) {
            if ($r[1] === '') { $start = max(0, $size - (int)$r[2]); }
            else { $start = (int)$r[1]; if ($r[2] !== '') $end = min($end, (int)$r[2]); }
            if ($start > $end) { http_response_code(416); header("Content-Range: bytes */$size"); return; }
            http_response_code(206);
            header("Content-Range: bytes $start-$end/$size");
        }
        header('Content-Length: ' . ($end - $start + 1));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD' || $size === 0) return;
        $fh = fopen($path, 'rb');
        fseek($fh, $start);
        $left = $end - $start + 1;
        while ($left > 0 && !feof($fh) && !connection_aborted()) {
            $chunk = fread($fh, (int)min(262144, $left));
            if ($chunk === false || $chunk === '') break;
            echo $chunk; flush();
            $left -= strlen($chunk);
        }
        fclose($fh);
    }

    /** Jobs page: active or archived jobs, filtered, each with its report note (where it is now, or that it was deleted) and its routines. */
    private function jobList(): array
    {
        $s = $this->app->store;
        $jobs = $s->jobs(200, isset($_GET['space']) && $_GET['space'] !== '' ? (int)$_GET['space'] : null, (string)($_GET['tag'] ?? ''), !empty($_GET['archived']), (string)($_GET['q'] ?? ''), !empty($_GET['brief']));
        $routines = $s->jobRoutines();
        foreach ($jobs as &$j) {
            $f = $j['report_file'] ? $this->app->files()->get((int)$j['report_file']) : null;
            $j['report'] = $j['report_file'] ? ($f && empty($f['deleted_at']) ? ['id' => (int)$f['id'], 'name' => $f['name'], 'folder' => $f['folder']] : ['deleted' => true]) : null;
            $j['routines'] = $routines[(int)$j['id']] ?? [];
        }
        unset($j);
        $space = isset($_GET['space']) && $_GET['space'] !== '' ? (int)$_GET['space'] : null;
        return ['jobs' => $jobs, 'directives' => $this->app->director()->board($space), 'tags' => $s->jobTags(), 'archived_count' => $s->archivedJobs(), 'archive_days' => Jobs::ARCHIVE_DAYS];
    }

    private function taskAction(int $id, string $action): array
    {
        $s = $this->app->store;
        $t = $s->task($id) ?? $this->fail(404, 'no such task');
        if ($action === 'delete') { $s->deleteTask($id); return ['ok' => true]; }
        if ($t['enabled']) { $s->updateTask($id, ['enabled' => 0]); return ['ok' => true]; }
        $next = $t['cron'] ? Cron::next($t['cron'], time()) : (int)$t['next_run'];
        if (!$t['cron'] && $next < time()) $this->fail(400, 'This one-off task is in the past. Ask the assistant to reschedule it.');
        $s->updateTask($id, ['enabled' => 1, 'next_run' => $next]);
        return ['ok' => true];
    }

    /** A cookie name of this instance: several instances under one address (fleet path mode) don't share cookies. */
    public static function cookie(string $name): string
    {
        $base = Config::basePath();
        return $base === '' ? $name : $name . '_' . substr(sha1($base), 0, 8);
    }

    private function startSession(): void
    {
        $dir = $this->app->cfg->dataDir . '/sessions';
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        session_save_path($dir);
        $base = Config::basePath();
        session_name(self::cookie('talixio')); // instances under one address keep separate sessions
        $lasts = $this->app->cfg->sessionHours * 3600 ?: Devices::IDLE;
        session_set_cookie_params(['lifetime' => $lasts, 'httponly' => true, 'samesite' => 'Lax', 'path' => $base . '/', // 1.99.2: Lax, see the Sec-Fetch-Site check in handle()
            'secure' => Auth::secureCookies($this->app->cfg->publicUrl)]);
        ini_set('session.gc_maxlifetime', (string)max($lasts, Devices::IDLE));
        ini_set('session.use_strict_mode', '1'); // 1.68.3: an id this server did not make is replaced, never adopted
        session_start();
    }

    /** 1.72.6: a JSON request's body, read only up to MAX_JSON: a bigger one is refused before it fills the memory (a 400 MB
     *  body under post_max_size was read whole by anyone, signed in or not, and the request died out of memory). */
    public const MAX_JSON = 64 << 20;
    /** Before anyone is known (sign-in, another person's assistant): decoded, 64 MB of small arrays take over 500 MB of memory. */
    public const MAX_JSON_PUBLIC = 1 << 20;
    /** 1.72.22: the bodies read whole (Body::read): a recording piece is about 20 KB (5 s at 32 kbit/s); an agent hook event
     * carries the tool's input (a file the agent writes); a job report is the last 4,000 bytes of a log, a check's output
     * is kept up to 40,000 characters (the rest is not read) */
    public const MAX_RECORDING_PIECE = 16 << 20;
    public const MAX_AGENT_EVENT = 16 << 20;
    public const MAX_AGENT_REPORT = 1 << 20;
    private function jsonBody(int $max): mixed
    {
        $raw = Body::read($max) ?? $this->fail(413, 'Request too large.');
        return json_decode($raw, true) ?: [];
    }

    /** A php.ini size ("510M", "2G", "8388608") in bytes; 0 (no limit) as the largest integer. */
    private static function iniBytes(string $v): int
    {
        $v = trim($v);
        if ($v === '' || $v === '0') return PHP_INT_MAX;
        $n = (int)$v;
        return match (strtoupper(substr($v, -1))) { 'G' => $n << 30, 'M' => $n << 20, 'K' => $n << 10, default => $n };
    }

    /** Password, then the authenticator code when two-step sign-in is on, or a code by email when that is on and the browser is
     *  not a known one. Failed attempts lock the address for a while. $b: resend, remember (the code by email). */
    private function login(string $password, string $code, array $b = []): void
    {
        $auth = $this->auth(); $ip = Auth::clientIp();
        $tooMany = function (int $wait): void { header('Retry-After: ' . $wait); $this->fail(429, 'Too many failed attempts. Try again in ' . self::minutes($wait) . '.'); };
        if (($wait = $auth->lockedFor($ip, false)) > 0) $tooMany($wait); // this address's own limits: always
        // the pause for everyone (many failures from many addresses) does not lock the person out (audit S13): an address
        // they signed in from lately, or the right password with the right second-factor code, still gets in. Anyone else gets
        // the same answer as before, right password or not, so the pause gives nothing away.
        if (($all = $auth->lockedFor($ip)) > 0) {
            $ok = $auth->hasPassword() && $auth->checkPassword($password)
                && ($auth->knownGood($ip) || $this->browsers()->known() || ($auth->totpEnabled() && trim($code) !== '' && $auth->checkCode($auth->totpSecret(), $code)));
            if (!$ok) $tooMany($all);
        }
        if (!$auth->hasPassword() || !$auth->checkPassword($password)) { $auth->failed($ip); $this->fail(401, 'Wrong password.'); }
        if ($auth->totpEnabled() && !($all > 0 && !$auth->knownGood($ip))) { // during the pause the code was checked above
            if (trim($code) === '') { $this->json(['error' => 'Enter the 6-digit code from your authenticator app.', 'need_code' => true], 401); return; }
            if (!$auth->checkCode($auth->totpSecret(), $code)) { $auth->failed($ip); $this->json(['error' => 'Wrong code.', 'need_code' => true], 401); return; }
        }
        elseif (!$auth->totpEnabled() && $auth->signinEmail() !== '' && !$this->browsers()->known() && !$this->mailStep($auth->signinEmail(), $code, !empty($b['resend']))) return;
        $this->signedInWith('password', ($b['remember'] ?? true) !== false);
    }

    /** The password was right in a browser this assistant does not know: a code by email. Answers, and says false, until it is right. */
    private function mailStep(string $email, string $code, bool $resend): bool
    {
        $auth = $this->auth(); $ip = Auth::clientIp(); $for = $auth->mailStepFor($email);
        $pending = $_SESSION['mail_code'] ?? [];
        $ask = fn(string $error) => $this->json(['error' => $error, 'need_code' => true, 'by_mail' => MailCode::hidden($email), 'days' => $this->app->cfg->signinTrustDays], 401);
        if (trim($code) !== '' && !$resend) {
            $right = $this->mailCode()->check($pending, $code, $for);
            if ($right) { unset($_SESSION['mail_code']); return true; }
            $_SESSION['mail_code'] = $pending;
            $auth->failed($ip);
            $ask($this->mailCode()->alive($pending, $for) ? 'Wrong code.' : 'This code no longer works. Ask for another one.');
            return false;
        }
        if ($resend || !$this->mailCode()->alive($pending, $for)) $_SESSION['mail_code'] = $this->sendMailCode($email, $pending);
        $ask('Enter the 6-digit code sent to your email address.');
        return false;
    }

    private function sendMailCode(string $email, array $pending): array
    {
        return $this->mailed(fn() => $this->mailCode()->send($email, $this->auth()->mailStepFor($email), $pending, Auth::clientIp()));
    }

    /** Sends a code; one that cannot leave is said to the person, with the reason in the server's log. */
    private function mailed(callable $send): mixed
    {
        try { return $send(); }
        catch (\InvalidArgumentException $e) { $this->fail(429, $e->getMessage()); }
        catch (\RuntimeException $e) {
            Log::warn("web: the sign-in code could not be sent: {$e->getMessage()}");
            $this->fail(503, 'The code could not be sent. Use a passkey or a device already signed in, or ask whoever runs this server.');
        }
    }

    private function mailCode(): MailCode { return new MailCode($this->app, $this->auth()); }
    private function browsers(): KnownBrowsers { return $this->browsers ??= new KnownBrowsers($this->app, $this->auth()); }
    private ?KnownBrowsers $browsers = null;

    /** The password (and code) or a passkey were right: this address is cleared, a new device signs in, and the person's
     *  linked assistants open too (1.100.0): a ticket for each, which the browser presents in the background (/sso?bg=1).
     *  Only these give them: a session opened by a ticket or a pairing hands out none. */
    private function signedInWith(string $via, bool $remember = false): void
    {
        $auth = $this->auth(); $ip = Auth::clientIp();
        $auth->clear("login:$ip");
        $auth->rememberGood($ip);
        $dev = $this->devices()->add((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), $via, '', $ip);
        $this->signIn($dev);
        if ($this->browsers()->known()) $this->browsers()->moved($dev);
        elseif ($remember) $this->browsers()->remember($dev);
        $open = [];
        foreach ($this->app->links()->list() as $l) {
            try { $open[] = ['id' => $l['id'], 'url' => $this->app->links()->ticket($l['id']) . '&bg=1']; } catch (\InvalidArgumentException) {}
        }
        $this->json(['ok' => true] + ($open ? ['open' => $open] : []));
    }

    /** A new session for this device: a fresh id, the password generation it was opened under, and its device. */
    private function signIn(string $dev): void
    {
        session_regenerate_id(true);
        $_SESSION['ok'] = true;
        $_SESSION['gen'] = $this->auth()->generation();
        $_SESSION['dev'] = $dev;
    }

    /** Does this session hold a sign-in made under the current password (and second step)? Its device is checked apart. */
    private function sessionRight(): bool { return !empty($_SESSION['ok']) && ($_SESSION['gen'] ?? '') === $this->auth()->generation(); }

    private function devices(): Devices { return $this->devices ??= new Devices($this->app->store, $this->app->cfg->sessionHours * 3600); }
    private function passkeys(): Passkeys { return $this->passkeys ??= new Passkeys($this->app->store); }
    private ?Passkeys $passkeys = null;

    /** 1.108.0: the challenge of a passkey ceremony, kept in the session until its answer (one use). */
    private function passkeyPending(string $kind, string $challenge): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        $_SESSION['pk'] = ['c' => $challenge, 'k' => $kind, 't' => time()];
        session_write_close();
    }
    private function passkeyTake(): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        $p = is_array($_SESSION['pk'] ?? null) ? $_SESSION['pk'] : [];
        unset($_SESSION['pk']);
        return $p;
    }

    private function passkeyCreateOptions(): array
    {
        $name = trim((string)($this->app->links()->current()['name'] ?? '')) ?: 'Talixio';
        try { $o = $this->passkeys()->createOptions(Auth::origin(), $this->auth()->passwordGeneration(), $name); }
        catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
        $this->passkeyPending('webauthn.create', $o['challenge']);
        return $o['options'];
    }

    private function passkeyRegister(array $b): array
    {
        $pending = $this->passkeyTake(); session_write_close();
        try { $id = $this->passkeys()->register($b, $pending, Auth::origin(), $this->auth()->passwordGeneration(), (string)($_SERVER['HTTP_USER_AGENT'] ?? ''), self::device()); }
        catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
        return ['ok' => true, 'id' => $id];
    }

    /** Not signed in: the passkeys made at this address, to sign in with one. */
    private function passkeyOptions(): void
    {
        $auth = $this->auth();
        if (($wait = $auth->lockedFor(Auth::clientIp(), false)) > 0) { header('Retry-After: ' . $wait); $this->fail(429, 'Too many failed attempts. Try again in ' . self::minutes($wait) . '.'); }
        try { $o = $this->passkeys()->getOptions(Auth::origin(), $auth->passwordGeneration()); }
        catch (\InvalidArgumentException $e) { if (session_status() === PHP_SESSION_ACTIVE && !$_SESSION) session_destroy(); $this->fail(404, $e->getMessage()); }
        $this->passkeyPending('webauthn.get', $o['challenge']);
        $this->json($o['options']);
    }

    /** A passkey's signature: it stands for the password and the authenticator code (the person's check is required).
     *  Wrong ones count like wrong passwords; the pause for everyone (S13) does not stop a right one, which no one guesses. */
    private function passkeyEnter(array $b): void
    {
        $auth = $this->auth(); $ip = Auth::clientIp();
        if (($wait = $auth->lockedFor($ip, false)) > 0) { header('Retry-After: ' . $wait); $this->fail(429, 'Too many failed attempts. Try again in ' . self::minutes($wait) . '.'); }
        $pending = $this->passkeyTake();
        try { $this->passkeys()->verify($b, $pending, $auth->passwordGeneration()); }
        catch (\InvalidArgumentException $e) { $auth->failed($ip); session_write_close(); $this->fail(401, $e->getMessage()); }
        $this->signedInWith('passkey');
    }
    private ?Devices $devices = null;
    /** This request's device (the session is read, and closed, by then). */
    private static function device(): string { return (string)($_SESSION['dev'] ?? ''); }

    /** 1.102.0: a phone presents the pairing code another device shows. No password nor authenticator code: it inherits the
     *  trust of the device that showed the code. Wrong codes count like wrong passwords. */
    private function pairEnter(string $token): void
    {
        $auth = $this->auth(); $ip = Auth::clientIp();
        if (($wait = $auth->lockedFor($ip, false)) > 0) { header('Retry-After: ' . $wait); $this->fail(429, 'Too many failed attempts. Try again in ' . self::minutes($wait) . '.'); }
        $dev = $this->devices()->claim(trim($token), $auth->generation(), (string)($_SERVER['HTTP_USER_AGENT'] ?? ''), $ip);
        if ($dev === null) {
            $auth->failed($ip);
            if (session_status() === PHP_SESSION_ACTIVE && !$_SESSION) session_destroy();
            $this->fail(401, 'This code has expired or was already used. Show a new one on your other device.');
        }
        $this->signIn($dev);
        $this->json(['ok' => true]);
    }

    private function revokeDevice(string $id): array
    {
        if (!$this->devices()->revoke($id)) $this->fail(404, 'This device is no longer signed in.');
        $this->browsers()->forget($id); // 1.249.0: a lost device is asked for the emailed code again
        return ['ok' => true, 'self' => $id === self::device()];
    }

    /** How long the question about another assistant waits for the person to sign in here. */
    private const LINK_ASK = 900;

    /** The assistant whose access was renewed and that would open this one: the person is asked, once signed in here. */
    private function linkAsk(): ?array
    {
        $ask = $_SESSION['link_ask'] ?? null;
        if (!$ask || $ask['until'] < time()) return null;
        return current(array_filter($this->app->links()->list(), fn($x) => $x['id'] === $ask['from'])) ?: null;
    }

    private function confirmLink(bool $allow): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        $ask = $_SESSION['link_ask'] ?? null; $known = $this->linkAsk();
        unset($_SESSION['link_ask']);
        session_write_close();
        if (!$known) $this->fail(400, 'This question has ended. Open this assistant again from the other one.');
        if ($allow) $this->app->links()->allow($ask['from'], $ask['renewal']);
        return ['ok' => true];
    }

    private function revokeOtherDevices(): int
    {
        $this->browsers()->forgetOthers(self::device());
        return $this->devices()->revokeOthers(self::device());
    }

    /** A ticket from the person's other assistant opens a session here (Links); without a valid one, the sign-in page. */
    private function ssoEnter(string $ticket): void
    {
        header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer');
        $this->startSession();
        $links = $this->app->links();
        if (($from = $links->verify($ticket)) !== null) {
            $this->signIn($this->devices()->add((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'link', $from, Auth::clientIp()));
            $_SESSION['sso_from'] = $from;
        } elseif ($links->unconfirmed && empty($_GET['bg'])) $_SESSION['link_ask'] = $links->unconfirmed + ['until' => time() + self::LINK_ASK]; // asked once signed in
        session_write_close();
        if (!empty($_GET['bg'])) { http_response_code(204); return; } // 1.100.0: presented in the background by the sign-in to another assistant
        header('Location: ' . Config::basePath() . '/', true, 303);
    }

    // ---- moving a space to another assistant (SpaceMove) ----

    private function exportSpace(int $id): void
    {
        set_time_limit(0);
        try { $tmp = (new SpaceMove($this->app))->export($id); }
        catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
        $name = 'space-' . Spaces::slug((string)$this->app->spaces()->get($id)['name']) . '-' . date('Y-m-d') . '.zip';
        try { self::sendPath($tmp, 'application/zip', self::disposition('attachment', $name), "default-src 'none'; sandbox", false); }
        finally { @unlink($tmp); }
    }

    /** The request's body (a space package) into a temp file, never whole in memory. */
    private function importSpace(string $by): array
    {
        set_time_limit(0);
        $tmp = tempnam(sys_get_temp_dir(), 'tlxin');
        try {
            $in = fopen('php://input', 'rb'); $out = fopen($tmp, 'wb');
            $n = stream_copy_to_stream($in, $out);
            fclose($in); fclose($out);
            if (!$n) throw new \InvalidArgumentException('This is not a space package (.zip).');
            return (new SpaceMove($this->app))->import($tmp, $by);
        } finally { @unlink($tmp); }
    }

    /** POST /api/spaces/receive?t=: the browser hands over a space from a linked assistant (its page is another origin). */
    private function receiveSpace(string $method): void
    {
        $origin = strtolower(rtrim((string)($_SERVER['HTTP_ORIGIN'] ?? ''), '/'));
        if ($origin !== '' && in_array($origin, Links::origins(), true)) {
            header("Access-Control-Allow-Origin: $origin"); header('Vary: Origin');
            header('Access-Control-Allow-Methods: POST'); header('Access-Control-Allow-Headers: X-Talixio, Content-Type'); header('Access-Control-Max-Age: 600');
        }
        if ($method === 'OPTIONS') { http_response_code(204); return; }
        ob_start();
        try {
            if ($method !== 'POST' || ($_SERVER['HTTP_X_TALIXIO'] ?? '') !== '1') $this->fail(405, 'not here');
            $from = $this->app->links()->verify((string)($_GET['t'] ?? ''), 'import');
            if ($from === null) $this->fail(403, 'This transfer has expired or was already used. Try again from the other assistant.');
            $this->json(['space' => $this->importSpace('app')]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            $this->json(['error' => self::internalError($e)], 500);
        }
    }

    /**
     * The agent board (AgentHub). POST /api/agents/hook: one event from a hook script; GET /api/agents/wait: the script
     * asks whether an answer is waiting (200 the answer, 204 not yet, 410 stop waiting). The agents token only.
     */
    /** 1.135.0 (J3-8): POST /api/watch/<token>, a watcher's webhook. The address and the secret's signature, no session. */
    private function watchHook(string $token, string $method): void
    {
        ob_start();
        if ($method !== 'POST') { $this->json(['error' => 'POST only'], 405); return; }
        $h = [];
        foreach ($_SERVER as $k => $v) if (str_starts_with($k, 'HTTP_')) $h[strtolower(str_replace('_', '-', substr($k, 5)))] = (string)$v;
        $body = Body::read(Watchers::MAX_BODY);
        if ($body === null) { $this->json(['error' => 'too large'], 413); return; }
        try { [$code, $r] = $this->app->watchers()->receive($token, $h, $body); }
        catch (\Throwable $e) { Log::error("watcher hook: {$e->getMessage()}"); [$code, $r] = [500, ['error' => 'server error']]; }
        $this->json($r, $code);
    }

    private function agentHook(string $path, string $method): void
    {
        ob_start();
        try {
            $hub = $this->app->agentHub();
            $bearer = (string)preg_replace('/^Bearer\s+/i', '', (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
            // 1.72.3: a machine token names its machine, whatever the header says; the old shared token takes the header's
            $who = $hub->who($bearer, (string)($_SERVER['HTTP_X_TALIXIO_MACHINE'] ?? ''));
            if ($who === null) $this->fail(401, 'unauthorized');
            $machine = $who['machine'] ?? (string)($_SERVER['HTTP_X_TALIXIO_MACHINE'] ?? '');
            if ($path === '/api/agents/hook') {
                if ($method !== 'POST') $this->fail(405, 'POST only');
                $e = json_decode(Body::read(self::MAX_AGENT_EVENT) ?? $this->fail(413, 'Request too large.'), true);
                if (!is_array($e)) $this->fail(400, 'JSON object expected');
                if (isset($_GET['agent'])) $e['agent'] = (string)$_GET['agent'];
                $e['talixio_job'] = (int)($_GET['job'] ?? 0); // set by agent-listen.sh for the sessions it started (1.38.0)
                [$code, $resp] = $hub->event($e, $machine);
                $this->json($resp, $code);
                return;
            }
            if ($path === '/api/agents/file') { // 1.47.0: a file the agent made (agent-hook.sh send), the bytes as the body, the name in a header
                if ($method !== 'POST') $this->fail(405, 'POST only');
                if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > AgentHub::MAX_FILE) {
                    // 1.72.16: logged, to find why FrankenPHP answered 200 here in CI (tests/more/agent_files.php)
                    Log::info('agents file: refused, ' . (int)$_SERVER['CONTENT_LENGTH'] . ' bytes announced' . (isset($_SERVER['HTTP_EXPECT']) ? ', Expect: ' . mb_substr((string)$_SERVER['HTTP_EXPECT'], 0, 40) : ''));
                    $this->fail(413, 'file too large (' . intdiv(AgentHub::MAX_FILE, 1_000_000) . ' MB at most)');
                }
                if (!isset($_SERVER['CONTENT_LENGTH'])) Log::info('agents file: no Content-Length');
                $tmp = tempnam(sys_get_temp_dir(), 'tlx-agent');
                $in = fopen('php://input', 'rb'); $outF = fopen($tmp, 'wb');
                $n = stream_copy_to_stream($in, $outF, AgentHub::MAX_FILE + 1); fclose($in); fclose($outF);
                try {
                    [$code, $resp] = $n > AgentHub::MAX_FILE ? [413, ['error' => 'file too large (' . intdiv(AgentHub::MAX_FILE, 1_000_000) . ' MB at most)']]
                        : $hub->receiveFile((string)($_GET['agent'] ?? 'claude-code'), (string)($_GET['session'] ?? ''), $machine, (string)($_SERVER['HTTP_X_TALIXIO_NAME'] ?? 'file'), $tmp);
                } finally { if (is_file($tmp)) @unlink($tmp); }
                $this->json($resp, $code);
                return;
            }
            if ($path === '/api/agents/usage') { // 1.109.0: the plan's usage, from the status line (agent-hook.sh status)
                if ($method !== 'POST') $this->fail(405, 'POST only');
                $u = json_decode(Body::read(4096) ?? $this->fail(413, 'Request too large.'), true);
                if (!is_array($u)) $this->fail(400, 'JSON object expected');
                [$code, $resp] = $hub->usage($u, $machine);
                $this->json($resp, $code);
                return;
            }
            if ($path === '/api/agents/gesture') { // 1.129.0 (J3-6): a gesture only the user makes, prepared by a session (agent-hook.sh gesture)
                if ($method !== 'POST') $this->fail(405, 'POST only');
                $g = json_decode(Body::read(8192) ?? $this->fail(413, 'Request too large.'), true);
                if (!is_array($g)) $this->fail(400, 'JSON object expected');
                [$code, $resp] = $hub->gesture($g, $machine);
                $this->json($resp, $code);
                return;
            }
            if ($path === '/api/agents/check') { // 1.57.0: the listener sends an objective's check results
                if ($method !== 'POST') $this->fail(405, 'POST only');
                [$code, $resp] = $hub->goals()->report($machine, (int)($_GET['id'] ?? 0), mb_substr(Body::head(self::MAX_AGENT_REPORT), 0, 40000));
                $this->json($resp, $code);
                return;
            }
            if ($path === '/api/agents/job') { // the listener reports on a session it started
                if ($method !== 'POST') $this->fail(405, 'POST only');
                [$code, $resp] = $hub->jobReport($machine, (int)($_GET['id'] ?? 0), (string)($_GET['state'] ?? ''), (int)($_GET['pid'] ?? 0), Body::read(self::MAX_AGENT_REPORT) ?? $this->fail(413, 'Request too large.'));
                $this->json($resp, $code);
                return;
            }
            if ($method !== 'GET') $this->fail(405, 'GET only');
            if ($path === '/api/agents/next') { // the listener asks for work
                [$code, $body] = $hub->next($machine);
                while (ob_get_level() > 0) ob_end_clean();
                http_response_code($code);
                header('Content-Type: text/plain; charset=utf-8');
                header('Cache-Control: no-store');
                echo $body;
                return;
            }
            [$code, $body] = $hub->wait((string)($_GET['agent'] ?? 'claude-code'), (string)($_GET['session'] ?? ''), (string)($_GET['for'] ?? 'reply'), (int)($_GET['seq'] ?? -1), $machine);
            while (ob_get_level() > 0) ob_end_clean();
            http_response_code($code);
            header('Content-Type: ' . (($_GET['for'] ?? '') === 'permission' ? 'application/json' : 'text/plain; charset=utf-8'));
            header('Cache-Control: no-store');
            echo $body;
        } catch (\Throwable $e) {
            $this->json(['error' => self::internalError($e)], 500);
        }
    }

    /**
     * GET /api/agents/install?c=<one-time code>: the installer, piped to sh on the machine (1.48.0). The code is used up
     * here. A wrong, used or expired one gets 410 and a script that only says so: piped to sh, it prints that.
     */
    private function agentInstall(): void
    {
        $script = $this->app->agentHub()->installScript((string)($_GET['c'] ?? ''));
        while (ob_get_level() > 0) ob_end_clean();
        // an unknown code still answers 200: curl -f would hide a 410's body, and that body is what tells the person why
        http_response_code(200);
        header('Content-Type: text/x-shellscript; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo $script ?? "#!/bin/sh\necho 'Talixio: this install command was already used or has expired (it works once, for 15 minutes). Get a new one on the board: Agents, Connect a machine.' >&2\nexit 1\n";
    }

    /** The board as the signed-in person sees it: list, one session's thread, answers, setup. */
    private function agents(string $m, string $path, array $b): array
    {
        $hub = $this->app->agentHub();
        $path = preg_replace_callback('#^(/api/agents/s/)([^/]+)#', fn($x) => $x[1] . rawurldecode($x[2]), $path); // the page encodes the ":" of "claude-code:<id>"
        $id = fn(string $p) => preg_match('#^/api/agents/s/([\w.:-]+)/' . $p . '$#', $path, $mm) ? $mm[1] : null;
        return match (true) {
            $path === '/api/agents' && $m === 'GET' => $hub->board(isset($_GET['rev']) ? (int)$_GET['rev'] : null),
            $path === '/api/agents/projects' && $m === 'GET' => ['projects' => $hub->projects(), 'say' => $hub->statusText()], // 1.111.0: « status? » (Talia, J1-5)
            $path === '/api/agents/install-code' && $m === 'POST' => (function () use ($hub, $b) {
                Shares::remember($this->app); // 1.48.0: the address as this signed-in user reaches it
                try { return $hub->installCode((string)($b['machine'] ?? ''), !empty($b['listener']), (string)($b['roots'] ?? ''), !empty($b['auto']), !empty($b['unauto'])); }
                catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); } // 1.72.3: not over plain http
            })(),
            $path === '/api/agents/setup' && $m === 'GET' => ['settings' => AgentHub::claudeSettings(), 'connected' => $hub->connected()],
            ($path === '/api/agents/hook.sh' || $path === '/api/agents/listen.sh') && $m === 'GET' => (function () use ($hub, $path) {
                $file = $path === '/api/agents/listen.sh' ? 'agent-listen.sh' : 'agent-hook.sh';
                try { $body = $hub->script((string)($_GET['machine'] ?? ''), $file, (string)($_GET['roots'] ?? '')); }
                catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
                while (ob_get_level() > 0) ob_end_clean();
                header('Content-Type: text/x-shellscript; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $file . '"');
                header('Cache-Control: no-store');
                echo $body;
                exit;
            })(),
            $path === '/api/agents/start' && $m === 'POST' => (function () use ($hub, $b) {
                try { return $hub->start((string)($b['machine'] ?? ''), (string)($b['cwd'] ?? ''), (string)($b['prompt'] ?? '')); }
                catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
            })(),
            (bool)preg_match('#^/api/agents/jobs/(\d+)/(stop|forget)$#', $path, $jm) && $m === 'POST' => (function () use ($hub, $jm) {
                try { return $jm[2] === 'forget' ? $hub->forgetJob((int)$jm[1]) : $hub->stop('job:' . $jm[1]); }
                catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
            })(),
            $id('stop') !== null && $m === 'POST' => (function () use ($hub, $id) {
                try { return $hub->stop($id('stop')); }
                catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
            })(),
            $path === '/api/agents/goals' && $m === 'POST' => (function () use ($hub, $b) { // 1.57.0: an objective
                try {
                    if (($b['session'] ?? '') !== '') return $hub->goals()->follow((string)$b['session'], (string)($b['title'] ?? ''), (string)($b['done'] ?? ''), (string)($b['guide'] ?? '')); // 1.288.0
                    return $hub->goals()->start((string)($b['machine'] ?? ''), (string)($b['cwd'] ?? ''), (string)($b['title'] ?? ''), (string)($b['prompt'] ?? ''),
                    (string)($b['checks'] ?? ''), array_map('strval', (array)($b['allow'] ?? [])), (string)($b['report'] ?? ''), (int)($b['max_runs'] ?? 20), (int)($b['hours'] ?? 12), 'you', (string)($b['guide'] ?? '')); }
                catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
            })(),
            (bool)preg_match('#^/api/agents/goals/(\d+)/check$#', $path, $gm) && $m === 'POST' => (function () use ($hub, $gm, $b) { // 1.292.0: what it made, looked at where it is installed
                try { return $hub->goals()->check((int)$gm[1], (string)($b['at'] ?? '')); }
                catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
            })(),
            (bool)preg_match('#^/api/agents/goals/(\d+)/(stop|resume|send|forget)$#', $path, $gm) && $m === 'POST' => (function () use ($hub, $gm, $b) {
                try { return $hub->goals()->act((int)$gm[1], $gm[2], (string)($b['text'] ?? '')); }
                catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
            })(),
            $path === '/api/agents/notify' && $m === 'POST' => $hub->setNotify((string)($b['mode'] ?? '')),
            $path === '/api/agents/perms' && $m === 'POST' => (function () use ($hub, $b) { try { return $hub->setPerms((string)($b['mode'] ?? '')); } catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); } })(), // 1.55.0
            $path === '/api/agents/rules' && $m === 'GET' => $this->app->agentRules()->page(), // 1.284.0
            $path === '/api/agents/rules/merge' && in_array($m, ['GET', 'POST'], true) => $this->team(function () use ($b, $m) { // 1.286.0
                $warning = $m === 'POST' ? $this->app->agentRules()->set((string)($b['id'] ?? ''), (string)($b['value'] ?? ''))['warning'] : '';
                return ['configured' => true, 'warning' => $warning, 'rules' => $this->app->agentRules()->merging(), 'last' => $this->app->merges()->last(), 'log' => $this->app->agentRules()->page()['log']];
            }),
            $path === '/api/agents/rules' && $m === 'POST' => (function () use ($b) {
                try { $this->app->agentRules()->set((string)($b['id'] ?? ''), (string)($b['value'] ?? '')); return $this->app->agentRules()->page(); }
                catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
            })(),
            $path === '/api/agents/knowledge' && $m === 'GET' => $this->app->knowledge()->overview(), // 1.44.0: what the director learned
            $path === '/api/agents/knowledge/exclude' && $m === 'POST' => (function () use ($b) {
                try { return $this->app->knowledge()->setExclude((string)($b['key'] ?? ''), !empty($b['exclude'])); }
                catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
            })(),
            $path === '/api/agents/knowledge/rule' && $m === 'POST' => (function () use ($b) { // 1.46.0: confirm, edit or reject a deduced rule
                try { return $this->app->knowledge()->decideRule((int)($b['id'] ?? 0), (string)($b['action'] ?? ''), (string)($b['text'] ?? '')); }
                catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
            })(),
            $path === '/api/agents/knowledge/forget' && $m === 'POST' => $this->app->knowledge()->forgetProject((string)($b['key'] ?? '')),
            // 1.72.3: one token per machine, revoked one by one; the old shared token, revoked once for all
            $path === '/api/agents/tokens/revoke' && $m === 'POST' => (function () use ($hub, $b) {
                try { return $hub->revokeToken((int)($b['id'] ?? 0)); }
                catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
            })(),
            $path === '/api/agents/shared/revoke' && $m === 'POST' => $hub->revokeShared(),
            $id('thread') !== null && $m === 'GET' => $hub->thread($id('thread')),
            $id('seen') !== null && $m === 'POST' => $hub->markSeen($id('seen')),
            $id('forget') !== null && $m === 'POST' => $hub->forget($id('forget')),
            $id('reopen') !== null && $m === 'POST' => (function () use ($hub, $id) { // 1.51.0: resume an ended session, the assistant reads where it stopped
                try { return $hub->reopen($id('reopen')); } catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
            })(),
            $id('material') !== null && $m === 'GET' => $this->app->plainAsk()->material($id('material')) ?? $this->fail(404, I18n::t($this->app, 'This session has moved on since: read what it asks now.')), // 1.316.0
            $id('form') !== null && $m === 'POST' => (function () use ($id, $b) { // 1.310.0: several questions answered together
                try { return $this->app->plainAsk()->fill($id('form'), (int)($b['seq'] ?? -1), is_array($b['answers'] ?? null) ? $b['answers'] : []); }
                catch (\InvalidArgumentException $e) { $this->fail(400, I18n::t($this->app, $e->getMessage())); }
            })(),
            $id('(reply|allow|deny|always)') !== null && $m === 'POST' => (function () use ($hub, $path, $b) {
                preg_match('#^/api/agents/s/([\w.:-]+)/(reply|allow|deny|always)$#', $path, $mm);
                // 1.308.0: words given to the question shown; whole: written under the session's own thread, or a proposal sent as it is
                try { if ($mm[2] === 'reply' && empty($b['whole']) && empty($b['rule'])) return $this->app->plainAsk()->answer($mm[1], (string)($b['text'] ?? ''), isset($b['seq']) ? (int)$b['seq'] : null);
                    return $hub->command($mm[1], $mm[2], (string)($b['text'] ?? ''), seq: isset($b['seq']) ? (int)$b['seq'] : null, rule: (int)($b['rule'] ?? 0)); }
                catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
            })(),
            default => $this->fail(404, 'not found'),
        };
    }

    /** Federation calls from another person's assistant: authenticated by the secret issued at pairing (or the one-time code), never by the web session. */
    private function federationPublic(string $path, string $method): void
    {
        ob_start();
        try {
            $fed = $this->app->federation();
            $bearer = (string)preg_replace('/^Bearer\s+/i', '', (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
            $body = $method === 'POST' ? $this->jsonBody(self::MAX_JSON_PUBLIC) : [];
            if (!is_array($body)) $this->fail(400, 'JSON object expected');
            [$code, $resp] = match (true) {
                $path === '/api/federation/pair' && $method === 'POST' => $fed->pair($body),
                $path === '/api/federation/push' && $method === 'POST' => $fed->receive($body, $bearer),
                $path === '/api/federation/pull' && $method === 'GET' => $fed->pullBy($bearer, ($_GET['ack'] ?? '') === '1', ($_GET['view'] ?? '') === '1'),
                $path === '/api/federation/bye' && $method === 'POST' => $fed->bye($bearer),
                $path === '/api/federation/ask' && $method === 'POST' => $fed->receiveAsk($body, $bearer),
                $path === '/api/federation/queries' && $method === 'GET' => $fed->queriesFor($bearer),
                default => [405, ['error' => 'method not allowed']],
            };
            $this->json($resp, $code);
        } catch (\Throwable $e) {
            $this->json(['error' => self::internalError($e)], 500);
        }
    }

    /** What the Other assistants screen shows: my address, peers, what arrived, the digest as it would leave. */
    private function federationState(): array
    {
        $f = $this->app->federation();
        return ['name' => $f->name(), 'base' => $f->base(), 'peers' => $f->peers(), 'inbox' => $f->inbox(0, false, 30), 'digest' => $f->digest(), 'auto' => $f->auto(), 'queries' => $f->queries(), 'offer' => $f->offerOverview(), 'subs' => $f->subs(),
            'last' => (int)$this->app->store->get('fed_last', '0')];
    }

    /** Run a federation action; network failures reach the person as a plain message, not a 500. */
    private function fedDo(callable $fn): array
    {
        try { return $fn(); } catch (\RuntimeException $e) { throw new \InvalidArgumentException($e->getMessage()); }
    }

    /** POST /api/apps/receive?t=: the browser hands over an app (its package, as JSON) from a linked assistant. */
    private function receiveApp(string $method): void
    {
        $origin = strtolower(rtrim((string)($_SERVER['HTTP_ORIGIN'] ?? ''), '/'));
        if ($origin !== '' && in_array($origin, Links::origins(), true)) {
            header("Access-Control-Allow-Origin: $origin"); header('Vary: Origin');
            header('Access-Control-Allow-Methods: POST'); header('Access-Control-Allow-Headers: X-Talixio, Content-Type'); header('Access-Control-Max-Age: 600');
        }
        if ($method === 'OPTIONS') { http_response_code(204); return; }
        ob_start();
        try {
            if ($method !== 'POST' || ($_SERVER['HTTP_X_TALIXIO'] ?? '') !== '1') $this->fail(405, 'not here');
            $from = $this->app->links()->verify((string)($_GET['t'] ?? ''), 'app');
            if ($from === null) $this->fail(403, 'This transfer has expired or was already used. Try again from the other assistant.');
            $pkg = json_decode((string)file_get_contents('php://input', false, null, 0, 1_000_000), true);
            $name = (string)(current(array_filter($this->app->links()->list(), fn($x) => $x['id'] === $from))['name'] ?? $from);
            $this->json(['app' => $this->app->apps()->import(is_array($pkg) ? $pkg : [], $name)]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            $this->json(['error' => self::internalError($e)], 500);
        }
    }

    /** After a password change: a fresh session id for this device, marked with the new password generation. */
    private function renewSession(): void
    {
        session_start();
        session_regenerate_id(true);
        $_SESSION['ok'] = true;
        $_SESSION['gen'] = $this->auth()->generation();
        session_write_close();
        $this->revokeOtherDevices(); // 1.102.0: the others are signed out: off the list too
    }

    private function logout(): array
    {
        session_start();
        if (($dev = self::device()) !== '') $this->devices()->revoke($dev); // 1.102.0: off the list of devices
        $_SESSION = [];
        session_destroy();
        return ['ok' => true];
    }

    /**
     * A call to my agent team for the person (1.138.0): no content of a space goes out (a list, a yes or a no, the person's
     * note), so the space's level does not block it; the Europe lock and the journal still apply (Http::request).
     */
    private function gateCall(callable $fn): array
    {
        try { return $fn($this->app->teamLibrary()); }
        catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
    }

    /** Changes the team's token for a forge, or removes it (null): a stolen session cannot, the password is asked again. */
    private function gitToken(string $forge, #[\SensitiveParameter] ?string $token, #[\SensitiveParameter] string $password): array
    {
        $this->checkSecret($password);
        if ($token !== null) return $this->team(fn() => $this->app->codeTokens()->give($forge, $token));
        return $this->team(function () use ($forge) { $this->app->codeTokens()->remove($forge); return ['ok' => true]; });
    }

    /** Begins or removes a sign-in of the team's sessions: the password is asked again, as for a token. A code is of no use without that beginning. */
    private function teamSignIn(string $tool, string $step, #[\SensitiveParameter] string $password): array
    {
        $this->checkSecret($password);
        if ($step === 'begin') return $this->team(fn() => $this->app->codeSignIns()->begin($tool));
        return $this->team(function () use ($tool) { $this->app->codeSignIns()->forget($tool); return ['ok' => true]; });
    }

    private function team(callable $fn): array
    {
        $t = $this->app->team();
        if (!$t->configured()) return ['configured' => false, 'approvals' => [], 'missions' => []];
        try { return Privacy::approved(fn() => $fn($t)); }
        catch (PrivacyBlocked $e) { $this->fail(403, $e->getMessage()); }
        catch (\InvalidArgumentException $e) { $this->fail(400, $e->getMessage()); }
        catch (\RuntimeException $e) { $this->fail(502, $e->getMessage()); }
    }

    private function fail(int $code, string $msg): never
    {
        $this->json(['error' => $msg], $code);
        exit;
    }

    public function json(array $data, int $code = 200): void
    {
        while (ob_get_level() > 0) {
            $stray = ob_get_clean();
            if ($stray !== '' && $stray !== false) Log::warn('web: dropped unexpected output: ' . mb_substr(trim($stray), 0, 300));
        }
        if (headers_sent($hf, $hl)) Log::warn("web: the answer's status $code could not be sent: output started at $hf:$hl"); // 1.72.16
        http_response_code($code);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        try { $data = $this->app->pii()->restoreDeep($data); } catch (\Throwable $e) { Log::warn("pii: restoring an answer: {$e->getMessage()}"); } // no screen shows a placeholder
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
