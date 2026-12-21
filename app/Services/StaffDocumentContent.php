<?php

namespace App\Services;

use HTMLPurifier;
use HTMLPurifier_Config;

class StaffDocumentContent
{
    public function sanitize(string $html): string
    {
        $config = HTMLPurifier_Config::createDefault();
        $config->set('Cache.DefinitionImpl', null);
        $config->set('HTML.AllowedElements', [
            'p', 'div', 'span', 'br', 'strong', 'b', 'em', 'i', 'u', 's',
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li',
            'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'blockquote',
        ]);
        $config->set('HTML.AllowedAttributes', ['*.style', 'td.colspan', 'td.rowspan', 'th.colspan', 'th.rowspan']);
        $config->set('CSS.AllowedProperties', [
            'font-weight', 'font-style', 'text-decoration', 'text-align',
            'font-size', 'font-family', 'color', 'background-color',
        ]);

        return (new HTMLPurifier($config))->purify($html);
    }
}
