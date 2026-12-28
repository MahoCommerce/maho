<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Mage_Core_Model_Input_Filter_MaliciousCode::linkFilter', function (): void {
    beforeEach(function (): void {
        $this->filter = new Mage_Core_Model_Input_Filter_MaliciousCode();
    });

    it('preserves UTF-8 multi-byte characters when content contains a link', function (): void {
        // Regression: DOMDocument::loadHTML() read the input as ISO-8859-1 and wrote "ö" as "&Atilde;&para;"
        $result = $this->filter->linkFilter('<div>Grüße ö</div><a href="x">l</a>');

        expect($result)->toBe('<div>Grüße ö</div><a href="x" rel="noopener noreferrer" target="_blank">l</a>');
    });

    it('removes the document wrapper and keeps the head content', function (): void {
        $result = $this->filter->linkFilter(
            '<!DOCTYPE html><html><head><style>p{color:red}</style></head><body><p><a href="x">l</a></p></body></html>',
        );

        expect($result)->toBe('<style>p{color:red}</style><p><a href="x" rel="noopener noreferrer" target="_blank">l</a></p>');
    });

    it('returns a full document when the wrapper stays', function (): void {
        $result = $this->filter->linkFilter('<p>ö <a href="x">l</a></p>', false);

        expect($result)->toBe(
            '<html><head></head><body><p>ö <a href="x" rel="noopener noreferrer" target="_blank">l</a></p></body></html>',
        );
    });

    it('reads a full document as UTF-8 when a meta tag declares another charset', function (): void {
        $result = $this->filter->linkFilter('<meta charset="shift_jis"><a href="x">Grüße €</a>', false);

        expect($result)->toContain('<a href="x" rel="noopener noreferrer" target="_blank">Grüße €</a>');
    });

    it('keeps the rel values that a link already has', function (): void {
        $result = $this->filter->linkFilter('<a href="x" rel="nofollow noopener">l</a>');

        expect($result)->toContain('rel="nofollow noopener noreferrer"');
    });

    it('adds safe rel and target attributes to links', function (): void {
        $result = $this->filter->linkFilter('<a href="https://example.com">link</a>');

        expect($result)->toContain('rel="noopener noreferrer"')
            ->and($result)->toContain('target="_blank"');
    });

    it('returns input untouched when no link is present (fast path)', function (): void {
        $input = '<div>Grüße ö</div>';

        expect($this->filter->linkFilter($input))->toBe($input);
    });
});

describe('Mage_Core_Model_Input_Filter_MaliciousCode::filter with data:', function (): void {
    beforeEach(function (): void {
        $this->filter = new Mage_Core_Model_Input_Filter_MaliciousCode();
    });

    // Regression: an expression removed everything from "data:" to the next quote, across tags
    it('keeps the text after data:', function (string $html): void {
        $result = $this->filter->filter($html);

        expect(html_entity_decode($result, ENT_QUOTES | ENT_HTML5))->toBe($html);
    })->with([
        'quote in a later tag' => ['<p>Your personal data: name and phone.</p><p>More text.</p><p><a href="x">link</a></p>'],
        'word that ends in data' => ['<p>Metadata: see "notes".</p>'],
        'apostrophe' => ["<p>Data: the customer's name.</p>"],
        'code sample' => ['<pre><code>src="data:image/png"</code></pre>'],
        'image in a style' => ['<p style="background:url(data:image/png;base64,AA)">x</p>'],
    ]);

    it('keeps the text after data: next to a directive', function (): void {
        $html = '<p>Personal data: name.</p><p><a href="{{store url="contacts"}}">Contact</a></p>';

        expect($this->filter->filterPreservingDirectives($html, false, Mage::helper('cms')->getPageTemplateProcessor()))
            ->toBe($html);
    });

    it('removes a data: URL from a link, however it is written', function (string $attribute): void {
        expect($this->filter->filter("<a {$attribute}>x</a>"))->toBe('<a>x</a>');
    })->with([
        'double quotes' => ['href="data:text/html,ZZZ"'],
        'single quotes' => ["href='data:text/html,ZZZ'"],
        'no quotes' => ['href=data:text/html,ZZZ'],
        'mixed case' => ['href="DaTa:text/html,ZZZ"'],
        'leading space' => ['href=" data:text/html,ZZZ"'],
        'leading control character' => ["href=\"\x01data:text/html,ZZZ\""],
        'line break in the scheme' => ["href=\"da\nta:text/html,ZZZ\""],
        'encoded tab in the scheme' => ['href="da&#9;ta:text/html,ZZZ"'],
        'encoded letter' => ['href="&#100;ata:text/html,ZZZ"'],
        'encoded colon' => ['href="data&colon;text/html,ZZZ"'],
        'CSS escape' => ['href="data\x3atext/html,ZZZ"'],
    ]);

    it('removes only the data: URL from a srcset', function (): void {
        expect($this->filter->filter('<img srcset="data:image/png,ZZZ 1x, /b.png 2x">'))
            ->toBe('<img srcset="/b.png 2x" />');
    });
});

describe('Mage_Core_Model_Input_Filter_MaliciousCode::filterPreservingDirectives', function (): void {
    beforeEach(function (): void {
        $this->filter = new Mage_Core_Model_Input_Filter_MaliciousCode();
        // Preservation only happens for a renderer that resolves the directive, so every
        // "it preserves …" case has to name one.
        $this->renderer = Mage::helper('cms')->getPageTemplateProcessor();
    });

    it('preserves a directive whose nested quotes are invalid HTML attribute syntax', function (): void {
        // {{media url="..."}} inside an img src is what breaks under a plain filter() call:
        // the inner quotes end the attribute, and the directive comes back URL-encoded.
        $result = $this->filter->filterPreservingDirectives(
            '<p><img src="{{media url="wysiwyg/a.webp"}}" alt=""></p>',
            false,
            $this->renderer,
        );

        expect($result)->toContain('{{media url="wysiwyg/a.webp"}}')
            ->and($result)->not->toContain('%7B%7B');
    });

    it('preserves several directives independently', function (): void {
        $result = $this->filter->filterPreservingDirectives(
            '<p>{{store url="checkout/cart"}}</p><p>{{widget type="cms/widget_page_link"}}</p>',
            false,
            $this->renderer,
        );

        expect($result)->toContain('{{store url="checkout/cart"}}')
            ->and($result)->toContain('{{widget type="cms/widget_page_link"}}');
    });

    it('still strips markup wrapped in braces that is not a directive', function (): void {
        $result = $this->filter->filterPreservingDirectives('{{<script>alert(document.cookie)</script>}}');

        expect($result)->not->toContain('<script');
    });

    it('still strips markup smuggled into something that looks like a directive', function (): void {
        // Regression: a permissive mask body ('.*?') matched {{a<script>…}} as a "directive",
        // restored it verbatim, and \Maho\Filter\Template leaves an unknown directive in the
        // output as-is — so the script reached the page. The keyword must now be a real directive.
        $result = $this->filter->filterPreservingDirectives('{{a<script>alert(document.cookie)</script>}}');

        expect($result)->not->toContain('<script');
    });

    it('does not mask an unknown keyword, so it cannot break out of an attribute', function (): void {
        // Regression: excluding < and > from the mask body is not enough, because an HTML attribute
        // is closed by a quote, not by an angle bracket. {{a" onerror="alert(1)}} contains neither
        // < nor > yet matched the old pattern, was restored verbatim, and — the keyword being
        // unknown to \Maho\Filter\Template — reached the browser as a live onerror handler.
        $result = $this->filter->filterPreservingDirectives(
            '<img src="x" alt="{{a" onerror="alert(document.cookie)}}">',
            false,
            $this->renderer,
        );

        expect($result)->not->toContain('onerror');
    });

    it('does not mask a parameter that smuggles the opposite quote character', function (): void {
        // Regression: forbidding only the delimiting quote left the other one usable. A value in
        // single quotes could carry a double quote, which closes the enclosing src="…" — and
        // because the directive still resolves, the live handler survived into the rendered page.
        $result = $this->filter->filterPreservingDirectives(
            '<img src="{{media url=\'x" onerror="alert(document.domain)//\'}}">',
            false,
            $this->renderer,
        );

        expect($result)->not->toContain('onerror')
            ->and($this->renderer->filter($result))->not->toContain('onerror');
    });

    it('preserves directives written with either quote style', function (): void {
        foreach (['{{media url="wysiwyg/a.webp"}}', "{{skin url='images/logo.gif'}}"] as $directive) {
            expect($this->filter->filterPreservingDirectives('<p>' . $directive . '</p>', false, $this->renderer))
                ->toContain($directive);
        }
    });

    it('does not mask a parameter with a space after the equals sign', function (): void {
        // The tokenizer reads "foo= " as an empty value and onclick as a parameter of its own.
        $renderer = Mage::helper('catalog')->getPageTemplateProcessor();
        $result = $this->filter->filterPreservingDirectives(
            '<p>{{widget type="cms/widget_page_link" anchor_text="Click" foo= onclick=alert(document.domain)}}</p>',
            false,
            $renderer,
        );

        expect($renderer->filter($result))->not->toContain('onclick="');
    });

    it('does not mask a parameter value that the tokenizer splits differently', function (string $parameters): void {
        $renderer = Mage::helper('catalog')->getPageTemplateProcessor();
        $result = $this->filter->filterPreservingDirectives(
            '<p>{{widget type="cms/widget_page_link" anchor_text="Click" ' . $parameters . '}}</p>',
            false,
            $renderer,
        );

        expect($renderer->filter($result))->not->toContain('onclick="');
    })->with([
        'backslash before a quote' => ['foo="\\" b=" onclick=alert(1)//"'],
        'null byte' => ["foo=1\0onclick=alert(1)"],
        'form feed between two parameters' => ["foo=1\fb=\"x onclick=alert(1)\""],
        'name split by a space' => ['foo= on click=alert(1)'],
    ]);

    it('keeps a stray brace from joining a kept directive at render', function (string $html): void {
        $renderer = Mage::helper('catalog')->getPageTemplateProcessor();
        $result = $this->filter->filterPreservingDirectives($html, false, $renderer);

        expect($renderer->filter($result))->not->toContain('href="javascript');
    })->with([
        'stray directive start' => ['<p>{{ </p><p><a title="{{widget type="cms/widget_page_link" anchor_text="x" href="javascript:alert(1)"}}">Click</a></p>'],
        'third brace' => ['<p><a title="{{{widget type="cms/widget_page_link" anchor_text="x" href="javascript:alert(1)"}}">Click</a></p>'],
    ]);

    it('preserves a widget whose quoted value holds a backslash', function (): void {
        $directive = '{{widget type="cms/widget_page_link" anchor_text="AC\\DC"}}';
        $renderer = Mage::helper('catalog')->getPageTemplateProcessor();

        expect($this->filter->filterPreservingDirectives('<p>' . $directive . '</p>', false, $renderer))
            ->toContain($directive);
    });

    it('encodes a stray brace also in content that keeps no directive', function (): void {
        // The API puts the content of a CMS block into a page before it resolves the directives of the page.
        expect($this->filter->filterPreservingDirectives('<p>{{ </p>', false, $this->renderer))
            ->not->toContain('{');
    });

    it('does not mask a real keyword followed by a quote instead of a parameter', function (): void {
        $result = $this->filter->filterPreservingDirectives(
            '<img src="x" alt="{{media" onerror="alert(document.cookie)}}">',
            false,
            $this->renderer,
        );

        expect($result)->not->toContain('onerror');
    });

    it('does not mask directives that render verbatim when no template variables are set', function (): void {
        // var/depend/if return the construction as-authored when nothing is assigned — which is
        // exactly the CMS/catalog case — so their quotes must never be hidden from the filter.
        foreach (['var', 'depend', 'if'] as $keyword) {
            $result = $this->filter->filterPreservingDirectives(
                '<img src="x" alt="{{' . $keyword . ' a" onerror="alert(document.cookie)}}">',
                false,
                $this->renderer,
            );

            expect($result)->not->toContain('onerror');
        }
    });

    it('masks the directives the given renderer resolves', function (): void {
        $renderer = Mage::helper('cms')->getPageTemplateProcessor();

        foreach (Mage_Core_Model_Input_Filter_MaliciousCode::DIRECTIVE_KEYWORDS as $keyword) {
            // The CMS processor implements every keyword on the list.
            expect(is_callable([$renderer, $keyword . 'Directive']))->toBeTrue();
            expect($this->filter->filterPreservingDirectives('{{' . $keyword . ' path="a/b"}}', false, $renderer))
                ->toContain('{{' . $keyword . ' path="a/b"}}');
        }
    });

    it('does not mask a directive the renderer cannot resolve', function (): void {
        // Regression: the keyword allowlist was global, but which directives resolve is a property
        // of the renderer. The catalog processor implements only a few directives, so masking
        // {{config …}} in a product description emitted it verbatim on the storefront — and since
        // onerror="alert(1)" is itself a well-formed parameter, it survived as a live handler.
        $renderer = Mage::helper('catalog')->getPageTemplateProcessor();

        foreach (['config', 'block', 'layout', 'customvar'] as $keyword) {
            expect(is_callable([$renderer, $keyword . 'Directive']))->toBeFalse();

            $result = $this->filter->filterPreservingDirectives(
                '<img src="x" alt="{{' . $keyword . ' path="a" onerror="alert(document.cookie)"}}">',
                false,
                $renderer,
            );

            expect($result)->not->toContain('onerror');
        }
    });

    it('does not mask a resolvable directive that carries an event handler parameter', function (): void {
        // Regression: rule (1) vets the keyword and rule (2) required well-formed parameters, but
        // onerror="alert(1)" is itself a well-formed parameter — so {{media url="a" onerror="…"}}
        // cleared both and was restored unsanitized. The CMS renderer resolves {{media}} and drops
        // the extra parameter, but any path that emits instead of resolving handed the browser a
        // live handler: the parser ends alt="…" at the directive's first quote and reads onerror as
        // the next attribute of the tag.
        foreach (Mage_Core_Model_Input_Filter_MaliciousCode::DIRECTIVE_KEYWORDS as $keyword) {
            $result = $this->filter->filterPreservingDirectives(
                '<img src="x" alt="{{' . $keyword . ' url="a.jpg" onerror="alert(document.cookie)"}}">',
                false,
                $this->renderer,
            );

            expect($result)->not->toContain('onerror');
        }
    });

    it('still masks a parameter merely starting with the letters on', function (): void {
        // Only `on` + letters is a handler; a widget parameter such as on_sale must keep working.
        $result = $this->filter->filterPreservingDirectives(
            '{{widget type="cms/widget_page_link" on_sale="1"}}',
            false,
            $this->renderer,
        );

        expect($result)->toContain('{{widget type="cms/widget_page_link" on_sale="1"}}');
    });

    it('still preserves the directives the catalog renderer does resolve', function (): void {
        $renderer = Mage::helper('catalog')->getPageTemplateProcessor();
        $result = $this->filter->filterPreservingDirectives(
            '<img src="{{media url="wysiwyg/a.webp"}}" alt="">',
            false,
            $renderer,
        );

        expect($result)->toContain('{{media url="wysiwyg/a.webp"}}');
    });

    it('preserves nothing when no renderer is given', function (): void {
        // Regression: the no-renderer default used to mask media/skin/store on the assumption that
        // something downstream would resolve them. A caller with no renderer has no such path —
        // that is how the product alert email shipped a live onerror handler.
        expect($this->filter->filterPreservingDirectives('<img src="{{media url="x" onerror="alert(1)"}}">'))
            ->not->toContain('onerror');
    });

    it('removes quote-bearing directives a render path will not resolve', function (): void {
        $stripped = Mage_Core_Model_Input_Filter_MaliciousCode::stripDirectives(
            '<img src="{{media url="x.jpg" onerror="alert(1)"}}">',
        );

        expect($stripped)->not->toContain('onerror')
            ->and($stripped)->not->toContain('{{media')
            ->and(Mage_Core_Model_Input_Filter_MaliciousCode::stripDirectives(null))->toBe('');
    });

    it('leaves quote-free template syntax as the literal text the author typed', function (): void {
        // Only the quotes let an unresolved directive escape its attribute, so inert constructions
        // are kept — a page documenting template syntax should not silently lose its examples.
        expect(Mage_Core_Model_Input_Filter_MaliciousCode::stripDirectives('Use {{name}} here'))
            ->toBe('Use {{name}} here');
    });

    it('still strips malicious markup around a preserved directive', function (): void {
        $result = $this->filter->filterPreservingDirectives(
            '<p onclick="alert(1)">{{media url="wysiwyg/a.webp"}}</p><iframe src="//evil.test"></iframe>',
            false,
            $this->renderer,
        );

        expect($result)->toContain('{{media url="wysiwyg/a.webp"}}')
            ->and($result)->not->toContain('onclick')
            ->and($result)->not->toContain('<iframe');
    });

    it('leaves links alone by default', function (): void {
        $result = $this->filter->filterPreservingDirectives('<a href="/checkout/cart">Cart</a>');

        expect($result)->not->toContain('target="_blank"');
    });

    it('applies the link filter when asked', function (): void {
        $result = $this->filter->filterPreservingDirectives('<a href="/checkout/cart">Cart</a>', true);

        expect($result)->toContain('target="_blank"')
            ->and($result)->toContain('rel="noopener noreferrer"');
    });

    it('preserves a directive even when the link filter runs', function (): void {
        // linkFilter() parses and serializes the HTML, so the mask token has to survive that too.
        $result = $this->filter->filterPreservingDirectives(
            '<p><img src="{{media url="wysiwyg/a.webp"}}" alt=""></p><a href="/x">l</a>',
            true,
            $this->renderer,
        );

        expect($result)->toContain('{{media url="wysiwyg/a.webp"}}');
    });

    it('handles null and empty content', function (): void {
        expect($this->filter->filterPreservingDirectives(null))->toBe('')
            ->and($this->filter->filterPreservingDirectives(''))->toBe('');
    });
});

describe('Mage_Core_Model_Input_Filter_MaliciousCode::describeRemoved', function (): void {
    beforeEach(function (): void {
        $this->filter = new Mage_Core_Model_Input_Filter_MaliciousCode();
        $this->renderer = Mage::helper('cms')->getBlockTemplateProcessor();
    });

    /** Sanitize $content the way a save does. Return the list of removals. */
    function describeSanitized(object $test, string $content): array
    {
        return Mage_Core_Model_Input_Filter_MaliciousCode::describeRemoved(
            $content,
            (string) $test->filter->filterPreservingDirectives($content, false, $test->renderer),
        );
    }

    it('reports an iframe that the sanitizer drops', function (): void {
        // The W3C baseline of the sanitizer does not list <iframe>.
        $removed = describeSanitized($this, '<p>Video</p><iframe src="https://example.com/v"></iframe>');

        expect($removed)->toBe(['<iframe>']);
    });

    it('names only the outermost element it removed', function (): void {
        // The removal of <form> also removes <fieldset> and <input>. One name is enough.
        $removed = describeSanitized(
            $this,
            '<p>a</p><form action="/x"><fieldset><input name="q"></fieldset></form>',
        );

        expect($removed)->toBe(['<form>']);
    });

    it('reports a dropped script tag', function (): void {
        expect(describeSanitized($this, '<p>a</p><script>alert(1)</script>'))->toContain('<script>');
    });

    it('reports a stripped event handler attribute', function (): void {
        expect(describeSanitized($this, '<p onclick="alert(1)">a</p>'))->toContain('onclick on <p>');
    });

    it('says nothing about content the sanitizer keeps whole', function (): void {
        $content = '<h2>Title</h2><p class="lead">Text with <strong>bold</strong> and a '
            . '<a href="/checkout/cart" title="Cart">link</a>.</p>'
            . '<ul><li>One</li><li>Two</li></ul>'
            . '<div class="promo" data-autoplay="true"><img src="/media/a.jpg" alt="A"></div>';

        expect(describeSanitized($this, $content))->toBe([]);
    });

    it('says nothing about a directive the sanitizer preserves', function (): void {
        $content = '<p><img src="{{media url="wysiwyg/a.webp"}}" alt=""></p>';

        expect(describeSanitized($this, $content))->toBe([]);
    });

    it('handles empty content', function (): void {
        expect(Mage_Core_Model_Input_Filter_MaliciousCode::describeRemoved('', ''))->toBe([]);
    });
});
