<?php

namespace Tests\Feature;

use Tests\TestCase;

class LanguageSwitchTest extends TestCase
{
    public function test_default_language_is_english_ltr(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('lang="en"', $html);
        $this->assertStringContainsString('dir="ltr"', $html);
    }

    public function test_switching_to_arabic_sets_rtl_and_remembers_choice(): void
    {
        $this->get('/language/ar')->assertRedirect()->assertCookie('umsc_locale', 'ar');

        $html = $this->withUnencryptedCookie('umsc_locale', 'ar')->get('/login')->getContent();

        $this->assertStringContainsString('lang="ar"', $html);
        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('umsc-language.css', $html);
    }

    public function test_swahili_is_ltr(): void
    {
        $html = $this->withUnencryptedCookie('umsc_locale', 'sw')->get('/login')->getContent();

        $this->assertStringContainsString('lang="sw"', $html);
        $this->assertStringContainsString('dir="ltr"', $html);
    }

    public function test_unsupported_language_is_rejected(): void
    {
        $this->get('/language/xx')->assertNotFound();
    }

    public function test_unknown_cookie_value_falls_back_to_english(): void
    {
        $html = $this->withUnencryptedCookie('umsc_locale', 'zz')->get('/login')->getContent();

        $this->assertStringContainsString('lang="en"', $html);
    }

    public function test_every_page_has_a_language_switcher(): void
    {
        $this->get('/login')->assertSee('data-lang-switcher', false);
    }
}
