<?php
declare(strict_types=1);
namespace Talixio;

/**
 * A dashboard composed on request (1.238.0): an app of the Apps menu whose code is not written by a model but made here,
 * from a title and the names of blocks (Figures). So it is right at the first try, and it needs no approval: its code is
 * ours, its sources are a closed list of read-only figures, and its frame has no network.
 */
final class Dashboard
{
    public const MAX = 10; // Apps takes ten sources at most

    private const WIDE = ['invoices', 'tasks', 'late_invoices', 'machines']; // four figures side by side, and the tables

    private const SCRIPT = <<<'JS'
        // Made by Talixio: each block is one source of figures, read again every minute.
        const draw = {
          stats: (box, b) => talixio.stats(box, b.items),
          list: (box, b) => talixio.list(box, b.items, { empty: b.empty }),
          table: (box, b) => b.rows.length ? talixio.table(box, b.rows.map(r => Object.fromEntries(b.columns.map((c, i) => [c, r[i]]))), b.columns) : talixio.message(box, b.empty),
          bar: (box, b) => talixio.chart(box, { type: 'bar', labels: b.labels, series: b.series }),
          line: (box, b) => talixio.chart(box, { type: 'area', zero: true, labels: b.labels, series: b.series }),
        };
        const last = {};
        const show = async sec => {
          const name = sec.dataset.block, box = sec.querySelector('.body');
          try {
            const b = await talixio.data(name), sig = JSON.stringify(b);
            if (last[name] === sig) return;
            last[name] = sig;
            sec.querySelector('h2').replaceChildren(b.title, ...(b.note ? [talixio.badge(b.note, b.tone)] : []));
            draw[b.kind](box, b);
          } catch (e) { last[name] = ''; talixio.message(box, e.message, true); }
        };
        const all = () => Promise.all($$('[data-block]').map(show));
        await all();
        setInterval(all, 60000);
        JS;

    public function __construct(private App $app) {}

    /** The names of the blocks as asked for, each once; an unknown one is said with the list. */
    public static function blocks(array $names): array
    {
        $names = array_values(array_unique(array_map(fn($n) => is_string($n) ? strtolower(trim($n)) : '', $names)));
        $bad = array_diff($names, array_keys(Figures::ALL));
        if ($bad) throw new \InvalidArgumentException('no block named ' . implode(', ', $bad) . '. Blocks: ' . implode(', ', array_keys(Figures::ALL)));
        if (!$names || count($names) > self::MAX) throw new \InvalidArgumentException('blocks: 1 to ' . self::MAX);
        return $names;
    }

    /** Makes a dashboard, or changes one ($id): never another kind of app. */
    public function save(string $title, array $names, string $by = 'assistant', ?int $id = null): array
    {
        $names = self::blocks($names);
        if ($id !== null && !self::is($this->app->apps()->get($id) ?? throw new \InvalidArgumentException("no app #$id")))
            throw new \InvalidArgumentException("app #$id is not a dashboard made of blocks: change it with app_save");
        $html = '<h1>' . htmlspecialchars(trim($title)) . '</h1><div class="grid" style="grid-auto-flow:dense">' . implode('', array_map(function ($n) {
            $wide = in_array($n, self::WIDE, true) ? ' style="grid-column:1/-1"' : '';
            return "<section class=\"card\" data-block=\"$n\"$wide><h2>" . htmlspecialchars(I18n::t($this->app, Figures::ALL[$n][0])) . '</h2><div class="body"></div></section>';
        }, $names)) . '</div>';
        $a = ['name' => $title, 'icon' => '📊', 'description' => implode(', ', array_map(fn($n) => I18n::t($this->app, Figures::ALL[$n][0]), $names)), 'html' => $html, 'script' => self::SCRIPT,
            'sources' => array_map(fn($n) => ['name' => $n, 'type' => 'figures', 'what' => $n], $names)];
        $app = $this->app->apps()->save($a, $by, $id);
        $this->app->apps()->approve((int)$app['id']);
        return $this->app->apps()->get((int)$app['id']);
    }

    /** Whether this app is a dashboard as made here, its code untouched. */
    public static function is(array $app): bool
    {
        return $app['script'] === self::SCRIPT && !array_filter($app['sources'], fn($s) => $s['type'] !== 'figures');
    }
}
