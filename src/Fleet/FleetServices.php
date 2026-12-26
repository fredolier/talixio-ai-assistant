<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The server's optional services, turned on and off from the admin page: shared memory search (Ollama), transcription
 * (whisper.cpp), Talia's voice (Piper), documents (Collabora) and forecasts (TimesFM, Chronos-2).
 *
 * Run by the agent only. The list is closed: the admin page names one of these five and, where there is a choice, one of
 * the models below; images, addresses, volumes and limits are all written here. Files are fetched from a pinned revision
 * and checked against their SHA-256 before anything uses them, by a short-lived container that sees one volume only.
 *
 * What the admin chose is kept in the agent's state (fleet.json) and wins over what install-stack.sh was given
 * (WITH_MODELS, WITH_COLLABORA); that script reads it back (fleetctl.php chosen), so a reinstall keeps the choice.
 */
final class FleetServices
{
    public const PIPER = 'talixio-piper';               // Piper and its voices, read-only in every assistant
    public const PIPER_DIR = '/opt/piper';
    private const HELPER = 'talixio-setup';             // the short-lived container that downloads
    private const NETWORK = 'talixio-ollama';           // the shared services' network, joined by Caddy
    private const COLLABORA = 'collabora/code:latest';  // as in compose.yml; COLLABORA_IMAGE pins another
    private const MODELS = 'talixio-models:current';

    private const WHISPER_URL = 'https://huggingface.co/ggerganov/whisper.cpp/resolve/5359861c739e955e79d9a303bcbc70fb988958b1/ggml-%s.bin';
    /** name => [sha256, MB, memory an assistant needs while it transcribes (MB), label] */
    public const WHISPER_MODELS = [
        'large-v3-turbo-q5_0' => ['394221709cd5ad1f40c46e6031ca61bce88931e6e088c188294c6d5a55ffa7e2', 548, 2048, 'best quality (large-v3-turbo, 0.6 GB)'],
        'small' => ['1be3a9b2063867b937e64e2ec7483364a79917e157fa98c5d94b5c1fffea987b', 465, 1024, 'lighter and faster (small, 0.5 GB)'],
    ];
    public const OLLAMA_MODELS = [
        'hf.co/TwinSunsLLC/multilingual-e5-small-gguf:Q8_0' => 'very light (multilingual-e5-small, ≈ 0.3 GB)',
        'embeddinggemma' => 'light (EmbeddingGemma, ≈ 0.7 GB)',
        'qwen3-embedding:0.6b' => 'best quality (Qwen3-Embedding 0.6B, ≈ 1.5 GB)',
    ];

    /**
     * Piper (GPL-3.0) and what it needs, as published on PyPI: [address, sha256, MB]. The assistants' image brings Python and numpy.
     * onnxruntime stays below 1.29: from there on, its Linux build holds a sender of usage reports to Microsoft
     * (events.data.microsoft.com). A newer one is looked at first, and the variable that turns it off stays in the command below.
     */
    private const PIPER_PYTHON = '3.13';                // what onnxruntime below is built for: Debian 13's, the image's
    private const PIPER_WHEELS = [
        'x86_64' => [
            'piper' => ['https://files.pythonhosted.org/packages/3d/45/fc821cfc3d380a754f7056aebbaf89d3b836130466842d29870e347c8dd3/piper_tts-1.9.2-cp39-abi3-manylinux_2_17_x86_64.manylinux2014_x86_64.manylinux_2_28_x86_64.whl', 'd6a62533362dc536efba5a71723a53c12676466904bea0ffe0d9e731b2e212a5', 33],
            'onnxruntime' => ['https://files.pythonhosted.org/packages/78/b6/8c5396e7894e77c5a7d1e026f3acb9dd39c4b5644e412e37a0055eaa3bc5/onnxruntime-1.28.0-cp313-cp313-manylinux_2_27_x86_64.manylinux_2_28_x86_64.whl', '54fa221d669282bd8f582708ce4c96010a7e9fb0661f9006b37fe2fedafb73fe', 18],
        ],
        'aarch64' => [
            'piper' => ['https://files.pythonhosted.org/packages/27/b7/0a071d42471e7bcda79338d5277fe7a7bbb1bd3d47f5df5e4b2a471274e3/piper_tts-1.9.2-cp39-abi3-manylinux_2_17_aarch64.manylinux2014_aarch64.manylinux_2_28_aarch64.whl', '1105913940446b371c4561a2ddbb06b13aacacaa60cffb1301a2ac982780545e', 33],
            'onnxruntime' => ['https://files.pythonhosted.org/packages/c0/23/b46045c3bf67a9cf54c12f5df0f018a422c65fbb9d6072b10071bebfaae2/onnxruntime-1.28.0-cp313-cp313-manylinux_2_27_aarch64.manylinux_2_28_aarch64.whl', 'f649dd6f6452d12a8059888aa489fe519e062e18793dac72b9efa0f9fdb64135', 16],
        ],
    ];
    private const PATHVALIDATE = ['https://files.pythonhosted.org/packages/9a/70/875f4a23bfc4731703a5835487d0d2fb999031bd415e7d17c0ae615c18b7/pathvalidate-3.3.1-py3-none-any.whl', '5263baab691f8e1af96092fa5137ee17df5bdfbd6cff1fcac4d6ef4bc2e1735f', 1];
    /**
     * Unpacks the engine beside the one that serves, then takes its place: an assistant finds one or the other, whole. The
     * command keeps its address. -P: the voices' folder it starts in is never searched for code.
     */
    private const PIPER_SETUP = <<<'SH'
        set -eu; want="$1"
        python3 -c 'import sys; sys.exit("%d.%d" % sys.version_info[:2] != sys.argv[1])' "$want" 2>/dev/null && python3 -c 'import numpy' 2>/dev/null \
            || { echo "this server's image has no Python $want with numpy: update the server, then turn the voice on again"; exit 1; }
        rm -rf /m/new && mkdir -p /m/new/lib
        for w in /m/wheels/*.whl; do python3 -m zipfile -e "$w" /m/new/lib; done
        python3 -m compileall -q /m/new/lib >/dev/null 2>&1 || true
        printf '#!/bin/sh\nORT_DISABLE_TELEMETRY=1 PYTHONPATH="$(dirname "$0")/lib" exec python3 -P -s -m piper "$@"\n' > /m/new/piper
        chmod -R a+rX /m/new; chmod 755 /m/new/piper; /m/new/piper --version >/dev/null
        rm -rf /m/old; [ ! -e /m/piper ] || mv /m/piper /m/old; mv /m/new /m/piper; rm -rf /m/old /m/piper.tar.gz
        SH;
    /** The voices' repository at one commit: these four may be used in what is sold, with their authors named (FAQ, Services on the server). */
    private const VOICES_URL = 'https://huggingface.co/rhasspy/piper-voices/resolve/6992629d6fdfcf57cbf19cae34e747a532a390f6/';
    /** path in the voices' repository (without .onnx) => [sha256 of the model, sha256 of its settings, MB] */
    private const VOICES = [
        'fr/fr_FR/siwis/medium/fr_FR-siwis-medium' => ['b1d946fd68d0347155fa59bce0a018924abbef3c1561181db45ca463d83963ef', '3b3efdbcdcae930c40d8255527170ec5c87bf05e510b67f53d75fd028df40f43', 60],
        'fr/fr_FR/gilles/medium/fr_FR-gilles-medium' => ['a1708d16f17f16739921c50bec68178483f5e345d2b98109e3e7043843825cd5', 'e52bc9064a48cea72e32c638b43e761b51160a915dd34be3e63057836e576e8b', 60],
        'fr/fr_FR/upmc/medium/fr_FR-upmc-medium' => ['5fb1f33170653efe62f5d209d7c89743c5402e24e6010cb0b66cd39ec836e315', 'ee6df9a4ee72b042c0f8dc666bf3045c8a0c126c71b7bc5e45d2c61bcbdf8954', 73],
        'en/en_GB/alba/medium/en_GB-alba-medium' => ['1f9da809b6da1ef4190bb5dd6cce4f4af803274539e9cf9e0693085150bac3d7', 'ed4b1f015a8aae5eb26d4bdeed7b712c660f5698a0dd954aa6df9c8be60b900b', 60],
    ];

    /** memory_mb: held while the service runs (its container's limit); 0 = nothing when idle. disk_mb: what it downloads. */
    public const LIST = [
        'ollama' => ['name' => 'Memory search', 'by' => 'Ollama', 'memory_mb' => 1536, 'disk_mb' => 1500,
            'what' => 'Assistants find what they know by meaning, not only by words, without any API key.'],
        'whisper' => ['name' => 'Transcription', 'by' => 'whisper.cpp', 'memory_mb' => 0, 'disk_mb' => 600,
            'what' => 'Recordings are written down on this server: the audio never leaves it.'],
        'voice' => ['name' => 'Talia\'s voice', 'by' => 'Piper', 'memory_mb' => 0, 'disk_mb' => 460,
            'what' => 'Talia speaks with a natural voice made on this server: three French voices and an English one, to choose on Talia\'s screen.'],
        'collabora' => ['name' => 'Documents', 'by' => 'Collabora Online', 'memory_mb' => 2048, 'disk_mb' => 2000,
            'what' => 'Word, Excel and PowerPoint files are edited in the assistants.'],
        'models' => ['name' => 'Forecasts', 'by' => 'TimesFM, Chronos-2', 'memory_mb' => 2048, 'disk_mb' => 4500,
            'what' => 'Forecasts of figures (sales, visits, spending) by a specialised model. Without it, a simpler method is used.'],
    ];

    /** A file fetched to $3 unless it is already there with the right content. Its size is printed as it grows. */
    private const FETCH = <<<'SH'
        set -eu; url="$1"; sha="$2"; to="$3"
        if [ -f "$to" ] && echo "$sha  $to" | sha256sum -c - >/dev/null 2>&1; then exit 0; fi
        mkdir -p "$(dirname "$to")"; rm -f "$to.part"
        curl -fsSL --proto '=https' --proto-redir '=https' --retry 3 --connect-timeout 20 --speed-limit 1000 --speed-time 60 -o "$to.part" "$url" & p=$!
        while kill -0 $p 2>/dev/null; do echo "size $(stat -c %s "$to.part" 2>/dev/null || echo 0)"; sleep 1; done
        wait $p || { rm -f "$to.part"; echo "the download failed"; exit 1; }
        echo "$sha  $to.part" | sha256sum -c - >/dev/null 2>&1 || { rm -f "$to.part"; echo "the file received is not the expected one"; exit 1; }
        chmod 644 "$to.part"; mv "$to.part" "$to"
        SH;

    public function __construct(private Fleet $fleet) {}

    // ---------- what the admin page shows ----------

    /** Each service: what it is, on or off, its state, what it costs, and its models when there is a choice. */
    public function rows(): array
    {
        $set = $this->fleet->state()['settings'];
        $out = [];
        foreach (self::LIST as $id => $d) {
            $on = match ($id) {
                'ollama' => !empty($set['ollama']), 'voice' => !empty($set['voice']),
                'collabora' => Fleet::collaboraOn($set), 'models' => Fleet::modelsOn($set),
                'whisper' => $this->whisper($set) !== '',
            };
            $row = ['id' => $id] + $d + ['on' => $on, 'state' => $on ? 'ready' : 'off', 'downloaded' => $this->downloaded($id)];
            if (in_array($id, ['ollama', 'collabora', 'models'], true) && $on) { // these are containers: is it running?
                [$code, $c] = $this->fleet->docker('GET', "/containers/talixio-$id/json", null, [], 10);
                $row['state'] = $code === 200 ? (string)($c['State']['Status'] ?? '?') : 'missing';
                if ($code === 200 && ($c['State']['Health']['Status'] ?? '') === 'unhealthy') $row['state'] = 'unhealthy';
            }
            if ($id === 'whisper') {
                $row['model'] = $this->whisper($set);
                $row['choices'] = array_map(fn($n, $m) => ['id' => $n, 'label' => $m[3], 'person_mb' => $m[2]], array_keys(self::WHISPER_MODELS), self::WHISPER_MODELS);
            }
            if ($id === 'ollama') {
                $row['model'] = $set['ollama_model'];
                $row['choices'] = array_map(fn($n, $l) => ['id' => $n, 'label' => $l], array_keys(self::OLLAMA_MODELS), self::OLLAMA_MODELS);
            }
            if (isset($row['choices']) && $row['model'] !== '' && !in_array($row['model'], array_column($row['choices'], 'id'), true))
                $row['choices'][] = ['id' => $row['model'], 'label' => $row['model']]; // put there by install-stack.sh or by hand
            $out[] = $row;
        }
        return $out;
    }

    /** The transcription model in place, '' for none. Not chosen here yet: what install-stack.sh put in the volume. */
    private function whisper(array $set): string
    {
        if (($set['whisper'] ?? null) !== null) return (string)$set['whisper'];
        foreach (array_keys($this->fleet->state()['instances']) as $id) {
            try { [$code, $ls] = $this->fleet->exec(Fleet::PREFIX . $id, ['ls', Transcriber::WHISPER_DIR . '/models'], 10); } catch (\Throwable) { continue; } // stopped: ask another
            if ($code !== 0 || !preg_match_all('/^ggml-([A-Za-z0-9._-]{1,60})\.bin$/m', $ls, $m)) return '';
            $model = in_array(Transcriber::WHISPER_MODEL, $m[1], true) ? Transcriber::WHISPER_MODEL : $m[1][0];
            $this->fleet->choose(['whisper' => $model]);
            return $model;
        }
        return '';
    }

    private function downloaded(string $id): bool
    {
        $path = match ($id) {
            'whisper' => '/volumes/' . Fleet::WHISPER, 'voice' => '/volumes/' . self::PIPER,
            'collabora' => '/images/' . rawurlencode(self::collaboraImage()) . '/json', 'models' => '/images/' . rawurlencode(self::MODELS) . '/json',
            default => '',
        };
        return $path !== '' && $this->fleet->docker('GET', $path, null, [], 10)[0] === 200;
    }

    // ---------- on and off ----------

    /**
     * What the admin page asks, checked: ['id', 'on', 'model', 'delete', 'raise']. Nothing else gets through.
     * delete: when turned off, also free the disk. raise: give the assistants below it the memory transcription needs.
     */
    public static function request(array $b): array
    {
        $id = (string)($b['id'] ?? '');
        if (!isset(self::LIST[$id])) throw new \InvalidArgumentException('Unknown service.');
        $model = trim((string)($b['model'] ?? ''));
        if ($id === 'whisper' && !empty($b['on']) && !isset(self::WHISPER_MODELS[$model])) throw new \InvalidArgumentException('Choose one of the listed models.');
        if ($id === 'ollama' && $model !== '' && !preg_match('/^[a-z0-9][a-z0-9._:\/-]{0,80}$/i', $model)) throw new \InvalidArgumentException('Unexpected model name.');
        return ['id' => $id, 'on' => !empty($b['on']), 'model' => in_array($id, ['whisper', 'ollama'], true) ? $model : '', 'delete' => !empty($b['delete']), 'raise' => !empty($b['raise'])];
    }

    /** Turn one service on or off (a long action: fleet-job.php). $progress(phase, message, values of its {placeholders}). */
    public function set(array $req, callable $progress): void
    {
        $r = self::request($req);
        if (!$r['on']) { $this->off($r['id'], $r['delete'], $progress); return; }
        $this->room($r['id'], $progress);
        match ($r['id']) {
            'ollama' => $this->ollamaOn($r['model'], $progress),
            'whisper' => $this->whisperOn($r['model'], $r['raise'], $progress),
            'voice' => $this->voiceOn($progress),
            'collabora', 'models' => $this->containerOn($r['id'], $progress),
        };
    }

    /** A full disk would stop every assistant: refused before the download, unless the files are already here. */
    private function room(string $id, callable $progress): void
    {
        if ($this->downloaded($id) || ($id === 'ollama' && $this->fleet->ollamaState() !== 'missing')) return;
        $this->fleet->makeRoom((self::LIST[$id]['disk_mb'] + 2048) * 1048576, $progress); // 2 GB of margin; what nothing uses is removed first (1.234.0)
    }

    private function ollamaOn(string $model, callable $progress): void
    {
        $was = $this->fleet->state()['settings'];
        $model = $model !== '' ? $model : $was['ollama_model'];
        $progress('service', 'Starting the service…');
        $this->fleet->setOllama(true);
        for ($t = 0; $t < 30 && $this->fleet->exec('talixio-ollama', ['ollama', 'list'], 20)[0] !== 0; $t++) sleep(1);
        $progress('service', 'Downloading the model {model}…', ['model' => $model]);
        try { $this->fleet->pullModel($model); }
        catch (\Throwable $e) { if (empty($was['ollama'])) $this->fleet->setOllama(false); throw $e; }
        $this->fleet->setSettings(['ollama' => true, 'ollama_model' => $model]);
        $this->finish($progress, 'Memory search is on.');
    }

    private function whisperOn(string $model, bool $raise, callable $progress): void
    {
        [$sha, $mb, $needs] = self::WHISPER_MODELS[$model];
        $this->fetch(Fleet::WHISPER, sprintf(self::WHISPER_URL, $model), $sha, "/m/ggml-$model.bin", $mb, $progress);
        // one model at a time: the assistants use the one they find
        $this->helper(Fleet::WHISPER, 'find /m -maxdepth 1 -name "ggml-*.bin*" ! -name "$1" -delete', ["ggml-$model.bin"]);
        $this->fleet->choose(['whisper' => $model]);
        if ($raise) foreach ($this->fleet->state()['instances'] as $id => $i) {
            if ((int)$i['memory_mb'] >= $needs) continue;
            $progress('service', 'More memory for {id}: {mb} MB…', ['id' => $id, 'mb' => $needs]);
            $this->fleet->setLimits((string)$id, $needs, (float)$i['cpus']);
        }
        $this->finish($progress, 'Transcription on the server is on.');
    }

    private function voiceOn(callable $progress): void
    {
        [, $info] = $this->fleet->docker('GET', '/info');
        $arch = match (is_array($info) ? (string)($info['Architecture'] ?? '') : '') { 'aarch64', 'arm64' => 'aarch64', default => 'x86_64' };
        // the engine first: it reads the voices already there, the old engine does not read these
        foreach (self::PIPER_WHEELS[$arch] + ['pathvalidate' => self::PATHVALIDATE] as $name => [$url, $sha, $mb]) $this->fetch(self::PIPER, $url, $sha, "/m/wheels/$name.whl", $mb, $progress);
        $this->helper(self::PIPER, self::PIPER_SETUP, [self::PIPER_PYTHON], null, 'Piper: ');
        foreach (self::VOICES as $path => [$sha, $cfg, $mb]) {
            $name = basename($path);
            $this->fetch(self::PIPER, self::VOICES_URL . "$path.onnx.json", $cfg, "/m/voices/$name.onnx.json", 1, $progress);
            $this->fetch(self::PIPER, self::VOICES_URL . "$path.onnx", $sha, "/m/voices/$name.onnx", $mb, $progress);
        }
        $progress('service', 'Trying the voices…');
        $this->helper(self::PIPER, 'for v in /m/voices/*.onnx; do echo "Talia." | /m/piper/piper -m "$v" --output-raw >/dev/null || { echo "$(basename "$v" .onnx) makes no sound"; exit 1; }; done', [], null, 'Piper: ');
        $this->fleet->choose(['voice' => true]);
        $this->finish($progress, 'Talia\'s voice is ready: choose it on Talia\'s screen.');
    }

    private function containerOn(string $id, callable $progress): void
    {
        if ($id === 'collabora') {
            $progress('service', 'Downloading Collabora Online…');
            try { $this->fleet->pullImage(self::collaboraImage(), $progress); }
            catch (\RuntimeException $e) { if (!$this->downloaded($id)) throw $e; } // no network: the version already here starts
        } else {
            $progress('service', 'Preparing the forecasting service (up to half an hour the first time)…');
            $this->fleet->buildFromApp('deploy/docker/models.Dockerfile', ['deploy/docker/models.Dockerfile', 'deploy/models'], self::MODELS, $progress);
        }
        $progress('service', 'Starting the service…');
        try {
            $this->remake($id);
            $this->fleet->choose([$id => true]);
            $this->fleet->reloadCaddy(); // Caddy is its only door: it answers through it or not at all
            $url = 'http://' . Fleet::CADDY . ($id === 'collabora' ? ':' . Fleet::COLLABORA_PORT . '/collabora/hosting/discovery' : ':' . Fleet::MODELS_PORT . '/health');
            if (!$this->answers($id, $url)) throw new \RuntimeException('The service does not start on this server: it was turned off again.');
        } catch (\Throwable $e) {
            $this->fleet->choose([$id => false]); // its container is gone: off, whatever it was before
            $this->drop($id);
            try { $this->fleet->reloadCaddy(); } catch (\Throwable $e2) { error_log('caddy reload: ' . $e2->getMessage()); }
            throw $e;
        }
        $this->finish($progress, $id === 'collabora' ? 'Documents can now be edited in the assistants.' : 'Forecasts are on.');
    }

    private function off(string $id, bool $delete, callable $progress): void
    {
        $progress('service', 'Turning the service off…');
        match ($id) {
            'ollama' => $this->fleet->setSettings(['ollama' => false]),
            'whisper' => $this->fleet->choose(['whisper' => '']),
            default => $this->fleet->choose([$id => false]),
        };
        // the assistants stop counting on it first, then it stops
        $this->fleet->reloadCaddy();
        $this->fleet->sync();
        if ($id === 'ollama') $this->fleet->setOllama(false);
        if (in_array($id, ['collabora', 'models'], true)) $this->drop($id);
        if ($delete) {
            $progress('service', 'Freeing the disk…');
            $gone = match ($id) {
                'whisper' => ['/volumes/' . Fleet::WHISPER], 'voice' => ['/volumes/' . self::PIPER],
                'collabora' => ['/images/' . rawurlencode(self::collaboraImage())], 'models' => ['/images/' . rawurlencode(self::MODELS), '/volumes/talixio-models'],
                'ollama' => [], // its models stay: they are asked for again as soon as it is turned on
            };
            foreach ($gone as $path) {
                [$code, $d] = $this->fleet->docker('DELETE', $path);
                if ($code >= 400 && $code !== 404) throw new \RuntimeException('The service is off, but its files could not be deleted: ' . (is_array($d) ? ($d['message'] ?? '') : ''));
            }
        }
        $progress('done', 'The service is off.');
    }

    /** The domain changed: Collabora opens files from the assistants' address only, so it is made again with the new one. */
    public function domainChanged(): void
    {
        if (Fleet::collaboraOn($this->fleet->state()['settings'])) $this->remake('collabora');
    }

    /** The assistants whose settings change are made again (a few seconds each), and the long action ends. */
    private function finish(callable $progress, string $done): void
    {
        $progress('service', 'Connecting the assistants (each restarts for a few seconds)…');
        $this->fleet->sync();
        $progress('done', $done);
    }

    // ---------- containers ----------

    private static function collaboraImage(): string { return getenv('COLLABORA_IMAGE') ?: self::COLLABORA; }

    /** The two containers this makes, as compose.yml describes them (its labels too: docker compose takes them over). */
    public function spec(string $id, array $set, int $cores): array
    {
        $host = ['Memory' => 2048 * 1048576, 'NanoCpus' => (int)(max(1, min(2, $cores)) * 1e9), 'RestartPolicy' => ['Name' => 'unless-stopped'], 'NetworkMode' => self::NETWORK,
            'Privileged' => false, 'LogConfig' => ['Type' => 'json-file', 'Config' => ['max-size' => '10m', 'max-file' => '3']]];
        $labels = ['talixio.managed' => '1', 'com.docker.compose.project' => 'talixio', 'com.docker.compose.service' => $id, 'com.docker.compose.oneoff' => 'False',
            'com.docker.compose.container-number' => '1', 'com.docker.compose.config-hash' => 'talixio-admin'];
        if ($id === 'models') return ['Image' => self::MODELS, 'Labels' => $labels, 'HostConfig' => $host + [
            'Mounts' => [['Type' => 'volume', 'Source' => 'talixio-models', 'Target' => '/models']], 'CapDrop' => ['ALL'], 'SecurityOpt' => ['no-new-privileges']]];
        $dom = $set['domain'];
        return ['Image' => self::collaboraImage(), 'Labels' => $labels, 'Env' => [
            "aliasgroup1=https://$dom:443,https://.*\\.$dom:443,http://$dom:80,http://.*\\.$dom:80", // the assistants it may open files from
            'extra_params=--o:ssl.enable=false --o:ssl.termination=true --o:net.proto=IPv4 --o:net.service_root=/collabora --o:admin_console.enable=false --o:welcome.enable=false',
            'dictionaries=fr_FR en_GB en_US de_DE es_ES it_IT'],
            'HostConfig' => $host + ['CapAdd' => ['MKNOD']]]; // its document jails; why no-new-privileges is not here: compose.yml
    }

    private function remake(string $id): void
    {
        [, $info] = $this->fleet->docker('GET', '/info');
        $set = $this->fleet->state()['settings'];
        $this->drop($id);
        $this->fleet->ok($this->fleet->docker('POST', '/containers/create', $this->spec($id, $set, (int)(is_array($info) ? ($info['NCPU'] ?? 1) : 1)), ['name' => "talixio-$id"]), "create $id");
        $this->fleet->ok($this->fleet->docker('POST', "/containers/talixio-$id/start"), "start $id");
        if ($id === 'collabora') $this->domainOnCaddy($set['domain']);
    }

    /** On the services' network the domain is Caddy: Collabora reads and saves the files there (compose.yml, 1.102.4). */
    private function domainOnCaddy(string $dom): void
    {
        [$code, $c] = $this->fleet->docker('GET', '/containers/' . Fleet::CADDY . '/json');
        if ($code !== 200 || in_array($dom, $c['NetworkSettings']['Networks'][self::NETWORK]['Aliases'] ?? [], true)) return;
        $this->fleet->docker('POST', '/networks/' . self::NETWORK . '/disconnect', ['Container' => Fleet::CADDY]);
        $this->fleet->ok($this->fleet->docker('POST', '/networks/' . self::NETWORK . '/connect', ['Container' => Fleet::CADDY, 'EndpointConfig' => ['Aliases' => ['caddy', $dom]]]), 'Caddy on the services\' network');
    }

    private function drop(string $id): void
    {
        $this->fleet->docker('POST', "/containers/talixio-$id/stop", null, ['t' => 15], 40);
        $this->fleet->ok($this->fleet->docker('DELETE', "/containers/talixio-$id", null, ['force' => 'true']), "remove $id", [200, 204, 404]);
    }

    /** A slow disk takes minutes to start Collabora; a container that keeps stopping is not waited for. */
    private function answers(string $id, string $url, int $seconds = 300): bool
    {
        for ($end = time() + $seconds; time() < $end; sleep(3)) {
            if (Http::raw($url, [CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5])[0] === 200) return true;
            [$code, $c] = $this->fleet->docker('GET', "/containers/talixio-$id/json");
            if ($code !== 200 || (int)($c['RestartCount'] ?? 0) >= 3) return false;
        }
        return false;
    }

    // ---------- downloads ----------

    private function fetch(string $volume, string $url, string $sha, string $to, int $mb, callable $progress): void
    {
        $name = basename($to);
        $progress('service', 'Downloading {file}…', ['file' => $name]);
        $this->helper($volume, self::FETCH, [$url, $sha, $to], function (string $log) use ($progress, $name, $mb) {
            if (preg_match_all('/^size (\d+)$/m', $log, $m)) $progress('service', 'Downloading {file}: {done} of {total} MB', ['file' => $name, 'done' => (int)((int)end($m[1]) / 1048576), 'total' => $mb]);
        }, "$name: ");
    }

    /**
     * A fixed script in a container that sees one volume (/m) and nothing else of the server: no Docker, no data, no
     * capability, a read-only system. The arguments are this class's constants. Fails with the script's last line.
     */
    private function helper(string $volume, string $script, array $args, ?callable $onLog = null, string $what = ''): void
    {
        $f = $this->fleet; $c = self::HELPER;
        $f->docker('DELETE', "/containers/$c", null, ['force' => 'true']); // left by an interrupted try
        $f->ok($f->docker('POST', '/containers/create', ['Image' => Fleet::IMAGE . ':current', 'User' => '0', 'WorkingDir' => '/m', 'Entrypoint' => ['/usr/bin/tini', '--', 'sh', '-c', $script, 'sh', ...$args], 'Cmd' => [],
            'Labels' => ['talixio.managed' => '1'], 'HostConfig' => ['Mounts' => [['Type' => 'volume', 'Source' => $volume, 'Target' => '/m']], 'Memory' => 256 * 1048576,
                'ReadonlyRootfs' => true, 'CapDrop' => ['ALL'], 'SecurityOpt' => ['no-new-privileges'], 'PidsLimit' => 64, 'Privileged' => false]], ['name' => $c]), 'prepare the download');
        try {
            $f->ok($f->docker('POST', "/containers/$c/start"), 'start the download');
            $log = fn(int $n) => (string)Fleet::demux((string)(is_string($r = $f->docker('GET', "/containers/$c/logs", null, ['stdout' => 1, 'stderr' => 1, 'tail' => $n], 20)[1]) ? $r : ''));
            for ($end = time() + 3600; ; sleep(2)) {
                [, $i] = $f->docker('GET', "/containers/$c/json");
                if (($i['State']['Status'] ?? '') === 'exited') break;
                if (time() > $end) throw new \RuntimeException($what . 'the download took more than an hour');
                if ($onLog) $onLog($log(1));
            }
            if ((int)($i['State']['ExitCode'] ?? 1) !== 0) {
                $lines = array_values(array_filter(array_map('trim', explode("\n", $log(5))), fn($l) => $l !== '' && !str_starts_with($l, 'size ')));
                throw new \RuntimeException($what . ($lines ? implode(' ', $lines) : 'failed'));
            }
        } finally { $f->docker('DELETE', "/containers/$c", null, ['force' => 'true']); }
    }
}
