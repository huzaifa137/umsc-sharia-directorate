<?php

namespace Tests\Unit;

use App\Models\ConsultancyApplication;
use App\Support\FormOptions;
use PHPUnit\Framework\TestCase;

/** Pure checks (no database) on the Consultancy form options, status helpers and the mass-assignment guard. */
class ConsultancyModuleTest extends TestCase
{
    public function test_consultation_types_match_the_stored_enum(): void
    {
        $this->assertSame(
            ['business', 'family', 'financial', 'property', 'employment', 'educational', 'health', 'social', 'religious', 'other'],
            array_keys(FormOptions::consultationTypes())
        );
        // Every type has an icon for the card picker.
        $this->assertSame(array_keys(FormOptions::consultationTypes()), array_keys(FormOptions::consultationTypeIcons()));
    }

    public function test_status_labels_cover_the_whole_workflow(): void
    {
        $this->assertSame(
            ['submitted', 'under_review', 'reviewed', 'approved', 'accomplished', 'rejected'],
            array_keys(FormOptions::consultancyStatusLabels())
        );
    }

    public function test_workflow_and_answer_fields_cannot_be_set_from_the_form(): void
    {
        foreach (['status', 'application_id', 'created_by', 'islamic_guidance', 'signed_at', 'signed_by', 'reviewed_by',
            'rejection_reason', 'deleted_by', 'follow_up_date', 'attachment_path', 'id_document_path'] as $field) {
            $this->assertContains($field, ConsultancyApplication::PROTECTED_FIELDS, "{$field} must be protected");
        }
    }

    public function test_every_file_column_is_fillable_and_protected(): void
    {
        $model = new ConsultancyApplication();
        foreach (ConsultancyApplication::FILE_FIELDS as $column) {
            $this->assertContains($column, $model->getFillable());
            $this->assertContains($column, ConsultancyApplication::PROTECTED_FIELDS);
        }
    }

    public function test_open_and_issued_statuses(): void
    {
        $open = new ConsultancyApplication(['status' => 'under_review']);
        $issued = new ConsultancyApplication(['status' => 'approved']);
        $rejected = new ConsultancyApplication(['status' => 'rejected']);

        $this->assertTrue($open->isOpen());
        $this->assertFalse($open->isIssued());
        $this->assertTrue($issued->isIssued());
        $this->assertFalse($issued->isOpen());
        $this->assertFalse($rejected->isOpen());
        $this->assertFalse($rejected->isIssued());
    }

    public function test_labels(): void
    {
        $c = new ConsultancyApplication(['consultation_type' => 'family', 'status' => 'under_review']);
        $this->assertSame('Family Matters', $c->consultation_type_label);
        $this->assertSame('Under Review', $c->status_label);
    }
}
