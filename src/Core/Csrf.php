<?php

declare(strict_types=1);

namespace Mailing\Core;

final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }

    public static function check(): void
    {
        // A body larger than post_max_size reaches PHP empty, token included: say so
        // instead of "session expired" (a big photo as a project logo, for example).
        $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        $max = ini_bytes('post_max_size');
        if ($_POST === [] && $_FILES === [] && $max > 0 && $length > $max) {
            abort(413, 'El que has enviat és massa gran (' . fmt_mb($length) . '): el màxim és ' . fmt_mb(upload_limit()) . '. Redueix la imatge o el fitxer i torna-ho a provar.');
        }
        $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!is_string($t) || empty($_SESSION['_csrf']) || !hash_equals($_SESSION['_csrf'], $t)) {
            abort(419, 'La sessió ha caducat. Torna a carregar la pàgina i prova-ho de nou.');
        }
    }
}
