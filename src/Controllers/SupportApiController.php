<?php

declare(strict_types=1);

namespace Mailing\Controllers;

use Mailing\Core\DB;
use Mailing\Services\Support;

/**
 * Support API for the connected platforms (/api/v1/support/…): the key of an
 * API connection with the "support" scope. A ticket is always looked up inside
 * the key's project. Public guide: docs/integration-support.md.
 */
final class SupportApiController
{
    private function body(): array
    {
        if (str_starts_with((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')) {
            $d = $_POST;
            if (isset($d['context']) && is_string($d['context'])) {
                $d['context'] = json_decode($d['context'], true) ?: [];
            }
            return $d;
        }
        $d = json_decode((string) file_get_contents('php://input'), true);
        return is_array($d) ? $d : $_POST;
    }

    private function fail(string $error, string $message, int $code = 422): never
    {
        json_response(['ok' => false, 'error' => $error, 'message' => $message], $code);
    }

    /** Files from multipart (attachments[]) or JSON (attachments: [{name, content_base64}]). */
    private function files(array $body): array
    {
        try {
            $files = Support::uploads($_FILES['attachments'] ?? null);
        } catch (\InvalidArgumentException $e) {
            $this->fail('invalid_attachment', $e->getMessage());
        }
        foreach ((array) ($body['attachments'] ?? []) as $a) {
            if (!is_array($a) || !isset($a['content_base64'])) {
                $this->fail('invalid_attachment', 'Cada adjunt JSON necessita «name» i «content_base64».');
            }
            $bin = base64_decode((string) $a['content_base64'], true);
            if ($bin === false) {
                $this->fail('invalid_attachment', 'L\'adjunt «' . ($a['name'] ?? '') . '» no és base64 vàlid.');
            }
            $files[] = ['name' => (string) ($a['name'] ?? 'fitxer'), 'content' => $bin];
        }
        return $files;
    }

    private function project(array $c): array
    {
        return DB::one('SELECT * FROM projects WHERE id = ?', [$c['project_id']]) ?? $this->fail('not_found', 'Projecte no trobat.', 404);
    }

    /** A ticket of the key's project; with ?email= or ?external_user_id=, it must also be that person's. */
    private function ticket(array $c, string $id): array
    {
        $t = Support::byUuid((int) $c['project_id'], $id);
        $email = normalize_email((string) ($_GET['email'] ?? ''));
        $ext = trim((string) ($_GET['external_user_id'] ?? ''));
        if (!$t || ($email !== '' && $t['requester_email'] !== $email) || ($ext !== '' && (string) $t['external_user_id'] !== $ext)) {
            $this->fail('not_found', 'Tiquet no trobat.', 404);
        }
        return $t;
    }

    public function create(): never
    {
        $c = ApiController::connector('support');
        $body = $this->body();
        try {
            $t = Support::create($this->project($c), $c, $body, $this->files($body));
        } catch (\InvalidArgumentException $e) {
            $this->fail('invalid', $e->getMessage());
        }
        json_response(['ok' => true, 'ticket' => Support::apiTicket($t, true)], 201);
    }

    public function index(): never
    {
        $c = ApiController::connector('support');
        $email = normalize_email((string) ($_GET['email'] ?? ''));
        $ext = trim((string) ($_GET['external_user_id'] ?? ''));
        if ($email === '' && $ext === '') {
            $this->fail('missing_requester', 'Indica «email» o «external_user_id»: la llista és sempre la d\'una persona.');
        }
        $where = ['project_id = ?'];
        $args = [(int) $c['project_id']];
        if ($email !== '') {
            $where[] = 'requester_email = ?';
            $args[] = $email;
        }
        if ($ext !== '') {
            $where[] = 'external_user_id = ?';
            $args[] = $ext;
        }
        $status = (string) ($_GET['status'] ?? '');
        if ($status === 'active') {
            $where[] = "status <> 'closed'";
        } elseif (isset(Support::STATUSES[$status])) {
            $where[] = 'status = ?';
            $args[] = $status;
        }
        $limit = max(1, min(100, (int) ($_GET['limit'] ?? 50)));
        $rows = DB::all('SELECT * FROM support_tickets WHERE ' . implode(' AND ', $where) . ' ORDER BY last_reply_at DESC LIMIT ' . $limit, $args);
        $tickets = array_map(static fn (array $t): array => Support::apiTicket($t), $rows);
        json_response(['ok' => true, 'tickets' => $tickets, 'unread' => count(array_filter($tickets, static fn ($t) => $t['unread']))]);
    }

    public function show(string $id): never
    {
        $c = ApiController::connector('support');
        json_response(['ok' => true, 'ticket' => Support::apiTicket($this->ticket($c, $id), true)]);
    }

    public function reply(string $id): never
    {
        $c = ApiController::connector('support');
        $t = $this->ticket($c, $id);
        $body = $this->body();
        try {
            $t = Support::replyRequester($t, (string) ($body['message'] ?? ''), $this->files($body));
        } catch (\InvalidArgumentException $e) {
            $this->fail('invalid', $e->getMessage());
        }
        json_response(['ok' => true, 'ticket' => Support::apiTicket($t, true)], 201);
    }

    public function read(string $id): never
    {
        $c = ApiController::connector('support');
        $t = $this->ticket($c, $id);
        Support::markRead($t, 'requester');
        json_response(['ok' => true]);
    }

    public function close(string $id): never
    {
        $c = ApiController::connector('support');
        json_response(['ok' => true, 'ticket' => Support::apiTicket(Support::closeByRequester($this->ticket($c, $id)))]);
    }

    public function attachment(string $id, string $file): never
    {
        $c = ApiController::connector('support');
        $f = Support::attachment($this->ticket($c, $id), $file, false);
        if (!$f) {
            $this->fail('not_found', 'Adjunt no trobat.', 404);
        }
        Support::sendFile($f);
    }

    public function categories(): never
    {
        $c = ApiController::connector('support');
        $cats = [];
        foreach (Support::settings((int) $c['project_id'])['categories'] as $k => $v) {
            $cats[] = ['key' => $k, 'label' => $v];
        }
        json_response(['ok' => true, 'categories' => $cats, 'priorities' => array_keys(Support::PRIORITIES),
            'limits' => ['max_files' => Support::MAX_FILES, 'max_bytes' => Support::MAX_BYTES, 'types' => array_keys(Support::MIMES), 'max_message' => Support::MAX_BODY]]);
    }

    /** Right to erasure / account deleted: removes every ticket of the person. */
    public function forget(): never
    {
        $c = ApiController::connector('support');
        $b = $this->body();
        $email = (string) ($b['email'] ?? '');
        $ext = trim((string) ($b['external_user_id'] ?? ''));
        if (normalize_email($email) === '' && $ext === '') {
            $this->fail('missing_requester', 'Indica «email» o «external_user_id».');
        }
        json_response(['ok' => true, 'deleted' => Support::forget((int) $c['project_id'], $email, $ext)]);
    }
}
