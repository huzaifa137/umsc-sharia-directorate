<?php

namespace Database\Seeders\Demo;

use Illuminate\Support\Str;

/**
 * 10 Consultancy requests spread over every workflow stage:
 * submitted, under review, reviewed, approved, completed and rejected. No images needed.
 */
class ConsultancyDemoSeeder extends DemoModuleSeeder
{
    protected string $module = 'consultancy';
    protected string $table = 'consultancy_applications';

    protected array $childTables = ['consultancy_search_index' => 'reference_id'];

    private const PLAN = [
        ['accomplished', 74, 'family'], ['approved', 41, 'business'], ['approved', 26, 'property'],
        ['reviewed', 15, 'financial'], ['reviewed', 9, 'religious'],
        ['under_review', 6, 'employment'], ['under_review', 3, 'educational'],
        ['submitted', 2, 'social'], ['submitted', 1, 'health'],
        ['rejected', 38, 'other'],
    ];

    private const SUBJECT = [
        'family' => ['Care of an elderly parent shared between siblings', 'Dividing household responsibilities fairly after marriage'],
        'business' => ['Is a profit-sharing arrangement with a partner permissible?', 'Starting a halal poultry business with borrowed capital'],
        'property' => ['Selling family land held jointly with brothers', 'Renting out a house to a non-Muslim tenant'],
        'financial' => ['Paying zakat on savings kept in a SACCO', 'Taking a loan to pay school fees'],
        'religious' => ['Performing missed prayers after a long illness', 'Fasting while travelling for work'],
        'employment' => ['Working at a place where prayer time is not allowed', 'Salary deductions that are not explained'],
        'educational' => ['Sending a daughter to a mixed boarding school', 'Funding a madrasa from community contributions'],
        'social' => ['Reconciling two families after a long dispute', 'Hosting a community iftar with mixed attendance'],
        'health' => ['Fasting while receiving long-term treatment', 'Organ donation within the family'],
        'other' => ['General question for the Directorate', 'Request for a written opinion'],
    ];

    protected function seedRecords(): int
    {
        $k = $this->kit;
        $stage = ['submitted' => 0, 'under_review' => 1, 'reviewed' => 2, 'approved' => 3, 'accomplished' => 4, 'rejected' => 1];

        foreach (self::PLAN as $i => [$status, $days, $type]) {
            $created = $k->daysAgo($days);
            $place = $k->place($i + 4);
            $gender = $i % 2 === 0 ? 'male' : 'female';
            $given = $k->given($gender, $i, 12);
            $sur = $k->surname($i, 13);
            $name = "{$given} {$sur}";
            $subject = self::SUBJECT[$type][$i % 2];
            $level = $stage[$status];
            $reviewer = $k->officerId();
            $id = 'CON-' . $created->format('dmy') . '-' . strtoupper(Str::random(6));

            $row = [
                'application_id' => $id,
                'status' => $status,
                'applicant_name' => $name, 'applicant_phone' => $k->phone(), 'applicant_email' => $k->email($given, $sur),
                'applicant_nin' => $k->nin(), 'applicant_address' => "{$place['village']}, {$place['district']}",
                'applicant_occupation' => $k->pick(['Trader', 'Teacher', 'Farmer', 'Civil servant', 'Student']),

                'consultation_type' => $type,
                'consultation_type_other' => $type === 'other' ? 'General guidance' : null,
                'subject' => $subject,
                'description' => $subject . '. I would like the Directorate to advise me on the correct position in Islam and how to proceed.',
                'background_info' => 'The matter has been discussed with family and the local imam, who advised referring it to the Directorate.',

                'created_at' => $created,
            ];

            if ($level >= 2) {            // reviewed and beyond: the Sheikh has written guidance
                $row += [
                    'islamic_guidance' => 'After reviewing the facts, the Directorate advises the applicant to act with fairness, keep clear written records and consult the elders involved.',
                    'recommendation' => 'Proceed as advised, and return to the Directorate if the circumstances change.',
                    'conditions' => $level >= 3 ? 'The arrangement must be put in writing and witnessed by two trustworthy adults.' : null,
                    'quran_reference' => 'Qur\'an 4:58 (trusts and justice)',
                    'hadith_reference' => 'Religion is sincerity (Sahih Muslim)',
                    'reviewed_at' => $created->copy()->addDays(2),
                    'reviewed_by' => $reviewer,
                ];
            }
            if ($level >= 3 && $status !== 'rejected') {   // approved and completed: signed
                $row += ['signed_at' => $created->copy()->addDays(4), 'signed_by' => $reviewer];
            }
            if ($status === 'rejected') {
                $row += ['restrictions' => 'Request falls outside the Directorate\'s consultation scope.', 'reviewed_at' => $created->copy()->addDays(2), 'reviewed_by' => $reviewer];
            }

            $stamp = $k->stamp($place);
            $recordId = $this->insert($row + $stamp);

            $this->index(
                $recordId, $id, 'Consultation: ' . ucfirst($type),
                "{$name} {$subject} {$type}", $status, $created, $stamp
            );
        }

        return count(self::PLAN);
    }
}
