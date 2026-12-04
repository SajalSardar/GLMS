<?php

namespace Tests\Feature;

use App\Models\ClassVersion;
use App\Models\District;
use App\Models\Division;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Shift;
use App\Models\Upazila;
use App\Models\Version;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class ShiftControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private School $schoolA;

    private School $schoolB;

    private ClassVersion $versionA;

    private ClassVersion $versionB;

    protected function setUp(): void
    {
        parent::setUp();

        $division = Division::create(['name' => 'Division', 'bn_name' => 'বিভাগ']);
        $districtA = District::create(['division_id' => $division->id, 'name' => 'District A', 'bn_name' => 'জেলা এ']);
        $districtB = District::create(['division_id' => $division->id, 'name' => 'District B', 'bn_name' => 'জেলা বি']);
        $upazilaA = Upazila::create(['district_id' => $districtA->id, 'name' => 'Upazila A', 'bn_name' => 'উপজেলা এ']);
        $upazilaB = Upazila::create(['district_id' => $districtB->id, 'name' => 'Upazila B', 'bn_name' => 'উপজেলা বি']);

        $this->schoolA = School::create(['division_id' => $division->id, 'district_id' => $districtA->id, 'upazila_id' => $upazilaA->id, 'name' => 'School A']);
        $this->schoolB = School::create(['division_id' => $division->id, 'district_id' => $districtB->id, 'upazila_id' => $upazilaB->id, 'name' => 'School B']);

        $class = SchoolClass::create(['name' => 'Class 6']);
        $bangla = Version::where('name', 'Bangla')->value('id');

        $this->versionA = ClassVersion::create(['class_id' => $class->id, 'school_id' => $this->schoolA->id, 'district_id' => $this->schoolA->district_id, 'version_id' => $bangla]);
        $this->versionB = ClassVersion::create(['class_id' => $class->id, 'school_id' => $this->schoolB->id, 'district_id' => $this->schoolB->district_id, 'version_id' => $bangla]);
    }

    private function createShift(ClassVersion $version, string $name): Shift
    {
        return Shift::create([
            'class_version_id' => $version->id,
            'school_id' => $version->school_id,
            'district_id' => $version->district_id,
            'name' => $name,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'days_of_week' => ['saturday', 'sunday'],
            'is_active' => true,
        ]);
    }

    public function test_index_restricts_a_school_scoped_actor_to_their_own_school(): void
    {
        $shiftA = $this->createShift($this->versionA, 'Morning');
        $this->createShift($this->versionB, 'Morning');

        $actor = $this->actorWithPermissions(['shifts.view'], $this->schoolA->id, $this->schoolA->district_id);

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson('/api/v1/shifts')
            ->assertOk();

        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $shiftA->id);
    }

    public function test_index_shows_every_schools_shifts_to_a_national_admin(): void
    {
        $this->createShift($this->versionA, 'Morning');
        $this->createShift($this->versionB, 'Morning');

        $actor = $this->actorWithPermissions(['shifts.view']);

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson('/api/v1/shifts')
            ->assertOk();

        $response->assertJsonCount(2, 'data');
    }

    public function test_index_is_unscoped_for_an_unauthenticated_guest(): void
    {
        $this->createShift($this->versionA, 'Morning');
        $this->createShift($this->versionB, 'Morning');

        $this->getJson('/api/v1/shifts')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }
}
