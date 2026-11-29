# Languages (English · العربية · Kiswahili)

English is the default. Visitors switch with the language menu (top bar, login,
public site, forms). The choice is stored in the session **and** a one-year cookie
(`umsc_locale`), so it survives logout and browser restarts.

## How it works
1. `SetLocale` picks the language: session → cookie → default (`config/languages.php`).
2. Views are written in plain English. No `__()` calls, no keys.
3. `TranslateResponse` runs the finished HTML through `App\Services\HtmlTranslator`,
   which swaps text nodes, placeholders, titles, button values and `Swal`/`alert`
   strings for the entry in `resources/lang/<code>.json`.
4. Anything **not** in the dictionary stays English. It never shows a key or underscore.
5. For Arabic the translator sets `lang="ar" dir="rtl"` and loads
   `public/css/umsc-language.css`, which switches off `letter-spacing` and uppercase
   so Arabic letters stay joined.

## Adding or fixing a translation
Edit `resources/lang/ar.json` **and** `sw.json` (same key in both; a unit test enforces it):

```json
"Save changes": "حفظ التغييرات"
```
* The key is the exact English text as it appears on the page (HTML entities are fine).
* A trailing `:` or `…` is handled automatically (`"Name"` also translates `"Name:"`).
* Variable text: `{1}` = any text, `{#1}` = a number. Keep the same placeholders in
  every language, e.g. `"Step {1}": "الخطوة {1}"`.
* Values are plain text: write `©` or `“ ”`, not `&copy;`.

## Text shown by JavaScript
Strings created in `public/js/*.js` are not in the page HTML. Wrap them as
`UMSC_T('English text')` and add the English text to `resources/lang/js-strings.json`
(plus both dictionaries). Concatenated sentences (`'Runs for ' + n + ' months'`)
cannot be translated this way; build them as one string with a placeholder instead.
The dashboard charts keep their own small dictionary (`public/js/umsc-dashboard.js`),
which follows the server language.

## Adding a language
Add an entry to `config/languages.php` (`code`, `native`, `short`, `dir`) and create
`resources/lang/<code>.json`. Nothing else.

## Not translated on purpose
* Printable / previewed certificates (`translate_except` in the config): official documents.
* Proper names such as tribe names; Qur'an quotations use the Arabic text in `ar.json`.

## Needs native-speaker review
* Guardianship: Arabic *الوصاية* vs *الولاية*; Swahili *Uwalii*.
* Converts: Arabic *المهتدون الجدد*; Swahili *Waliosilimu*.
* Inheritance: Swahili *Mirathi*; Directorate: *مديرية الشريعة* (matches certificates).
* The Qur'an citation for "And fear Allah and know that Allah is All-Aware of everything"
  is labelled 2:282 on the site, but the wording matches 2:231. Check which is intended.
* All Swahili entries written during this migration, and the Arabic legal wording.
