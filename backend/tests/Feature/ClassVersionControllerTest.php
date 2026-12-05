<?php

namespace Tests\Feature;

use App\Models\ClassSchool;
use App\Models\ClassVersion;
use App\Models\District;
use App\Models\Division;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Upazila;
use App\Models\Version;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class ClassVersionControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    protected School $school;

    protected function setUp(): void
    {
        parent::setUp();

        $division = Division::create(['name' => 'Division', 'bn_name' => 'বিভাগ']);
        $district = District::create(['division_id' => $division->id, 'name' => 'District', 'bn_name' => 'জেলা']);
        $upazila = Upazila::create(['district_id' => $district->id, 'name' => 'Upazila', 'bn_name' => 'উপজেলা']);

        $this->school = School::create([
            'division_id' => $division->id,
            'district_id' => $district->id,
            'upazila_id' => $upazila->id,
            'name' => 'School A',
        ]);
    }

    public function test_store_rejects_an_unknown_version_id(): void
    {
        $class = SchoolClass::create(['name' => 'Class Six']);
        ClassSchool::create(['class_id' => $class->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);

        $allowed = $this->actorWithPermissions(['class_versions.create'], $this->school->id, $this->school->district_id);

        $this->actingAs($allowed, 'sanctum')->postJson('/api/v1/class-versions', [
            'class_id' => $class->id,
            'school_id' => $this->school->id,
            'version_id' => 999999,
        ])->assertStatus(422);
    }

    public function test_store_rejects_an_inactive_version_id(): void
    {
        $class = SchoolClass::create(['name' => 'Class Six']);
        ClassSchool::create(['class_id' => $class->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $inactive = Version::where('name', 'English')->first();
        $inactive->update(['is_active' => false]);

        $allowed = $this->actorWithPermissions(['class_versions.create'], $this->school->id, $this->school->district_id);

        $this->actingAs($allowed, 'sanctum')->postJson('/api/v1/class-versions', [
            'class_id' => $class->id,
            'school_id' => $this->school->id,
            'version_id' => $inactive->id,
        ])->assertStatus(422);
    }

    public function test_update_rejects_an_unknown_version_id(): void
    {
        $class = SchoolClass::create(['name' => 'Class Six']);
        ClassSchool::create(['class_id' => $class->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $bangla = Version::where('name', 'Bangla')->first();
        $classVersion = ClassVersion::create([
            'class_id' => $class->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
            'version_id' => $bangla->id,
            'is_active' => true,
        ]);

        $allowed = $this->actorWithPermissions(['class_versions.update'], $this->school->id, $this->school->district_id);

        $this->actingAs($allowed, 'sanctum')->patchJson("/api/v1/class-versions/{$classVersion->id}", [
            'version_id' => 999999,
        ])->assertStatus(422);
    }

    public function test_update_rejects_an_inactive_version_id(): void
    {
        $class = SchoolClass::create(['name' => 'Class Six']);
        ClassSchool::create(['class_id' => $class->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $bangla = Version::where('name', 'Bangla')->first();
        $classVersion = ClassVersion::create([
            'class_id' => $class->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
            'version_id' => $bangla->id,
            'is_active' => true,
        ]);
        $inactive = Version::where('name', 'English')->first();
        $inactive->update(['is_active' => false]);

        $allowed = $this->actorWithPermissions(['class_versions.update'], $this->school->id, $this->school->district_id);

        $this->actingAs($allowed, 'sanctum')->patchJson("/api/v1/class-versions/{$classVersion->id}", [
            'version_id' => $inactive->id,
        ])->assertStatus(422);
    }

    /**
     * index() is a public, unauthenticated route — the same TenantScope
     * gap a school_id-less authenticated actor (e.g. national_admin) hits
     * applies here too, so no actor at all is the simplest way to
     * reproduce "every school's identically-named class_versions row, all
     * nationally, with nothing to tell them apart". The fix is the
     * 'school' field this asserts, not narrowing the query itself.
     */
    public function test_index_includes_the_school_to_disambiguate_identically_named_rows_across_schools(): void
    {
        $otherDistrict = District::create(['division_id' => $this->school->division_id, 'name' => 'Other District', 'bn_name' => 'অন্য জেলা']);
        $otherUpazila = Upazila::create(['district_id' => $otherDistrict->id, 'name' => 'Other Upazila', 'bn_name' => 'অন্য উপজেলা']);
        $otherSchool = School::create([
            'division_id' => $this->school->division_id,
            'district_id' => $otherDistrict->id,
            'upazila_id' => $otherUpazila->id,
            'name' => 'School B',
        ]);

        $class = SchoolClass::create(['name' => 'Class Six']);
        ClassSchool::create(['class_id' => $class->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        ClassSchool::create(['class_id' => $class->id, 'school_id' => $otherSchool->id, 'district_id' => $otherSchool->district_id]);
        $bangla = Version::where('name', 'Bangla')->first();

        ClassVersion::create(['class_id' => $class->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'version_id' => $bangla->id]);
        ClassVersion::create(['class_id' => $class->id, 'school_id' => $otherSchool->id, 'district_id' => $otherSchool->district_id, 'version_id' => $bangla->id]);

        $response = $this->getJson("/api/v1/class-versions?class_id={$class->id}")->assertOk();

        $schoolNames = collect($response->json('data'))->pluck('school.name')->sort()->values()->all();
        $this->assertSame(['School A', 'School B'], $schoolNames);
    }
}
