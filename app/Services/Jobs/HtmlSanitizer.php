<?php

namespace App\Services\Jobs;

/**
 * Job descriptions come from third parties. Parse the markup with a real HTML parser and rebuild it from an allowlist:
 * formatting tags only, no attributes at all, script-like elements dropped with their content, everything else unwrapped to text.
 */
class HtmlSanitizer
{
    private const ALLOWED = ['p', 'br', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'h2', 'h3', 'h4', 'blockquote'];
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'form', 'textarea', 'select', 'button', 'link', 'meta', 'base', 'title', 'head', 'applet', 'frame', 'frameset'];

    public static function clean(?string $html): string
    {
        if (blank($html)) { return ''; }
        $prev = libxml_use_internal_errors(true);
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<?xml encoding="UTF-8"><html><body><div id="r">'.$html.'</div></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('r');
        if (! $root) { return e(strip_tags($html)); }

        return trim(self::render($root));
    }

    private static function render(\DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $c) {
            if ($c instanceof \DOMText) {
                $out .= htmlspecialchars($c->nodeValue, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            } elseif ($c instanceof \DOMElement) {
                $name = strtolower($c->nodeName);
                if (in_array($name, self::DROP, true)) { continue; }
                $inner = self::render($c);
                if ($name === 'br') { $out .= '<br>'; }
                elseif (in_array($name, self::ALLOWED, true)) { $out .= "<$name>$inner</$name>"; }
                else { $out .= $inner; }
            }
        }

        return $out;
    }
}
