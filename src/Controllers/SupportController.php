<?php

declare(strict_types=1);

namespace Mailing\Controllers;

use Mailing\Core\Auth;
use Mailing\Core\Context;
use Mailing\Core\DB;
use Mailing\Services\Contacts;
use Mailing\Services\Notify;
use Mailing\Services\Support;

/**
 * The unified support inbox (/suport): tickets of every project the user can
 * see, whatever platform they came from. Projects are never trusted from the
 * request: a ticket is loaded only if its project is one of the user's.
 */
final class SupportController extends Controller
{
    /** Ids of the projects the user can see (null = all). */
    private function scope(): array
    {
        $ids = Auth::projectIds();
        if ($ids === null) {
            return ['1 = 1', []];
        }
        return $ids ? ['t.project_id IN (' . DB::in($ids) . ')', $ids] : ['0 = 1', []];
    }

    private function ticket(string $id): array
    {
        $t = Support::find((int) $id);
        if (!$t || !Auth::canSeeProject((int) $t['project_id'])) {
            abort(404, 'No s\'ha trobat el tiquet.');
        }
        return $t;
    }

    /** Projects the user can see, by id. */
    private function projects(): array
    {
        $out = [];
        foreach (Context::projects() as $p) {
            $out[(int) $p['id']] = $p;
        }
        return $out;
    }

    public function index(): never
    {
        [$scope, $args] = $this->scope();
        $f = ['vista' => (string) input('vista', 'pendents'), 'projecte' => int_input('projecte'), 'estat' => (string) input('estat', ''),
            'prioritat' => (string) input('prioritat', ''), 'q' => str_input('q', 120)];
        $where = [$scope];
        $p = $args;
        $views = ['pendents' => 'Pendents', 'meus' => 'Assignats a mi', 'sense' => 'Sense assignar', 'esperant' => 'Esperant resposta', 'tots' => 'Tots'];
        if (!isset($views[$f['vista']])) {
            $f['vista'] = 'pendents';
        }
        switch ($f['vista']) {
            case 'pendents':
                $where[] = "t.status IN ('open','in_progress')";
                break;
            case 'meus':
                $where[] = "t.assigned_user_id = ? AND t.status <> 'closed'";
                $p[] = (int) Auth::id();
                break;
            case 'sense':
                $where[] = "t.assigned_user_id IS NULL AND t.status IN ('open','in_progress')";
                break;
            case 'esperant':
                $where[] = "t.status = 'waiting'";
                break;
        }
        if ($f['projecte'] && Auth::canSeeProject($f['projecte'])) {
            $where[] = 't.project_id = ?';
            $p[] = $f['projecte'];
        }
        if (isset(Support::STATUSES[$f['estat']])) {
            $where[] = 't.status = ?';
            $p[] = $f['estat'];
        }
        if (isset(Support::PRIORITIES[$f['prioritat']])) {
            $where[] = 't.priority = ?';
            $p[] = $f['prioritat'];
        }
        if ($f['q'] !== '') {
            $ref = preg_match('/^s-?0*(\d+)$/i', $f['q'], $m) ? (int) $m[1] : 0;
            $where[] = '(t.id = ? OR t.subject LIKE ? OR t.requester_email LIKE ? OR t.requester_name LIKE ? OR t.external_user_id = ?)';
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            array_push($p, $ref, $like, $like, $like, $f['q']);
        }
        $w = implode(' AND ', $where);
        $page = $this->paginate('SELECT COUNT(*) FROM support_tickets t WHERE ' . $w,
            "SELECT t.*, u.name AS assignee, c.name AS connector,
                (SELECT body FROM support_messages m WHERE m.ticket_id = t.id AND m.internal = 0 ORDER BY m.id DESC LIMIT 1) AS last_body
             FROM support_tickets t LEFT JOIN users u ON u.id = t.assigned_user_id LEFT JOIN connectors c ON c.id = t.connector_id
             WHERE $w ORDER BY FIELD(t.priority, 'urgent', 'high', 'normal'), t.last_reply_at DESC", $p, 40);
        $counts = [];
        foreach (DB::all("SELECT t.project_id, COUNT(*) AS n, SUM(t.last_reply_by = 'requester' AND (t.agent_read_at IS NULL OR t.agent_read_at < t.last_reply_at)) AS unread
            FROM support_tickets t WHERE $scope AND t.status IN ('open','in_progress') GROUP BY t.project_id", $args) as $r) {
            $counts[(int) $r['project_id']] = ['n' => (int) $r['n'], 'unread' => (int) $r['unread']];
        }
        $this->view('support/index', ['title' => 'Suport', 'wide' => true, 'page' => $page, 'f' => $f, 'views' => $views,
            'projects' => $this->projects(), 'counts' => $counts,
            'connected' => (int) DB::value("SELECT COUNT(*) FROM connectors t WHERE $scope AND t.type = 'api' AND FIND_IN_SET('support', t.scopes)", $args)]);
    }

    public function show(string $id): never
    {
        $t = $this->ticket($id);
        if (Support::unreadByAgent($t)) {
            Support::markRead($t, 'agent');
        }
        $project = DB::one('SELECT * FROM projects WHERE id = ?', [$t['project_id']]);
        // Other tickets of the same person, in any project the user can see.
        [$scope, $args] = $this->scope();
        $others = DB::all("SELECT t.id, t.subject, t.status, t.created_at, p.name AS project FROM support_tickets t JOIN projects p ON p.id = t.project_id
            WHERE $scope AND t.requester_email = ? AND t.id <> ? ORDER BY t.id DESC LIMIT 10", array_merge($args, [$t['requester_email'], $t['id']]));
        $this->view('support/show', [
            'title' => Support::reference($t) . ' · ' . $t['subject'], 'wide' => true, 't' => $t, 'project' => $project,
            'messages' => Support::messages($t, true), 'settings' => Support::settings((int) $t['project_id']),
            'agents' => DB::all('SELECT id, name FROM users WHERE id IN (' . (($e = Notify::editors((int) $t['project_id'])) ? DB::in($e) : '0') . ') ORDER BY name', $e),
            'connector' => $t['connector_id'] ? DB::one('SELECT id, name, webhook_url FROM connectors WHERE id = ?', [$t['connector_id']]) : null,
            'context' => json_decode((string) $t['context'], true) ?: [], 'others' => $others,
            'publicUrl' => url('s/' . Support::publicToken($t)),
        ]);
    }

    public function reply(string $id): never
    {
        $t = $this->ticket($id);
        $internal = input('internal') === '1';
        $status = (string) input('status', '');
        try {
            Support::replyAgent($t, (array) Auth::user(), (string) input('body', ''), $internal, $status !== '' ? $status : null, Support::uploads($_FILES['files'] ?? null));
        } catch (\InvalidArgumentException $e) {
            $this->fail($e->getMessage(), '/suport/' . $t['id']);
        }
        $this->done($internal ? 'Nota interna afegida.' : 'Resposta enviada.', '/suport/' . $t['id']);
    }

    public function update(string $id): never
    {
        $t = $this->ticket($id);
        $set = [];
        foreach (['status', 'priority', 'category'] as $k) {
            if (input($k) !== null) {
                $set[$k] = (string) input($k);
            }
        }
        if (input('assigned_user_id') !== null) {
            $set['assigned_user_id'] = input('assigned_user_id') === 'me' ? (int) Auth::id() : int_input('assigned_user_id');
        }
        Support::update($t, $set);
        if (input('unread') === '1') {
            DB::update('support_tickets', ['agent_read_at' => null], 'id = ?', [$t['id']]);
            $this->done('Marcat com a no llegit.', '/suport');
        }
        $this->done('Tiquet actualitzat.', '/suport/' . $t['id']);
    }

    public function attachment(string $id, string $file): never
    {
        $f = Support::attachment($this->ticket($id), $file, true);
        if (!$f) {
            abort(404, 'No s\'ha trobat l\'adjunt.');
        }
        Support::sendFile($f, true);
    }

    /** A ticket opened by the team (a call, an email received elsewhere…). */
    public function create(): never
    {
        $this->view('support/create', ['title' => 'Tiquet nou', 'projects' => $this->projects(), 'current' => (int) (Context::project()['id'] ?? 0)]);
    }

    public function store(): never
    {
        $pid = int_input('project_id');
        $project = $pid && Auth::canSeeProject($pid) ? DB::one('SELECT * FROM projects WHERE id = ?', [$pid]) : null;
        if (!$project) {
            $this->fail('Tria el projecte (la plataforma) del tiquet.');
        }
        try {
            $t = Support::create($project, null, ['email' => input('email'), 'name' => input('name'), 'subject' => input('subject'), 'message' => input('message'),
                'language' => input('language'), 'category' => input('category'), 'priority' => input('priority')], Support::uploads($_FILES['files'] ?? null), 'manual');
        } catch (\InvalidArgumentException $e) {
            $this->fail($e->getMessage());
        }
        $this->done('Tiquet ' . Support::reference($t) . ' creat.', '/suport/' . $t['id']);
    }

    public function settings(): never
    {
        $pid = $this->pid();
        $this->view('support/settings', ['title' => 'Configuració del suport', 'project' => $this->project(), 's' => Support::settings($pid),
            'senders' => DB::all('SELECT id, email, name FROM senders WHERE project_id = ? ORDER BY email', [$pid]),
            'connectors' => DB::all("SELECT * FROM connectors WHERE project_id = ? AND type = 'api' ORDER BY name", [$pid])]);
    }

    public function saveSettings(): never
    {
        $pid = $this->pid();
        $cats = [];
        foreach (preg_split('/\R/', (string) input('categories', '')) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            [$k, $v] = str_contains($line, '=') ? array_map('trim', explode('=', $line, 2)) : [Contacts::fieldKey($line), $line];
            $k = Contacts::fieldKey($k);
            if ($k !== '' && $v !== '') {
                $cats[$k] = mb_substr($v, 0, 60);
            }
        }
        $sender = int_input('sender_id');
        if ($sender && !DB::value('SELECT id FROM senders WHERE id = ? AND project_id = ?', [$sender, $pid])) {
            $sender = 0;
        }
        $emails = array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) input('notify_emails', '')) ?: []));
        foreach ($emails as $em) {
            if (!valid_email($em)) {
                $this->fail('«' . $em . '» no és un correu vàlid.', '/suport/configuracio');
            }
        }
        Support::saveSettings($pid, ['categories' => $cats ?: Support::DEFAULT_CATEGORIES, 'sender_id' => $sender ?: null,
            'email_replies' => input('email_replies') === '1', 'ack' => input('ack') === '1', 'notify_emails' => implode(', ', $emails),
            'signature' => mb_substr(trim((string) input('signature', '')), 0, 500), 'auto_close_days' => max(0, min(90, int_input('auto_close_days', 7)))]);
        $this->done('Configuració del suport desada.', '/suport/configuracio');
    }
}
