<?php

namespace Tests\Feature;

use App\Models\GuardianshipApplication;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * End-to-end pass over the Guardianship module as the Director (full access).
 * Needs a migrated and seeded MySQL/MariaDB database (the Divorce migration uses ->change() and the
 * guardianship one raw MODIFY statements, so SQLite cannot run the schema).
 */
class GuardianshipFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql' || ! \Illuminate\Support\Facades\Schema::hasTable('roles')) {
            $this->markTestSkipped('Needs a migrated and seeded MySQL/MariaDB database (run with DB_CONNECTION=mysql).');
        }

        // This test is about the guardianship flow, not about taking money: switch the fee off, restore it afterwards.
        if (\Illuminate\Support\Facades\Schema::hasTable('payment_settings')) {
            $this->feeWasOn = \App\Models\PaymentSetting::where('module', 'guardianship')->value('enabled');
            \App\Models\PaymentSetting::where('module', 'guardianship')->update(['enabled' => false]);
        }
    }

    protected function tearDown(): void
    {
        if ($this->feeWasOn !== null) {
            \App\Models\PaymentSetting::where('module', 'guardianship')->update(['enabled' => (bool) $this->feeWasOn]);
        }

        parent::tearDown();
    }

    private $feeWasOn = null;

    private function payload(array $over = []): array
    {
        $ward = now()->subYears(9)->format('Y-m-d');
        $guardian = now()->subYears(41)->format('Y-m-d');

        return array_merge([
            'ward_name' => 'Aisha Namutebi', 'ward_gender' => 'female', 'ward_dob' => $ward, 'ward_country' => 'UG',
            'ward_type' => 'orphan', 'guardianship_type' => 'minor', 'ward_education_level' => 'primary',
            'lives_with_guardian' => 'yes', 'household_size' => '5', 'ward_has_property' => 'no',
            'father_name' => 'Late Yusuf Kato', 'father_status' => 'deceased', 'mother_name' => 'Zainab Nakato', 'mother_status' => 'alive',
            'guardian_name' => 'Hassan Kato', 'guardian_gender' => 'male', 'guardian_dob' => $guardian, 'guardian_country' => 'UG',
            'guardian_nin' => 'CM12345678ABCD', 'guardian_phone' => '+256772123456', 'guardian_marital_status' => 'married',
            'relationship_to_ward' => 'relative', 'relationship_detail' => 'Paternal uncle',
            'guardian_district' => 'Kampala', 'guardian_municipality' => 'Kawempe', 'guardian_sub_county' => 'Kawempe', 'guardian_parish' => 'Mulago', 'guardian_village' => 'Zone 1',
            'criminal_record' => 'no', 'motivation' => 'He is the nearest male relative and already houses the child.',
            'family_consent' => 'yes', 'guardianship_duration' => 'until_majority', 'reporting_frequency' => 'quarterly',
            'powers_csv' => 'custody,education,healthcare',
            'witness1_name' => 'Ibrahim Ssemakula', 'witness1_phone' => '+256701000111', 'witness1_address' => 'Kawempe',
            'witness2_name' => 'Maryam Nabirye', 'witness2_phone' => '+256701000222', 'witness2_address' => 'Mulago',
            'ward_photo' => UploadedFile::fake()->image('ward.jpg'),
            'guardian_photo' => UploadedFile::fake()->image('guardian.jpg'),
            'birth_certificate' => UploadedFile::fake()->create('birth.pdf', 100, 'application/pdf'),
            'death_certificate' => UploadedFile::fake()->create('death.pdf', 100, 'application/pdf'),
        ], $over);
    }

    private function director()
    {
        return $this->withSession(['LoggedAdmin' => 1]);
    }

    public function test_full_lifecycle(): void
    {
        Storage::fake('public');
        $this->withoutExceptionHandling();
        $d = $this->director();

        // Pages render
        foreach (['/guardianship-application', '/guardianship-dashboard', '/guardianship-status-applications/100', '/recycle-bin?category=guardianship'] as $url) {
            $r = $d->get($url);
            $this->assertSame(200, $r->getStatusCode(), $url . ' => ' . $r->getStatusCode() . ' ' . substr(strip_tags((string) $r->getContent()), 0, 300));
        }

        // Create
        $r = $d->postJson('/save-guardianship-application', $this->payload());
        $this->assertSame(200, $r->getStatusCode(), $r->getContent());
        $r->assertJson(['success' => true]);
        $id = $r->json('id');
        $app = GuardianshipApplication::findOrFail($id);
        $this->assertSame(9, (int) $app->ward_age);
        $this->assertSame(['custody', 'education', 'healthcare'], $app->powers_granted);
        $this->assertNotNull($app->expiry_date);
        $this->assertStringContainsString('Kawempe', $app->guardian_address);
        Storage::disk('public')->assertExists($app->ward_photo_path);

        // Duplicate ward is refused
        $dup = $d->postJson('/save-guardianship-application', $this->payload());
        $this->assertSame(422, $dup->getStatusCode());
        $this->assertArrayHasKey('ward_name', $dup->json('errors'));

        // Duplicate check endpoint
        $chk = $d->getJson('/guardianship/check-duplicate?ward_name=aisha%20namutebi&ward_dob=' . $app->ward_dob->format('Y-m-d'));
        $this->assertSame('duplicate', $chk->json('state'));

        // Rules
        $bad = $d->postJson('/save-guardianship-application', $this->payload([
            'ward_name' => 'Someone Else', 'ward_dob' => now()->subYears(30)->format('Y-m-d'),
            'father_status' => 'alive', 'relationship_to_ward' => 'father', 'powers_csv' => '',
            'guardian_dob' => now()->subYears(12)->format('Y-m-d'), 'witness1_name' => 'Hassan Kato',
        ]));
        $this->assertSame(422, $bad->getStatusCode());
        foreach (['ward_dob', 'guardian_dob', 'powers_granted', 'witness1_name'] as $k) {
            $this->assertArrayHasKey($k, $bad->json('errors'), 'expected an error on ' . $k . ': ' . json_encode(array_keys($bad->json('errors'))));
        }

        // Pages with data + details
        $this->assertSame(200, $d->get('/guardianship-status-applications/100')->getStatusCode());
        $this->assertSame(200, $d->get('/guardianship-dashboard')->getStatusCode());
        $this->assertSame(200, $d->get("/guardianship/{$id}/edit")->getStatusCode());
        $this->assertSame(200, $d->get("/records/guardianship/{$id}")->getStatusCode());
        $this->assertSame('Aisha Namutebi', $d->getJson("/guardianship/{$id}/details")->json('ward_name'));

        // Edit (no new files: existing ones are kept)
        $edit = $this->payload(['motivation' => 'Updated reasons for the application, in more detail.']);
        foreach (['ward_photo', 'guardian_photo', 'birth_certificate', 'death_certificate'] as $f) {
            unset($edit[$f]);
        }
        $r = $d->postJson("/guardianship/{$id}/save", $edit);
        $this->assertSame(200, $r->getStatusCode(), $r->getContent());
        $this->assertStringContainsString('Updated reasons', $app->fresh()->motivation);
        $this->assertNotNull($app->fresh()->ward_photo_path);

        // Decisions now go through the approval chain; the module rules they apply are exercised here directly.
        $modules = app(\App\Services\Approvals\ModuleRegistry::class);
        $modules->applyApproved('guardianship', $app->fresh(), null);
        $this->assertNotNull($app->fresh()->approved_at);
        $modules->applyRejected('guardianship', $app->fresh(), null, 'Documents do not match');
        $this->assertSame('Documents do not match', $app->fresh()->rejection_reason);
        $modules->applyApproved('guardianship', $app->fresh(), null);

        $this->withExceptionHandling();

        // Delete needs a reason; then restore; then delete again and purge
        $this->assertSame(422, $d->deleteJson("/guardianship/{$id}", [])->getStatusCode());
        $this->assertTrue($d->deleteJson("/guardianship/{$id}", ['reason' => 'Entered in error'])->json('success'));
        $this->assertSoftDeleted('guardianship_applications', ['id' => $id]);
        $this->assertSame(200, $d->get('/recycle-bin?category=guardianship')->getStatusCode());
        $this->assertTrue($d->postJson("/guardianship/{$id}/restore")->json('success'));
        $this->assertNull(GuardianshipApplication::find($id)->deleted_at);
        $d->deleteJson("/guardianship/{$id}", ['reason' => 'Entered in error again']);
        $path = $app->ward_photo_path;
        $wrong = $d->deleteJson("/guardianship/{$id}/purge", ['reason' => 'Erase it', 'confirm' => 'WRONG']);
        $this->assertSame(422, $wrong->getStatusCode());
        $ok = $d->deleteJson("/guardianship/{$id}/purge", ['reason' => 'Erase it', 'confirm' => $app->application_id]);
        $this->assertTrue($ok->json('success'), $ok->getContent());
        $this->assertDatabaseMissing('guardianship_applications', ['id' => $id]);
        Storage::disk('public')->assertMissing($path);
        $this->assertDatabaseHas('record_tombstones', ['module' => 'guardianship', 'application_id' => $app->application_id]);
    }

    public function test_branches_incapacitated_will_foreign_guardian_and_fixed_period(): void
    {
        Storage::fake('public');
        $d = $this->director();

        // Incapacitated adult: allowed over 18, needs health notes, indefinite term is allowed.
        $adult = $this->payload([
            'ward_name' => 'Musa Lubega', 'ward_gender' => 'male', 'ward_dob' => now()->subYears(35)->format('Y-m-d'),
            'ward_type' => 'special_needs', 'guardianship_type' => 'incapacitated', 'guardianship_duration' => 'indefinite',
            'father_status' => 'alive', 'relationship_to_ward' => 'mother', 'relationship_detail' => '', 'powers_csv' => 'custody,property',
            'ward_has_property' => 'yes', 'ward_property_summary' => 'A plot of land in Kawempe.',
            'guardian_dob' => now()->subYears(70)->format('Y-m-d'),
        ]);
        unset($adult['death_certificate']);
        $missing = $d->postJson('/save-guardianship-application', $adult);
        $this->assertSame(422, $missing->getStatusCode());
        $this->assertArrayHasKey('health_conditions', $missing->json('errors'));

        $adult['health_conditions'] = 'Severe cognitive impairment since an accident in 2019.';
        $r = $d->postJson('/save-guardianship-application', $adult);
        $this->assertSame(200, $r->getStatusCode(), $r->getContent());
        $this->assertNull(GuardianshipApplication::find($r->json('id'))->expiry_date);

        // "Until 18" cannot apply to an adult.
        $bad = $this->payload(['ward_name' => 'Zed One', 'ward_dob' => now()->subYears(25)->format('Y-m-d'), 'guardianship_type' => 'incapacitated',
            'ward_type' => 'special_needs', 'health_conditions' => 'Needs constant care.', 'guardianship_duration' => 'until_majority', 'father_status' => 'deceased']);
        $this->assertArrayHasKey('guardianship_duration', $d->postJson('/save-guardianship-application', $bad)->json('errors') ?? []);

        // Testamentary: needs testator, will date and the will itself. Foreign guardian: ID type, no 14-char NIN rule.
        $will = $this->payload([
            'ward_name' => 'Fatuma Nankya', 'guardianship_type' => 'testamentary', 'ward_type' => 'normal',
            'guardian_country' => 'KE', 'guardian_id_type' => 'passport', 'guardian_nin' => 'A1234567',
            'guardianship_duration' => 'specific_period', 'duration_months' => '24', 'father_status' => 'alive',
            'relationship_to_ward' => 'other', 'relationship_detail' => 'Family friend named in the will',
        ]);
        unset($will['death_certificate']);
        $e = $d->postJson('/save-guardianship-application', $will)->json('errors');
        foreach (['testator_name', 'will_date', 'will_document'] as $k) {
            $this->assertArrayHasKey($k, $e, $k . ' => ' . json_encode(array_keys($e)));
        }
        $will += ['testator_name' => 'Late Ahmed Nankya', 'will_date' => now()->subYear()->format('Y-m-d'),
            'will_document' => UploadedFile::fake()->create('will.pdf', 100, 'application/pdf')];
        $r = $d->postJson('/save-guardianship-application', $will);
        $this->assertSame(200, $r->getStatusCode(), $r->getContent());
        $id = $r->json('id');
        $this->assertNull(GuardianshipApplication::find($id)->expiry_date);

        // A fixed period starts the day it is approved.
        app(\App\Services\Approvals\ModuleRegistry::class)->applyApproved('guardianship', GuardianshipApplication::find($id), null);
        $this->assertSame(now()->addMonths(24)->format('Y-m-d'), GuardianshipApplication::find($id)->expiry_date->format('Y-m-d'));
        $this->assertSame(200, $d->get("/guardianship/{$id}/edit")->getStatusCode());
        $this->assertSame(200, $d->get('/guardianship-status-applications/10')->getStatusCode());
        $this->assertSame(200, $d->get('/guardianship-status-applications/100?q=Fatuma')->getStatusCode());
    }

    public function test_other_modules_still_render(): void
    {
        $d = $this->director();
        foreach (['/nikah-dashboard', '/divorce-dashboard', '/inheritance-dashboard', '/divorce-status-applications/100',
                  '/inheritance-status-applications/100', '/recycle-bin', '/recycle-bin?category=divorce', '/my-drafts',
                  '/users/dashboard', '/divorce-application', '/inheritance-application'] as $url) {
            $r = $d->get($url);
            $this->assertContains($r->getStatusCode(), [200, 302], $url . ' => ' . $r->getStatusCode());
        }
    }
}
