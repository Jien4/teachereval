<?php
// student_register.php
require_once 'functions.php';

$err = '';
$success = '';

$year_options = ['1','2','3','4','5'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $fullname  = trim($_POST['fullname'] ?? '');
  $school_id = trim($_POST['school_id'] ?? '');
  $course    = trim($_POST['course'] ?? '');
  $year      = trim($_POST['year'] ?? '');
  $section   = trim($_POST['section'] ?? '');
  $email     = trim($_POST['email'] ?? '');
  $password  = $_POST['password'] ?? '';
  $id_photo  = $_FILES['id_photo'] ?? null;

  /* ================= VALIDATION ================= */
  if (!$fullname || !$school_id || !$email || !$password || !$year) {
    $err = 'Please fill required fields.';
  } elseif (!$id_photo || $id_photo['error'] !== UPLOAD_ERR_OK) {
    $err = 'Please upload your school ID photo.';
  } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $err = 'Please enter a valid email address.';
  } elseif (strlen($password) < 6) {
    $err = 'Password must be at least 6 characters.';
  } else {

    /* ================= CHECK IMAGE ================= */
    $allowed = ['jpg','jpeg','png'];
    $ext = strtolower(pathinfo($id_photo['name'], PATHINFO_EXTENSION));

    if (!in_array($ext, $allowed)) {
      $err = 'Only JPG or PNG images are allowed.';
    } elseif ($id_photo['size'] > 2 * 1024 * 1024) {
      $err = 'Image size must be less than 2MB.';
    } else {

      try {
        /* ================= CHECK DUPLICATES ================= */
        $s = $conn->prepare('SELECT id FROM students WHERE school_id = ? LIMIT 1');
        $s->execute([$school_id]);
        if ($s->fetch()) {
          $err = 'School ID already registered.';
        } else {

          $se = $conn->prepare('SELECT id FROM students WHERE email = ? LIMIT 1');
          $se->execute([$email]);
          if ($se->fetch()) {
            $err = 'This email is already registered.';
          } else {

            /* ================= UPLOAD IMAGE ================= */
            $safe_id = preg_replace('/[^a-zA-Z0-9_-]/', '_', $school_id);
            $filename = $safe_id . '.' . $ext;
            $uploadDir = __DIR__ . '/uploads/student_ids/';

            if (!is_dir($uploadDir)) {
              mkdir($uploadDir, 0755, true);
            }

            $uploadPath = $uploadDir . $filename;

            if (!move_uploaded_file($id_photo['tmp_name'], $uploadPath)) {
              $err = 'Failed to upload ID photo.';
            } else {

              /* ================= INSERT STUDENT ================= */
              $pw = password_hash($password, PASSWORD_DEFAULT);

              $ins = $conn->prepare(
                'INSERT INTO students (fullname, school_id, course, year, section, email, password, status)
                 VALUES (?,?,?,?,?,?,?,?)'
              );
              $ins->execute([
                $fullname,
                $school_id,
                $course,
                $year,
                $section,
                $email,
                $pw,
                'pending'
              ]);

              $student_id = $conn->lastInsertId();

              /* ================= AUDIT ================= */
              if (function_exists('audit')) {
                try {
                  audit($conn, 'student', $student_id, 'student_registered', 'registered with ID proof (pending)');
                } catch(Throwable $_){}
              }

              /* ================= AUTO ENROLL SUBJECTS ================= */
              try {
                $q = $conn->prepare(
                  'SELECT id FROM subjects
                   WHERE UPPER(TRIM(course)) = UPPER(TRIM(?))
                   AND TRIM(year) = TRIM(?)'
                );
                $q->execute([$course, $year]);
                $subject_ids = $q->fetchAll(PDO::FETCH_COLUMN);

                if (!empty($subject_ids)) {
                  $insEnroll = $conn->prepare(
                    'INSERT IGNORE INTO student_subjects (student_id, subject_id) VALUES (?, ?)'
                  );
                  foreach ($subject_ids as $sid) {
                    $insEnroll->execute([$student_id, $sid]);
                  }
                }
              } catch(Throwable $e){}

              /* ================= EMAIL ADMIN ================= */
              $adminEmail = 'admin@school.edu'; // palitan mo
              $subject = 'New Student Registration (With ID Proof)';
              $message = "
A new student has registered.

Name: $fullname
School ID: $school_id
Course: $course
Year: $year
Email: $email

Please review the ID proof in the admin pending list.
";
              $headers = "From: noreply@school.edu\r\n";
              @mail($adminEmail, $subject, $message, $headers);

              $success = 'Registration submitted. Please wait for administrator approval.';
              $_POST = [];
            }
          }
        }
      } catch (PDOException $ex) {
        $err = 'An unexpected error occurred. Please try again later.';
        error_log($ex->getMessage());
      }
    }
  }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Student Register</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

<style>
:root{
  --blue1:#052a73;
  --blue2:#0c3b9d;
  --blue3:#0d47c3;
  --muted:#6c757d;
}
body{
  background:linear-gradient(135deg,var(--blue1),var(--blue2),var(--blue3));
  min-height:100vh;
  padding:40px 0;
  font-family:Inter,system-ui,sans-serif;
}
.auth-card{
  max-width:620px;
  margin:auto;
  background:rgba(245,245,245,.9);
  padding:24px;
  border-radius:12px;
  box-shadow:0 10px 30px rgba(0,0,0,.25);
}
.section-title{
  font-size:.9rem;
  font-weight:700;
  letter-spacing:.03em;
  color:#052a73;
  border-bottom:1px solid #dee2e6;
  padding-bottom:6px;
  margin:18px 0 12px;
  text-transform:uppercase;
}
.form-label{ font-weight:600; }
.small-muted{ color:var(--muted); font-size:.85rem; }
.btn-primary{
  background:linear-gradient(135deg,#0a43b8,#052a73);
  border:0;
  font-weight:600;
}
</style>
</head>
<body>

<div class="auth-card">
  <h4>Student Registration</h4>
  <div class="small-muted mb-3">Create your account to submit evaluations</div>

  <?php if ($err): ?>
    <div class="alert alert-danger py-2"><?php echo htmlspecialchars($err); ?></div>
  <?php elseif ($success): ?>
    <div class="alert alert-success py-2"><?php echo htmlspecialchars($success); ?></div>
  <?php endif; ?>

  <form method="post" enctype="multipart/form-data" novalidate>

    <div class="section-title">Student Information</div>

    <div class="row g-3">
      <div class="col-12">
        <label class="form-label">Full Name *</label>
        <input name="fullname" class="form-control form-control-sm"
               value="<?php echo htmlspecialchars($_POST['fullname'] ?? ''); ?>" required>
      </div>

      <div class="col-md-6">
        <label class="form-label">School ID *</label>
        <input name="school_id" class="form-control form-control-sm"
               value="<?php echo htmlspecialchars($_POST['school_id'] ?? ''); ?>" required>
      </div>

      <div class="col-md-6">
        <label class="form-label">Course</label>
        <input name="course" class="form-control form-control-sm"
               value="<?php echo htmlspecialchars($_POST['course'] ?? ''); ?>">
      </div>

      <div class="col-12">
        <label class="form-label">Upload School ID *</label>
        <input type="file" name="id_photo" class="form-control form-control-sm"
               accept="image/*" required>
        <div class="small-muted">Clear photo of your school ID (JPG / PNG)</div>
      </div>

      <div class="col-md-6">
        <label class="form-label">Year *</label>
        <select name="year" class="form-select form-select-sm" required>
          <option value="">Select year</option>
          <?php foreach ($year_options as $opt): ?>
            <option value="<?php echo $opt; ?>" <?php echo (($_POST['year'] ?? '') === $opt) ? 'selected' : ''; ?>>
              <?php echo $opt; ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-md-6">
        <label class="form-label">Section (optional)</label>
        <input name="section" class="form-control form-control-sm"
               value="<?php echo htmlspecialchars($_POST['section'] ?? ''); ?>">
      </div>
    </div>

    <div class="section-title">Account Information</div>

    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label">Email *</label>
        <input type="email" name="email" class="form-control form-control-sm"
               value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
      </div>

      <div class="col-md-6">
        <label class="form-label">Password *</label>
        <input type="password" name="password" class="form-control form-control-sm" required>
        <div class="small-muted">Minimum 6 characters</div>
      </div>
    </div>

    <div class="d-grid mt-4">
      <button class="btn btn-primary">
        <i class="bi bi-person-plus-fill me-1"></i> Register
      </button>
    </div>

    <div class="d-flex justify-content-between mt-3 small-muted">
      <div>Already have an account? <a href="login.php">Login</a></div>
      <div><a href="student_forgot.php">Forgot password?</a></div>
    </div>

  </form>
</div>

</body>
</html>
