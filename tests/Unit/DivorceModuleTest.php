<?php

namespace Tests\Unit;

use App\Models\DivorceApplication;
use App\Support\FormOptions;
use PHPUnit\Framework\TestCase;

/** Pure checks (no database) on the Divorce form options and the mass-assignment guard. */
class DivorceModuleTest extends TestCase
{
    public function test_legacy_divorce_types_are_still_offered(): void
    {
        foreach (['talaq', 'khul', 'faskh'] as $legacy) {
            $this->assertArrayHasKey($legacy, FormOptions::divorceTypes());
        }
        $this->assertArrayHasKey('mubarat', FormOptions::divorceTypes());
    }

    public function test_workflow_fields_cannot_be_set_from_the_form(): void
    {
        foreach (['status', 'approved_at', 'rejected_at', 'reviewed_by', 'deleted_by', 'application_id', 'nikah_application_id'] as $field) {
            $this->assertContains($field, DivorceApplication::PROTECTED_FIELDS);
        }
    }

    public function test_yes_no_values_match_existing_records(): void
    {
        $this->assertSame(['Yes', 'No'], array_keys(FormOptions::yesNo()));
    }
}
