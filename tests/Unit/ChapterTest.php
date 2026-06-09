<?php

use PHPUnit\Framework\TestCase;

class ChapterTest extends TestCase
{
    public function test_count_words_returns_zero_for_empty_string(): void
    {
        $this->assertSame(0, Fictbase_Chapter::count_words(''));
    }

    public function test_count_words_counts_plain_text(): void
    {
        $this->assertSame(5, Fictbase_Chapter::count_words('The quick brown fox jumps'));
    }

    public function test_count_words_strips_html_tags(): void
    {
        $html = '<p>Hello <strong>world</strong> from <em>fiction</em></p>';
        $this->assertSame(4, Fictbase_Chapter::count_words($html));
    }

    public function test_count_words_handles_extra_whitespace(): void
    {
        $this->assertSame(3, Fictbase_Chapter::count_words('  one   two   three  '));
    }

    public function test_count_words_strips_script_tags(): void
    {
        $content = 'Hello <script>alert("xss")</script> world';
        $this->assertSame(2, Fictbase_Chapter::count_words($content));
    }
}
