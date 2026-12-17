<?php
declare(strict_types=1);
namespace Talixio;

/** Every transcriber set up was busy (1.130.1): what to tell the user, in their words, not the service's JSON. */
final class TranscriptionBusy extends \RuntimeException
{
    public function __construct(public readonly string $service, public readonly bool $anonymous, public readonly string $detail)
    {
        parent::__construct("$service transcription busy: " . mb_substr($detail, 0, 200));
    }

    /** The sentence for the screen (Talia says it too). */
    public function say(App $app): string
    {
        return I18n::t($app, '{service} is busy (too many requests): the transcription did not go through. Try again in a minute.', ['service' => $this->service])
            . ($this->anonymous ? ' ' . I18n::t($app, 'It is used without a key, with low limits: add its key in Settings → AI accounts, or a second transcriber (Mistral, Gemini, whisper.cpp) to take over.')
                : ' ' . I18n::t($app, 'A second transcriber (Mistral, Gemini, whisper.cpp) set up in Settings would take over.'));
    }
}
