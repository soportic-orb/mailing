<?php

declare(strict_types=1);

namespace Mailing\Controllers;

use Mailing\Core\DB;
use Mailing\Core\View;
use Mailing\Editor\Brand;
use Mailing\Services\Support;

/**
 * The requester's page of a ticket (/s/{token}), linked from the emails when
 * the platform has no page of its own. The signed token is the authorization;
 * internal notes are never shown.
 */
final class SupportPublicController
{
    private function ticket(string $token): array
    {
        $t = Support::byPublicToken($token);
        if (!$t) {
            $this->page(null, 'ca', '<h1>' . e(Support::t('ca', 'bad')) . '</h1>', 404);
        }
        return $t;
    }

    private function page(?array $t, string $lang, string $html, int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex');
        header('Referrer-Policy: no-referrer');
        $p = $t ? DB::one('SELECT * FROM projects WHERE id = ?', [$t['project_id']]) : null;
        echo View::render('support/public', ['t' => $t, 'p' => $p, 'logo' => Brand::logoUrl($p), 'html' => $html, 'lang' => $lang,
            'accent' => $p['color'] ?? '#ac1966', 'title' => $t ? sprintf(Support::t($lang, 'title'), Support::reference($t)) : 'Connecta'], null);
        exit;
    }

    public function show(string $token): never
    {
        $t = $this->ticket($token);
        Support::markRead($t, 'requester');
        $this->page($t, (string) $t['language'], '');
    }

    public function reply(string $token): never
    {
        $t = $this->ticket($token);
        // A link is a credential, but keep abuse small: 20 messages an hour per ticket.
        $recent = (int) DB::value("SELECT COUNT(*) FROM support_messages WHERE ticket_id = ? AND author = 'requester' AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)", [$t['id']]);
        if ($recent >= 20 || (string) ($_POST['website'] ?? '') !== '') {
            redirect('/s/' . $token);
        }
        try {
            Support::replyRequester($t, (string) ($_POST['message'] ?? ''), Support::uploads($_FILES['files'] ?? null), 'page');
        } catch (\InvalidArgumentException $e) {
            $this->page($t, (string) $t['language'], '<div class="alert err">' . e($e->getMessage()) . '</div>', 422);
        }
        redirect('/s/' . $token . '?enviat=1#fi');
    }

    public function attachment(string $token, string $file): never
    {
        $f = Support::attachment($this->ticket($token), $file, false);
        if (!$f) {
            http_response_code(404);
            exit;
        }
        Support::sendFile($f, true);
    }
}
