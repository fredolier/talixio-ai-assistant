<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The Projects conversation speaks first (1.285.0, docs/design/projects.md): when a mission asks something, ends or gets
 * stuck, it says so there, so that « what do you advise? » can follow at once. No model is called, and what an agent wrote
 * is not repeated: only the title, where it stands and the link, since the conversation is read by the assistant after.
 *
 * The page's conversation tells everything; the conversation of a project tells what belongs to it.
 *
 * One message at a time: as long as the person has said nothing, the next news goes into the same message, brought up to date.
 */
final class MissionNews
{
    public const EVERY = 30;
    public const CHANNEL = 'mission';
    private const KEY = 'missions.told';
    /** The states that are news, in the order they are said. */
    private const SAID = ['wait', 'bad', 'read'];
    private const LINES = 8;
    /** A message of the person not answered yet: the news waits, so as not to come between the two. */
    private const ANSWERING = 600;
    /** A job started from this conversation tells its own failure there: it is given this long to do it. */
    private const OWN_REPORT = 180;

    public function __construct(private App $app) {}

    /** @return int how many messages were added */
    public function tick(?int $now = null): int
    {
        $now ??= time(); $spaces = $this->app->spaces();
        $list = array_column($this->app->missions()->all($now), null, 'id');
        $said = (int)$this->tell((int)$spaces->projects()['id'], self::KEY, $list, $now);
        foreach ($spaces->rooms() as $id => $name) $said += (int)$this->tell($id, self::KEY . ".$id", array_filter($list, fn($m) => mb_strtolower($m['project']) === mb_strtolower($name)), $now);
        return $said;
    }

    /** Tells one conversation what moved among these missions. $key: where what it was told is kept. */
    private function tell(int $space, string $key, array $list, int $now): bool
    {
        $st = $this->app->store;
        $last = $st->q('SELECT id, role, channel, ts, meta FROM messages WHERE space = ? ORDER BY id DESC LIMIT 1', [$space])->fetch() ?: null;
        if ($last && $last['role'] === 'user' && (int)$last['ts'] > $now - self::ANSWERING) return false;
        $was = json_decode($st->get($key, ''), true); $is = []; $new = [];
        foreach ($list as $id => $m) {
            $is[$id] = $m['state'];
            if (!is_array($was) || ($was[$id] ?? '') === $m['state'] || !in_array($m['state'], self::SAID, true) || !$this->mayTell($m, $space)) continue;
            $own = $this->own($m, $space, $now);
            if ($own === null) $is[$id] = $was[$id] ?? 'work'; // asked again at the next turn
            elseif (!$own) $new[] = $id;
        }
        if ($is !== $was) $st->set($key, json_encode((object)$is, JSON_UNESCAPED_UNICODE));
        if (!$new) return false;
        $joins = $last && $last['role'] === 'assistant' && $last['channel'] === self::CHANNEL;
        $before = $joins ? array_map('strval', (array)(json_decode($st->realArgs((string)$last['meta']), true)['missions'] ?? [])) : [];
        $ids = array_values(array_filter(array_unique([...$new, ...$before]), fn($id) => in_array($list[$id]['state'] ?? '', self::SAID, true) && $this->mayTell($list[$id], $space)));
        $st->addMessage('assistant', self::CHANNEL, $this->text(array_map(fn($id) => $list[$id], $ids)), ['missions' => $ids] + ($joins ? ['replaces' => [(int)$last['id']]] : []), [], $space);
        if ($joins) $st->deleteMessages([(int)$last['id']]); // after: the new one must not take its id, the page would skip it
        return true;
    }

    /** Never the title of a mission more confidential than this conversation: it is read by this conversation's model. */
    private function mayTell(array $m, int $space): bool
    {
        $p = $this->app->privacy();
        return Privacy::rank($p->spaceLevel((int)$m['space'])) <= Privacy::rank($p->spaceLevel($space));
    }

    /** Whether the mission tells its end here by itself (started from this conversation); null: not known yet. */
    private function own(array $m, int $space, int $now): ?bool
    {
        if ((int)$m['space'] !== $space || !in_array($m['kind'], ['job', 'roles'], true)) return false;
        if ($m['state'] === 'read') return true;
        $head = ($m['kind'] === 'job' ? '[Background job #' : '[Directive #') . $m['key'] . ' %';
        if ($this->app->store->q("SELECT 1 FROM messages WHERE space = ? AND channel = 'job' AND role = 'user' AND content LIKE ? LIMIT 1", [$space, $head])->fetchColumn()) return true;
        return $m['at'] > $now - self::OWN_REPORT ? null : false;
    }

    private function text(array $list): string
    {
        usort($list, fn($a, $b) => [array_search($a['state'], self::SAID, true), -$a['at']] <=> [array_search($b['state'], self::SAID, true), -$b['at']]);
        $lines = array_map(fn($m) => $this->line($m), array_slice($list, 0, self::LINES));
        if (count($list) === 1) return $lines[0];
        $rest = count($list) - self::LINES;
        if ($rest > 0) $lines[] = $this->t($rest === 1 ? 'and 1 other, in the list' : 'and {n} others, in the list', ['n' => $rest]);
        return $this->t('News of your missions:') . "\n\n- " . implode("\n- ", $lines);
    }

    private function line(array $m): string
    {
        $plain = fn(string $s) => trim(str_replace(['[', ']', "\n"], ' ', $s));
        $doc = $m['state'] === 'read' ? (array_values(array_filter($m['documents'], fn($d) => isset($d['id'])))[0] ?? null) : null;
        return $this->t(match (true) {
            $m['asks'] === 'permission' => '{mission} asks for your permission.',
            $m['state'] === 'wait' => '{mission} asks you a question.',
            $m['state'] === 'bad' => '{mission} is stuck.',
            default => '{mission} is finished, for you to read.',
        }, ['mission' => '[' . ($plain($m['title']) ?: $m['id']) . '](#projects/m/' . rawurlencode($m['id']) . ')' . ($m['project'] !== '' ? ' (' . $plain($m['project']) . ')' : '')])
            . ($doc ? ' [' . $plain($doc['name']) . "](/files/{$doc['id']})" : '');
    }

    private function t(string $text, array $values = []): string { return I18n::t($this->app, $text, $values); }
}
