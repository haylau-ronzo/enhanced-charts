<?php

declare(strict_types=1);

namespace EnhancedCharts\Renderer;

use function htmlspecialchars_decode;
use function str_replace;
use function strip_tags;
use function trim;

use const ENT_QUOTES;

final class NameText
{
    /**
     * Convert webtrees fullName()/name['full'] HTML to text for formatting.
     * Strip webtrees markup first, then undo exactly one layer of e().
     * Never use on raw GEDCOM/name parts; escape the result at HTML output.
     */
    public static function fromHtml(string $html): string
    {
        // webtrees represents nickname quotation marks with <q> elements.
        $html = str_replace(['<q class="wt-nickname">', '</q>'], '&quot;', $html);

        return trim(htmlspecialchars_decode(strip_tags($html), ENT_QUOTES));
    }
}
