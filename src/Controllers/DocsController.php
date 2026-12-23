<?php

declare(strict_types=1);

namespace Mailing\Controllers;

use Mailing\Core\Markdown;
use Mailing\Core\View;

/**
 * Public developer documentation: the integration guide for other platforms
 * and the AI agents that build them (/integration, /integration.md, /llms.txt).
 * The source is docs/integration.md; links to the production URL are rewritten
 * to this instance's.
 */
final class DocsController
{
    private const CANONICAL = 'https://mailing.soportic.es';

    public static function source(): string
    {
        $md = (string) file_get_contents(BASE_PATH . '/docs/integration.md');
        $base = rtrim(url(''), '/');
        return $base === self::CANONICAL ? $md : str_replace(self::CANONICAL, $base, $md);
    }

    public function integration(): never
    {
        $doc = Markdown::render(self::source());
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: public, max-age=300');
        header('Link: <' . url('integration.md') . '>; rel="alternate"; type="text/markdown"');
        echo View::render('docs/integration', ['doc' => $doc], null);
        exit;
    }

    public function integrationMarkdown(): never
    {
        header('Content-Type: text/markdown; charset=utf-8');
        header('Cache-Control: public, max-age=300');
        echo self::source();
        exit;
    }

    /** https://llmstxt.org: where an agent finds the documentation. */
    public function llms(): never
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=300');
        echo "# Soportic Mailing\n\n"
            . "> Mass-mailing platform (contacts, lists, signup forms, newsletters, automations) for Soportic's projects. "
            . "Other platforms push contacts and events to it through a small REST API and embed its signup forms.\n\n"
            . "## Docs\n\n"
            . '- [Integration guide](' . url('integration.md') . "): how a platform integrates with Mailing: API key, contacts, lists, events for automations, consent rules, embedded signup forms, reliability, code in PHP, Python and TypeScript, and a checklist. Read it whole before writing integration code.\n";
        exit;
    }
}
