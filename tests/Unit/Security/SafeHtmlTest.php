<?php

namespace Tests\Unit\Security;

use App\Support\SafeHtml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS - Security: the note cleaner (SafeHtml)
//  Location: tests/Unit/Security/SafeHtmlTest.php
//
//  Notes on the Sales / Revenues / Expenses / Profitability dashboards and the
//  study introduction are saved as HTML and shown to other users. SafeHtml must
//  remove everything that could run code, and keep the formatting users want.
// ══════════════════════════════════════════════════════════════════
#[Group('security')]
class SafeHtmlTest extends TestCase
{
    /** @return array<string,array{0:string}> */
    public static function attacks(): array
    {
        return [
            'script tag'               => ['<script>alert(1)</script>hello'],
            'image error handler'      => ['<img src=x onerror=alert(1)>'],
            'click handler'            => ['<p onclick="steal()">p</p>'],
            'javascript link'          => ['<a href="javascript:alert(1)">x</a>'],
            'javascript link, spaced'  => ["<a href=\"java\tscript:alert(1)\">x</a>"],
            'javascript link, encoded' => ['<a href="java&#x09;script:alert(1)">x</a>'],
            'javascript link, upper'   => ['<a href="JaVaScRiPt:alert(1)">x</a>'],
            'data html link'           => ['<a href="data:text/html;base64,PHNjcmlwdD4=">x</a>'],
            'svg onload'               => ['<svg onload=alert(1)><circle/></svg>'],
            'math link'                => ['<math><mi xlink:href="javascript:alert(1)">x</mi></math>'],
            'iframe'                   => ['<iframe src="https://evil.example"></iframe>'],
            'object'                   => ['<object data="x"></object>'],
            'embed'                    => ['<embed src="x">'],
            'form'                     => ['<form action="https://evil.example"><input name=p></form>'],
            'style tag'                => ['<style>body{display:none}</style>t'],
            'style url'                => ['<div style="background:url(javascript:alert(1))">t</div>'],
            'style expression'         => ['<div style="width:expression(alert(1))">t</div>'],
            'nested script trick'      => ['<<script>script>alert(1)<</script>/script>'],
            'body onload'              => ['<body onload=alert(1)>t'],
            'meta refresh'             => ['<meta http-equiv="refresh" content="0;url=https://evil.example">'],
            'base tag'                 => ['<base href="https://evil.example/">'],
            'image data html'          => ['<img src="data:text/html;base64,AAAA">'],
            'autofocus handler'        => ['<div onfocus=alert(1) tabindex=0 autofocus>t</div>'],
        ];
    }

    #[DataProvider('attacks')]
    public function test_nothing_that_can_run_code_survives(string $attack): void
    {
        $clean = strtolower(SafeHtml::clean($attack));

        foreach (['<script', '<iframe', '<object', '<embed', '<form', '<svg', '<math', '<style', '<meta', '<base', ' on', 'javascript', 'expression', 'data:text', 'url('] as $bad) {
            $this->assertStringNotContainsString($bad, $clean, "'{$bad}' survived cleaning of: {$attack}");
        }
    }

    public function test_the_formatting_the_editors_make_is_kept(): void
    {
        foreach ([
            '<b>bold</b> <i>it</i> <u>under</u>',
            '<ul><li>a</li><li>b</li></ul>',
            '<ol><li>1</li></ol>',
            '<h1>Title</h1><h2>Sub</h2>',
            '<p>one</p><br><p>two</p>',
            '<font color="#ff0000" size="3">red</font>',
            '<span style="background-color: yellow">marked</span>',
            '<table><tr><td style="border: 1px solid #374151; padding: 8px">c</td></tr></table>',
            '<a href="https://example.com/p" rel="noopener noreferrer nofollow" target="_blank">link</a>',
            '<img src="data:image/png;base64,AAAA" alt="a">',
        ] as $good) {
            $this->assertSame($good, SafeHtml::clean($good), "Harmless formatting was changed: {$good}");
        }
    }

    public function test_text_in_arabic_and_symbols_survive(): void
    {
        $this->assertSame('مرحبا <b>عالم</b> &amp; 5 &lt; 6', SafeHtml::clean('مرحبا <b>عالم</b> & 5 < 6'));
    }

    public function test_dangerous_parts_are_removed_but_the_text_stays(): void
    {
        $this->assertSame('hello', SafeHtml::clean('<script>alert(1)</script>hello'));
        $this->assertSame('<p>p</p>', SafeHtml::clean('<p onclick="x()">p</p>'));
        $this->assertSame('<div style="color: red; font-size: 12px">t</div>', SafeHtml::clean('<div style="color:red;background:url(javascript:alert(1));font-size:12px">t</div>'));
        $this->assertSame('x', SafeHtml::clean('<custom-tag>x</custom-tag>'));
    }

    public function test_links_open_safely(): void
    {
        $out = SafeHtml::clean('<a href="https://example.com">x</a>');
        $this->assertStringContainsString('rel="noopener noreferrer nofollow"', $out);
        $this->assertStringContainsString('target="_blank"', $out);
    }

    public function test_empty_and_missing_text_give_an_empty_string(): void
    {
        $this->assertSame('', SafeHtml::clean(null));
        $this->assertSame('', SafeHtml::clean(''));
        $this->assertSame('', SafeHtml::clean("  \n "));
    }

    public function test_cleaning_twice_changes_nothing(): void
    {
        foreach (self::attacks() as [$attack]) {
            $once = SafeHtml::clean($attack);
            $this->assertSame($once, SafeHtml::clean($once), "Not stable for: {$attack}");
        }
    }
}
