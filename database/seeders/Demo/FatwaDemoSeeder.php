<?php

namespace Database\Seeders\Demo;

use Illuminate\Support\Str;

/**
 * 10 Fatwa rulings: 7 published and 3 drafts (the two states the Fatwa module actually has).
 * Drafts are not visible on the public /fatwa page. Needs at least one user account (created_by).
 */
class FatwaDemoSeeder extends DemoModuleSeeder
{
    protected string $module = 'fatwa';
    protected string $table = 'fatwas';

    /** [title, category, icon, color, question, ruling, quran, hadith, status, days ago] */
    private const ITEMS = [
        ['Paying zakat on savings and SACCO shares', 'Zakat', 'bx-coin', '#059568',
            'Is zakat due on money kept in a SACCO or savings account?',
            'Zakat is due once savings reach the nisab and a full lunar year has passed. Shares and savings are added together with cash at hand, and 2.5% is paid.',
            'Qur\'an 9:103', 'Sahih al-Bukhari 1454', 'published', 90],
        ['Fasting while on long journeys', 'Fasting', 'bx-moon', '#2f7fa3',
            'May a traveller leave the fast of Ramadan?',
            'A traveller may delay the fast and make up the missed days later. If the journey is easy, fasting is better.',
            'Qur\'an 2:184', 'Sahih Muslim 1121', 'published', 82],
        ['Marriage without the guardian (wali)', 'Marriage', 'bx-heart', '#c9a500',
            'Is a nikah valid without the bride\'s guardian?',
            'The majority of scholars hold that a woman\'s marriage requires the consent of her wali. Where a wali refuses without a lawful reason, the matter is referred to the Qadhi.',
            'Qur\'an 2:232', 'Sunan Abi Dawud 2085', 'published', 74],
        ['Taking a bank loan to buy a home', 'Finance', 'bx-building-house', '#8a5a9e',
            'Is it permissible to take an interest-based loan to buy a house?',
            'Interest-based loans are prohibited. The Directorate advises Islamic financing arrangements such as murabaha or diminishing partnership where they are available.',
            'Qur\'an 2:275', 'Sahih Muslim 1598', 'published', 60],
        ['Dividing inheritance when a will exists', 'Inheritance', 'bx-pie-chart-alt', '#d9722b',
            'Can a will change the shares set by Islamic law?',
            'A bequest is allowed up to one third of the estate and not to an existing heir. The remaining estate is divided according to the fixed shares.',
            'Qur\'an 4:11-12', 'Sahih al-Bukhari 2742', 'published', 51],
        ['Caring for an orphan\'s property', 'Guardianship', 'bx-shield-quarter', '#136a3b',
            'What are the duties of a guardian over an orphan\'s wealth?',
            'The guardian must protect and develop the property, may take only a reasonable amount for genuine work, and hands everything over when the orphan reaches maturity.',
            'Qur\'an 4:6', 'Sahih al-Bukhari 2766', 'published', 33],
        ['Prayer at the workplace', 'Prayer', 'bx-time-five', '#5d6b62',
            'How should a Muslim employee keep the daily prayers at work?',
            'Prayers should be offered within their times. Agree a short break with the employer and use a clean, quiet place.',
            'Qur\'an 4:103', 'Sahih al-Bukhari 528', 'published', 18],
        ['Organ donation between relatives', 'Health', 'bx-plus-medical', '#c62828',
            'Is donating a kidney to a relative permissible?',
            'Under review by the Directorate. Draft position: permissible where it is voluntary, safe for the donor and there is real medical need.',
            'Qur\'an 5:32', null, 'draft', 6],
        ['Using crypto-currency for trade', 'Finance', 'bx-bitcoin', '#6a4c93',
            'Is trading in crypto-currency halal?',
            'Draft: the Directorate is gathering opinions from financial experts before issuing a ruling.',
            null, null, 'draft', 3],
        ['Cremation and burial rites', 'Funerals', 'bx-leaf', '#4a6b53',
            'What is the Islamic position on burial and cremation?',
            'Draft: burial is the established practice, with washing, shrouding, funeral prayer and burial as soon as possible.',
            'Qur\'an 80:21', 'Sunan Abi Dawud 3199', 'draft', 1],
    ];

    protected function seedRecords(): int
    {
        $creator = $this->kit->officerId();
        if (! $creator) {
            $this->say('Fatwa: no user account exists yet, so nothing was added (create the Director first: php artisan db:seed).', 'warn');

            return 0;
        }

        foreach (self::ITEMS as $i => [$title, $category, $icon, $color, $question, $ruling, $quran, $hadith, $status, $days]) {
            $when = $this->kit->daysAgo($days);

            $this->insert([
                'title' => $title,
                'slug' => 'demo-' . Str::slug($title),
                'question' => $question,
                'ruling' => '<p>' . e($ruling) . '</p>',
                'category' => $category,
                'icon' => $icon,
                'color' => $color,
                'quran_reference' => $quran,
                'hadith_reference' => $hadith,
                'youtube_url' => null,
                'status' => $status,
                'published_at' => $status === 'published' ? $when : null,
                'created_by' => $creator,
                'views_count' => $status === 'published' ? $this->kit->int(40, 900) : 0,
                'created_at' => $when,
            ]);
        }

        return count(self::ITEMS);
    }
}
