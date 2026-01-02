<?php
// admin_students_pending.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'functions.php';
require_admin();

$page_title = "Pending Students";
$active = "pending";

$msg = '';

/* ===================== HANDLE APPROVE / REJECT ===================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_id = (int)($_POST['student_id'] ?? 0);
    $action     = $_POST['action'] ?? '';

    if ($student_id && in_array($action, ['approve','reject'], true)) {

        $stmt = $conn->prepare("SELECT fullname, email FROM students WHERE id=? LIMIT 1");
        $stmt->execute([$student_id]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($student) {
            $newStatus = ($action === 'approve') ? 'approved' : 'rejected';

            $u = $conn->prepare("UPDATE students SET status=? WHERE id=?");
            $u->execute([$newStatus, $student_id]);

            if (function_exists('audit')) {
                try {
                    audit(
                        $conn,
                        'admin',
                        $_SESSION['admin_id'] ?? null,
                        'student_'.$newStatus,
                        "student_id=$student_id"
                    );
                } catch(Throwable $e){}
            }

            // email on approve
            if ($newStatus === 'approved' && !empty($student['email'])) {
                try {
                    require_once __DIR__ . '/vendor/autoload.php';

                    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
                    $mail->isSMTP();
                    $mail->Host       = $mail_host;
                    $mail->SMTPAuth   = true;
                    $mail->Username   = $mail_username;
                    $mail->Password   = $mail_password;
                    $mail->SMTPSecure = ($mail_port == 465)
                        ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                        : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = $mail_port;

                    $mail->setFrom($mail_from, $mail_from_name);
                    $mail->addAddress($student['email'], $student['fullname']);

                    $mail->Subject = 'Account Approved';
                    $mail->Body =
"Hello {$student['fullname']},

Good news!

Your student account has been APPROVED.
You may now login and submit your evaluations.

Thank you.";

                    $mail->send();
                } catch(Throwable $e) {
                    error_log('Approval email failed: '.$e->getMessage());
                }
            }

            $msg = "Student {$newStatus} successfully.";
        }
    }
}

/* ===================== FETCH PENDING STUDENTS ===================== */
$students = $conn->query("
    SELECT id, fullname, school_id, course, year, section, email, created_at
    FROM students
    WHERE status='pending'
    ORDER BY created_at ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* ===================== PAGE CONTENT ===================== */
ob_start();
?>

<div class="card p-3">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="mb-0">Pending Student Registrations</h5>
  </div>

  <?php if ($msg): ?>
    <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
  <?php endif; ?>

  <?php if (!$students): ?>
    <div class="alert alert-info">No pending students.</div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead>
        <tr>
          <th>Fullname</th>
          <th>School ID</th>
          <th>ID Proof</th>
          <th>Course</th>
          <th>Year</th>
          <th>Section</th>
          <th>Email</th>
          <th>Registered</th>
          <th width="180"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($students as $s): ?>

        <?php
          // 🔎 find ID image by school_id
          $safe_id = preg_replace('/[^a-zA-Z0-9_-]/', '_', $s['school_id']);
          $idImage = null;

          foreach (['jpg','jpeg','png'] as $e) {
              $p = "uploads/student_ids/{$safe_id}.{$e}";
              if (file_exists($p)) {
                  $idImage = $p;
                  break;
              }
          }
        ?>

        <tr>
          <td><?= htmlspecialchars($s['fullname']) ?></td>
          <td><?= htmlspecialchars($s['school_id']) ?></td>

          <td>
            <?php if ($idImage): ?>
              <button class="btn btn-outline-primary btn-sm"
                      data-bs-toggle="modal"
                      data-bs-target="#idModal"
                      data-img="<?= htmlspecialchars($idImage) ?>">
                View
              </button>
            <?php else: ?>
              <span class="text-muted">None</span>
            <?php endif; ?>
          </td>

          <td><?= htmlspecialchars($s['course']) ?></td>
          <td><?= htmlspecialchars($s['year']) ?></td>
          <td><?= htmlspecialchars($s['section']) ?></td>
          <td><?= htmlspecialchars($s['email']) ?></td>
          <td><?= htmlspecialchars($s['created_at']) ?></td>
          <td>
            <form method="post" class="d-inline">
              <input type="hidden" name="student_id" value="<?= $s['id'] ?>">
              <input type="hidden" name="action" value="approve">
              <button class="btn btn-success btn-sm">Approve</button>
            </form>
            <form method="post" class="d-inline">
              <input type="hidden" name="student_id" value="<?= $s['id'] ?>">
              <input type="hidden" name="action" value="reject">
              <button class="btn btn-danger btn-sm">Reject</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- ===================== ID IMAGE MODAL ===================== -->
<div class="modal fade" id="idModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">School ID Proof</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body text-center">
        <img id="idModalImg" src=""
             class="img-fluid rounded border"
             alt="School ID">
      </div>
    </div>
  </div>
</div>

<script>
document.getElementById('idModal').addEventListener('show.bs.modal', function (event) {
  const button = event.relatedTarget;
  const img = button.getAttribute('data-img');
  document.getElementById('idModalImg').src = img;
});
</script>

<?php
$content = ob_get_clean();
include 'admin_layout.php';
