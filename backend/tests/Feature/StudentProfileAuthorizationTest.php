<?php

namespace Tests\Feature;

use App\Models\ClassSchool;
use App\Models\ClassVersion;
use App\Models\District;
use App\Models\Division;
use App\Models\Guardian;
use App\Models\GuardianUser;
use App\Models\Permission;
use App\Models\Role;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Shift;
use App\Models\StudentProfile;
use App\Models\StudentUser;
use App\Models\Upazila;
use App\Models\User;
use App\Models\Version;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class StudentProfileAuthorizationTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private School $school;

    private Section $section;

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

        $class = SchoolClass::create(['name' => 'Class']);
        ClassSchool::create(['class_id' => $class->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);

        $classVersion = ClassVersion::create([
            'class_id' => $class->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
            'version_id' => Version::where('name', 'Bangla')->value('id'),
        ]);

        $shift = Shift::create([
            'class_version_id' => $classVersion->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
            'name' => 'Shift',
            'start_time' => '08:00',
            'end_time' => '13:00',
            'days_of_week' => ['saturday'],
        ]);

        $this->section = Section::create([
            'shift_id' => $shift->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
            'name' => 'Section',
        ]);
    }

    public function test_store_update_attach_guardian_and_transfer_section_are_authorized(): void
    {
        $existingTargetUser = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $profile = StudentProfile::create([
            'user_id' => $existingTargetUser->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
            'section_id' => $this->section->id,
        ]);

        $newTargetUser = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $guardian = Guardian::create(['name' => 'Guardian', 'phone' => '01700000001']);

        $storePayload = ['user_id' => $newTargetUser->id];
        $attachPayload = ['guardian_id' => $guardian->id, 'relation' => 'father'];
        $transferPayload = ['to_section_id' => $this->section->id];

        $denied = $this->actorWithNoPermissions($this->school->id, $this->school->district_id);
        $this->actingAs($denied, 'sanctum')->postJson('/api/v1/student-profiles', $storePayload)->assertForbidden();
        $this->actingAs($denied, 'sanctum')->patchJson("/api/v1/student-profiles/{$profile->id}", [])->assertForbidden();
        $this->actingAs($denied, 'sanctum')->postJson("/api/v1/student-profiles/{$profile->id}/guardians", $attachPayload)->assertForbidden();
        $this->actingAs($denied, 'sanctum')->postJson("/api/v1/student-profiles/{$profile->id}/transfer-section", $transferPayload)->assertForbidden();

        $allowed = $this->actorWithPermissions(['student_profiles.create', 'student_profiles.update'], $this->school->id, $this->school->district_id);
        $this->actingAs($allowed, 'sanctum')->postJson('/api/v1/student-profiles', $storePayload)
            ->assertCreated()
            ->assertJsonPath('data.created_by_type', get_class($allowed))
            ->assertJsonPath('data.created_by_id', $allowed->id);
        $this->actingAs($allowed, 'sanctum')->patchJson("/api/v1/student-profiles/{$profile->id}", [])
            ->assertOk()
            ->assertJsonPath('data.updated_by_type', get_class($allowed))
            ->assertJsonPath('data.updated_by_id', $allowed->id);
        $this->actingAs($allowed, 'sanctum')->postJson("/api/v1/student-profiles/{$profile->id}/guardians", $attachPayload)->assertOk();
    }

    /**
     * Regression test: StudentProfileController::store() must resolve
     * user_id against student_users, not the staff users table. Both
     * tables are freshly empty at the start of this test, so the first
     * row created in each gets id 1 — a deliberate id collision between
     * a staff User (in a different, out-of-scope school) and the
     * StudentUser actually being targeted. If the controller ever looks
     * the id up in `users` again, it will silently resolve the staff
     * User instead, fail the in-scope check against the wrong school,
     * and this test will catch it as a non-201 response.
     */
    public function test_student_profile_store_resolves_user_id_against_student_users_not_staff_users(): void
    {
        $otherDivision = Division::create(['name' => 'Division B', 'bn_name' => 'বিভাগ বি']);
        $otherDistrict = District::create(['division_id' => $otherDivision->id, 'name' => 'District B', 'bn_name' => 'জেলা বি']);
        $otherUpazila = Upazila::create(['district_id' => $otherDistrict->id, 'name' => 'Upazila B', 'bn_name' => 'উপজেলা বি']);
        $otherSchool = School::create([
            'division_id' => $otherDivision->id,
            'district_id' => $otherDistrict->id,
            'upazila_id' => $otherUpazila->id,
            'name' => 'School B',
        ]);

        // First row in `users` — id 1 in this fresh test transaction.
        $collidingStaffUser = User::factory()->create(['school_id' => $otherSchool->id, 'district_id' => $otherSchool->district_id]);
        // First row in `student_users` — also id 1. This is the real target.
        $studentUser = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $this->assertSame($collidingStaffUser->id, $studentUser->id);

        $allowed = $this->actorWithPermissions(['student_profiles.create'], $this->school->id, $this->school->district_id);

        $this->actingAs($allowed, 'sanctum')
            ->postJson('/api/v1/student-profiles', ['user_id' => $studentUser->id])
            ->assertCreated()
            ->assertJsonPath('data.user_id', $studentUser->id)
            ->assertJsonPath('data.school_id', $studentUser->school_id)
            ->assertJsonPath('data.district_id', $studentUser->district_id);
    }

    /**
     * student_id is the student's own login credential (see
     * AuthController::studentLogin()), so it's always server-generated —
     * never left to an admin to type in, and always "STU-0001"-style,
     * incrementing past whatever the highest existing number is.
     */
    public function test_store_auto_generates_a_sequential_student_id(): void
    {
        $existingStudentUser = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        StudentProfile::create([
            'user_id' => $existingStudentUser->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
            'student_id' => 'STU-0007',
        ]);

        $studentUser = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $allowed = $this->actorWithPermissions(['student_profiles.create'], $this->school->id, $this->school->district_id);

        $this->actingAs($allowed, 'sanctum')
            ->postJson('/api/v1/student-profiles', ['user_id' => $studentUser->id])
            ->assertCreated()
            ->assertJsonPath('data.student_id', 'STU-0008');
    }

    /**
     * A client-supplied student_id is rejected outright (422) rather than
     * silently overwritten — StoreStudentProfileRequest marks it
     * `prohibited`, so an admin (or any other caller) attempting to set
     * it directly gets a clear validation error, not a surprise.
     */
    public function test_store_rejects_a_client_supplied_student_id(): void
    {
        $studentUser = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $allowed = $this->actorWithPermissions(['student_profiles.create'], $this->school->id, $this->school->district_id);

        $this->actingAs($allowed, 'sanctum')
            ->postJson('/api/v1/student-profiles', ['user_id' => $studentUser->id, 'student_id' => 'STU-9999'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('student_id');
    }

    /**
     * Regression/coverage test: StudentProfileController::assertClassBelongsToSchool()
     * must reject a class_id the student's school hasn't adopted via
     * class_schools, on both store() and update(), with a 422 (not a 403
     * or 500) — this is a business-rule validation, not an authorization
     * decision.
     */
    public function test_store_and_update_reject_a_class_id_not_adopted_by_the_students_school(): void
    {
        $unadoptedClass = SchoolClass::create(['name' => 'Unadopted Class']);

        $newTargetUser = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $existingTargetUser = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $profile = StudentProfile::create([
            'user_id' => $existingTargetUser->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
            'section_id' => $this->section->id,
        ]);

        $allowed = $this->actorWithPermissions(['student_profiles.create', 'student_profiles.update'], $this->school->id, $this->school->district_id);

        $this->actingAs($allowed, 'sanctum')
            ->postJson('/api/v1/student-profiles', ['user_id' => $newTargetUser->id, 'class_id' => $unadoptedClass->id])
            ->assertStatus(422);

        $this->actingAs($allowed, 'sanctum')
            ->patchJson("/api/v1/student-profiles/{$profile->id}", ['class_id' => $unadoptedClass->id])
            ->assertStatus(422);
    }

    public function test_index_can_be_filtered_by_user_id(): void
    {
        $studentA = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $studentB = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);

        $profileA = StudentProfile::create(['user_id' => $studentA->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        StudentProfile::create(['user_id' => $studentB->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);

        $actor = $this->actorWithPermissions(['student_profiles.view'], $this->school->id, $this->school->district_id);

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/student-profiles?user_id={$studentA->id}")
            ->assertOk();

        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $profileA->id);
    }

    /**
     * Regression test: the frontend's student detail page fetches a
     * student's profile via this index endpoint (filtered by user_id),
     * not via show() — so an attached guardian has to survive that same
     * endpoint's eager-loading, not just show()'s.
     */
    public function test_index_includes_attached_guardians(): void
    {
        $student = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $profile = StudentProfile::create(['user_id' => $student->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $guardian = Guardian::create(['name' => 'Abdul Karim', 'phone' => '01700000002']);

        $profile->guardians()->attach($guardian->id, ['relation' => 'father', 'is_primary' => true]);

        $actor = $this->actorWithPermissions(['student_profiles.view'], $this->school->id, $this->school->district_id);

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/student-profiles?user_id={$student->id}")
            ->assertOk();

        $response->assertJsonCount(1, 'data.0.guardians');
        $response->assertJsonPath('data.0.guardians.0.id', $guardian->id);
        $response->assertJsonPath('data.0.guardians.0.relation', 'father');
        $response->assertJsonPath('data.0.guardians.0.is_primary', true);
    }

    /**
     * Regression test: student_profiles.view is held broadly by the
     * student role (see RolePermissionSeeder), for the self-lookup
     * useActiveStudentProfile() does via listStudentProfiles({userId}) —
     * index() must pin a StudentUser's query to their own row regardless
     * of the user_id filter they supply, or any student could list any
     * other student's full profile just by passing a different id.
     */
    public function test_index_for_a_student_ignores_the_user_id_filter_and_only_returns_their_own_profile(): void
    {
        $self = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $ownProfile = StudentProfile::create(['user_id' => $self->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);

        $other = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        StudentProfile::create(['user_id' => $other->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);

        $role = Role::create(['name' => 'student_index_scope_test', 'label' => 'Student']);
        $permission = Permission::firstOrCreate(['name' => 'student_profiles.view'], ['label' => 'View student profiles']);
        $role->permissions()->attach($permission);
        $self->update(['role_id' => $role->id]);

        $response = $this->actingAs($self, 'sanctum')
            ->getJson("/api/v1/student-profiles?user_id={$other->id}")
            ->assertOk();

        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $ownProfile->id);
    }

    /**
     * Same scoping, for the parent_guardian role: index() must restrict
     * the result set to only the guardian's own linked children.
     */
    public function test_index_for_a_guardian_only_returns_their_linked_childrens_profiles(): void
    {
        $role = Role::create(['name' => 'guardian_index_scope_test', 'label' => 'Guardian']);
        $permission = Permission::firstOrCreate(['name' => 'student_profiles.view'], ['label' => 'View student profiles']);
        $role->permissions()->attach($permission);

        $guardianUser = GuardianUser::factory()->create([
            'role_id' => $role->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
        ]);
        $guardian = Guardian::create(['user_id' => $guardianUser->id, 'name' => 'Guardian', 'phone' => '01700000003']);

        $childUser = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $linkedChild = StudentProfile::create(['user_id' => $childUser->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $guardian->students()->attach($linkedChild->id, ['relation' => 'father', 'is_primary' => true]);

        $otherUser = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        StudentProfile::create(['user_id' => $otherUser->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);

        $response = $this->actingAs($guardianUser, 'sanctum')
            ->getJson('/api/v1/student-profiles')
            ->assertOk();

        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $linkedChild->id);
    }

    /**
     * End-to-end regression test for the same show() IDOR: a student's
     * own token must still fetch their own profile, but must get a 403
     * (not their data) for any other student's.
     */
    public function test_show_for_a_student_is_forbidden_for_another_students_profile(): void
    {
        $self = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $ownProfile = StudentProfile::create(['user_id' => $self->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);

        $other = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $othersProfile = StudentProfile::create(['user_id' => $other->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);

        $role = Role::create(['name' => 'student_show_scope_test', 'label' => 'Student']);
        $permission = Permission::firstOrCreate(['name' => 'student_profiles.view'], ['label' => 'View student profiles']);
        $role->permissions()->attach($permission);
        $self->update(['role_id' => $role->id]);

        $this->actingAs($self, 'sanctum')
            ->getJson("/api/v1/student-profiles/{$ownProfile->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $ownProfile->id);

        $this->actingAs($self, 'sanctum')
            ->getJson("/api/v1/student-profiles/{$othersProfile->id}")
            ->assertForbidden();
    }

    /**
     * shift_id/class_version_id are denormalized from section_id, and
     * transferSection() is the only place section_id ever changes — so
     * it's the only place that needs to keep them in sync.
     */
    public function test_transfer_section_also_syncs_shift_and_class_version_id(): void
    {
        $student = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        $profile = StudentProfile::create([
            'user_id' => $student->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
        ]);

        $this->assertNull($profile->shift_id);
        $this->assertNull($profile->class_version_id);

        $allowed = $this->actorWithPermissions(['student_profiles.update'], $this->school->id, $this->school->district_id);

        $this->actingAs($allowed, 'sanctum')
            ->postJson("/api/v1/student-profiles/{$profile->id}/transfer-section", ['to_section_id' => $this->section->id])
            ->assertCreated();

        $profile->refresh();

        $this->assertSame($this->section->id, $profile->section_id);
        $this->assertSame($this->section->shift_id, $profile->shift_id);
        $this->assertSame($this->section->shift->class_version_id, $profile->class_version_id);
    }
}
