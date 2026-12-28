<?php
declare(strict_types=1);
namespace Talixio;

/**
 * How fast this server is, measured on its own data: the machine, then what the assistant does at each message or page,
 * and how long its last answers took to begin. Calls no paid model. Run once by the worker after each update, and from
 * Settings → Measure the speed; the last runs are kept, so that a version can be compared with the one before.
 */
final class SpeedCheck
{
    /** What each measure is called, and from how many milliseconds it is slow, then too slow. */
    private const MEASURES = [
        'disk' => ['One write to the disk', 20, 60],
        'processor' => ['A fixed calculation', 150, 400],
        'answer' => ['First word of an answer', 4000, 10000],
        'heard' => ['Understanding a sentence said to Talia', 1500, 4000],
        'queue' => ['Longest wait behind other work, before an answer', 1000, 5000],
        'words' => ['Search in the memory, by words', 200, 1000],
        'vectors' => ['Search in the memory, by meaning', 300, 1500],
        'model' => ['The model of the search by meaning', 700, 4000],
        'folders' => ['The library\'s folders', 200, 1000],
        'today' => ['The Today page', 300, 1500],
        'agents' => ['The board of the coding agents', 200, 1000],
        'masking' => ['Masked documents counted', 200, 1000],
    ];
    private const KEPT = 10, ANSWERS = 50;

    public function __construct(private App $app) {}

    /**
     * How long one turn took, in seconds, in the web app or Talia: « answers » to its first word, « heard » to write down what was
     * said, « queue » behind other work. The last ones of each are kept (no text, no subject).
     */
    public static function took(Store $store, string $what, ?float $seconds): void
    {
        if ($seconds === null) return;
        $store->set("speed.$what", (string)json_encode(array_slice([...self::json($store, "speed.$what"), [time(), (int)round($seconds * 1000)]], -self::ANSWERS)));
    }

    /** The times kept since this version was installed, the shortest first. @return int[] */
    private function since(string $what): array
    {
        $since = (int)$this->app->store->get('speed.version_at', '0');
        $all = array_column(array_filter(self::json($this->app->store, "speed.$what"), fn($r) => $r[0] >= $since), 1);
        sort($all);
        return $all;
    }

    /** Measures everything, keeps the figures, and returns them (last()). */
    public function run(): array
    {
        $a = $this->app;
        $ms = [
            'disk' => $this->disk(),
            'processor' => self::time(function () { for ($i = 0, $x = 0; $i < 3_000_000; $i++) $x ^= $i; }, 1),
            'words' => self::time(fn() => Privacy::forPerson(fn() => $a->recall()->search('facture projet réunion rendez-vous document', 8, PHP_INT_MAX, null, null, 0, false))),
            'folders' => self::time(fn() => $a->library()->tree()),
            'today' => self::time(fn() => (new HomePage($a))->data()),
            'agents' => self::time(fn() => $a->agentHub()->board()),
        ];
        if ($a->embeddings->enabled()) {
            $size = strlen((string)$a->store->q('SELECT vec FROM embeddings WHERE model = ? LIMIT 1', [$a->embeddings->model()])->fetchColumn());
            if ($size) { $q = Embeddings::pack(array_map(fn($i) => sin($i * 1.7), range(1, intdiv($size, 4)))); $ms['vectors'] = self::time(fn() => $a->recall()->similarities($q)); }
            if ($a->embeddings->loads()) try { $ms['model'] = self::time(fn() => $a->embeddings->embed(['Rendez-vous chez le dentiste mardi'], 'query', 30)); } catch (\Throwable) {} // off or not installed: the checks say so
        }
        if ($a->pii()->enabled()) $ms['masking'] = self::time(fn() => $a->pii()->progress());
        $answers = $this->since('answers'); $heard = $this->since('heard'); $queue = $this->since('queue');
        if ($answers) $ms['answer'] = $answers[intdiv(count($answers), 2)];
        if ($heard) $ms['heard'] = $heard[intdiv(count($heard), 2)];
        if ($queue) $ms['queue'] = end($queue); // most wait for nothing: the longest is the one that was felt
        $run = ['ts' => time(), 'version' => Version::get()['number'], 'ms' => array_map(fn($v) => round($v, 1), $ms), 'answers' => count($answers),
            'mb' => intdiv((int)@filesize($a->store->path), 1 << 20), 'preparing' => $a->store->missingIndexes() !== []];
        $a->store->set('speed.runs', (string)json_encode(array_slice([...self::json($a->store, 'speed.runs'), $run], -self::KEPT)));
        return $this->last();
    }

    /** The last figures, beside those of the version before (or of the run before): null when nothing was measured yet. */
    public function last(): ?array
    {
        $runs = self::json($this->app->store, 'speed.runs');
        if (!$runs) return null;
        $now = array_pop($runs);
        $before = array_values(array_filter($runs, fn($r) => $r['version'] !== $now['version']));
        $before = $before ? end($before) : (end($runs) ?: null);
        $rows = [];
        foreach (self::MEASURES as $k => [$label, $slow, $bad]) {
            if (!isset($now['ms'][$k])) continue;
            $v = $now['ms'][$k];
            $rows[] = ['key' => $k, 'label' => I18n::t($this->app, $label), 'ms' => $v, 'before' => $before['ms'][$k] ?? null, 'state' => $v >= $bad ? 'bad' : ($v >= $slow ? 'slow' : 'ok')];
        }
        return ['ts' => $now['ts'], 'version' => $now['version'], 'mb' => $now['mb'], 'answers' => $now['answers'], 'preparing' => $now['preparing'],
            'before' => $before ? ['ts' => $before['ts'], 'version' => $before['version']] : null, 'rows' => $rows];
    }

    /** Once per version, when the worker has been up for a while: the start's own work must not weigh on the figures. */
    public function due(): bool
    {
        $s = $this->app->store; $v = Version::get()['number'];
        if ($s->get('speed.version') === $v) return false;
        $s->set('speed.version', $v); $s->set('speed.version_at', (string)time());
        return true;
    }

    /** The middle of a few turns, in milliseconds. */
    private static function time(callable $fn, int $turns = 3): float
    {
        $all = [];
        for ($i = 0; $i < $turns; $i++) { $t = hrtime(true); $fn(); $all[] = (hrtime(true) - $t) / 1e6; }
        sort($all);
        return $all[intdiv($turns, 2)];
    }

    /** One small write that waits until the disk has it. */
    private function disk(): float
    {
        $f = $this->app->cfg->dataDir . '/.speed-' . bin2hex(random_bytes(4));
        $h = fopen($f, 'w');
        if ($h === false) throw new \RuntimeException('the data folder cannot be written');
        try { return self::time(function () use ($h) { fwrite($h, str_repeat('x', 4096)); fsync($h); }, 9); } finally { fclose($h); @unlink($f); }
    }

    private static function json(Store $s, string $key): array
    {
        $v = json_decode($s->get($key, '[]'), true);
        return is_array($v) ? $v : [];
    }
}
