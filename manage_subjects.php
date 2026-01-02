<?php
// manage_subjects.php
// Full robust version with Description, Year support (Section removed from subjects)

if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'functions.php';
require_admin();

// ------------------ DEBUG ------------------
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

// ------------------ PDO ERRMODE ------------------
try {
    if (isset($conn) && $conn instanceof PDO) {
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    } else {
        error_log('manage_subjects: $conn is not set or not PDO.');
    }
} catch (Throwable $e) {
    error_log('manage_subjects: failed to set PDO attributes: ' . $e->getMessage());
}

// ------------------ CSRF ------------------
if (empty($_SESSION['csrf_token'])) {
    try {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    } catch (Exception $e) {
        $_SESSION['csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32));
    }
}

// ------------------ Ensure subjects table exists ------------------
try {
    $conn->exec("
      CREATE TABLE IF NOT EXISTS subjects (
        id INT AUTO_INCREMENT PRIMARY KEY,
        subject_code VARCHAR(100) NOT NULL,
        subject_title VARCHAR(255) NOT NULL,
        subject_description TEXT NULL,
        course VARCHAR(100) NOT NULL,
        year VARCHAR(16) NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_subject (subject_code, course, year)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Throwable $e) {
    error_log('manage_subjects: failed creating subjects table: ' . $e->getMessage());
}

// ------------------ Handle POST ------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), $posted)) {
        $_SESSION['flash'] = ['message' => 'Invalid CSRF token.', 'success' => false];
        header('Location: manage_subjects.php');
        exit;
    }

    $act = (string)($_POST['action'] ?? '');
    try {
        if ($act === 'add') {
            $code = trim((string)($_POST['subject_code'] ?? ''));
            $title = trim((string)($_POST['subject_title'] ?? ''));
            $desc = trim((string)($_POST['subject_description'] ?? ''));
            $course = strtoupper(trim((string)($_POST['course'] ?? '')));
            $year = trim((string)($_POST['year'] ?? ''));

            if ($code === '' || $title === '' || $course === '' || $year === '') {
                throw new Exception('Subject code, title, course and year are required.');
            }

            $stmt = $conn->prepare('INSERT INTO subjects (subject_code, subject_title, subject_description, course, year, created_at) VALUES (:code,:title,:desc,:course,:year,NOW())');
            $stmt->execute([
                ':code' => $code,
                ':title' => $title,
                ':desc' => $desc !== '' ? $desc : null,
                ':course' => $course,
                ':year' => $year
            ]);

            $_SESSION['flash'] = ['message' => 'Subject added.', 'success' => true];
            header('Location: manage_subjects.php');
            exit;
        }

        if ($act === 'edit') {
            $id = (int)($_POST['id'] ?? 0);
            $code = trim((string)($_POST['subject_code'] ?? ''));
            $title = trim((string)($_POST['subject_title'] ?? ''));
            $desc = trim((string)($_POST['subject_description'] ?? ''));
            $course = strtoupper(trim((string)($_POST['course'] ?? '')));
            $year = trim((string)($_POST['year'] ?? ''));

            if ($id <= 0 || $code === '' || $title === '' || $course === '' || $year === '') {
                throw new Exception('Invalid input.');
            }

            $stmt = $conn->prepare('UPDATE subjects SET subject_code=:code, subject_title=:title, subject_description=:desc, course=:course, year=:year WHERE id=:id');
            $stmt->execute([
                ':code' => $code,
                ':title' => $title,
                ':desc' => $desc !== '' ? $desc : null,
                ':course' => $course,
                ':year' => $year,
                ':id' => $id
            ]);

            $_SESSION['flash'] = ['message' => 'Subject updated.', 'success' => true];
            header('Location: manage_subjects.php');
            exit;
        }

        if ($act === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) throw new Exception('Invalid ID.');

            $conn->prepare('DELETE FROM teacher_subjects WHERE subject_id=:id')->execute([':id'=>$id]);
            $conn->prepare('DELETE FROM subjects WHERE id=:id')->execute([':id'=>$id]);

            $_SESSION['flash'] = ['message' => 'Subject deleted.', 'success' => true];
            header('Location: manage_subjects.php');
            exit;
        }

        throw new Exception('Unknown action requested.');
    } catch (Exception $e) {
        $_SESSION['flash'] = ['message'=>$e->getMessage(),'success'=>false];
        header('Location: manage_subjects.php');
        exit;
    }
}

// ------------------ Fetch subjects ------------------
try {
    $stmt = $conn->query('SELECT id, subject_code, subject_title, subject_description, course, year, created_at FROM subjects ORDER BY course, year, subject_code');
    $subjects = $stmt->fetchAll();
} catch (Exception $e) {
    $_SESSION['flash'] = ['message' => 'DB error: '.$e->getMessage(), 'success'=>false];
    $subjects = [];
}

// ------------------ Page HTML ------------------
$page_title = "Manage Subjects";
$active = "subjects";
ob_start();
?>

<div class="card p-3">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="mb-0">Manage Subjects</h5>
    <button id="openAddSubjectBtn" type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addSubjectModal">
      <i class="bi bi-plus-lg"></i> Add Subject
    </button>
  </div>

  <?php if (!empty($_SESSION['flash'])): ?>
    <div class="alert <?php echo ($_SESSION['flash']['success'] ?? false) ? 'alert-success' : 'alert-danger'; ?>">
      <?php echo htmlspecialchars($_SESSION['flash']['message']); ?>
    </div>
    <?php unset($_SESSION['flash']); endif; ?>

  <div class="table-responsive">
    <table class="table table-hover">
      <thead>
        <tr>
          <th>Code</th>
          <th>Title</th>
          <th>Description</th>
          <th>Course</th>
          <th>Year</th>
          <th>Added</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      <?php if (empty($subjects)): ?>
        <tr><td colspan="7" class="text-center py-3">No subjects found.</td></tr>
      <?php else: foreach($subjects as $s): ?>
        <tr>
          <td><?php echo htmlspecialchars($s['subject_code']); ?></td>
          <td><?php echo htmlspecialchars($s['subject_title']); ?></td>
          <td><?php echo nl2br(htmlspecialchars($s['subject_description'] ?? '')); ?></td>
          <td><?php echo htmlspecialchars($s['course']); ?></td>
          <td><?php echo htmlspecialchars($s['year']); ?></td>
          <td><?php echo htmlspecialchars($s['created_at']); ?></td>
          <td class="text-end">
            <button type="button" class="btn btn-sm btn-outline-secondary editSubjectBtn"
                    data-id="<?php echo (int)$s['id']; ?>"
                    data-code="<?php echo htmlspecialchars($s['subject_code'], ENT_QUOTES); ?>"
                    data-title="<?php echo htmlspecialchars($s['subject_title'], ENT_QUOTES); ?>"
                    data-description="<?php echo htmlspecialchars($s['subject_description'] ?? '', ENT_QUOTES); ?>"
                    data-course="<?php echo htmlspecialchars($s['course'], ENT_QUOTES); ?>"
                    data-year="<?php echo htmlspecialchars($s['year'], ENT_QUOTES); ?>"
                    data-bs-toggle="modal" data-bs-target="#editSubjectModal">Edit</button>

            <form method="post" action="manage_subjects.php" style="display:inline" onsubmit="return confirm('Delete subject?');">
              <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
              <input type="hidden" name="id" value="<?php echo (int)$s['id']; ?>">
              <button class="btn btn-sm btn-outline-danger" type="submit" name="action" value="delete">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add Subject Modal -->
<div class="modal fade" id="addSubjectModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" style="max-width:760px;">
    <form method="post" action="manage_subjects.php" class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Add Subject</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
        <div class="mb-3"><label class="form-label">Subject Code</label><input name="subject_code" class="form-control" maxlength="100" required></div>
        <div class="mb-3"><label class="form-label">Subject Title</label><input name="subject_title" class="form-control" maxlength="255" required></div>
        <div class="mb-3"><label class="form-label">Description (optional)</label>
          <textarea name="subject_description" class="form-control" rows="3" maxlength="2000"></textarea>
        </div>
        <div class="mb-3"><label class="form-label">Course</label><input name="course" class="form-control" maxlength="100" placeholder="e.g. BSIT" required></div>
        <div class="mb-3"><label class="form-label">Year</label>
          <select name="year" class="form-select" required>
            <option value="">Select year</option>
            <option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary" type="submit" name="action" value="add">Add</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Subject Modal -->
<div class="modal fade" id="editSubjectModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" style="max-width:760px;">
    <form method="post" action="manage_subjects.php" class="modal-content" id="editSubjectForm">
      <div class="modal-header"><h5 class="modal-title">Edit Subject</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
        <input id="edit-id" type="hidden" name="id">
        <div class="mb-3"><label>Subject Code</label><input id="edit-code" name="subject_code" class="form-control" maxlength="100" required></div>
        <div class="mb-3"><label>Subject Title</label><input id="edit-title" name="subject_title" class="form-control" maxlength="255" required></div>
        <div class="mb-3"><label>Description</label><textarea id="edit-description" name="subject_description" class="form-control" rows="3"></textarea></div>
        <div class="mb-3"><label>Course</label><input id="edit-course" name="course" class="form-control" maxlength="100" required></div>
        <div class="mb-3"><label>Year</label>
          <select id="edit-year" name="year" class="form-select" required>
            <option value="">Select year</option>
            <option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" name="action" value="edit" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

<script>
document.querySelectorAll('.editSubjectBtn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('edit-id').value = btn.dataset.id;
        document.getElementById('edit-code').value = btn.dataset.code;
        document.getElementById('edit-title').value = btn.dataset.title;
        document.getElementById('edit-description').value = btn.dataset.description;
        document.getElementById('edit-course').value = btn.dataset.course;
        document.getElementById('edit-year').value = btn.dataset.year;
    });
});
</script>

<?php
$content = ob_get_clean();
include 'admin_layout.php';
?>
