<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What a person can download of Talia: the Android app (TaliaApp) and the program for a Windows PC (TaliaPc). The files are
 * not in Talixio's image: this server takes them from the project's builds, at the press of the button (or beforehand,
 * by the worker, on a server of one person).
 */
final class TaliaGet
{
    public function __construct(private App $app) {}

    private function part(string $what): TaliaApp|TaliaPc
    {
        return match ($what) { 'app' => $this->app->taliaApp(), 'pc' => $this->app->taliaPc(), default => throw new \InvalidArgumentException('unknown download') };
    }

    /** What the page offers: the file served, or whether this server can take it now ('can'), or why not ('why'). */
    public function offer(string $what): array
    {
        $info = $this->part($what)->info();
        if ($info['available']) return $info;
        $can = $this->app->taliaApp()->buildUrl() !== '';
        return $info + ['can' => $can] + ($can ? [] : ['why' => I18n::t($this->app, 'This server does not fetch the Talia builds (TALIXIO_TALIA_BUILD is off, or the server was not installed with install.sh).')]);
    }

    /** Takes the file now, when it is not there yet. A failure is told in the person's language. */
    public function take(string $what): array
    {
        $offer = $this->offer($what);
        if ($offer['available']) return $offer;
        if (!$offer['can']) throw new \RuntimeException($offer['why']);
        $r = $this->part($what)->refresh(true);
        if (!$r['info']['available']) throw new \RuntimeException(I18n::t($this->app, 'The last try to fetch it failed: {why}', ['why' => (string)($r['error'] ?? $r['state'])]));
        return $r['info'];
    }

    /**
     * The worker's turn. On a server of several assistants each keeps its own copy (about 50 MB for the two): only what its
     * person downloaded once is kept up to date there.
     */
    public function follow(): void
    {
        foreach (['app', 'pc'] as $what) {
            $part = $this->part($what);
            if (!Updater::managed() || $part->info()['available']) $part->refresh();
        }
        $wake = $this->app->taliaWake();
        if (!Updater::managed() || $wake->info()['available']) $wake->refresh();
    }
}
