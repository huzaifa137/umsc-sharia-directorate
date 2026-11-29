<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Guards the dictionaries in resources/lang/*.json against the problems the
 * old system had (missing keys, raw keys / underscores leaking into the UI).
 */
class TranslationDictionariesTest extends TestCase
{
    private function load(string $code): array
    {
        $path = dirname(__DIR__, 2) . "/resources/lang/{$code}.json";
        $this->assertFileExists($path);
        $data = json_decode(file_get_contents($path), true);
        $this->assertIsArray($data, "{$code}.json is not valid JSON");

        return $data;
    }

    public function test_arabic_and_swahili_have_exactly_the_same_keys(): void
    {
        $ar = array_keys($this->load('ar'));
        $sw = array_keys($this->load('sw'));

        $this->assertSame([], array_values(array_diff($ar, $sw)), 'Keys missing from sw.json');
        $this->assertSame([], array_values(array_diff($sw, $ar)), 'Keys missing from ar.json');
    }

    public function test_no_translation_is_empty_or_a_dotted_key(): void
    {
        foreach (['ar', 'sw'] as $code) {
            foreach ($this->load($code) as $english => $translation) {
                $this->assertNotSame('', trim($translation), "{$code}: empty translation for '{$english}'");
                $this->assertDoesNotMatchRegularExpression(
                    '/^[a-z]+(\.[a-z_]+)+$/',
                    $translation,
                    "{$code}: '{$english}' looks like a raw key"
                );
            }
        }
    }

    public function test_placeholders_match_between_source_and_translation(): void
    {
        foreach (['ar', 'sw'] as $code) {
            foreach ($this->load($code) as $english => $translation) {
                preg_match_all('/\{\d+\}/', $english, $a);
                preg_match_all('/\{\d+\}/', $translation, $b);
                $x = $a[0]; $y = $b[0]; sort($x); sort($y);
                $this->assertSame($x, $y, "{$code}: placeholder mismatch in '{$english}'");
            }
        }
    }

    public function test_every_javascript_string_is_translated_in_both_languages(): void
    {
        $path = dirname(__DIR__, 2) . '/resources/lang/js-strings.json';
        $this->assertFileExists($path);
        $strings = json_decode(file_get_contents($path), true);
        $this->assertIsArray($strings);

        foreach (['ar', 'sw'] as $code) {
            $dictionary = $this->load($code);
            foreach ($strings as $english) {
                $this->assertArrayHasKey($english, $dictionary, "{$code}.json lacks JS string '{$english}'");
            }
        }
    }
}
