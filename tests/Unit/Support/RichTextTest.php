<?php

namespace Tests\Unit\Support;

use App\Support\RichText;
use PHPUnit\Framework\TestCase;

/** Server-side cleaning of rich text (D-18: HTML Purifier) for notes and Help articles. */
class RichTextTest extends TestCase
{
    public function test_scripts_handlers_and_unsafe_links_are_removed(): void
    {
        $clean = RichText::clean('<p onclick="x()">Hi <script>alert(1)</script><a href="javascript:alert(1)">a</a> <a href="https://example.test">b</a><iframe src="https://example.test"></iframe></p>');
        $this->assertSame('<p>Hi <a>a</a> <a href="https://example.test" rel="nofollow noreferrer noopener" target="_blank">b</a></p>', $clean['html']);
        $this->assertSame('Hi a b', $clean['text']);
    }

    public function test_quill_lists_become_real_lists(): void
    {
        $clean = RichText::clean('<ol><li data-list="bullet"><span class="ql-ui" contenteditable="false"></span>One</li><li data-list="bullet">Two</li><li data-list="ordered">First</li></ol>');
        $this->assertSame('<ul><li>One</li><li>Two</li></ul><ol><li>First</li></ol>', $clean['html']);
    }

    public function test_plain_text_keeps_its_paragraphs_and_is_escaped(): void
    {
        $clean = RichText::clean("Rent ₹25,000 & more\nsecond line\n\nNew paragraph");
        $this->assertSame("<p>Rent ₹25,000 &amp; more<br>\nsecond line</p><p>New paragraph</p>", $clean['html']);
        $this->assertSame("Rent ₹25,000 & more\nsecond line\nNew paragraph", $clean['text']);
    }

    public function test_images_only_in_help_and_only_from_help_media(): void
    {
        $id = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
        $this->assertSame('<p>x</p>', RichText::clean('<p>x<img src="/help/media/'.$id.'" alt="a"></p>', 'notes')['html'], 'Notes have no images.');
        $this->assertSame('<p>x<img src="/help/media/'.$id.'" alt="a"></p>', RichText::clean('<p>x<img src="/help/media/'.$id.'" alt="a"><img src="https://evil.test/a.png" alt="b"><img src="data:image/png;base64,AAAA" alt="c"></p>', 'help')['html']);
    }

    public function test_empty_editor_content_is_empty(): void
    {
        $this->assertSame(['html' => '', 'text' => ''], RichText::clean('<p><br></p>'));
        $this->assertSame(['html' => '', 'text' => ''], RichText::clean(null));
    }
}
