import {
  getStudentDashboard,
  listAcademicYears,
  listBooks,
  listChapters,
  listChapterVideos,
  listClasses,
  listClassVersions,
  listStudentProfiles,
  listSubjects,
  listVersions,
  type Book,
  type Chapter,
  type ChapterVideo,
  type ClassVersion,
  type SchoolClass,
  type StudentDashboard,
  type Subject,
  type Version,
} from '@nep/api-client'

// The full, unfiltered national class/subject lists — cached for the same
// reason as allBooks()/allClassVersions() below. Several pages
// (VideoLecturePage, VideoPlaylistPage, ExamsPage, BooksPage) each fetch
// these directly for their class-filter dropdown; without caching, React
// 18 StrictMode's dev-mode double-invoked effects fire the identical
// `/classes?per_page=500` or `/subjects?per_page=500` request twice on a
// single page load, and navigating between those pages re-fetches the same
// unfiltered list again.
let allClassesPromise: Promise<SchoolClass[]> | null = null

export function allClasses(): Promise<SchoolClass[]> {
  if (!allClassesPromise) {
    allClassesPromise = listClasses({ perPage: 500 }).then((result) => result.data)
  }

  return allClassesPromise
}

let allSubjectsPromise: Promise<Subject[]> | null = null

export function allSubjects(): Promise<Subject[]> {
  if (!allSubjectsPromise) {
    allSubjectsPromise = listSubjects({ perPage: 500 }).then((result) => result.data)
  }

  return allSubjectsPromise
}

// The national Bangla/English catalog — cached for the same reason as
// allClasses()/allSubjects() above. Used to label a book/video card with
// its version name (a book's version_id now points directly here, not at a
// school-specific ClassVersion).
let allVersionsPromise: Promise<Version[]> | null = null

export function allVersions(): Promise<Version[]> {
  if (!allVersionsPromise) {
    allVersionsPromise = listVersions({ perPage: 10 }).then((result) => result.data)
  }

  return allVersionsPromise
}

// The logged-in student's own class_id (the generic SchoolClass, e.g.
// "Class 6" — not a particular school's ClassVersion), resolved from their
// own StudentProfile. There is no dedicated "/me" endpoint; the student
// role already carries student_profiles.view, so this just filters that
// index by their own user_id. Cached per userId since it never changes
// within a session, mirroring the other caches in this file.
let ownClassIdPromise: Promise<number | null> | null = null
let ownClassIdForUserId: number | null = null

export function ownClassId(userId: number, token: string): Promise<number | null> {
  if (!ownClassIdPromise || ownClassIdForUserId !== userId) {
    ownClassIdForUserId = userId
    ownClassIdPromise = listStudentProfiles({ userId, perPage: 1 }, token).then(
      (result) => result.data[0]?.class_id ?? null,
    )
  }

  return ownClassIdPromise
}

// The student's own profile id never changes within a session, so this
// lookup (unlike the dashboard rollup below) is safe to cache per userId.
// Exported for useActiveStudentProfile() — the only thing that resolves
// "my own profile id" directly now; everything else reads it (or a
// guardian's selected child's id) through that hook instead.
let ownStudentProfileIdPromise: Promise<number | null> | null = null
let ownStudentProfileIdForUserId: number | null = null

export function ownStudentProfileId(userId: number, token: string): Promise<number | null> {
  if (!ownStudentProfileIdPromise || ownStudentProfileIdForUserId !== userId) {
    ownStudentProfileIdForUserId = userId
    ownStudentProfileIdPromise = listStudentProfiles({ userId, perPage: 1 }, token).then(
      (result) => result.data[0]?.id ?? null,
    )
  }

  return ownStudentProfileIdPromise
}

// The dashboard rollup (StudentDashboardBuilder) for a given student
// profile — already scopes every exam to its class_version_id/
// academic_year_id, excludes practice exams, and carries each exam's own
// attempts_used/max_attempts/passed — exactly what ClassExamsPage needs to
// show "exams not yet attempted" without a second request per exam. Takes
// the profile id directly (resolved by the caller via
// useActiveStudentProfile(), which handles both "my own profile" and "my
// linked child's profile" for a guardian session) rather than a userId.
//
// Deliberately NOT cached across calls: those attempts_used/best_score/
// passed fields change the moment a student submits an exam, so caching
// this would show a just-finished exam as still "untaken" when
// ClassExamsPage is revisited right after.
export async function ownStudentDashboard(studentProfileId: number | null, token: string): Promise<StudentDashboard | null> {
  if (!studentProfileId) return null

  const result = await getStudentDashboard(studentProfileId, token)
  return result.data
}

// There is exactly one current academic year nationally at a time
// (AcademicYearController::setCurrent() enforces this backend-side), so
// this is resolved once and reused across calls rather than re-fetched per
// class/subject lookup.
let currentAcademicYearIdPromise: Promise<number | null> | null = null

function currentAcademicYearId(): Promise<number | null> {
  if (!currentAcademicYearIdPromise) {
    currentAcademicYearIdPromise = listAcademicYears({ currentOnly: true, perPage: 1 }).then(
      (result) => result.data[0]?.id ?? null,
    )
  }

  return currentAcademicYearIdPromise
}

// BookController/ChapterController/ChapterVideoController::index() all
// return every row unfiltered (and unpaginated) when called with no
// params — confirmed by reading the backend controllers, which only apply
// a `->where(...)` when the corresponding query param is actually present.
// So "every book/chapter/chapter-video platform-wide" is one cheap call
// each, cached for the page's lifetime, and every class/subject-scoped
// helper below filters these in memory instead of asking the backend to
// filter per class-version/book/chapter. An earlier version of this file
// called listBooks()/listChapters()/listChapterVideos() once PER
// class-version/book/chapter it had already fetched — harmless for a
// single class+subject lookup, but classSubjectPairsWithVideos() (which
// scans every class) turned that into 1000+ requests in practice.
let allBooksPromise: Promise<Book[]> | null = null

function allBooks(): Promise<Book[]> {
  if (!allBooksPromise) {
    allBooksPromise = listBooks().then((result) => result.data)
  }

  return allBooksPromise
}

let allChaptersPromise: Promise<Chapter[]> | null = null

function allChapters(): Promise<Chapter[]> {
  if (!allChaptersPromise) {
    allChaptersPromise = listChapters().then((result) => result.data)
  }

  return allChaptersPromise
}

// Every ClassVersion nationally, across every school — cached for the same
// reason as allBooks()/allChapters() above. ClassVersionController::index()
// only applies a `class_id`/`school_id` filter when that param is present,
// so this one unfiltered call (with the per-class/per-school filtering done
// in memory below) replaces what used to be a *separate*
// `listClassVersions({ classId, perPage: 500 })` request fired from
// subjectsForClass(), booksForClassAndSubject(), classSubjectPairsWithVideos()
// AND the pages themselves for the very same classId on the very same page
// load — e.g. VideoPlaylistPage was issuing that identical request three
// times over before this cache was introduced.
let allClassVersionsPromise: Promise<ClassVersion[]> | null = null

export function allClassVersions(): Promise<ClassVersion[]> {
  if (!allClassVersionsPromise) {
    allClassVersionsPromise = listClassVersions({ perPage: 500 }).then((result) => result.data)
  }

  return allClassVersionsPromise
}

export async function classVersionsForClass(classId: number | null): Promise<ClassVersion[]> {
  if (!classId) return []

  const versions = await allClassVersions()
  return versions.filter((version) => version.class_id === classId)
}

let allChapterVideosPromise: Promise<ChapterVideo[]> | null = null

// Only ever used to answer "does this chapter have at least one (enabled)
// video" — the actual playable video list for ONE chapter is still fetched
// directly via listChapterVideos({ chapterId }) where it's needed (that's
// already a single, correctly-scoped call, not N+1).
function allChapterVideos(): Promise<ChapterVideo[]> {
  if (!allChapterVideosPromise) {
    allChapterVideosPromise = listChapterVideos().then((result) => result.data)
  }

  return allChapterVideosPromise
}

// The "browse every book" entry point for BooksPage's default view — every
// book for the current academic year, across every class/subject/school,
// built from the same cached allBooks() the class/subject-scoped helpers
// below already use (so visiting BooksPage after VideoLecturePage, or vice
// versa, doesn't re-fetch /books a second time).
export async function currentYearBooks(): Promise<Book[]> {
  const [books, academicYearId] = await Promise.all([allBooks(), currentAcademicYearId()])

  return academicYearId === null ? books : books.filter((book) => book.academic_year_id === academicYearId)
}

// Books are national curriculum content — class_id/version_id are plain
// columns on the Book row itself (no school in the picture at all). This is
// the shared first stage used by both BooksPage (which stops here) and
// VideoLecturePage (which continues on to chapters and videos).
//
// Results are further filtered down to the current academic year's books
// only — a book created for a past/future year shouldn't appear to a
// browsing student.
export async function booksForClassAndSubject(classId: number | null, subjectId: number | null): Promise<Book[]> {
  if (!classId) return []

  const [academicYearId, books] = await Promise.all([currentAcademicYearId(), allBooks()])

  return books.filter(
    (book) =>
      book.class_id === classId &&
      (subjectId === null || book.subject_id === subjectId) &&
      (academicYearId === null || book.academic_year_id === academicYearId),
  )
}

// "Which subjects does this class actually have" — not every subject
// nationally, but the union of subjects taught by every school's version
// of this class (via each ClassVersion's own `version_subjects` pivot,
// already eager-loaded by listClassVersions()). Reuses the same
// cross-school ClassVersion resolution as booksForClassAndSubject(), kept
// separate from it since this needs the versions' `subjects` field rather
// than their books.
export async function subjectsForClass(classId: number | null): Promise<Subject[]> {
  if (!classId) return []

  const versions = await classVersionsForClass(classId)
  const bySubjectId = new Map<number, Subject>()

  for (const version of versions) {
    for (const subject of version.subjects ?? []) {
      bySubjectId.set(subject.id, subject)
    }
  }

  return [...bySubjectId.values()].sort((a, b) => a.name.localeCompare(b.name))
}

export interface ChapterWithBook {
  chapter: Chapter
  book: Book
}

// One level deeper than `booksForClassAndSubject`: every chapter under
// every cross-school book for this class/subject, paired with its own
// book. No video filtering here — `chaptersWithVideosForClassAndSubject`
// (below) adds that on top; the practice-exam chapter picker needs every
// chapter regardless of whether it has a video.
export async function chaptersForClassAndSubject(
  classId: number | null,
  subjectId: number | null,
): Promise<ChapterWithBook[]> {
  const [books, chapters] = await Promise.all([booksForClassAndSubject(classId, subjectId), allChapters()])
  const bookById = new Map(books.map((book) => [book.id, book]))

  return chapters
    .filter((chapter) => bookById.has(chapter.book_id))
    .map((chapter) => ({ chapter, book: bookById.get(chapter.book_id)! }))
}

export interface ChapterWithVideoCount {
  chapter: Chapter
  book: Book
  videoCount: number
}

// One level deeper than `chaptersForClassAndSubject`: for every chapter,
// check for at least one (enabled) video.
export async function chaptersWithVideosForClassAndSubject(
  classId: number | null,
  subjectId: number | null,
): Promise<ChapterWithVideoCount[]> {
  const [chaptersWithBooks, videos] = await Promise.all([
    chaptersForClassAndSubject(classId, subjectId),
    allChapterVideos(),
  ])

  const videoCountByChapterId = new Map<number, number>()
  for (const video of videos) {
    videoCountByChapterId.set(video.chapter_id, (videoCountByChapterId.get(video.chapter_id) ?? 0) + 1)
  }

  return chaptersWithBooks
    .map(({ chapter, book }) => ({ chapter, book, videoCount: videoCountByChapterId.get(chapter.id) ?? 0 }))
    .filter((entry) => entry.videoCount > 0)
}

export interface ClassSubjectPair {
  classId: number
  subjectId: number
  // Every national Version (Bangla/English) that contributed at least one
  // video to this pair — since chapters pool across whichever version(s)
  // the class/subject's books were written in, a subject can have videos
  // from more than one version. The page decides what to do with more than
  // one (e.g. only label the card with a version name when there's exactly
  // one).
  versionIds: number[]
}

// The "browse everything" entry point for VideoLecturePage's default view —
// every (class, subject) pair that has at least one video, ACROSS every
// class. Built entirely from the cached allBooks()/allChapters()/
// allChapterVideos(), so this costs a handful of requests total regardless
// of how many classes/subjects/chapters exist — see the cache comment above
// for why that matters here specifically.
export async function classSubjectPairsWithVideos(): Promise<ClassSubjectPair[]> {
  const [academicYearId, books, chapters, videos] = await Promise.all([
    currentAcademicYearId(),
    allBooks(),
    allChapters(),
    allChapterVideos(),
  ])

  const chapterIdsWithVideo = new Set(videos.map((video) => video.chapter_id))

  const classAndSubjectByBookId = new Map<number, { classId: number; subjectId: number; versionId: number }>()
  for (const book of books) {
    if (academicYearId !== null && book.academic_year_id !== academicYearId) continue

    classAndSubjectByBookId.set(book.id, { classId: book.class_id, subjectId: book.subject_id, versionId: book.version_id })
  }

  const pairsWithVideo = new Map<string, { classId: number; subjectId: number; versionIds: Set<number> }>()
  for (const chapter of chapters) {
    if (!chapterIdsWithVideo.has(chapter.id)) continue

    const info = classAndSubjectByBookId.get(chapter.book_id)
    if (!info) continue

    const key = `${info.classId}:${info.subjectId}`
    const existing = pairsWithVideo.get(key)

    if (existing) {
      existing.versionIds.add(info.versionId)
    } else {
      pairsWithVideo.set(key, { classId: info.classId, subjectId: info.subjectId, versionIds: new Set([info.versionId]) })
    }
  }

  return [...pairsWithVideo.values()].map((pair) => ({
    classId: pair.classId,
    subjectId: pair.subjectId,
    versionIds: [...pair.versionIds],
  }))
}
