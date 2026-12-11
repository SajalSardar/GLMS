<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\Division;
use App\Models\School;
use App\Models\TeacherLeaveApplication;
use App\Models\Upazila;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherLeaveApplicationControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private School $schoolA;

    private School $schoolB;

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
    }

    public function test_teacher_can_submit_a_leave_application_scoped_to_their_own_school(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);

        $response = $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-03',
            'reason' => 'Family event',
        ])->assertCreated();

        $response->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.school_id', $this->schoolA->id)
            ->assertJsonPath('data.teacher_id', $teacher->id)
            ->assertJsonPath('data.delegate_teacher_id', null);

        $this->assertDatabaseHas('teacher_leave_applications', [
            'teacher_id' => $teacher->id,
            'school_id' => $this->schoolA->id,
            'district_id' => $this->schoolA->district_id,
            'status' => 'pending',
        ]);
    }

    public function test_teacher_can_name_a_colleague_at_the_same_school_as_substitute(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);
        $colleague = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-03',
            'reason' => 'Family event',
            'delegate_teacher_id' => $colleague->id,
        ])->assertCreated()->assertJsonPath('data.delegate.id', $colleague->id);
    }

    public function test_store_rejects_naming_yourself_as_substitute(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-03', 'reason' => 'Family event',
            'delegate_teacher_id' => $teacher->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('delegate_teacher_id');
    }

    public function test_store_rejects_a_substitute_from_a_different_school(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);
        $otherSchoolTeacher = $this->teacherActorWithPermissions([], $this->schoolB->id, $this->schoolB->district_id);

        $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-03', 'reason' => 'Family event',
            'delegate_teacher_id' => $otherSchoolTeacher->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('delegate_teacher_id');
    }

    public function test_store_rejects_to_date_before_from_date(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-05', 'to_date' => '2026-12-01', 'reason' => 'Family event',
        ])->assertUnprocessable()->assertJsonValidationErrors('to_date');
    }

    public function test_store_rejects_an_overlapping_existing_request(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-10', 'reason' => 'First request',
        ])->assertCreated();

        $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-05', 'to_date' => '2026-12-15', 'reason' => 'Overlapping request',
        ])->assertUnprocessable()->assertJsonValidationErrors('from_date');
    }

    public function test_store_rejects_a_teacher_with_no_school_assigned(): void
    {
        $teacher = $this->teacherActorWithPermissions([], null, null);

        $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-03', 'reason' => 'Family event',
        ])->assertUnprocessable()->assertJsonValidationErrors('teacher');
    }

    public function test_store_is_forbidden_for_a_non_teacher_actor(): void
    {
        $staff = $this->actorWithPermissions([]);

        $this->actingAs($staff, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-03', 'reason' => 'Family event',
        ])->assertForbidden();
    }

    public function test_mine_returns_only_this_teachers_own_applications(): void
    {
        $teacherA = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);
        $teacherB = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($teacherA, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-02', 'reason' => 'A',
        ])->assertCreated();

        $this->actingAs($teacherB, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-02', 'reason' => 'B',
        ])->assertCreated();

        $this->actingAs($teacherA, 'sanctum')
            ->getJson('/api/v1/teacher-leave-applications/mine')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reason', 'A');
    }

    public function test_colleagues_returns_only_other_teachers_at_the_same_school(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);
        $colleague = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);
        $otherSchoolTeacher = $this->teacherActorWithPermissions([], $this->schoolB->id, $this->schoolB->district_id);

        $response = $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/teacher-leave-applications/colleagues')
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($colleague->id));
        $this->assertFalse($ids->contains($teacher->id));
        $this->assertFalse($ids->contains($otherSchoolTeacher->id));
    }

    /**
     * Security regression: TenantScope falls through to completely
     * unrestricted once an actor has BOTH school_id and district_id null
     * (see TenantScope::apply()), which a real, already-tested state for
     * a TeacherUser (test_store_rejects_a_teacher_with_no_school_assigned).
     * Before colleagues() added its own explicit school_id filter, a
     * null-school teacher calling this endpoint got back every teacher in
     * the entire system instead of an empty list. Seeds a real teacher at
     * a real school so a regression to "return everyone" would be caught.
     */
    public function test_colleagues_returns_empty_for_a_teacher_with_no_school_assigned(): void
    {
        $unassignedTeacher = $this->teacherActorWithPermissions([], null, null);
        $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);
        // A second null-school teacher: a plain where('school_id', null) would
        // degenerate into whereNull('school_id') and match this one — the
        // result must still be empty, not "every other schoolless teacher".
        $this->teacherActorWithPermissions([], null, null);

        $response = $this->actingAs($unassignedTeacher, 'sanctum')
            ->getJson('/api/v1/teacher-leave-applications/colleagues')
            ->assertOk();

        $this->assertSame([], $response->json('data'));
    }

    public function test_school_admin_sees_only_their_own_schools_applications(): void
    {
        $teacherA = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);
        $teacherB = $this->teacherActorWithPermissions([], $this->schoolB->id, $this->schoolB->district_id);

        $this->actingAs($teacherA, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-02', 'reason' => 'A',
        ])->assertCreated();

        $this->actingAs($teacherB, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-02', 'reason' => 'B',
        ])->assertCreated();

        $schoolAdminA = $this->actorWithPermissions(['teacher_leave_applications.view'], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($schoolAdminA, 'sanctum')
            ->getJson('/api/v1/teacher-leave-applications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reason', 'A');
    }

    public function test_national_admin_sees_every_schools_applications(): void
    {
        $teacherA = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);
        $teacherB = $this->teacherActorWithPermissions([], $this->schoolB->id, $this->schoolB->district_id);

        $this->actingAs($teacherA, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-02', 'reason' => 'A',
        ])->assertCreated();

        $this->actingAs($teacherB, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-02', 'reason' => 'B',
        ])->assertCreated();

        $nationalAdmin = $this->actorWithPermissions(['teacher_leave_applications.view']);

        $this->actingAs($nationalAdmin, 'sanctum')
            ->getJson('/api/v1/teacher-leave-applications')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_index_is_forbidden_without_the_view_permission(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/teacher-leave-applications')
            ->assertForbidden();
    }

    public function test_school_admin_can_approve_an_application(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);
        $applicationId = $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-02', 'reason' => 'Sick',
        ])->json('data.id');

        $schoolAdmin = $this->actorWithPermissions(['teacher_leave_applications.view', 'teacher_leave_applications.update'], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($schoolAdmin, 'sanctum')
            ->patchJson("/api/v1/teacher-leave-applications/{$applicationId}/review", [
                'status' => 'approved',
                'admin_comment' => 'Get well soon',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.admin_comment', 'Get well soon')
            ->assertJsonPath('data.reviewed_by.id', $schoolAdmin->id);
    }

    public function test_review_is_forbidden_for_a_teacher_without_the_update_permission(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);
        $applicationId = $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-02', 'reason' => 'Sick',
        ])->json('data.id');

        $otherTeacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($otherTeacher, 'sanctum')
            ->patchJson("/api/v1/teacher-leave-applications/{$applicationId}/review", ['status' => 'approved'])
            ->assertForbidden();
    }

    /**
     * Pins the real, intended behavior: review() has no guard against
     * re-deciding an already-decided application — it mirrors
     * StudentLeaveApplicationController::review()'s own identical lack of
     * a re-review guard, a deliberate consistency choice with this
     * codebase's established convention for the analogous resource, not
     * an oversight. A future change to this behavior should be a
     * deliberate decision, caught by this test breaking, not an
     * accidental regression.
     */
    public function test_review_allows_re_reviewing_an_already_decided_application(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);
        $applicationId = $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-02', 'reason' => 'Sick',
        ])->json('data.id');

        $schoolAdmin = $this->actorWithPermissions(['teacher_leave_applications.view', 'teacher_leave_applications.update'], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($schoolAdmin, 'sanctum')
            ->patchJson("/api/v1/teacher-leave-applications/{$applicationId}/review", ['status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->actingAs($schoolAdmin, 'sanctum')
            ->patchJson("/api/v1/teacher-leave-applications/{$applicationId}/review", ['status' => 'rejected'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->assertDatabaseHas('teacher_leave_applications', [
            'id' => $applicationId,
            'status' => 'rejected',
        ]);
    }

    public function test_review_rejects_an_invalid_status(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);
        $applicationId = $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher-leave-applications', [
            'from_date' => '2026-12-01', 'to_date' => '2026-12-02', 'reason' => 'Sick',
        ])->json('data.id');

        $schoolAdmin = $this->actorWithPermissions(['teacher_leave_applications.view', 'teacher_leave_applications.update'], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($schoolAdmin, 'sanctum')
            ->patchJson("/api/v1/teacher-leave-applications/{$applicationId}/review", ['status' => 'pending'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_index_can_filter_to_currently_active_applications(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);

        $active = TeacherLeaveApplication::create([
            'teacher_id' => $teacher->id, 'school_id' => $this->schoolA->id, 'district_id' => $this->schoolA->district_id,
            'from_date' => now()->subDay()->toDateString(), 'to_date' => now()->addDay()->toDateString(),
            'reason' => 'Currently on leave', 'status' => 'approved',
        ]);

        TeacherLeaveApplication::create([
            'teacher_id' => $teacher->id, 'school_id' => $this->schoolA->id, 'district_id' => $this->schoolA->district_id,
            'from_date' => now()->addDays(10)->toDateString(), 'to_date' => now()->addDays(12)->toDateString(),
            'reason' => 'Future leave, still pending', 'status' => 'pending',
        ]);

        $nationalAdmin = $this->actorWithPermissions(['teacher_leave_applications.view']);

        $this->actingAs($nationalAdmin, 'sanctum')
            ->getJson('/api/v1/teacher-leave-applications?current=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);
    }

    public function test_index_can_filter_by_a_date_range_overlapping_leave_regardless_of_status(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->schoolA->id, $this->schoolA->district_id);

        $withinRangeApproved = TeacherLeaveApplication::create([
            'teacher_id' => $teacher->id, 'school_id' => $this->schoolA->id, 'district_id' => $this->schoolA->district_id,
            'from_date' => '2027-01-05', 'to_date' => '2027-01-07',
            'reason' => 'Within the queried range', 'status' => 'approved',
        ]);

        TeacherLeaveApplication::create([
            'teacher_id' => $teacher->id, 'school_id' => $this->schoolA->id, 'district_id' => $this->schoolA->district_id,
            'from_date' => '2027-02-01', 'to_date' => '2027-02-02',
            'reason' => 'Outside the queried range', 'status' => 'approved',
        ]);

        $withinRangePending = TeacherLeaveApplication::create([
            'teacher_id' => $teacher->id, 'school_id' => $this->schoolA->id, 'district_id' => $this->schoolA->district_id,
            'from_date' => '2027-01-06', 'to_date' => '2027-01-08',
            'reason' => 'Within range but still pending', 'status' => 'pending',
        ]);

        $nationalAdmin = $this->actorWithPermissions(['teacher_leave_applications.view']);

        // Bare date range: status-agnostic, matches both in-range rows.
        $bareRangeResponse = $this->actingAs($nationalAdmin, 'sanctum')
            ->getJson('/api/v1/teacher-leave-applications?from_date=2027-01-01&to_date=2027-01-10')
            ->assertOk()
            ->assertJsonCount(2, 'data');
        $this->assertEqualsCanonicalizing(
            [$withinRangeApproved->id, $withinRangePending->id],
            collect($bareRangeResponse->json('data'))->pluck('id')->all(),
        );

        // Combined with status: narrows to just the approved one, same as
        // TeachersOnLeavePage's "who was on leave during this window" query.
        $this->actingAs($nationalAdmin, 'sanctum')
            ->getJson('/api/v1/teacher-leave-applications?from_date=2027-01-01&to_date=2027-01-10&status=approved')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $withinRangeApproved->id);
    }
}
