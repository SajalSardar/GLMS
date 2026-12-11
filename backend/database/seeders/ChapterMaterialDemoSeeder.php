<?php

namespace Database\Seeders;

use App\Models\Chapter;
use App\Models\ChapterMaterial;
use App\Models\Section;
use App\Models\SubjectTeacherAssignment;
use App\Models\TeacherUser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class ChapterMaterialDemoSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Teacher-uploaded, section-scoped chapter materials for the sample
     * teacher (teacher@tlap.test), covering the second and third chapter
     * of each subject they're assigned to — LmsContentDemoSeeder only
     * seeds materials for each subject's *first* chapter, and those are
     * uploaded by the school_admin with no section scope at all, so they
     * never show up in ChapterMaterialController::myUploads() (filtered
     * by the Auditable created_by_type/created_by_id pair). This seeder
     * fills that gap so the teacher portal's "my uploads" list
     * (ClassMaterialsPage.tsx) has real rows, scoped the same way a live
     * upload through ChapterMaterialController::store() would be.
     *
     * A no-op if its prerequisites (the sample teacher, their subject
     * assignments, and the chapters LmsContentDemoSeeder would have
     * created) aren't present.
     */
    public function run(): void
    {
        $teacher = TeacherUser::where('email', 'teacher@tlap.test')->first();

        if (! $teacher) {
            return;
        }

        $assignments = SubjectTeacherAssignment::forTeacher($teacher->id)
            ->filter(fn (SubjectTeacherAssignment $assignment) => $assignment->section !== null && $assignment->subject !== null);

        foreach ($assignments as $assignment) {
            $classVersion = $assignment->section->shift?->classVersion;

            if (! $classVersion) {
                continue;
            }

            $chapters = Chapter::query()
                ->whereHas('book', fn ($query) => $query
                    ->where('subject_id', $assignment->subject_id)
                    ->where('class_id', $classVersion->class_id)
                    ->where('version_id', $classVersion->version_id))
                ->orderBy('order_index')
                ->skip(1)
                ->take(2)
                ->get();

            foreach ($chapters as $chapter) {
                $this->seedMaterialsForChapter($chapter, $assignment->section, $teacher);
            }
        }
    }

    private function seedMaterialsForChapter(Chapter $chapter, Section $section, TeacherUser $teacher): void
    {
        $shift = $section->shift;
        $classVersion = $shift?->classVersion;

        $scope = [
            'school_id' => $section->school_id,
            'district_id' => $section->district_id,
            'shift_id' => $shift?->id,
            'class_version_id' => $classVersion?->id,
            'class_id' => $classVersion?->class_id,
            'section_id' => $section->id,
        ];

        $notesTitle = "{$chapter->name} — Class Notes";
        $notesStoredPath = "demo/materials/teacher-{$teacher->id}-chapter-{$chapter->id}-notes.pdf";
        $notesBytes = $this->demoPdfBytes($notesTitle);
        Storage::disk('local')->put($notesStoredPath, $notesBytes);

        $this->createOrUpdate($chapter, $section, $teacher, $scope, [
            'type' => 'primary',
            'title' => $notesTitle,
            'original_filename' => 'class-notes.pdf',
            'stored_path' => $notesStoredPath,
            'size_bytes' => strlen($notesBytes),
            'order_index' => 1,
        ]);

        $worksheetTitle = "{$chapter->name} — Homework";
        $worksheetStoredPath = "demo/materials/teacher-{$teacher->id}-chapter-{$chapter->id}-homework.pdf";
        $worksheetBytes = $this->demoPdfBytes($worksheetTitle);
        Storage::disk('local')->put($worksheetStoredPath, $worksheetBytes);

        $this->createOrUpdate($chapter, $section, $teacher, $scope, [
            'type' => 'supplementary',
            'title' => $worksheetTitle,
            'original_filename' => 'homework.pdf',
            'stored_path' => $worksheetStoredPath,
            'size_bytes' => strlen($worksheetBytes),
            'order_index' => 2,
        ]);
    }

    /**
     * @param  array<string, mixed>  $scope
     * @param  array<string, mixed>  $attributes
     */
    private function createOrUpdate(Chapter $chapter, Section $section, TeacherUser $teacher, array $scope, array $attributes): void
    {
        $material = ChapterMaterial::updateOrCreate(
            ['chapter_id' => $chapter->id, 'section_id' => $section->id, 'type' => $attributes['type'], 'title' => $attributes['title']],
            [
                ...$scope,
                ...$attributes,
                'disk' => 'local',
                'mime_type' => 'application/pdf',
                'uploaded_by_id' => $teacher->id,
                'status' => 'active',
            ],
        );

        // created_by_type/created_by_id are stamped automatically from
        // Auth::user() (see Auditable::bootAuditable()), which is empty
        // in a console seeder run — forced here instead, since
        // ChapterMaterialController::myUploads() filters on exactly this
        // pair, not the bare uploaded_by_id column.
        $material->forceFill([
            'created_by_type' => $teacher::class,
            'created_by_id' => $teacher->id,
        ])->save();
    }

    /**
     * Builds a real, minimal one-page PDF (hand-rolled, not a library call —
     * this app has no PDF-generation dependency) so the demo materials'
     * download/preview routes have an actual file to serve, rather than a
     * database row pointing at a path that was never written to disk.
     * Mirrors LmsContentDemoSeeder::demoPdfBytes().
     */
    private function demoPdfBytes(string $title): string
    {
        $escapedTitle = addcslashes($title, '()\\');
        $stream = "BT /F1 18 Tf 20 100 Td ({$escapedTitle}) Tj ET";

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            4 => '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;

        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }
}
