<?php
// admin_dashboard_full.php
require_once 'functions.php';
require_admin();
if (session_status() === PHP_SESSION_NONE) session_start();

// CSRF ensure
if (empty($_SESSION['csrf_token'])) {
    try { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }
    catch (Exception $e) { $_SESSION['csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32)); }
}

// ---------- TEACHER SUMMARY ----------
try {
    $stmt = $conn->prepare("
      SELECT t.id, t.name, t.course,
             COUNT(DISTINCT e.id) AS eval_count,
             AVG(a.rating) AS avg_rating
      FROM teachers t
      LEFT JOIN evaluations e ON t.id = e.teacher_id
      LEFT JOIN evaluation_answers a ON e.id = a.evaluation_id
      GROUP BY t.id
      ORDER BY t.name
    ");
    $stmt->execute();
    $summary = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("admin_dashboard_full: summary query failed: " . $e->getMessage());
    $summary = [];
}

// ---------- RECENT EVALUATIONS ----------
try {
    $stmt = $conn->prepare("
      SELECT e.id AS eval_id,
             t.name AS teacher_name,
             COALESCE(s.course,'-') AS course,
             e.submitted_at
      FROM evaluations e
      LEFT JOIN students s ON e.student_id = s.id
      LEFT JOIN teachers t ON e.teacher_id = t.id
      ORDER BY e.submitted_at DESC
      LIMIT 100
    ");
    $stmt->execute();
    $recent = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("admin_dashboard_full: recent query failed: " . $e->getMessage());
    $recent = [];
}

// ---------- CHART DATA ----------
$chartLabels = [];
$chartData = [];
foreach ($summary as $s_item) {
    $label = trim((string)($s_item['name'] ?? ''));
    if (mb_strlen($label) > 30) $label = mb_substr($label, 0, 27) . '...';
    $chartLabels[] = $label;
    $chartData[] = isset($s_item['avg_rating']) ? (float)$s_item['avg_rating'] : 0.0;
}

// Page metadata
$page_title = "Admin Dashboard";
$active = "dashboard";

ob_start();
?>

<!-- QUICK ACTIONS -->
<div class="mb-4">
  <h4 class="mb-3">Quick Actions</h4>

  <div class="row g-3">

    <div class="col-md-4">
      <a href="manage_users.php" class="text-decoration-none">
        <div class="card p-3 card-action h-100">
          <div class="d-flex gap-3 align-items-start">
            <div class="fs-3 text-primary"><i class="bi bi-people-fill"></i></div>
            <div>
              <h6 class="mb-1">Manage Users</h6>
              <div class="small text-muted">Add/Edit/Delete users.</div>
            </div>
          </div>
        </div>
      </a>
    </div>

    <div class="col-md-4">
      <a href="evaluation_period.php" class="text-decoration-none">
        <div class="card p-3 card-action h-100">
          <div class="d-flex gap-3 align-items-start">
            <div class="fs-3 text-warning"><i class="bi bi-calendar2-event"></i></div>
            <div>
              <h6 class="mb-1">Set Evaluation Period</h6>
              <div class="small text-muted">Set evaluation start/end dates.</div>
            </div>
          </div>
        </div>
      </a>
    </div>

    <div class="col-md-4">
      <a href="manage_questions.php" class="text-decoration-none">
        <div class="card p-3 card-action h-100">
          <div class="d-flex gap-3 align-items-start">
            <div class="fs-3 text-info"><i class="bi bi-question-circle"></i></div>
            <div>
              <h6 class="mb-1">Manage Questions</h6>
              <div class="small text-muted">Modify evaluation forms.</div>
            </div>
          </div>
        </div>
      </a>
    </div>

    <div class="col-md-4">
      <a href="monitor_submissions.php" class="text-decoration-none">
        <div class="card p-3 card-action h-100">
          <div class="d-flex gap-3 align-items-start">
            <div class="fs-3 text-secondary"><i class="bi bi-check2-square"></i></div>
            <div>
              <h6 class="mb-1">Monitor Submissions</h6>
              <div class="small text-muted">Track evaluation progress.</div>
            </div>
          </div>
        </div>
      </a>
    </div>

    <div class="col-md-4">
      <a href="evaluation_report.php" class="text-decoration-none">
        <div class="card p-3 card-action h-100">
          <div class="d-flex gap-3 align-items-start">
            <div class="fs-3 text-dark"><i class="bi bi-graph-up"></i></div>
            <div>
              <h6 class="mb-1">Generate Reports</h6>
              <div class="small text-muted">View & print reports.</div>
            </div>
          </div>
        </div>
      </a>
    </div>

  </div>
</div>

<hr>

<!-- MAIN DASHBOARD CONTENT -->
<div class="row g-3">

  <!-- TEACHER SUMMARY & CHART -->
  <div class="col-lg-8">
    <div class="card p-3">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
          <h5 class="mb-0">Teacher Summary</h5>
          <div class="small text-muted">Total Teachers: <?= count($summary); ?></div>
        </div>
      </div>

      <div style="height:260px;">
        <canvas id="summaryChart" style="max-height:260px;"></canvas>
      </div>

      <div class="table-wrap mt-3">
        <table class="table table-hover align-middle">
          <thead>
            <tr>
              <th>Teacher</th>
              <th>Course</th>
              <th class="text-center">Evaluations</th>
              <th class="text-center">Avg Rating</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($summary)): ?>
              <tr><td colspan="5" class="text-center py-4">No teachers found.</td></tr>
            <?php else: foreach($summary as $s): ?>
              <tr>
                <td><?= htmlspecialchars($s['name']); ?></td>
                <td class="small text-muted"><?= htmlspecialchars($s['course']); ?></td>
                <td class="text-center"><?= (int)$s['eval_count']; ?></td>
                <td class="text-center">
                  <?= $s['avg_rating'] === null ? '<span class="small text-muted">N/A</span>' : number_format((float)$s['avg_rating'], 2); ?>
                </td>
                <td>
                  <!-- ✅ ONLY CHANGE IS HERE -->
                  <a class="btn btn-sm btn-primary"
                     href="evaluation_report.php?faculty_id=<?= (int)$s['id']; ?>">
                     Report
                  </a>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- RECENT EVALUATIONS -->
  <div class="col-lg-4">
    <div class="card p-3">
      <h6 class="mb-2">Recent Evaluations</h6>
      <div class="table-wrap">
        <table class="table table-sm table-hover">
          <thead><tr><th>Course</th><th>Teacher</th><th>When</th><th></th></tr></thead>
          <tbody>
            <?php if (empty($recent)): ?>
              <tr><td colspan="4" class="text-center py-3">No recent evaluations.</td></tr>
            <?php else: foreach($recent as $r): ?>
              <tr>
                <td><strong><?= htmlspecialchars($r['course']); ?></strong></td>
                <td><?= htmlspecialchars($r['teacher_name']); ?></td>
                <td class="text-muted"><?= htmlspecialchars($r['submitted_at']); ?></td>
                <td>
                  <a href="admin_view_evaluation.php?id=<?= (int)$r['eval_id']; ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-eye"></i>
                  </a>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(function(){
  const labels = <?= json_encode($chartLabels); ?>;
  const data = <?= json_encode($chartData); ?>;

  const ctx = document.getElementById('summaryChart').getContext('2d');
  new Chart(ctx, {
    type: 'bar',
    data: { labels, datasets: [{ data, backgroundColor:'rgba(13,110,253,0.85)', borderRadius:6 }] },
    options: { responsive:true, maintainAspectRatio:false, plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true,max:5}} }
  });
})();
</script>

<?php
$content = ob_get_clean();
include 'admin_layout.php';
