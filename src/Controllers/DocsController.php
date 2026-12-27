<?php

declare(strict_types=1);

namespace Mailing\Controllers;

use Mailing\Core\Markdown;
use Mailing\Core\View;

/**
 * Public developer documentation: the integration guides for other platforms
 * and the AI agents that build them (/integration, /integration/support, their
 * .md versions and /llms.txt). The sources are docs/integration.md and
 * docs/integration-support.md; links to the production URL are rewritten to
 * this instance's.
 */
final class DocsController
{
    private const CANONICAL = 'https://connecta.soportic.es';

    /** A guide (docs/integration.md or docs/integration-support.md) with this instance's URL. */
    public static function source(string $file = 'integration'): string
    {
        $md = (string) file_get_contents(BASE_PATH . '/docs/' . $file . '.md');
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

    public function support(): never
    {
        $doc = Markdown::render(self::source('integration-support'));
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: public, max-age=300');
        header('Link: <' . url('integration/support.md') . '>; rel="alternate"; type="text/markdown"');
        echo View::render('docs/integration', ['doc' => $doc, 'mdPath' => 'integration/support.md', 'htmlPath' => 'integration/support',
            'pageTitle' => 'Support integration guide',
            'pageDesc' => 'How a platform sends its users\' support tickets to the Soportic Connecta unified inbox and shows the answers: API key, endpoints, webhooks, attachments and code. Written for developers and AI coding agents.'], null);
        exit;
    }

    public function supportMarkdown(): never
    {
        header('Content-Type: text/markdown; charset=utf-8');
        header('Cache-Control: public, max-age=300');
        echo self::source('integration-support');
        exit;
    }

    /** https://llmstxt.org: where an agent finds the documentation. */
    public function llms(): never
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=300');
        echo "# Soportic Connecta\n\n"
            . "> Soportic's hub for its platforms: mass mailing (contacts, lists, signup forms, newsletters, automations) and a unified support inbox (tickets from every connected platform). "
            . "Other platforms push contacts, events and support tickets to it through a small REST API, with one API key per platform.\n\n"
            . "## Docs\n\n"
            . '- [Mailing integration guide](' . url('integration.md') . "): how a platform integrates with the mailing: API key, contacts, lists, events for automations, consent rules, embedded signup forms, reliability, code in PHP, Python and TypeScript, and a checklist. Read it whole before writing integration code.\n"
            . '- [Support integration guide](' . url('integration/support.md') . "): how a platform forwards its users' support tickets to the unified inbox and delivers the team's answers back through its own tables and notifications (webhooks), with code in PHP, Python and TypeScript and a checklist. The integration only touches the platform's backend and admin panel: the app and the user panels must not change.\n";
        exit;
    }
}
