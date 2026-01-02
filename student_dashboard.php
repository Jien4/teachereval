<?php
require_once 'functions.php';
require_student();

$student_id = $_SESSION['student_id'] ?? 0;

/* =====================================================
   CHECK ACTIVE EVALUATION PERIOD
===================================================== */
$has_active_period = false;

try {
    $stmt = $conn->prepare("
        SELECT id
        FROM evaluation_periods
        WHERE closed = 0
          AND start_date <= CURDATE()
          AND end_date >= CURDATE()
        LIMIT 1
    ");
    $stmt->execute();
    $has_active_period = (bool)$stmt->fetch();
} catch (Exception $e) {
    $has_active_period = false;
}

/* =====================================================
   STUDENT COURSE / YEAR / SECTION
===================================================== */
$student_course  = trim((string)($_SESSION['student_course'] ?? ''));
$student_year    = trim((string)($_SESSION['student_year'] ?? ''));
$student_section = trim((string)($_SESSION['student_section'] ?? ''));

if ($student_course === '' || $student_year === '' || $student_section === '') {
    try {
        $s = $conn->prepare("SELECT course, year, section FROM students WHERE id = :id LIMIT 1");
        $s->execute([':id' => $student_id]);
        if ($row = $s->fetch(PDO::FETCH_ASSOC)) {
            $_SESSION['student_course']  = $student_course  = $row['course'];
            $_SESSION['student_year']    = $student_year    = $row['year'];
            $_SESSION['student_section'] = $student_section = $row['section'];
        }
    } catch (Exception $e) {}
}

$student_course_norm  = mb_strtoupper($student_course);
$student_year_norm    = $student_year;
$student_section_norm = $student_section;

/* =====================================================
   FETCH TEACHERS
===================================================== */
$teachers = [];
try {
    if ($student_course_norm && $student_year_norm && $student_section_norm) {
        $stmt = $conn->prepare("
            SELECT DISTINCT t.id, t.name
            FROM teacher_subjects ts
            JOIN subjects s ON s.id = ts.subject_id
            JOIN teachers t ON t.id = ts.teacher_id
            WHERE UPPER(TRIM(s.course)) = :course
              AND TRIM(s.year) = :year
              AND TRIM(ts.section) = :section
            ORDER BY t.name ASC
        ");
        $stmt->execute([
            ':course' => $student_course_norm,
            ':year' => $student_year_norm,
            ':section' => $student_section_norm
        ]);
        $teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {}

$evaluated = [];
$stmt = $conn->prepare("SELECT teacher_id FROM evaluations WHERE student_id=?");
$stmt->execute([$student_id]);
$evaluated = $stmt->fetchAll(PDO::FETCH_COLUMN);

$totalTeachers = count($teachers);
$completedCount = count(array_intersect(
    $evaluated,
    array_column($teachers, 'id')
));
$remaining = $totalTeachers - $completedCount;
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Student Dashboard</title>
<meta name="viewport" content="width=device-width, initial-scale=1">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

<style>
:root{
  --blue1:#052a73;
  --blue2:#0c3b9d;
  --blue3:#0d47c3;
}
body{
  min-height:100vh;
  background:linear-gradient(135deg,var(--blue1),var(--blue2),var(--blue3));
  font-family:Inter,system-ui,sans-serif;
}
.topbar{
  background:rgba(255,255,255,.06);
  backdrop-filter:blur(6px);
  padding:14px 0;
}
.school-seal{
  width:48px;height:48px;border-radius:50%;
  background:#fff;border:3px solid #1e4fd8;
  display:flex;align-items:center;justify-content:center;
  box-shadow:0 6px 18px rgba(0,0,0,.28);
}
.school-seal img{
  width:90%;height:90%;object-fit:contain;border-radius:50%;
}
.brand{color:#fff;font-weight:700;}
.small-muted{color:rgba(255,255,255,.85);}
.container{max-width:1100px}
</style>
</head>

<body>

<header class="topbar mb-3">
  <div class="container d-flex justify-content-between align-items-center">
    <div class="d-flex align-items-center gap-3">
      <div class="school-seal">
        <img src="mav.jpg" alt="School Seal">
      </div>
      <div>
        <div class="brand">Teacher's Evaluations</div>
        <div class="small-muted">Student Portal</div>
      </div>
    </div>

    <div class="text-end text-white">
      <div>
        <?= htmlspecialchars($student_course) ?> |
        Year <?= htmlspecialchars($student_year) ?> |
        <?= htmlspecialchars($student_section) ?>
      </div>
      <div>Welcome, <?= htmlspecialchars($_SESSION['student_name'] ?? '') ?></div>
      <a href="logout.php" class="btn btn-sm btn-outline-light mt-1">
        <i class="bi bi-box-arrow-right"></i> Logout
      </a>
    </div>
  </div>
</header>

<main class="container">

  <?php if (!$has_active_period): ?>
    <div class="alert alert-warning">
      <i class="bi bi-lock-fill"></i>
      Evaluation period is currently <strong>closed</strong>.
    </div>
  <?php endif; ?>

  <h6 class="text-white mb-3">
    <?= $completedCount ?>/<?= $totalTeachers ?> completed
    (<?= $remaining ?> remaining)
  </h6>

  <div class="row g-3">
    <?php foreach ($teachers as $t):
      $done = in_array($t['id'], $evaluated);
    ?>
    <div class="col-md-4">
      <div class="card p-3 h-100 shadow">
        <strong><?= htmlspecialchars($t['name']) ?></strong>
        <div class="mt-3">
          <?php if ($done): ?>
            <button class="btn btn-success btn-sm" disabled>Completed</button>
          <?php elseif (!$has_active_period): ?>
            <button class="btn btn-secondary btn-sm" disabled>
              Evaluation Closed
            </button>
          <?php else: ?>
            <a href="evaluate.php?teacher_id=<?= $t['id'] ?>" class="btn btn-primary btn-sm">
              Evaluate
            </a>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

</main>

</body>
</html>
