<?php

declare(strict_types=1);

namespace Mailing\Core;

/**
 * Small Markdown to HTML converter for the platform's own documents
 * (docs/integration.md): headings with anchors, paragraphs, lists (one level
 * of nesting, task boxes), fenced code, tables, **bold**, `code` and links.
 * Everything is escaped; raw HTML in the source is shown as text.
 */
final class Markdown
{
    /** @return array{html: string, toc: array<int, array{id: string, text: string}>} */
    public static function render(string $md): array
    {
        $lines = explode("\n", str_replace("\r\n", "\n", $md));
        $out = [];
        $toc = [];
        $para = [];
        $flush = static function () use (&$para, &$out): void {
            if ($para) {
                $out[] = '<p>' . self::inline(implode(' ', $para)) . '</p>';
                $para = [];
            }
        };
        $n = count($lines);
        for ($i = 0; $i < $n; $i++) {
            $line = $lines[$i];
            if (preg_match('/^```(\w*)\s*$/', $line, $m)) {
                $flush();
                $code = [];
                while (++$i < $n && !preg_match('/^```\s*$/', $lines[$i])) {
                    $code[] = $lines[$i];
                }
                $out[] = '<pre><code' . ($m[1] !== '' ? ' class="language-' . e($m[1]) . '"' : '') . '>' . e(implode("\n", $code)) . '</code></pre>';
                continue;
            }
            if (preg_match('/^(#{1,4})\s+(.+)$/', $line, $m)) {
                $flush();
                $level = strlen($m[1]);
                $id = self::slug($m[2]);
                if ($level === 2) {
                    $toc[] = ['id' => $id, 'text' => strip_tags(self::inline($m[2]))];
                }
                $out[] = "<h$level id=\"" . e($id) . '">' . self::inline($m[2]) . ($level > 1 ? ' <a class="anchor" href="#' . e($id) . '" aria-label="Link to this section">#</a>' : '') . "</h$level>";
                continue;
            }
            if (str_starts_with(trim($line), '|') && isset($lines[$i + 1]) && preg_match('/^\s*\|[\s:|-]+\|\s*$/', $lines[$i + 1])) {
                $flush();
                $head = self::cells($line);
                $i++;
                $rows = [];
                while ($i + 1 < $n && str_starts_with(trim($lines[$i + 1]), '|')) {
                    $rows[] = self::cells($lines[++$i]);
                }
                $h = '<div class="table"><table><thead><tr>' . implode('', array_map(static fn ($c) => '<th>' . self::inline($c) . '</th>', $head)) . '</tr></thead><tbody>';
                foreach ($rows as $r) {
                    $h .= '<tr>' . implode('', array_map(static fn ($c) => '<td>' . self::inline($c) . '</td>', $r)) . '</tr>';
                }
                $out[] = $h . '</tbody></table></div>';
                continue;
            }
            if (preg_match('/^(\s*)([-*]|\d+\.)\s+/', $line)) {
                $flush();
                $block = [];
                while ($i < $n && (preg_match('/^\s*([-*]|\d+\.)\s+/', $lines[$i]) || ($lines[$i] !== '' && preg_match('/^\s{2,}\S/', $lines[$i])))) {
                    $block[] = $lines[$i++];
                }
                $i--;
                $out[] = self::listHtml($block);
                continue;
            }
            if (trim($line) === '') {
                $flush();
                continue;
            }
            $para[] = trim($line);
        }
        $flush();
        return ['html' => implode("\n", $out), 'toc' => $toc];
    }

    /** @param string[] $block */
    private static function listHtml(array $block): string
    {
        $items = [];
        $base = strlen($block[0]) - strlen(ltrim($block[0]));
        $ordered = (bool) preg_match('/^\s*\d+\./', $block[0]);
        foreach ($block as $l) {
            $indent = strlen($l) - strlen(ltrim($l));
            if ($indent > $base && $items) {
                $items[count($items) - 1]['children'][] = substr($l, $base + 2);
            } elseif (preg_match('/^\s*(?:[-*]|\d+\.)\s+(.*)$/', $l, $m)) {
                $items[] = ['text' => $m[1], 'children' => []];
            } elseif ($items) {
                $items[count($items) - 1]['text'] .= ' ' . trim($l);
            }
        }
        $tag = $ordered ? 'ol' : 'ul';
        $h = "<$tag>";
        foreach ($items as $it) {
            $text = $it['text'];
            $box = '';
            if (preg_match('/^\[( |x)\]\s+(.*)$/i', $text, $m)) {
                $box = '<input type="checkbox" disabled' . (strtolower($m[1]) === 'x' ? ' checked' : '') . '> ';
                $text = $m[2];
            }
            $h .= '<li' . ($box ? ' class="task"' : '') . '>' . $box . self::inline($text) . ($it['children'] ? self::listHtml($it['children']) : '') . '</li>';
        }
        return $h . "</$tag>";
    }

    /** @return string[] */
    private static function cells(string $row): array
    {
        // "\|" is a literal pipe inside a cell (GitHub flavour).
        $cells = preg_split('/(?<!\\\\)\|/', trim(trim($row), '|')) ?: [];
        return array_map(static fn (string $c): string => trim(str_replace('\\|', '|', $c)), $cells);
    }

    public static function slug(string $text): string
    {
        $s = strtolower(preg_replace('/[`*\[\]()]/', '', $text) ?? '');
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    }

    private static function inline(string $text): string
    {
        $codes = [];
        $text = (string) preg_replace_callback('/`([^`]+)`/', static function ($m) use (&$codes) {
            $codes[] = '<code>' . e($m[1]) . '</code>';
            return "\x01" . (count($codes) - 1) . "\x01";
        }, $text);
        $text = e($text);
        $text = (string) preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', static function ($m) {
            $href = html_entity_decode($m[2], ENT_QUOTES);
            if (!preg_match('#^(https?://|\#|/)#', $href)) {
                return $m[0];
            }
            return '<a href="' . e($href) . '">' . $m[1] . '</a>';
        }, $text);
        $text = (string) preg_replace('#(?<!["=>])\bhttps?://[^\s<]+[^\s<.,;:)]#', '<a href="$0">$0</a>', $text);
        $text = (string) preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
        return (string) preg_replace_callback("/\x01(\d+)\x01/", static fn ($m) => $codes[(int) $m[1]], $text);
    }
}
