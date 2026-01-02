<?php
require_once 'functions.php';
require_admin();
if (session_status() === PHP_SESSION_NONE) session_start();

$page_title = "Evaluation Report";
$active = "report";

/* ================= FETCH DATA ================= */
try {
    $teachers = $conn->query('SELECT id, name FROM teachers ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $teachers = [];
}

$teacher_id = (int)($_GET['faculty_id'] ?? 0);
$questionStats = [];
$recentEvaluations = [];
$overallAvg = null;
$totalEvaluations = 0;
$tname = null;

if ($teacher_id > 0) {
    try {
        /* Teacher name */
        $tstmt = $conn->prepare('SELECT name FROM teachers WHERE id = :id LIMIT 1');
        $tstmt->execute([':id' => $teacher_id]);
        $teacherRow = $tstmt->fetch(PDO::FETCH_ASSOC);
        $tname = $teacherRow['name'] ?? null;

        /* Total evaluations */
        $stmt = $conn->prepare('SELECT COUNT(*) FROM evaluations WHERE teacher_id = :tid');
        $stmt->execute([':tid' => $teacher_id]);
        $totalEvaluations = (int)$stmt->fetchColumn();

        /* ================= PER-QUESTION PERFORMANCE ================= */
        $qStmt = $conn->prepare('
            SELECT 
                q.id, 
                q.question_text, 
                AVG(a.rating) AS avg_rating, 
                COUNT(DISTINCT a.evaluation_id) AS responses
            FROM evaluation_questions q
            LEFT JOIN evaluation_answers a 
                ON a.question_id = q.id
            LEFT JOIN evaluations e 
                ON e.id = a.evaluation_id AND e.teacher_id = :tid
            WHERE e.id IS NOT NULL
            GROUP BY q.id
            ORDER BY q.id
        ');
        $qStmt->execute([':tid' => $teacher_id]);
        $questionStats = $qStmt->fetchAll(PDO::FETCH_ASSOC);

        /* ================= OVERALL AVERAGE (ACCURATE) ================= */
        $overallStmt = $conn->prepare('
            SELECT AVG(a.rating) AS overall_avg
            FROM evaluations e
            JOIN evaluation_answers a ON a.evaluation_id = e.id
            WHERE e.teacher_id = :tid
        ');
        $overallStmt->execute([':tid' => $teacher_id]);
        $overallAvg = $overallStmt->fetchColumn();
        if ($overallAvg !== null) {
            $overallAvg = round($overallAvg, 2);
        }

        /* Comments */
        $rStmt = $conn->prepare('
            SELECT comment, submitted_at
            FROM evaluations
            WHERE teacher_id = :tid AND comment IS NOT NULL AND comment != ""
            ORDER BY submitted_at DESC
        ');
        $rStmt->execute([':tid' => $teacher_id]);
        $recentEvaluations = $rStmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (Exception $e) {
        // silent fail
    }
}
?>

<?php ob_start(); ?>
<div class="row mb-3">
    <form method="get" class="d-flex align-items-center w-100">
        <label class="me-3">Select Teacher</label>
        <select name="faculty_id" class="form-select me-3" style="max-width:420px" onchange="this.form.submit()">
            <option value="">-- Select Teacher --</option>
            <?php foreach ($teachers as $t): ?>
                <option value="<?= (int)$t['id']; ?>" <?= $teacher_id === (int)$t['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($t['name']); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <?php if ($teacher_id): ?>
        <div class="ms-auto">
            <button id="downloadPdfBtn" class="btn btn-success me-2" type="button">Download PDF</button>
            <button id="printBtn" class="btn btn-outline-primary" type="button">Print</button>
        </div>
        <?php endif; ?>
    </form>
</div>

<div class="print-area">
    <?php if (!$teacher_id): ?>
        <div class="alert alert-info">Select a teacher to view report.</div>
    <?php else: ?>
        <h4>Evaluation Report</h4>
        <strong>Teacher:</strong> <?= htmlspecialchars($tname); ?><br>
        <strong>Total Evaluations:</strong> <?= $totalEvaluations; ?><br>
        <strong>Overall Average Rating:</strong> 
            <?= $overallAvg !== null ? number_format($overallAvg, 2) . " / 5" : "N/A"; ?>
        <hr>

        <h5>Per-question Performance</h5>
        <table class="table table-bordered table-sm">
            <thead>
                <tr>
                    <th>Question</th>
                    <th class="text-center">Average</th>
                    <th class="text-center">Responses</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($questionStats)): ?>
                    <tr>
                        <td colspan="3" class="text-center text-muted small">No data available.</td>
                    </tr>
                <?php else: foreach ($questionStats as $qs): ?>
                    <tr>
                        <td><?= htmlspecialchars($qs['question_text']); ?></td>
                        <td class="text-center">
                            <?php 
                            if ((int)$qs['responses'] > 0) {
                                echo number_format((float)$qs['avg_rating'], 2) . " / 5";
                            } else {
                                echo 'N/A';
                            }
                            ?>
                        </td>
                        <td class="text-center"><?= (int)$qs['responses']; ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
            <tfoot>
                <tr class="table-light fw-bold">
                    <td class="text-end">Overall Average</td>
                    <td class="text-center"><?= $overallAvg !== null ? number_format($overallAvg, 2) . " / 5" : 'N/A'; ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>

        <hr>
        <h5>Comments</h5>
        <?php if (empty($recentEvaluations)): ?>
            <div class="text-muted small">No comment submitted.</div>
        <?php else: ?>
            <ul>
                <?php foreach ($recentEvaluations as $rv): ?>
                    <li>
                        <?= nl2br(htmlspecialchars($rv['comment'])); ?><br>
                        <small class="text-muted">(<?= htmlspecialchars($rv['submitted_at']); ?>)</small>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php $content = ob_get_clean(); ?>
<?php include 'admin_layout.php'; ?>

<script>
document.getElementById('printBtn')?.addEventListener('click', function () {
    window.print();
});
</script>
