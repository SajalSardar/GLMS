<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Books/chapters/chapter videos are national curriculum content — only
     * national_admin ever holds books.create/chapters.create/
     * chapter_videos.create (see RolePermissionSeeder; no school_admin or
     * teacher role has them) — so tying a book to one specific school's
     * class_versions row (rather than just the class and version it's
     * actually for) was never right: a book created under School A's
     * "Class 6 Bangla" row was invisible to every other school offering
     * that same class and version, forcing national_admin to recreate the
     * identical book once per school. This moves books directly onto
     * (class_id, version_id) — chapters/chapter_videos need no equivalent
     * change, since neither carries its own class_version_id; both reach
     * class/version transitively through book_id.
     */
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->foreignId('class_id')->nullable()->after('class_version_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('version_id')->nullable()->after('class_id')->constrained('versions')->cascadeOnDelete();
        });

        $books = DB::table('books')
            ->join('class_versions', 'books.class_version_id', '=', 'class_versions.id')
            ->select('books.id', 'class_versions.class_id', 'class_versions.version_id', 'books.subject_id', 'books.name')
            ->get();

        foreach ($books as $book) {
            DB::table('books')->where('id', $book->id)->update([
                'class_id' => $book->class_id,
                'version_id' => $book->version_id,
            ]);
        }

        // Re-parenting onto (class_id, version_id) can turn what were
        // distinct, per-school books (same subject+name, each under a
        // different school's class_versions row) into exact duplicates.
        // Keep the lowest id as the survivor, move any of a duplicate's
        // chapters onto it (a book with existing chapters can't otherwise
        // be deleted — see BookController::destroy()), then remove the
        // duplicate rows outright rather than soft-deleting them: they
        // were never distinct content to begin with, just the same book
        // repeated once per school.
        $duplicateGroups = DB::table('books')
            ->select('class_id', 'version_id', 'subject_id', 'name')
            ->groupBy('class_id', 'version_id', 'subject_id', 'name')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicateGroups as $group) {
            $ids = DB::table('books')
                ->where('class_id', $group->class_id)
                ->where('version_id', $group->version_id)
                ->where('subject_id', $group->subject_id)
                ->where('name', $group->name)
                ->orderBy('id')
                ->pluck('id');

            $survivorId = $ids->shift();

            DB::table('chapters')->whereIn('book_id', $ids)->update(['book_id' => $survivorId]);
            DB::table('books')->whereIn('id', $ids)->delete();
        }

        Schema::table('books', function (Blueprint $table) {
            $table->unsignedBigInteger('class_id')->nullable(false)->change();
            $table->unsignedBigInteger('version_id')->nullable(false)->change();
        });

        Schema::table('books', function (Blueprint $table) {
            // MySQL refuses to drop the unique index first — it's still
            // backing the class_version_id foreign key at that point.
            $table->dropForeign(['class_version_id']);
            $table->dropUnique(['class_version_id', 'subject_id', 'name']);
            $table->dropColumn('class_version_id');
            $table->unique(['class_id', 'version_id', 'subject_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * Lossy by nature: a (class_id, version_id) pair that several schools
     * share has no single "correct" school to restore class_version_id
     * to, since the whole point of the up() migration was removing that
     * per-school distinction. This picks whichever matching class_versions
     * row sorts first — good enough to make the column non-null again,
     * not a faithful undo of the forward migration's dedup.
     */
    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->foreignId('class_version_id')->nullable()->after('subject_id')->constrained()->cascadeOnDelete();
        });

        $books = DB::table('books')->select('id', 'class_id', 'version_id')->get();

        foreach ($books as $book) {
            $classVersionId = DB::table('class_versions')
                ->where('class_id', $book->class_id)
                ->where('version_id', $book->version_id)
                ->orderBy('id')
                ->value('id');

            if ($classVersionId !== null) {
                DB::table('books')->where('id', $book->id)->update(['class_version_id' => $classVersionId]);
            } else {
                // No school offers this (class_id, version_id) combination
                // at all, so there's no class_versions row to restore onto
                // — the forward migration's whole point was allowing books
                // like this to exist. Remove it (chapters cascade) rather
                // than leave class_version_id NULL, which the next step's
                // nullable(false)->change() would otherwise reject.
                DB::table('books')->where('id', $book->id)->delete();
            }
        }

        Schema::table('books', function (Blueprint $table) {
            $table->unsignedBigInteger('class_version_id')->nullable(false)->change();
        });

        Schema::table('books', function (Blueprint $table) {
            // Same MySQL constraint as up()'s matching comment: class_id's
            // own single-column index gets absorbed into this composite
            // unique the moment the composite exists (it's the leftmost
            // column), so the FK must be dropped before the index is.
            $table->dropForeign(['class_id']);
            $table->dropForeign(['version_id']);
            $table->dropUnique(['class_id', 'version_id', 'subject_id', 'name']);
            $table->dropColumn(['class_id', 'version_id']);
            $table->unique(['class_version_id', 'subject_id', 'name']);
        });
    }
};
