<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What became of a meeting recorded in Talia's app (1.295.0): the phone sent the recording and asked for its summary; it reads
 * here whether the summary is ready, without going through the list of background jobs. Read only.
 */
final class TaliaMeeting
{
    private const STATES = ['queued' => 'working', 'running' => 'working', 'done' => 'done'];

    public function __construct(private App $app) {}

    /** state: none (no summary was asked for this file), working, done (with its text, Markdown), failed. */
    public function of(int $file): array
    {
        $job = $this->app->store->jobOnFile('meeting', $file);
        if (!$job) return ['state' => 'none', 'text' => ''];
        $state = self::STATES[$job['status']] ?? 'failed';
        // while it works, the job keeps its progress where its result goes; what it says of a failure is for the job's page
        return ['state' => $state, 'text' => $state === 'done' ? (string)$job['result'] : ''];
    }
}
