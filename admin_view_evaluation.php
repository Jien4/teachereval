<?php
require_once 'functions.php';
require_admin();

if (session_status() === PHP_SESSION_NONE) session_start();

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    header("Location: evaluation_report.php");
    exit;
}

// FETCH evaluation (anonymous view)
$stmt = $conn->prepare("
    SELECT e.id, e.teacher_id, e.comment, e.submitted_at, t.name AS teacher_name
    FROM evaluations e
    JOIN teachers t ON t.id = e.teacher_id
    WHERE e.id = :id LIMIT 1
");
$stmt->execute([':id' => $id]);
$eval = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$eval) {
    header("Location: evaluation_report.php?msg=notfound");
    exit;
}

// FETCH answers (NO STUDENT JOIN)
$aStmt = $conn->prepare("
    SELECT q.question_text, a.rating
    FROM evaluation_answers a
    JOIN evaluation_questions q ON q.id = a.question_id
    WHERE a.evaluation_id = :id
");
$aStmt->execute([':id' => $id]);
$answers = $aStmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Anonymous Evaluation View";
$active = "report";
ob_start();
?>

<div class="card p-4">
    <h4 class="mb-1">Anonymous Evaluation Details</h4>
    <p class="small text-muted">Submitted on: <strong><?php echo htmlspecialchars($eval['submitted_at']); ?></strong></p>
    <hr>

    <h5>Teacher Evaluated:</h5>
    <p><strong><?php echo htmlspecialchars($eval['teacher_name']); ?></strong></p>

    <hr>
    <h5>Ratings</h5>
    <?php if (!$answers): ?>
        <p class="text-muted">No rating responses found.</p>
    <?php else: ?>
        <ul class="list-group mb-3">
        <?php foreach ($answers as $an): ?>
            <li class="list-group-item d-flex justify-content-between">
                <span><?php echo htmlspecialchars($an['question_text']); ?></span>
                <span class="fw-bold"><?php echo (int)$an['rating']; ?> ⭐</span>
            </li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <hr>
    <h5>Comment (Optional)</h5>
    <div class="border p-3 rounded bg-light">
        <?php echo $eval['comment'] ? htmlspecialchars($eval['comment']) : '<span class="text-muted">No comment provided.</span>'; ?>
    </div>

    <div class="mt-4">
        <a href="evaluation_report.php?faculty_id=<?php echo (int)$eval['teacher_id']; ?>" class="btn btn-secondary">
            Back to Reports
        </a>
        <button onclick="window.print();" class="btn btn-success"><i class="bi bi-printer"></i> Print</button>
    </div>
</div>

<?php
$content = ob_get_clean();
include 'admin_layout.php';
?>
