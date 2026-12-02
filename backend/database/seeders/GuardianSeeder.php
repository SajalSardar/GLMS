<?php

namespace Database\Seeders;

use App\Models\Guardian;
use App\Models\GuardianUser;
use App\Models\StudentProfile;
use App\Models\StudentUser;
use Illuminate\Database\Seeder;

class GuardianSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Attaches a guardian to the sample parent_guardian user created by
     * UserSeeder and links them to the sample student profile as father,
     * plus two of StudentDemoSeeder's students as siblings — so the
     * Student Portal's guardian "switch child" picker has more than one
     * child to actually show and switch between. Runs after
     * StudentDemoSeeder (see DatabaseSeeder) so those sibling profiles
     * already exist.
     */
    public function run(): void
    {
        $user = GuardianUser::where('email', 'parent.guardian@tlap.test')->first();

        $guardian = Guardian::updateOrCreate(
            ['phone' => '01810000001'],
            [
                'user_id' => $user?->id,
                'name' => 'Abdul Karim',
                'bn_name' => 'আব্দুল করিম',
                'email' => 'parent.guardian@tlap.test',
                'occupation' => 'Farmer',
                'present_address' => 'Debidwar, Comilla',
            ],
        );

        $siblingEmails = ['fatema-akter@tlap.test', 'jahidul-islam@tlap.test'];

        $studentUserIds = StudentUser::whereIn('email', $siblingEmails)->pluck('id');

        $studentProfile = StudentProfile::where('student_id', 'STU-0001')->first();
        $siblingProfiles = StudentProfile::whereIn('user_id', $studentUserIds)->get();

        foreach ([$studentProfile, ...$siblingProfiles] as $profile) {
            if ($profile) {
                $profile->guardians()->syncWithoutDetaching([
                    $guardian->id => ['relation' => 'father', 'is_primary' => true],
                ]);
            }
        }
    }
}
