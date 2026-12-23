<?php
declare(strict_types=1);
namespace Talixio;

/**
 * 1.203.0: « Check Talia »: what a spoken turn goes through on this server, read without calling any model: the version,
 * the transcriber, the model that answers aloud, whether the space's level lets that model answer at all, how the model
 * starts, the budget, the voice. Each row says what to change when it is the cause of a silence or a long wait.
 */
final class TaliaCheck
{
    public function __construct(private App $app) {}

    /** @return list<array{key:string,label:string,value:string,state:string,hint:string}> state: ok | warn | bad */
    public function rows(int $space, bool $quick): array
    {
        $a = $this->app;
        if ($space && $a->spaces()->get($space)) $a->setSpace($space);
        $t = fn(string $s, array $v = []) => I18n::t($a, $s, $v);
        $row = fn(string $key, string $label, string $value, string $state = 'ok', string $hint = '') => compact('key', 'label', 'value', 'state', 'hint');
        $rows = [];
        $rows[] = $row('version', $t('Version'), trim((string)@file_get_contents(dirname(__DIR__, 2) . '/VERSION')));

        $tr = $a->transcriber();
        $rows[] = $tr->enabled()
            ? $row('transcription', $t('Transcription'), $tr->label($a->cfg))
            : $row('transcription', $t('Transcription'), $t('Not turned on'), 'bad', $t('Nothing you say can be understood. Turn it on in Settings → Voice.'));

        [$cfg, $tier] = $a->tierFor($quick ? 'fast' : 'standard');
        $model = self::providerName($cfg) . ($tier->model !== '' ? ' · ' . $tier->model : '');
        $rows[] = $row('model', $quick ? $t('Model for quick answers') : $t('Model for spoken answers'), $model);

        $p = $a->privacy();
        $level = $p->spaceLevel($a->space);
        $why = $p->modelBlocked($level, $cfg);
        $rows[] = $why === null
            ? $row('level', $t('Level of this space'), $t(ucfirst($level)))
            : $row('level', $t('Level of this space'), $t(ucfirst($level)), 'bad', match ($why) {
                'sovereign-only' => $t('Only European services are allowed, and this model is not one: spoken answers are refused.'),
                default => $t('This model may not read what is said at this level: spoken answers are refused. Talk to Talia from a space at a lower level, or pick a model allowed at this level.'),
            });

        $rows[] = match ($cfg->provider) {
            'claude-code' => $row('start', $t('Start of an answer'), $t('A Claude Code program per answer'), 'warn',
                $t('Count a few seconds before the first word. Quick answers, or a model reached by its API, start sooner.')),
            'echo' => $row('start', $t('Start of an answer'), $t('Test model'), 'warn', $t('It repeats what you say: no real answer.')),
            default => $row('start', $t('Start of an answer'), $t('Through the service\'s API')),
        };

        $b = $a->budget()->status();
        $rows[] = $row('budget', $t('Budget'), $t(match ($b['state']) { 'blocked' => 'Used up', 'low' => 'Almost used up', default => 'Available' }),
            match ($b['state']) { 'blocked' => 'bad', 'low' => 'warn', default => 'ok' },
            $b['state'] === 'blocked' ? $t('Paid models stop answering until the budget allows again (Settings → Model and budget).') : '');

        $voice = $a->taliaVoice();
        $n = count($voice->voices());
        $rows[] = $voice->piper() === ''
            ? $row('voice', $t('Voice'), $t('This phone\'s voice'), 'ok', $t('No Piper on this server: the phone reads the answers.'))
            : $row('voice', $t('Voice'), $t('Piper, {n} voice(s)', ['n' => $n]), $n ? 'ok' : 'warn', $n ? '' : $t('Piper has no voice yet: talixio talia-voice fetch fr_FR-siwis-medium'));
        return $rows;
    }

    public static function providerName(Config $c): string
    {
        return match ($c->provider) {
            'anthropic' => 'Anthropic',
            'claude-code' => 'Claude Code (Max)',
            'openai' => 'OpenAI',
            'gemini' => 'Gemini',
            'sovereign' => Sovereign::info($c->sovereign)['name'] ?? $c->sovereign,
            'echo' => 'echo',
            default => $c->provider,
        };
    }
}
