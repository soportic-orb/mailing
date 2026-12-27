<?php

declare(strict_types=1);

namespace Mailing\Services;

use Mailing\Core\Crypto;
use Mailing\Core\DB;
use Mailing\Core\Http;
use Mailing\Editor\Brand;
use Mailing\Editor\Document;

/**
 * Support tickets of every connected platform in one inbox (/suport).
 *
 * A platform is a project: it sends its users' tickets with an API key that has
 * the "support" scope (/api/v1/support/…, SupportApiController) and shows the
 * answers in its own interface, or lets the requester follow the ticket on the
 * public page /s/{token}. Agents answer from /suport; their replies reach the
 * requester by email (project setting) and the platform by webhook.
 * The model follows the helpdesks of Torns and Electia (statuses, internal
 * notes, read marks, attachments, retention).
 */
final class Support
{
    public const STATUSES = ['open' => 'Obert', 'in_progress' => 'En curs', 'waiting' => 'Esperant resposta', 'resolved' => 'Resolt', 'closed' => 'Tancat'];
    public const PRIORITIES = ['normal' => 'Normal', 'high' => 'Alta', 'urgent' => 'Urgent'];
    /** Tickets that need something from the team. */
    public const PENDING = ['open', 'in_progress'];
    public const DEFAULT_CATEGORIES = ['technical' => 'Problema tècnic', 'account' => 'Compte i accés', 'billing' => 'Facturació i plans', 'feature' => 'Suggeriment', 'other' => 'Altres'];

    public const MAX_FILES = 5;
    public const MAX_BYTES = 10 * 1024 * 1024;
    public const MIMES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp', 'application/pdf' => 'pdf', 'text/plain' => 'txt', 'text/csv' => 'csv'];
    public const MAX_BODY = 20000;
    /** Closed tickets (and their files) are deleted after this many months. */
    public const RETENTION_MONTHS = 24;
    /** Webhook retries, in minutes after each failed attempt. */
    private const RETRY = [1, 5, 30, 120, 720];

    /** Texts sent to the requester, by language. */
    private const T = [
        'ca' => ['ack_subject' => 'Hem rebut la teva consulta (%s)', 'ack_body' => 'Hola %s, hem rebut la teva consulta «%s». L\'equip de suport et respondrà al més aviat possible.', 'reply_subject' => 'Resposta a la teva consulta (%s)', 'reply_body' => 'Hola %s, l\'equip de suport ha respost la teva consulta «%s»:', 'button' => 'Veure la conversa i respondre', 'no_reply' => 'No responguis aquest correu: fes servir el botó per continuar la conversa.', 'hello' => 'Hola', 'team' => 'Equip de suport de %s', 'status' => 'Estat', 'title' => 'Consulta %s', 'your_reply' => 'Afegeix un missatge', 'send' => 'Envia', 'sent' => 'Missatge enviat. Et respondrem al més aviat possible.', 'closed_note' => 'Aquesta consulta està tancada. Si respons, es tornarà a obrir.', 'files' => 'Adjunts (opcional)', 'you' => 'Tu', 'bad' => 'Aquest enllaç no és vàlid o la consulta ja no existeix.'],
        'es' => ['ack_subject' => 'Hemos recibido tu consulta (%s)', 'ack_body' => 'Hola %s, hemos recibido tu consulta «%s». El equipo de soporte te responderá lo antes posible.', 'reply_subject' => 'Respuesta a tu consulta (%s)', 'reply_body' => 'Hola %s, el equipo de soporte ha respondido a tu consulta «%s»:', 'button' => 'Ver la conversación y responder', 'no_reply' => 'No respondas a este correo: usa el botón para continuar la conversación.', 'hello' => 'Hola', 'team' => 'Equipo de soporte de %s', 'status' => 'Estado', 'title' => 'Consulta %s', 'your_reply' => 'Añade un mensaje', 'send' => 'Enviar', 'sent' => 'Mensaje enviado. Te responderemos lo antes posible.', 'closed_note' => 'Esta consulta está cerrada. Si respondes, se volverá a abrir.', 'files' => 'Adjuntos (opcional)', 'you' => 'Tú', 'bad' => 'Este enlace no es válido o la consulta ya no existe.'],
        'gl' => ['ack_subject' => 'Recibimos a túa consulta (%s)', 'ack_body' => 'Ola %s, recibimos a túa consulta «%s». O equipo de soporte responderache canto antes.', 'reply_subject' => 'Resposta á túa consulta (%s)', 'reply_body' => 'Ola %s, o equipo de soporte respondeu a túa consulta «%s»:', 'button' => 'Ver a conversa e responder', 'no_reply' => 'Non respondas a este correo: usa o botón para continuar a conversa.', 'hello' => 'Ola', 'team' => 'Equipo de soporte de %s', 'status' => 'Estado', 'title' => 'Consulta %s', 'your_reply' => 'Engade unha mensaxe', 'send' => 'Enviar', 'sent' => 'Mensaxe enviada. Responderémosche canto antes.', 'closed_note' => 'Esta consulta está pechada. Se respondes, volverá abrirse.', 'files' => 'Anexos (opcional)', 'you' => 'Ti', 'bad' => 'Esta ligazón non é válida ou a consulta xa non existe.'],
        'eu' => ['ack_subject' => 'Zure kontsulta jaso dugu (%s)', 'ack_body' => 'Kaixo %s, «%s» kontsulta jaso dugu. Laguntza-taldeak ahalik eta lasterren erantzungo dizu.', 'reply_subject' => 'Zure kontsultaren erantzuna (%s)', 'reply_body' => 'Kaixo %s, laguntza-taldeak «%s» kontsulta erantzun du:', 'button' => 'Ikusi elkarrizketa eta erantzun', 'no_reply' => 'Ez erantzun mezu honi: erabili botoia elkarrizketarekin jarraitzeko.', 'hello' => 'Kaixo', 'team' => '%s(e)ko laguntza-taldea', 'status' => 'Egoera', 'title' => '%s kontsulta', 'your_reply' => 'Gehitu mezu bat', 'send' => 'Bidali', 'sent' => 'Mezua bidali da. Ahalik eta lasterren erantzungo dizugu.', 'closed_note' => 'Kontsulta hau itxita dago. Erantzuten baduzu, berriro irekiko da.', 'files' => 'Eranskinak (aukerakoa)', 'you' => 'Zu', 'bad' => 'Esteka hau ez da baliozkoa edo kontsulta ez da existitzen.'],
        'en' => ['ack_subject' => 'We have received your request (%s)', 'ack_body' => 'Hello %s, we have received your request «%s». The support team will answer you as soon as possible.', 'reply_subject' => 'Reply to your request (%s)', 'reply_body' => 'Hello %s, the support team has replied to your request «%s»:', 'button' => 'See the conversation and reply', 'no_reply' => 'Please do not reply to this email: use the button to continue the conversation.', 'hello' => 'Hello', 'team' => '%s support team', 'status' => 'Status', 'title' => 'Request %s', 'your_reply' => 'Add a message', 'send' => 'Send', 'sent' => 'Message sent. We will answer you as soon as possible.', 'closed_note' => 'This request is closed. If you reply, it will be opened again.', 'files' => 'Attachments (optional)', 'you' => 'You', 'bad' => 'This link is not valid or the request no longer exists.'],
        'fr' => ['ack_subject' => 'Nous avons reçu votre demande (%s)', 'ack_body' => 'Bonjour %s, nous avons reçu votre demande « %s ». L\'équipe d\'assistance vous répondra dès que possible.', 'reply_subject' => 'Réponse à votre demande (%s)', 'reply_body' => 'Bonjour %s, l\'équipe d\'assistance a répondu à votre demande « %s » :', 'button' => 'Voir la conversation et répondre', 'no_reply' => 'Merci de ne pas répondre à cet e-mail : utilisez le bouton pour poursuivre la conversation.', 'hello' => 'Bonjour', 'team' => 'Équipe d\'assistance de %s', 'status' => 'Statut', 'title' => 'Demande %s', 'your_reply' => 'Ajouter un message', 'send' => 'Envoyer', 'sent' => 'Message envoyé. Nous vous répondrons dès que possible.', 'closed_note' => 'Cette demande est fermée. Si vous répondez, elle sera rouverte.', 'files' => 'Pièces jointes (facultatif)', 'you' => 'Vous', 'bad' => 'Ce lien n\'est pas valide ou la demande n\'existe plus.'],
    ];

    /** Status names for the requester, by language. */
    private const STATUS_T = [
        'ca' => ['open' => 'Oberta', 'in_progress' => 'En curs', 'waiting' => 'Pendent de la teva resposta', 'resolved' => 'Resolta', 'closed' => 'Tancada'],
        'es' => ['open' => 'Abierta', 'in_progress' => 'En curso', 'waiting' => 'Pendiente de tu respuesta', 'resolved' => 'Resuelta', 'closed' => 'Cerrada'],
        'gl' => ['open' => 'Aberta', 'in_progress' => 'En curso', 'waiting' => 'Pendente da túa resposta', 'resolved' => 'Resolta', 'closed' => 'Pechada'],
        'eu' => ['open' => 'Irekita', 'in_progress' => 'Martxan', 'waiting' => 'Zure erantzunaren zain', 'resolved' => 'Konponduta', 'closed' => 'Itxita'],
        'en' => ['open' => 'Open', 'in_progress' => 'In progress', 'waiting' => 'Waiting for your reply', 'resolved' => 'Resolved', 'closed' => 'Closed'],
        'fr' => ['open' => 'Ouverte', 'in_progress' => 'En cours', 'waiting' => 'En attente de votre réponse', 'resolved' => 'Résolue', 'closed' => 'Fermée'],
    ];

    public static function t(string $lang, string $key): string
    {
        return self::T[$lang][$key] ?? self::T['ca'][$key];
    }

    public static function statusFor(string $lang, string $status): string
    {
        return self::STATUS_T[$lang][$status] ?? self::STATUS_T['ca'][$status] ?? $status;
    }

    public static function reference(array $ticket): string
    {
        return 'S-' . str_pad((string) $ticket['id'], 5, '0', STR_PAD_LEFT);
    }

    // ------------------------------------------------------------------
    // Settings of a project
    // ------------------------------------------------------------------

    /**
     * @return array{categories: array<string, string>, sender_id: ?int, email_replies: bool, ack: bool, notify_emails: string, signature: string, auto_close_days: int}
     */
    public static function settings(int $projectId): array
    {
        $saved = json_decode((string) DB::value('SELECT settings FROM support_projects WHERE project_id = ?', [$projectId]), true) ?: [];
        $cats = [];
        foreach ((array) ($saved['categories'] ?? self::DEFAULT_CATEGORIES) as $k => $v) {
            if (is_string($k) && preg_match('/^[a-z0-9_-]{1,40}$/', $k) && trim((string) $v) !== '') {
                $cats[$k] = mb_substr(trim((string) $v), 0, 60);
            }
        }
        return [
            'categories' => $cats,
            'sender_id' => isset($saved['sender_id']) && $saved['sender_id'] ? (int) $saved['sender_id'] : null,
            'email_replies' => (bool) ($saved['email_replies'] ?? true),
            'ack' => (bool) ($saved['ack'] ?? true),
            'notify_emails' => (string) ($saved['notify_emails'] ?? ''),
            'signature' => (string) ($saved['signature'] ?? ''),
            'auto_close_days' => max(0, min(90, (int) ($saved['auto_close_days'] ?? 7))),
        ];
    }

    public static function saveSettings(int $projectId, array $s): void
    {
        $json = json_encode($s, JSON_UNESCAPED_UNICODE);
        DB::exec('INSERT INTO support_projects (project_id, settings, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_at = VALUES(updated_at)', [$projectId, $json, now_utc()]);
    }

    /** "contacts", "support" or both, from a connector row. @return string[] */
    public static function scopes(array $connector): array
    {
        return array_values(array_filter(explode(',', (string) ($connector['scopes'] ?? 'contacts'))));
    }

    // ------------------------------------------------------------------
    // Tickets
    // ------------------------------------------------------------------

    /**
     * Opens a ticket. $data: email, name, external_user_id, language, subject,
     * message, category, priority, context (array).
     *
     * @param array<int, array{name: string, mime: string, content: string}> $files
     * @return array the ticket row
     */
    public static function create(array $project, ?array $connector, array $data, array $files = [], string $source = 'api'): array
    {
        $email = normalize_email((string) ($data['email'] ?? ''));
        if (!valid_email($email)) {
            throw new \InvalidArgumentException('Falta un «email» vàlid de la persona que demana suport.');
        }
        $subject = self::line((string) ($data['subject'] ?? ''), 190);
        $body = self::body((string) ($data['message'] ?? ''));
        if ($subject === '' || $body === '') {
            throw new \InvalidArgumentException('Falten «subject» o «message».');
        }
        $settings = self::settings((int) $project['id']);
        $category = (string) ($data['category'] ?? '');
        $priority = (string) ($data['priority'] ?? 'normal');
        $lang = Contacts::normalizeLang($data['language'] ?? '') ?: ((string) $project['default_language'] ?: 'ca');
        $context = is_array($data['context'] ?? null) ? $data['context'] : [];
        $contextJson = $context ? json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        if ($contextJson !== null && strlen($contextJson) > 20000) {
            throw new \InvalidArgumentException('«context» és massa gran (màxim 20 KB).');
        }
        $files = self::checkFiles($files);
        $now = now_utc();
        $uuid = self::uuid();
        $id = DB::transaction(static function () use ($project, $connector, $data, $email, $subject, $body, $settings, $category, $priority, $lang, $contextJson, $files, $now, $uuid, $source): int {
            $id = DB::insert('support_tickets', [
                'uuid' => $uuid, 'project_id' => (int) $project['id'], 'connector_id' => $connector ? (int) $connector['id'] : null, 'source' => $source,
                'external_user_id' => self::line((string) ($data['external_user_id'] ?? ''), 120) ?: null,
                'requester_email' => $email, 'requester_name' => self::line((string) ($data['name'] ?? ''), 150), 'language' => $lang,
                'subject' => $subject, 'category' => isset($settings['categories'][$category]) ? $category : '',
                'priority' => isset(self::PRIORITIES[$priority]) ? $priority : 'normal', 'status' => 'open', 'context' => $contextJson,
                'last_reply_by' => 'requester', 'last_reply_at' => $now, 'requester_read_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
            self::addMessage($id, $uuid, 'requester', null, self::line((string) ($data['name'] ?? ''), 150) ?: $email, $body, false, $source === 'manual' ? 'web' : $source, $files, $now);
            return $id;
        });
        $ticket = self::find($id);
        self::notifyAgents($ticket, $body, true);
        if ($settings['ack'] && $source !== 'manual') {
            self::mailRequester($ticket, 'ack', '');
        }
        Activity::log('support.ticket', 'Tiquet ' . self::reference($ticket) . ' de ' . $email, (int) $project['id']);
        return $ticket;
    }

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM support_tickets WHERE id = ?', [$id]);
    }

    public static function byUuid(int $projectId, string $uuid): ?array
    {
        return DB::one('SELECT * FROM support_tickets WHERE uuid = ? AND project_id = ?', [$uuid, $projectId]);
    }

    /** The requester writes again (platform, public page). Reopens a ticket that was waiting, resolved or closed. */
    public static function replyRequester(array $ticket, string $body, array $files = [], string $via = 'api'): array
    {
        $body = self::body($body);
        if ($body === '') {
            throw new \InvalidArgumentException('Falta «message».');
        }
        $files = self::checkFiles($files);
        $now = now_utc();
        DB::transaction(static function () use ($ticket, $body, $files, $via, $now): void {
            self::addMessage((int) $ticket['id'], (string) $ticket['uuid'], 'requester', null, $ticket['requester_name'] ?: $ticket['requester_email'], $body, false, $via, $files, $now);
            $status = in_array($ticket['status'], ['in_progress'], true) ? $ticket['status'] : 'open';
            DB::update('support_tickets', ['status' => $status, 'closed_at' => null, 'last_reply_by' => 'requester', 'last_reply_at' => $now, 'requester_read_at' => $now, 'agent_read_at' => null, 'updated_at' => $now], 'id = ?', [$ticket['id']]);
        });
        $ticket = self::find((int) $ticket['id']);
        self::notifyAgents($ticket, $body, false);
        return $ticket;
    }

    /**
     * An agent answers (or writes an internal note). A reply moves the ticket to
     * $status (default "waiting"), is emailed to the requester (project setting)
     * and sent to the platform's webhook.
     */
    public static function replyAgent(array $ticket, array $user, string $body, bool $internal, ?string $status, array $files = []): array
    {
        $body = self::body($body);
        if ($body === '') {
            throw new \InvalidArgumentException('Escriu la resposta.');
        }
        $files = self::checkFiles($files);
        $now = now_utc();
        $status = $status !== null && isset(self::STATUSES[$status]) ? $status : null;
        $mid = DB::transaction(static function () use ($ticket, $user, $body, $internal, $status, $files, $now): int {
            $mid = self::addMessage((int) $ticket['id'], (string) $ticket['uuid'], 'agent', (int) $user['id'], (string) $user['name'], $body, $internal, 'web', $files, $now);
            $set = ['updated_at' => $now, 'agent_read_at' => $now];
            if (!$internal) {
                // Read marks have one-second precision: a new reply clears the other side's mark.
                $set += ['last_reply_by' => 'agent', 'last_reply_at' => $now, 'requester_read_at' => null, 'status' => $status ?? 'waiting'];
            } elseif ($status !== null) {
                $set['status'] = $status;
            }
            if (isset($set['status'])) {
                $set['closed_at'] = $set['status'] === 'closed' ? $now : null;
            }
            if (!$ticket['assigned_user_id']) {
                $set['assigned_user_id'] = (int) $user['id'];
            }
            DB::update('support_tickets', $set, 'id = ?', [$ticket['id']]);
            return $mid;
        });
        $after = self::find((int) $ticket['id']);
        if (!$internal) {
            if (self::settings((int) $ticket['project_id'])['email_replies']) {
                self::mailRequester($after, 'reply', $body);
            }
            // The platform may mirror the reply in its own tables: id for duplicates, attachments to download.
            $att = array_map(static fn (array $f): array => ['id' => $f['uuid'], 'name' => $f['name'], 'mime' => $f['mime'], 'bytes' => (int) $f['bytes']],
                DB::all('SELECT uuid, name, mime, bytes FROM support_attachments WHERE message_id = ? ORDER BY id', [$mid]));
            self::queue($after, 'ticket.replied', ['message' => ['id' => $mid, 'author' => 'agent', 'author_name' => (string) $user['name'], 'body' => $body,
                'created_at' => self::iso($now), 'attachments' => $att]]);
        } elseif ($after['status'] !== $ticket['status']) {
            self::queue($after, 'ticket.status_changed', ['previous_status' => $ticket['status']]);
        }
        return $after;
    }

    /** Status, priority, category and assignee from the inbox. */
    public static function update(array $ticket, array $set): array
    {
        $row = [];
        if (isset($set['status']) && isset(self::STATUSES[$set['status']])) {
            $row['status'] = $set['status'];
            $row['closed_at'] = $set['status'] === 'closed' ? ($ticket['closed_at'] ?: now_utc()) : null;
        }
        if (isset($set['priority']) && isset(self::PRIORITIES[$set['priority']])) {
            $row['priority'] = $set['priority'];
        }
        if (array_key_exists('category', $set)) {
            $cats = self::settings((int) $ticket['project_id'])['categories'];
            $row['category'] = isset($cats[$set['category']]) ? $set['category'] : '';
        }
        if (array_key_exists('assigned_user_id', $set)) {
            $uid = (int) $set['assigned_user_id'];
            $row['assigned_user_id'] = $uid && in_array($uid, Notify::editors((int) $ticket['project_id']), true) ? $uid : null;
        }
        if (!$row) {
            return $ticket;
        }
        $row['updated_at'] = now_utc();
        DB::update('support_tickets', $row, 'id = ?', [$ticket['id']]);
        $after = self::find((int) $ticket['id']);
        if ($after['status'] !== $ticket['status']) {
            self::queue($after, 'ticket.status_changed', ['previous_status' => $ticket['status']]);
        }
        return $after;
    }

    public static function closeByRequester(array $ticket): array
    {
        if ($ticket['status'] !== 'closed') {
            $now = now_utc();
            DB::transaction(static function () use ($ticket, $now): void {
                DB::insert('support_messages', ['ticket_id' => $ticket['id'], 'author' => 'system', 'author_name' => '', 'body' => 'La persona ha tancat la consulta.', 'internal' => 1, 'via' => 'api', 'created_at' => $now]);
                DB::update('support_tickets', ['status' => 'closed', 'closed_at' => $now, 'updated_at' => $now], 'id = ?', [$ticket['id']]);
            });
        }
        return self::find((int) $ticket['id']);
    }

    public static function markRead(array $ticket, string $who): void
    {
        DB::update('support_tickets', [$who === 'agent' ? 'agent_read_at' : 'requester_read_at' => now_utc()], 'id = ?', [$ticket['id']]);
    }

    public static function unreadByAgent(array $t): bool
    {
        return $t['last_reply_by'] === 'requester' && ($t['agent_read_at'] === null || $t['agent_read_at'] < $t['last_reply_at']);
    }

    public static function unreadByRequester(array $t): bool
    {
        return $t['last_reply_by'] === 'agent' && ($t['requester_read_at'] === null || $t['requester_read_at'] < $t['last_reply_at']);
    }

    /** Messages with their attachments; the requester and the platform never see internal notes. */
    public static function messages(array $ticket, bool $withInternal): array
    {
        $msgs = DB::all('SELECT * FROM support_messages WHERE ticket_id = ?' . ($withInternal ? '' : ' AND internal = 0') . ' ORDER BY id', [$ticket['id']]);
        $files = [];
        foreach (DB::all('SELECT * FROM support_attachments WHERE ticket_id = ? ORDER BY id', [$ticket['id']]) as $f) {
            $files[(int) $f['message_id']][] = $f;
        }
        foreach ($msgs as &$m) {
            $m['files'] = $files[(int) $m['id']] ?? [];
        }
        return $msgs;
    }

    /** An attachment of a message the caller may see, with its bytes. */
    public static function attachment(array $ticket, string $uuid, bool $withInternal): ?array
    {
        $f = DB::one('SELECT a.* FROM support_attachments a JOIN support_messages m ON m.id = a.message_id WHERE a.ticket_id = ? AND a.uuid = ?' . ($withInternal ? '' : ' AND m.internal = 0'), [$ticket['id'], $uuid]);
        if (!$f) {
            return null;
        }
        $path = self::dir((string) $ticket['uuid']) . '/' . basename((string) $f['file_key']);
        if (!is_file($path)) {
            return null;
        }
        $f['path'] = $path;
        return $f;
    }

    public static function sendFile(array $f, bool $inline = false): never
    {
        $safe = preg_replace('/[^\w.\- ]+/u', '_', (string) $f['name']) ?: 'fitxer';
        header('Content-Type: ' . $f['mime']);
        header('Content-Length: ' . filesize($f['path']));
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: sandbox');
        header('Cache-Control: private, no-store');
        header('Content-Disposition: ' . ($inline && str_starts_with((string) $f['mime'], 'image/') ? 'inline' : 'attachment') . '; filename="' . $safe . '"');
        readfile($f['path']);
        exit;
    }

    // ------------------------------------------------------------------
    // Public page for the requester (/s/{token})
    // ------------------------------------------------------------------

    public static function publicToken(array $ticket): string
    {
        return $ticket['uuid'] . '.' . Crypto::sign('support:' . $ticket['uuid'], 16);
    }

    public static function byPublicToken(string $token): ?array
    {
        if (!preg_match('/^([0-9a-f-]{36})\.([A-Za-z0-9_-]{16})$/', $token, $m) || !hash_equals(Crypto::sign('support:' . $m[1], 16), $m[2])) {
            return null;
        }
        return DB::one('SELECT * FROM support_tickets WHERE uuid = ?', [$m[1]]);
    }

    /** Where the requester follows the ticket: the platform's own page if the connection has one, else /s/{token}. */
    public static function requesterUrl(array $ticket): string
    {
        $c = $ticket['connector_id'] ? DB::one('SELECT ticket_url FROM connectors WHERE id = ?', [$ticket['connector_id']]) : null;
        $tpl = trim((string) ($c['ticket_url'] ?? ''));
        if ($tpl !== '' && preg_match('#^https://#', $tpl)) {
            return strtr($tpl, ['{id}' => $ticket['uuid'], '{uuid}' => $ticket['uuid'], '{reference}' => self::reference($ticket), '{external_user_id}' => rawurlencode((string) $ticket['external_user_id'])]);
        }
        return url('s/' . self::publicToken($ticket));
    }

    // ------------------------------------------------------------------
    // API shape
    // ------------------------------------------------------------------

    public static function apiTicket(array $t, bool $withMessages = false): array
    {
        $out = [
            'id' => $t['uuid'], 'reference' => self::reference($t), 'subject' => $t['subject'], 'category' => $t['category'] ?: null,
            'priority' => $t['priority'], 'status' => $t['status'], 'email' => $t['requester_email'], 'name' => $t['requester_name'],
            'external_user_id' => $t['external_user_id'], 'language' => $t['language'], 'unread' => self::unreadByRequester($t),
            'last_reply_by' => $t['last_reply_by'] === 'agent' ? 'agent' : 'requester', 'last_reply_at' => self::iso($t['last_reply_at']),
            'created_at' => self::iso($t['created_at']), 'closed_at' => self::iso($t['closed_at']), 'url' => url('s/' . self::publicToken($t)),
        ];
        if ($withMessages) {
            $out['messages'] = array_map(static fn (array $m): array => [
                'id' => (int) $m['id'], 'author' => $m['author'], 'author_name' => $m['author'] === 'agent' ? $m['author_name'] : ($m['author'] === 'requester' ? $m['author_name'] : ''),
                'body' => $m['body'], 'created_at' => self::iso($m['created_at']),
                'attachments' => array_map(static fn (array $f): array => ['id' => $f['uuid'], 'name' => $f['name'], 'mime' => $f['mime'], 'bytes' => (int) $f['bytes']], $m['files']),
            ], self::messages($t, false));
        }
        return $out;
    }

    private static function iso(?string $utc): ?string
    {
        return $utc ? str_replace(' ', 'T', $utc) . 'Z' : null;
    }

    // ------------------------------------------------------------------
    // Webhooks to the platform
    // ------------------------------------------------------------------

    private static function queue(array $ticket, string $event, array $extra = []): void
    {
        if (!$ticket['connector_id']) {
            return;
        }
        $c = DB::one("SELECT id, webhook_url FROM connectors WHERE id = ? AND active = 1 AND webhook_url IS NOT NULL AND webhook_url <> ''", [$ticket['connector_id']]);
        if (!$c) {
            return;
        }
        $payload = ['event' => $event, 'sent_at' => self::iso(now_utc()), 'ticket' => self::apiTicket($ticket)] + $extra;
        DB::insert('support_outbox', ['connector_id' => $c['id'], 'ticket_id' => $ticket['id'], 'event' => $event,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'next_at' => now_utc(), 'created_at' => now_utc()]);
    }

    /** Sends the due webhook events (cron). Signature: X-Connecta-Signature: sha256=HMAC(secret, "<timestamp>.<body>"). */
    public static function flushOutbox(int $limit = 50): array
    {
        $out = ['sent' => 0, 'failed' => 0];
        foreach (DB::all('SELECT o.*, c.webhook_url, c.webhook_secret FROM support_outbox o JOIN connectors c ON c.id = o.connector_id
            WHERE o.sent_at IS NULL AND o.next_at <= UTC_TIMESTAMP() AND o.attempts < ? ORDER BY o.id LIMIT ' . $limit, [count(self::RETRY) + 1]) as $o) {
            $secret = Crypto::decrypt($o['webhook_secret']) ?? '';
            $ts = (string) time();
            $r = Http::request('POST', (string) $o['webhook_url'], (string) $o['payload'], [
                'Content-Type' => 'application/json', 'X-Connecta-Event' => (string) $o['event'], 'X-Connecta-Delivery' => (string) $o['id'],
                'X-Connecta-Timestamp' => $ts, 'X-Connecta-Signature' => 'sha256=' . hash_hmac('sha256', $ts . '.' . $o['payload'], $secret),
            ], 10);
            $attempts = (int) $o['attempts'] + 1;
            if ($r['status'] >= 200 && $r['status'] < 300) {
                DB::update('support_outbox', ['sent_at' => now_utc(), 'attempts' => $attempts, 'last_error' => null], 'id = ?', [$o['id']]);
                $out['sent']++;
            } else {
                $wait = self::RETRY[$attempts - 1] ?? null;
                DB::update('support_outbox', ['attempts' => $attempts, 'last_error' => mb_substr('HTTP ' . $r['status'] . ' ' . ($r['error'] ?? ''), 0, 500),
                    'next_at' => $wait ? gmdate('Y-m-d H:i:s', time() + $wait * 60) : now_utc()], 'id = ?', [$o['id']]);
                $out['failed']++;
            }
        }
        return $out;
    }

    public static function newWebhookSecret(int $connectorId): string
    {
        $secret = 'whsec_' . random_token(32);
        DB::update('connectors', ['webhook_secret' => Crypto::encrypt($secret)], 'id = ?', [$connectorId]);
        return $secret;
    }

    // ------------------------------------------------------------------
    // Housekeeping and GDPR
    // ------------------------------------------------------------------

    /** Closes resolved tickets after the project's days, deletes closed ones after the retention period. */
    public static function sweep(): array
    {
        $closed = 0;
        foreach (DB::all("SELECT * FROM support_tickets WHERE status = 'resolved'") as $t) {
            $days = self::settings((int) $t['project_id'])['auto_close_days'];
            if ($days > 0 && strtotime($t['updated_at'] . ' UTC') < time() - $days * 86400) {
                DB::update('support_tickets', ['status' => 'closed', 'closed_at' => now_utc(), 'updated_at' => now_utc()], 'id = ?', [$t['id']]);
                $closed++;
            }
        }
        $old = DB::all("SELECT id, uuid FROM support_tickets WHERE status = 'closed' AND COALESCE(closed_at, updated_at) < DATE_SUB(UTC_TIMESTAMP(), INTERVAL " . self::RETENTION_MONTHS . ' MONTH)');
        DB::exec('DELETE FROM support_outbox WHERE (sent_at IS NOT NULL AND sent_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)) OR created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 60 DAY)');
        return ['closed' => $closed, 'deleted' => self::delete($old)];
    }

    /** Deletes every ticket of a person of a project (account deleted, right to erasure). */
    public static function forget(int $projectId, string $email, string $externalId): int
    {
        $email = normalize_email($email);
        if ($email === '' && $externalId === '') {
            return 0;
        }
        $rows = DB::all('SELECT id, uuid FROM support_tickets WHERE project_id = ? AND (' . ($email !== '' ? 'requester_email = ?' : '0') . ' OR ' . ($externalId !== '' ? 'external_user_id = ?' : '0') . ')',
            array_values(array_filter([$projectId, $email ?: null, $externalId ?: null], static fn ($v) => $v !== null)));
        return self::delete($rows);
    }

    private static function delete(array $tickets): int
    {
        foreach ($tickets as $t) {
            $dir = self::dir((string) $t['uuid']);
            foreach (glob($dir . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($dir);
            DB::exec('DELETE FROM support_attachments WHERE ticket_id = ?', [$t['id']]);
            DB::exec('DELETE FROM support_messages WHERE ticket_id = ?', [$t['id']]);
            DB::exec('DELETE FROM support_outbox WHERE ticket_id = ?', [$t['id']]);
            DB::exec('DELETE FROM support_tickets WHERE id = ?', [$t['id']]);
        }
        return count($tickets);
    }

    // ------------------------------------------------------------------
    // Files
    // ------------------------------------------------------------------

    public static function dir(string $uuid): string
    {
        return BASE_PATH . '/storage/support/' . preg_replace('/[^0-9a-f-]/', '', $uuid);
    }

    /**
     * Validates attachments (type by content, size, count).
     *
     * @param array<int, array{name: string, mime?: string, content: string}> $files
     * @return array<int, array{name: string, mime: string, content: string}>
     */
    public static function checkFiles(array $files): array
    {
        if (count($files) > self::MAX_FILES) {
            throw new \InvalidArgumentException('Com a molt ' . self::MAX_FILES . ' adjunts per missatge.');
        }
        $out = [];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        foreach ($files as $f) {
            $content = (string) ($f['content'] ?? '');
            $name = self::line((string) ($f['name'] ?? 'fitxer'), 190) ?: 'fitxer';
            if ($content === '' || strlen($content) > self::MAX_BYTES) {
                throw new \InvalidArgumentException('L\'adjunt «' . $name . '» és buit o passa de ' . fmt_mb(self::MAX_BYTES) . '.');
            }
            $mime = (string) $finfo->buffer($content);
            if ($mime === 'text/plain' && preg_match('/\.csv$/i', $name)) {
                $mime = 'text/csv';
            }
            if (!isset(self::MIMES[$mime])) {
                throw new \InvalidArgumentException('L\'adjunt «' . $name . '» no és d\'un tipus acceptat (imatges, PDF, text o CSV).');
            }
            $out[] = ['name' => $name, 'mime' => $mime, 'content' => $content];
        }
        return $out;
    }

    /** Uploaded files of a form field (single or multiple) as attachments. */
    public static function uploads(?array $entry): array
    {
        if (!$entry || !isset($entry['tmp_name'])) {
            return [];
        }
        if (!is_array($entry['tmp_name'])) {
            $entry = array_map(static fn ($v) => [$v], $entry);
        }
        $out = [];
        foreach ($entry['tmp_name'] as $i => $tmp) {
            $err = (int) ($entry['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($err !== UPLOAD_ERR_OK) {
                throw new \InvalidArgumentException(upload_error($err));
            }
            $out[] = ['name' => (string) ($entry['name'][$i] ?? 'fitxer'), 'content' => (string) file_get_contents((string) $tmp)];
        }
        return $out;
    }

    private static function addMessage(int $ticketId, string $uuid, string $author, ?int $userId, string $name, string $body, bool $internal, string $via, array $files, string $now): int
    {
        $mid = DB::insert('support_messages', ['ticket_id' => $ticketId, 'author' => $author, 'user_id' => $userId, 'author_name' => mb_substr($name, 0, 150),
            'body' => $body, 'internal' => $internal ? 1 : 0, 'via' => $via, 'created_at' => $now]);
        if ($files) {
            $dir = self::dir($uuid);
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new \RuntimeException('No es poden desar els adjunts (storage/support).');
            }
            foreach ($files as $f) {
                $key = random_token(24) . '.' . self::MIMES[$f['mime']];
                if (file_put_contents($dir . '/' . $key, $f['content']) === false) {
                    throw new \RuntimeException('No s\'ha pogut desar l\'adjunt.');
                }
                DB::insert('support_attachments', ['uuid' => self::uuid(), 'ticket_id' => $ticketId, 'message_id' => $mid, 'name' => $f['name'],
                    'mime' => $f['mime'], 'bytes' => strlen($f['content']), 'file_key' => $key, 'created_at' => $now]);
            }
        }
        return $mid;
    }

    // ------------------------------------------------------------------
    // Notices and emails
    // ------------------------------------------------------------------

    private static function notifyAgents(array $ticket, string $body, bool $isNew): void
    {
        $project = DB::one('SELECT * FROM projects WHERE id = ?', [$ticket['project_id']]);
        $who = $ticket['requester_name'] ?: $ticket['requester_email'];
        $title = ($isNew ? 'Tiquet nou' : 'Resposta') . ' · ' . ($project['name'] ?? '') . ' · ' . self::reference($ticket);
        $excerpt = $who . ': ' . mb_substr(preg_replace('/\s+/', ' ', $body) ?? '', 0, 300);
        $users = !$isNew && $ticket['assigned_user_id'] ? [(int) $ticket['assigned_user_id']] : Notify::editors((int) $ticket['project_id']);
        try {
            Notify::send($users, 'support', $title, $excerpt, '/suport/' . $ticket['id'], (int) $ticket['project_id'], 'support:' . $ticket['id'] . ':' . time());
        } catch (\Throwable $e) {
            logger('Support notice: ' . $e->getMessage(), [], 'error');
        }
        $emails = array_filter(array_map('trim', preg_split('/[\s,;]+/', self::settings((int) $ticket['project_id'])['notify_emails']) ?: []), 'valid_email');
        if ($emails && $project) {
            $link = url('suport/' . $ticket['id']);
            $subject = '[' . self::reference($ticket) . '] ' . ($isNew ? 'Tiquet nou' : 'Resposta') . ': ' . $ticket['subject'];
            $html = self::mailHtml($project, 'ca', $title, [$who . ' (' . $ticket['requester_email'] . ')'], $body, 'Obre el tiquet', $link, '');
            foreach ($emails as $to) {
                self::send($project, $to, $subject, $html, $excerpt . "\n\n" . $link, 'support-agent-' . $ticket['id']);
            }
        }
    }

    private static function mailRequester(array $ticket, string $kind, string $body): void
    {
        $project = DB::one('SELECT * FROM projects WHERE id = ?', [$ticket['project_id']]);
        if (!$project) {
            return;
        }
        $lang = isset(self::T[$ticket['language']]) ? (string) $ticket['language'] : 'ca';
        $ref = self::reference($ticket);
        $name = $ticket['requester_name'] ?: '';
        $intro = sprintf(self::t($lang, $kind . '_body'), $name, $ticket['subject']);
        $intro = trim((string) preg_replace('/\s+,/', ',', $intro));
        $link = self::requesterUrl($ticket);
        $sig = self::settings((int) $project['id'])['signature'];
        $html = self::mailHtml($project, $lang, sprintf(self::t($lang, 'title'), $ref), [$intro], $body, self::t($lang, 'button'), $link, $sig ?: sprintf(self::t($lang, 'team'), $project['name']));
        $text = $intro . ($body !== '' ? "\n\n" . $body : '') . "\n\n" . $link . "\n\n" . self::t($lang, 'no_reply');
        self::send($project, (string) $ticket['requester_email'], sprintf(self::t($lang, $kind . '_subject'), $ref), $html, $text, 'support-' . $ticket['id']);
    }

    /** Sends one email from the project's support sender; a failure is logged, never thrown. */
    private static function send(array $project, string $to, string $subject, string $html, string $text, string $customId): void
    {
        try {
            $sid = self::settings((int) $project['id'])['sender_id'] ?: (int) $project['default_sender_id'];
            $sender = $sid ? DB::one('SELECT * FROM senders WHERE id = ? AND project_id = ?', [$sid, $project['id']]) : null;
            $client = \Mailing\Mailjet\Client::forProject($project);
            if (!$sender || !$client->configured()) {
                logger('Support mail skipped: ' . (!$sender ? 'the project has no sender' : 'Mailjet is not configured'), ['project' => $project['id']], 'support');
                return;
            }
            $msg = ['From' => ['Email' => $sender['email'], 'Name' => $sender['name'] ?: $project['name']], 'To' => [['Email' => $to]],
                'Subject' => mb_substr($subject, 0, 250), 'TextPart' => $text, 'HTMLPart' => $html, 'CustomID' => $customId, 'TrackClicks' => 'disabled', 'TrackOpens' => 'disabled'];
            if (!empty($sender['reply_to'])) {
                $msg['ReplyTo'] = ['Email' => $sender['reply_to']];
            }
            $r = $client->send([$msg]);
            if (!$r[0]['ok']) {
                logger('Support mail: ' . $r[0]['error'], ['to' => $to], 'support');
            }
        } catch (\Throwable $e) {
            logger('Support mail: ' . $e->getMessage(), ['to' => $to], 'support');
        }
    }

    private static function mailHtml(array $project, string $lang, string $title, array $intro, string $body, string $button, string $link, string $signature): string
    {
        $h = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $color = preg_match('/^#[0-9a-f]{6}$/i', (string) $project['color']) ? $project['color'] : '#ac1966';
        $logo = Brand::logoUrl($project);
        $html = '<!DOCTYPE html><html lang="' . $h($lang) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . $h($title) . '</title></head>'
            . '<body style="margin:0;padding:24px 12px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1f2430;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;"><tr><td style="padding:28px 28px 30px;">'
            . ($logo !== '' ? '<img src="' . $h($logo) . '" alt="' . $h((string) $project['name']) . '" style="max-height:44px;max-width:200px;margin:0 0 18px;">' : '<p style="font-size:18px;font-weight:bold;margin:0 0 16px;">' . $h((string) $project['name']) . '</p>')
            . '<p style="font-size:12px;color:#8a909c;margin:0 0 6px;text-transform:uppercase;letter-spacing:.04em;">' . $h($title) . '</p>';
        foreach ($intro as $p) {
            $html .= '<p style="font-size:15px;line-height:23px;margin:0 0 14px;">' . $h($p) . '</p>';
        }
        if ($body !== '') {
            $html .= '<div style="font-size:15px;line-height:23px;margin:0 0 20px;padding:14px 16px;background:#f6f7f9;border-left:3px solid ' . $color . ';border-radius:6px;">' . nl2br($h($body)) . '</div>';
        }
        $html .= '<p style="margin:0 0 20px;"><a href="' . $h($link) . '" style="display:inline-block;background:' . $color . ';color:#ffffff;font-weight:bold;font-size:15px;line-height:44px;padding:0 22px;border-radius:8px;text-decoration:none;">' . $h($button) . '</a></p>';
        if ($signature !== '') {
            $html .= '<p style="font-size:14px;line-height:21px;margin:0 0 16px;">' . nl2br($h($signature)) . '</p>';
        }
        $html .= '<p style="font-size:12px;line-height:18px;color:#8a909c;margin:0;">' . $h(isset(self::T[$lang]) ? self::t($lang, 'no_reply') : '') . '</p>'
            . '</td></tr></table></td></tr></table></body></html>';
        return $html;
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private static function line(string $v, int $max): string
    {
        return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v)), 0, $max);
    }

    private static function body(string $v): string
    {
        $v = str_replace(["\r\n", "\r"], "\n", $v);
        $v = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v);
        return mb_substr(trim($v), 0, self::MAX_BODY);
    }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /** Languages offered for tickets (those of the editor). @return array<string, string> */
    public static function languages(): array
    {
        return Document::LANGS;
    }
}
