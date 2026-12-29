<?php
declare(strict_types=1);
namespace Talixio;

/**
 * What a « yes » said aloud may approve (1.118.0, Talia J1-3; PRD R158): every action waiting for approval falls in one
 * of three classes.
 *   A: approved by voice (it can be undone: a note, a task, a calendar entry without guests). Held a few seconds first,
 *      so « stop » can still cancel it (Approvals::HOLD).
 *   B: said by voice, then confirmed with a touch on the screen (it leaves the server: an email, a message, a web form,
 *      a publication, an invitation, a connector's action).
 *   C: never from Talia (code or commands run, installs, saved sign-ins, billing, money and declarations): the app only.
 * Settings → Voice can make an action stricter (« mail_send = C »), never looser: the stricter of the two wins.
 */
final class VoiceRules
{
    public const A = ['kb_save_note', 'kb_make_document', 'kb_move', 'kb_trash', 'memory_append', 'memory_replace', 'contact_save',
        'board_add', 'board_update', 'board_log_time', 'board_prioritize', 'schedule_task', 'schedule_job', 'cancel_task', 'cancel_job',
        'archive_job', 'continue_job', 'app_save', 'app_dashboard', 'agent_stop', 'agent_answer', 'mission_answer', 'routine_feedback', 'mind_observe', 'directive_rate',
        'spotify_control', 'spotify_play', 'spotify_save', 'calendar_add', 'pc_control', 'pc_open', 'gesture_prepare', 'team_mission_stop', 'team_session_open', 'team_session_stop'];
    public const C = ['money_spend_over', 'shell_run', 'shell_save', 'script_run', 'script_save', 'script_delete', 'connector_install_github', 'asset_install',
        'role_install', 'browser_save_login', 'usage_bill', 'skill_delete', 'skill_save', 'site_api_save', 'dolibarr_invoice_draft'];
    /** A connector's action whose name speaks of money or declarations: never by voice. */
    private const MONEY = '/pay|transfer|virement|iban|invoice|factur|declar|tax|urssaf|impot|impôt|bank|banque|refund|rembours/i';

    public function __construct(private App $app) {}

    /** The class of this action: 'A', 'B' or 'C'. */
    public function classOf(string $tool, array $args = []): string
    {
        $base = match (true) {
            in_array($tool, self::C, true), str_starts_with($tool, 'mcp_') && preg_match(self::MONEY, $tool) => 'C',
            $tool === 'calendar_add' && !empty($args['attendees']) => 'B', // guests get an invitation: it leaves the server
            $tool === 'team_session_open' && trim((string)($args['done'] ?? '')) !== '' => 'B', // led for a day by the assistant, as goal_follow
            $tool === 'pc_open' && ($args['what'] ?? '') === 'web' => 'B', // an address can carry words out: read before it is opened
            in_array($tool, self::A, true) => 'A',
            default => 'B',
        };
        $mine = self::parse($this->app->cfg->voiceClasses)[$tool] ?? 'A';
        return max($base, $mine); // 'A' < 'B' < 'C': the setting only makes it stricter
    }

    /** « mail_send = C; calendar_add = B » → ['mail_send' => 'C', 'calendar_add' => 'B']; anything else is ignored. */
    public static function parse(string $text): array
    {
        $out = [];
        foreach (preg_split('/[;\n,]+/', $text) as $part) {
            if (preg_match('/^\s*([a-z0-9_]+)\s*=\s*([abc])\s*$/i', $part, $m)) $out[strtolower($m[1])] = strtoupper($m[2]);
        }
        return $out;
    }
}
