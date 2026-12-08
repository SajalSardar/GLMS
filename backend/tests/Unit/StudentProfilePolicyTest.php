<?php

namespace Tests\Unit;

use App\Models\Guardian;
use App\Models\GuardianUser;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\StudentUser;
use App\Models\User;
use App\Policies\StudentProfilePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentProfilePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_attach_guardian_and_transfer_section_use_the_update_ability(): void
    {
        $permission = Permission::create(['name' => 'student_profiles.update', 'label' => 'Update student profiles']);
        $role = Role::create(['name' => 'school_admin_sp_update', 'label' => 'School Admin']);
        $role->permissions()->attach($permission);

        $user = User::factory()->create(['role_id' => $role->id]);
        $targetUser = StudentUser::factory()->create();
        $profile = StudentProfile::create(['user_id' => $targetUser->id]);

        $policy = new StudentProfilePolicy;

        $this->assertTrue($policy->attachGuardian($user, $profile));
        $this->assertTrue($policy->transferSection($user, $profile));
    }

    public function test_attach_guardian_and_transfer_section_are_denied_without_the_update_permission(): void
    {
        $role = Role::create(['name' => 'no_perm_sp', 'label' => 'No Permission']);
        $user = User::factory()->create(['role_id' => $role->id]);
        $targetUser = StudentUser::factory()->create();
        $profile = StudentProfile::create(['user_id' => $targetUser->id]);

        $policy = new StudentProfilePolicy;

        $this->assertFalse($policy->attachGuardian($user, $profile));
        $this->assertFalse($policy->transferSection($user, $profile));
    }

    /**
     * Regression test: student_profiles.view is held broadly by the
     * student role (see RolePermissionSeeder), for the self-lookup every
     * student-portal dashboard page does via useActiveStudentProfile() —
     * view() must never fall through to that bare permission check for a
     * StudentUser, or any student could view any other student's full
     * profile (DOB, blood group, home address, guardians' contact info)
     * just by id, the same pitfall viewDashboard() already guards
     * against for its own ability.
     */
    public function test_a_student_may_view_only_their_own_profile(): void
    {
        $permission = Permission::create(['name' => 'student_profiles.view', 'label' => 'View student profiles']);
        $role = Role::create(['name' => 'student_sp_view', 'label' => 'Student']);
        $role->permissions()->attach($permission);

        $self = StudentUser::factory()->create(['role_id' => $role->id]);
        $own = StudentProfile::create(['user_id' => $self->id]);

        $other = StudentUser::factory()->create(['role_id' => $role->id]);
        $someoneElses = StudentProfile::create(['user_id' => $other->id]);

        $policy = new StudentProfilePolicy;

        $this->assertTrue($policy->view($self, $own));
        $this->assertFalse($policy->view($self, $someoneElses));
    }

    /**
     * Same pitfall as above, for the parent_guardian role: it also holds
     * student_profiles.view broadly, so view() must scope a guardian to
     * only their own linked children, not any student.
     */
    public function test_a_guardian_may_view_only_their_linked_childs_profile(): void
    {
        $permission = Permission::create(['name' => 'student_profiles.view', 'label' => 'View student profiles']);
        $role = Role::create(['name' => 'guardian_sp_view', 'label' => 'Guardian']);
        $role->permissions()->attach($permission);

        $guardianUser = GuardianUser::factory()->create(['role_id' => $role->id]);
        $guardian = Guardian::create(['user_id' => $guardianUser->id, 'name' => 'Guardian', 'phone' => '01700000001']);

        $childUser = StudentUser::factory()->create();
        $linkedChild = StudentProfile::create(['user_id' => $childUser->id]);
        $guardian->students()->attach($linkedChild->id, ['relation' => 'father', 'is_primary' => true]);

        $otherUser = StudentUser::factory()->create();
        $unrelatedStudent = StudentProfile::create(['user_id' => $otherUser->id]);

        $policy = new StudentProfilePolicy;

        $this->assertTrue($policy->view($guardianUser, $linkedChild));
        $this->assertFalse($policy->view($guardianUser, $unrelatedStudent));
    }

    /**
     * Staff roles (national_admin, school_admin, etc.) are never a
     * StudentUser or GuardianUser, so view()'s broad permission check
     * must still work for them exactly as before this fix.
     */
    public function test_staff_with_the_view_permission_may_view_any_profile(): void
    {
        $permission = Permission::create(['name' => 'student_profiles.view', 'label' => 'View student profiles']);
        $role = Role::create(['name' => 'staff_sp_view', 'label' => 'School Admin']);
        $role->permissions()->attach($permission);

        $staff = User::factory()->create(['role_id' => $role->id]);
        $targetUser = StudentUser::factory()->create();
        $profile = StudentProfile::create(['user_id' => $targetUser->id]);

        $policy = new StudentProfilePolicy;

        $this->assertTrue($policy->view($staff, $profile));
    }
}
