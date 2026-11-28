<?php

namespace Tests\Unit;

use App\Models\GuardianshipApplication;
use App\Support\FormOptions;
use PHPUnit\Framework\TestCase;

/** Pure checks (no database) on the Guardianship form options and the mass-assignment guard. */
class GuardianshipModuleTest extends TestCase
{
    public function test_stored_values_match_the_original_form(): void
    {
        $this->assertSame(['orphan', 'abandoned', 'special_needs', 'normal'], array_keys(FormOptions::wardTypes()));
        $this->assertSame(['minor', 'incapacitated', 'testamentary', 'emergency'], array_keys(FormOptions::guardianshipTypes()));
        $this->assertSame(['until_majority', 'specific_period', 'indefinite'], array_keys(FormOptions::guardianshipDurations()));
        $this->assertSame(['father', 'mother', 'relative', 'other'], array_keys(FormOptions::guardianRelationships()));
    }

    public function test_workflow_and_file_fields_cannot_be_set_from_the_form(): void
    {
        foreach (['status', 'approved_at', 'rejected_at', 'reviewed_by', 'deleted_by', 'application_id', 'expiry_date', 'ward_age', 'powers_csv', 'ward_photo_path'] as $field) {
            $this->assertContains($field, GuardianshipApplication::PROTECTED_FIELDS);
        }
    }

    public function test_every_file_column_is_fillable_and_protected(): void
    {
        $model = new GuardianshipApplication();
        foreach (GuardianshipApplication::FILE_FIELDS as $column) {
            $this->assertContains($column, $model->getFillable());
            $this->assertContains($column, GuardianshipApplication::PROTECTED_FIELDS);
        }
    }
}
