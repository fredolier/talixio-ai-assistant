<?php
declare(strict_types=1);
namespace Talixio;

/**
 * « Lance-moi une session Claude Code sur tel projet », « quelles sessions sont ouvertes ? », « arrête la session export »
 * (1.271.0): the three asks about my agent team's open sessions, read without a model. Whatever is left over and not
 * understood makes it null: the message then goes to the model, which has the same three tools and asks before it acts.
 */
final class CodeSessionAsk
{
    public const ASIDE = "(?:(?:talia|tiens|dis|ok|okay|bon|alors|allez|euh|s'il te plaît|stp|please|hey)[\\s,]+)*";
    public const POLITE = "(?:(?:est-ce que\\s+)?(?:tu peux|tu pourrais|peux-tu|pourrais-tu|je veux que tu|j'aimerais que tu|can you|could you)\\s+(?:me\\s+)?)?";
    private const OPEN = '(?:lance[sr]?|relance[sr]?|ouvre[sz]?|ouvrir|rouvre|démarre[sr]?|crée[sr]?|start|open|launch)';
    private const CLOSE = '(?:arr[êe]te[sr]?|stoppe[sr]?|ferme[sr]?|coupe[sr]?|termine[sr]?|stop|close|end)';
    private const TEAM = "(?:(?:la|ma|mon|the|my)\\s+)?(?:flotte|fleet|équipe(?: d'agents)?|agent team)";
    /** What may be said of the session, and changes nothing: all of these are Claude Code sessions, on the team, reached from afar. */
    private const KIND = '(?:\s+(?:(?:de\s+)?(?:claude(?:[ -]?code)?|code)|en remote|remote|à distance|distante?|(?:à|avec|with)\s+(?:un|an)\s+agent(?:\s+claude(?:[ -]?code)?)?|(?:via|par|avec|dans|de|through|with|on)\s+' . self::TEAM . '))*';
    /** Where a project's or a session's name stops, in a sentence. */
    private const THEN = '(?=$|[,;:]|\s+(?:sur|avec|depuis|à partir|nommée?|appelée?|qui|pour|afin|et|en|via|from|on|named|called|to|and|with)\b)';
    private const NAME = '[«"]?\s*([\p{L}\p{N}][\p{L}\p{N}._-]*(?:\s+[\p{L}\p{N}._-]+){0,3}?)\s*[»"]?';
    private const NAMED = "(?:nommée?|appelée?|qui s'appelle|sous le nom(?: de)?|avec le nom|named|called)";
    private const ANOTHER = '(?:autre|nouvelle|deuxième|seconde|troisième|another|new|second)';

    public static function plain(string $text): string
    {
        return trim((string)preg_replace(['/\s+/u', '/[\s?.!]+$/u'], [' ', ''], str_replace('’', "'", $text)));
    }

    /**
     * What to open: the project as said, and what the sentence adds.
     * @return array{project:string, name:string, branch:string, task:string, another:bool}|null
     */
    public static function open(string $text): ?array
    {
        $head = '/^' . self::ASIDE . self::POLITE . self::OPEN . "(?:[- ](?:moi|nous|me))?\\s+(?:(?:une|la|ma|an?|the|my)\\s+)?(" . self::ANOTHER . '\s+)?session' . self::KIND
            . '(?:\s+' . self::NAMED . '\s+' . self::NAME . '(?=\s+(?:sur|pour|dans|on|for|in)\b))?'
            . "\\s*,?\\s+(?:sur|pour|dans|de|du|on|for|in)\\s+(?:(?:le|la|mon|ma|notre|the|my)\\s+|l')?(?:(?:projet|dépôt|repo|repository|project)\\s+)?" . self::NAME . self::THEN . '/iu';
        $t = self::plain($text);
        if (preg_match('/\bgemini\b/iu', $t) || !preg_match($head, $t, $m)) return null; // Gemini's are given another way: the model has the tool
        $rest = mb_substr($t, mb_strlen($m[0]));
        $take = function (string $pattern) use (&$rest): string {
            if (!preg_match($pattern, $rest, $x)) return '';
            $rest = str_replace($x[0], '', $rest);
            return trim($x[1]);
        };
        $branch = $take('/(?:\s+(?:sur|depuis|à partir de|avec|from|on))?\s+(?:(?:la|une|the)\s+)?(?:branche|branch)\s+([A-Za-z0-9][A-Za-z0-9._\/-]{0,99})/iu');
        $name = trim($m[2]) !== '' ? trim($m[2]) : $take('/\s+' . self::NAMED . '\s+' . self::NAME . self::THEN . '/iu');
        // « … et mets-la-moi en remote pour que je puisse y accéder »: every one of them is
        $rest = (string)preg_replace(['/,?\s*(?:et|and)?\s*(?:mets|met|passe|put)[^,;:]*\b(?:remote|distance|appli\w*|app)\b/iu', '/,?\s*pour que je puisse[^,;:]*/iu', '/\s+(?:en remote|à distance|(?:via|par|avec|through|with)\s+' . self::TEAM . ")/iu",
            "/,?\\s*(?:s'il te plaît|stp|please)/iu"], '', $rest);
        $rest = trim($rest, " \t,;");
        $task = '';
        if ($rest !== '' && !preg_match('/^(?:(?:pour|afin de|to)\s+|:\s*)(.+)$/isu', $rest, $x)) return null;
        if ($rest !== '') $task = trim($x[1]);
        return ['project' => trim($m[3]), 'name' => $name, 'branch' => $branch, 'task' => $task, 'another' => trim($m[1]) !== ''];
    }

    /** « quelles sessions sont ouvertes ? », « liste mes sessions Claude ». */
    public static function list(string $text): bool
    {
        return (bool)preg_match('/^' . self::ASIDE . "(?:quelles?(?: sont)?|liste(?:-moi)?|montre(?:-moi)?|donne(?:-moi)?|which|what|list|show(?: me)?)\\s+(?:(?:les|mes|the|my)\\s+)?sessions"
            . '(?:\s+(?:(?:de\s+)?(?:claude(?:[ -]?code)?|code)|de la flotte|of the fleet|(?:sont |are )?(?:ouvertes?|en cours|actives?|open|running)|tournent))+$/iu', self::plain($text));
    }

    /** « arrête la session export de demo » → « export de demo »; '' when it names none; null for anything else. */
    public static function stop(string $text): ?string
    {
        $t = self::plain($text);
        if (!preg_match('/^' . self::ASIDE . self::POLITE . self::CLOSE . '\s+(?:(?:la|ma|the|my)\s+)?session' . self::KIND . "(?:\\s+(?:(?:sur|de|du|on|for|named|called|nommée?|appelée?)\\s+)?(?:(?:le|la|the)\\s+)?(?:(?:projet|dépôt|repo|project)\\s+)?" . self::NAME . '(?:\s+session)?)?$/iu', $t, $m)) return null;
        return trim($m[1] ?? '');
    }
}
