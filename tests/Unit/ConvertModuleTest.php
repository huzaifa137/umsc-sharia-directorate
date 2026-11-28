<?php

namespace Tests\Unit;

use App\Http\Controllers\ConvertController;
use App\Models\ConvertApplication;
use App\Services\ConvertRecordEraser;
use App\Support\FormOptions;
use PHPUnit\Framework\TestCase;

/** Pure checks (no database) on the Converts form options, status flow, age rules and the mass-assignment guard. */
class ConvertModuleTest extends TestCase
{
    public function test_workflow_fields_cannot_be_set_from_the_form(): void
    {
        $fields = ['status', 'approved_at', 'rejected_at', 'rejection_reason', 'reviewed_by', 'deleted_by', 'application_id', 'officer_region', 'officer_district'];
        foreach ($fields as $field) {
            $this->assertContains($field, ConvertApplication::PROTECTED_FIELDS);
        }
    }

    public function test_officer_verification_block_is_filled_by_the_director_only(): void
    {
        foreach (['officer_name', 'officer_position', 'registration_number', 'verification_date', 'officer_signature', 'official_stamp'] as $field) {
            $this->assertContains($field, ConvertApplication::PROTECTED_FIELDS);
        }
    }

    public function test_stored_files_cannot_be_replaced_through_the_form_fields(): void
    {
        foreach (['photo_path', 'signature'] as $field) {
            $this->assertContains($field, ConvertApplication::PROTECTED_FIELDS);
        }
    }

    public function test_status_vocabulary_matches_the_other_services(): void
    {
        $this->assertSame(['submitted', 'accomplished', 'rejected'], array_keys(FormOptions::convertStatusLabels()));
    }

    public function test_none_is_a_real_support_answer(): void
    {
        $this->assertArrayHasKey('none', FormOptions::convertSupportNeeds());
    }

    public function test_option_lists_are_not_empty(): void
    {
        foreach ([
            FormOptions::formerReligions(), FormOptions::formerDenominations(), FormOptions::sponsorRelationships(),
            FormOptions::consentRelationships(), FormOptions::familyAwareness(), FormOptions::genders(), FormOptions::maritalStatuses(),
        ] as $list) {
            $this->assertNotEmpty($list);
        }
    }

    public function test_age_is_exact_whole_years(): void
    {
        $this->assertSame(17, ConvertApplication::ageOn('2008-06-15', '2026-06-14'), 'The day before the 18th birthday is still 17');
        $this->assertSame(18, ConvertApplication::ageOn('2008-06-15', '2026-06-15'), 'On the 18th birthday the convert is an adult');
        $this->assertSame(0, ConvertApplication::ageOn('2026-01-01', '2026-12-31'));
    }

    public function test_leap_day_births_turn_a_year_older_on_one_march(): void
    {
        $this->assertSame(17, ConvertApplication::ageOn('2008-02-29', '2026-02-28'));
        $this->assertSame(18, ConvertApplication::ageOn('2008-02-29', '2026-03-01'));
    }

    public function test_unknown_birth_date_gives_no_age(): void
    {
        $this->assertNull(ConvertApplication::ageOn(null));
        $this->assertNull(ConvertController::ageFrom(null));
        $this->assertNull(ConvertController::ageFrom('15/06/2008'), 'Only Y-m-d is accepted');
    }

    public function test_consent_applies_below_the_adult_age(): void
    {
        $this->assertSame(18, ConvertController::ADULT_AGE);
    }

    public function test_deleted_records_wait_in_the_recycle_bin_for_thirty_days(): void
    {
        $this->assertSame(30, ConvertRecordEraser::RETENTION_DAYS);
    }

    public function test_the_model_keeps_the_folders_old_files_were_stored_in(): void
    {
        foreach (['convert/', 'convert_applications/', 'signatures/'] as $root) {
            $this->assertContains($root, ConvertApplication::FILE_ROOTS);
        }
    }

    /** Every field the controller validates must exist on the form, or the record could never be saved. */
    public function test_the_form_posts_every_field_the_controller_requires(): void
    {
        $form = file_get_contents(dirname(__DIR__, 2) . '/resources/views/landing/convert.blade.php');

        $required = [
            'former_names', 'gender', 'date_of_birth', 'marital_status', 'country', 'nin', 'tribe', 'occupation', 'contact',
            'former_religion', 'family_aware', 'current_residence', 'district', 'county', 'sub_county', 'parish', 'village',
            'conversion_date', 'conversion_place', 'support_needed', 'declaration_agreement',
            'consent_given_by', 'consent_relationship', 'consent_phone', 'photo', 'signatureFile',
            'w1_', 'w2_', 'guardian_phone',
        ];

        foreach ($required as $field) {
            $this->assertStringContainsString($field, $form, "The form has no field for {$field}");
        }
    }

    public function test_the_form_uses_the_same_endpoints_as_the_controller(): void
    {
        $form = file_get_contents(dirname(__DIR__, 2) . '/resources/views/landing/convert.blade.php');

        foreach (['save.convert.application', 'convert.update', 'convert.status.applications', 'convert.dashboard'] as $route) {
            $this->assertStringContainsString($route, $form);
        }
    }

    public function test_the_consent_script_uses_the_same_adult_age_as_the_server(): void
    {
        $js = file_get_contents(dirname(__DIR__, 2) . '/public/js/umsc-convert-form.js');

        $this->assertStringContainsString('ADULT_AGE = ' . ConvertController::ADULT_AGE, $js);
    }
}
