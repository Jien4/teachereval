<?php
// monitor_submissions.php
require_once 'functions.php';
require_admin();

if (session_status() === PHP_SESSION_NONE) session_start();

$page_title = "Monitor Submissions";
$active = "monitor";

/*
    We show:
    ✔ LIST OF TEACHERS
    ✔ For each teacher:
         - Students assigned to that teacher (based on course/year/section) who already submitted
         - Students assigned to that teacher who have not yet submitted
*/

// ---------------------------------------------------
// Fetch teachers with course info
// ---------------------------------------------------
$teachers = $conn->query("
    SELECT 
        t.id,
        t.name,
        MIN(s.course) AS course
    FROM teachers t
    LEFT JOIN teacher_subjects ts ON ts.teacher_id = t.id
    LEFT JOIN subjects s ON s.id = ts.subject_id
    GROUP BY t.id, t.name
    ORDER BY course, name
")->fetchAll(PDO::FETCH_ASSOC);

// ---------------------------------------------------
// Fetch all students
// ---------------------------------------------------
$students = $conn->query("
    SELECT id, fullname, school_id, course, year, section
    FROM students
    ORDER BY course, year, section, fullname
")->fetchAll(PDO::FETCH_ASSOC);

// ---------------------------------------------------
// Fetch all submissions
// ---------------------------------------------------
$submissions = $conn->query("
    SELECT e.id, e.student_id, e.teacher_id
    FROM evaluations e
")->fetchAll(PDO::FETCH_ASSOC);

// Map submissions for fast lookup
$submitted = [];
foreach ($submissions as $s) {
    $submitted[$s['student_id']][$s['teacher_id']] = true;
}

// ---------------------------------------------------
// Fetch teacher subjects with section
// ---------------------------------------------------
$teacherSubjects = $conn->query("
    SELECT ts.teacher_id, s.course, s.year, ts.section
    FROM teacher_subjects ts
    JOIN subjects s ON s.id = ts.subject_id
")->fetchAll(PDO::FETCH_ASSOC);

// Map teacher_id => array of course/year/section
$teacherToSections = [];
foreach ($teacherSubjects as $ts) {
    $teacherToSections[$ts['teacher_id']][] = [
        'course' => $ts['course'],
        'year' => $ts['year'],
        'section' => $ts['section']
    ];
}

// Helper: check if a student matches a teacher’s section
function studentMatchesTeacher($student, $teacherSections) {
    foreach ($teacherSections as $sec) {
        if (
            strtoupper(trim($student['course'])) === strtoupper(trim($sec['course'])) &&
            trim($student['year']) === trim($sec['year']) &&
            trim($student['section']) === trim($sec['section'])
        ) {
            return true;
        }
    }
    return false;
}

ob_start();
?>

<div class="card p-3">
    <h5 class="mb-3">Monitor Submissions</h5>

    <p class="text-muted mb-3">
        This page shows which students have <strong>submitted</strong> or <strong>not yet submitted</strong> evaluations for each teacher.
    </p>

    <?php foreach ($teachers as $t): ?>
        <div class="border rounded p-3 mb-4 bg-light">
            <h6 class="mb-1">
                <strong><?php echo htmlspecialchars($t['name']); ?></strong>
            </h6>
            <div class="text-muted mb-2">
                Course: <?php echo htmlspecialchars($t['course'] ?? 'N/A'); ?>
            </div>

            <?php
            // Students actually assigned to this teacher
            $teacherSections = $teacherToSections[$t['id']] ?? [];
            $studList = array_filter($students, fn($s) => studentMatchesTeacher($s, $teacherSections));

            $submittedList = [];
            $notSubmitted = [];

            foreach ($studList as $stud) {
                $has = isset($submitted[$stud['id']][$t['id']]);
                if ($has) $submittedList[] = $stud;
                else $notSubmitted[] = $stud;
            }
            ?>

            <div class="row">
                <!-- Submitted -->
                <div class="col-md-6">
                    <div class="card mb-2">
                        <div class="card-header bg-success text-white py-1">
                            Submitted (<?php echo count($submittedList); ?>)
                        </div>
                        <div class="card-body p-2" style="max-height: 200px; overflow-y:auto;">
                            <?php if (empty($submittedList)): ?>
                                <div class="text-muted small">No submissions yet.</div>
                            <?php else: ?>
                                <ul class="list-group list-group-flush">
                                <?php foreach ($submittedList as $s): ?>
                                    <li class="list-group-item py-1 small">
                                        <?php echo htmlspecialchars($s['fullname']); ?>
                                        <span class="text-muted">
                                            (<?php echo htmlspecialchars($s['school_id']); ?>)
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Not Submitted -->
                <div class="col-md-6">
                    <div class="card mb-2">
                        <div class="card-header bg-danger text-white py-1">
                            Not Submitted (<?php echo count($notSubmitted); ?>)
                        </div>
                        <div class="card-body p-2" style="max-height: 200px; overflow-y:auto;">
                            <?php if (empty($notSubmitted)): ?>
                                <div class="text-success small">All students submitted.</div>
                            <?php else: ?>
                                <ul class="list-group list-group-flush">
                                <?php foreach ($notSubmitted as $s): ?>
                                    <li class="list-group-item py-1 small">
                                        <?php echo htmlspecialchars($s['fullname']); ?>
                                        <span class="text-muted">
                                            (<?php echo htmlspecialchars($s['school_id']); ?>)
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php
$content = ob_get_clean();
include 'admin_layout.php';
