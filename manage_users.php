<?php
// manage_users.php  (Admins + Students)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'functions.php';
require_admin();

/* ================= CSRF ================= */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ================= HANDLE POST ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $_SESSION['flash'] = ['message'=>'Invalid CSRF token','success'=>false];
        header('Location: manage_users.php'); exit;
    }

    $target = $_POST['target'] ?? '';
    $act    = $_POST['action'] ?? '';

    try {

        /* ========== ADMINS ========== */
        if ($target === 'admin') {

            if ($act === 'add') {
                $conn->prepare("
                    INSERT INTO admins (fullname, username, password_hash, created_at)
                    VALUES (?,?,?,NOW())
                ")->execute([
                    trim($_POST['fullname']),
                    trim($_POST['username']),
                    password_hash($_POST['password'], PASSWORD_DEFAULT)
                ]);
                $_SESSION['flash']=['message'=>'Admin added','success'=>true];
            }

            if ($act === 'edit') {

                if (!empty($_POST['password'])) {
                    $conn->prepare("
                        UPDATE admins SET fullname=?, username=?, password_hash=? WHERE id=?
                    ")->execute([
                        trim($_POST['fullname']),
                        trim($_POST['username']),
                        password_hash($_POST['password'], PASSWORD_DEFAULT),
                        (int)$_POST['id']
                    ]);
                } else {
                    $conn->prepare("
                        UPDATE admins SET fullname=?, username=? WHERE id=?
                    ")->execute([
                        trim($_POST['fullname']),
                        trim($_POST['username']),
                        (int)$_POST['id']
                    ]);
                }

                $_SESSION['flash']=['message'=>'Admin updated','success'=>true];
            }

            if ($act === 'delete') {
                $conn->prepare("DELETE FROM admins WHERE id=?")
                     ->execute([(int)$_POST['id']]);
                $_SESSION['flash']=['message'=>'Admin deleted','success'=>true];
            }
        }

        /* ========== STUDENTS ========== */
        if ($target === 'student') {

            if ($act === 'edit') {
                $conn->prepare("
                    UPDATE students SET fullname=?, school_id=?, course=?, year=?, section=?, email=?
                    WHERE id=?
                ")->execute([
                    $_POST['fullname'],
                    $_POST['school_id'],
                    $_POST['course'],
                    $_POST['year'],
                    $_POST['section'],
                    $_POST['email'],
                    (int)$_POST['id']
                ]);
                $_SESSION['flash']=['message'=>'Student updated','success'=>true];
            }

            if ($act === 'delete') {
                $conn->prepare("DELETE FROM students WHERE id=?")
                     ->execute([(int)$_POST['id']]);
                $_SESSION['flash']=['message'=>'Student deleted','success'=>true];
            }
        }

    } catch (Exception $e) {
        $_SESSION['flash']=['message'=>$e->getMessage(),'success'=>false];
    }

    header('Location: manage_users.php?tab='.( $target==='student'?'students':'admins'));
    exit;
}

/* ================= FETCH DATA ================= */
$admins   = $conn->query("SELECT * FROM admins ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$students = $conn->query("SELECT * FROM students ORDER BY course, fullname")->fetchAll(PDO::FETCH_ASSOC);

$activeTab = ($_GET['tab'] ?? 'admins') === 'students' ? 'students' : 'admins';
$page_title = "Manage Users";

ob_start();
?>

<div class="card shadow-sm">
<div class="card-body">

<h5 class="mb-3">Manage Users</h5>

<?php if(!empty($_SESSION['flash'])): ?>
<div class="alert <?= $_SESSION['flash']['success']?'alert-success':'alert-danger' ?>">
<?= htmlspecialchars($_SESSION['flash']['message']) ?>
</div>
<?php unset($_SESSION['flash']); endif; ?>

<ul class="nav nav-tabs mb-3">
<li class="nav-item">
<a class="nav-link <?= $activeTab==='admins'?'active':'' ?>" href="?tab=admins">Admins</a>
</li>
<li class="nav-item">
<a class="nav-link <?= $activeTab==='students'?'active':'' ?>" href="?tab=students">Students</a>
</li>
</ul>

<?php if($activeTab==='admins'): ?>

<div class="d-flex justify-content-between mb-2">
<h6>Admin Accounts</h6>
<button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addAdminModal">
+ Add Admin
</button>
</div>

<input type="text" id="adminSearch" class="form-control form-control-sm mb-1"
placeholder="Search by name or username">

<div id="adminNoResult" class="text-center text-muted small mb-2" style="display:none;">
No results found
</div>

<table class="table table-hover" id="adminTable">
<thead>
<tr><th>Name</th><th>Username</th><th>Added</th><th class="text-end"></th></tr>
</thead>
<tbody>
<?php foreach($admins as $a): ?>
<tr>
<td class="a-name"><?= htmlspecialchars($a['fullname']) ?></td>
<td class="a-user"><?= htmlspecialchars($a['username']) ?></td>
<td><?= htmlspecialchars($a['created_at']) ?></td>
<td class="text-end">
<button class="btn btn-sm btn-outline-secondary editAdminBtn">Edit</button>
<form method="post" style="display:inline">
<input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
<input type="hidden" name="target" value="admin">
<input type="hidden" name="action" value="delete">
<input type="hidden" name="id" value="<?= $a['id'] ?>">
<button class="btn btn-sm btn-outline-danger">Delete</button>
</form>
</td>
</tr>
<?php endforeach ?>
</tbody>
</table>

<?php else: ?>

<input type="text" id="studentSearch" class="form-control form-control-sm mb-1"
placeholder="Search by name or ID">

<div id="studentNoResult" class="text-center text-muted small mb-2" style="display:none;">
No results found
</div>

<table class="table table-hover" id="studentTable">
<thead>
<tr>
<th>Name</th><th>ID</th><th>Course</th><th>Year</th><th>Section</th><th>Email</th><th class="text-end"></th>
</tr>
</thead>
<tbody>
<?php foreach($students as $s): ?>
<tr>
<td class="s-name"><?= htmlspecialchars($s['fullname']) ?></td>
<td class="s-id"><?= htmlspecialchars($s['school_id']) ?></td>
<td><?= htmlspecialchars($s['course']) ?></td>
<td><?= htmlspecialchars($s['year']) ?></td>
<td><?= htmlspecialchars($s['section']) ?></td>
<td><?= htmlspecialchars($s['email']) ?></td>
<td class="text-end">
<button class="btn btn-sm btn-outline-secondary editStudentBtn">Edit</button>
<form method="post" style="display:inline">
<input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
<input type="hidden" name="target" value="student">
<input type="hidden" name="action" value="delete">
<input type="hidden" name="id" value="<?= $s['id'] ?>">
<button class="btn btn-sm btn-outline-danger">Delete</button>
</form>
</td>
</tr>
<?php endforeach ?>
</tbody>
</table>

<?php endif; ?>

</div>
</div>

<!-- ADD ADMIN MODAL -->
<div class="modal fade" id="addAdminModal">
<div class="modal-dialog">
<form method="post" class="modal-content">
<div class="modal-header"><h5>Add Admin</h5></div>
<div class="modal-body">
<input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
<input type="hidden" name="target" value="admin">
<input type="hidden" name="action" value="add">

<div class="mb-2">
<label>Full Name</label>
<input class="form-control" name="fullname" required>
</div>

<div class="mb-2">
<label>Username</label>
<input class="form-control" name="username" required>
</div>

<div class="mb-2">
<label>Password</label>
<input type="password" class="form-control" name="password" required>
</div>
</div>
<div class="modal-footer">
<button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
<button class="btn btn-primary">Save</button>
</div>
</form>
</div>
</div>

<!-- EDIT STUDENT MODAL -->
<div class="modal fade" id="editStudentModal">
<div class="modal-dialog">
<form method="post" class="modal-content">
<div class="modal-header"><h5>Edit Student</h5></div>
<div class="modal-body">
<input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
<input type="hidden" name="target" value="student">
<input type="hidden" name="action" value="edit">
<input type="hidden" name="id" id="editStudentId">

<div class="mb-2">
<label>Full Name</label>
<input class="form-control" name="fullname" id="editStudentName" required>
</div>

<div class="mb-2">
<label>School ID</label>
<input class="form-control" name="school_id" id="editStudentID" required>
</div>

<div class="mb-2">
<label>Course</label>
<input class="form-control" name="course" id="editStudentCourse" required>
</div>

<div class="mb-2">
<label>Year</label>
<input class="form-control" name="year" id="editStudentYear" required>
</div>

<div class="mb-2">
<label>Section</label>
<input class="form-control" name="section" id="editStudentSection" required>
</div>

<div class="mb-2">
<label>Email</label>
<input class="form-control" name="email" id="editStudentEmail">
</div>
</div>
<div class="modal-footer">
<button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
<button class="btn btn-primary">Save</button>
</div>
</form>
</div>
</div>

<script>
function filterTable(input, rows, noResult) {
    let q = input.val().toLowerCase().trim();
    let visible = 0;

    rows.each(function () {
        let text = $(this).text().toLowerCase();
        let match = text.indexOf(q) !== -1;
        $(this).toggle(match);
        if (match) visible++;
    });

    noResult.toggle(visible === 0);
}

/* ADMIN SEARCH */
$('#adminSearch').on('input', function () {
    filterTable(
        $(this),
        $('#adminTable tbody tr'),
        $('#adminNoResult')
    );
});

/* STUDENT SEARCH */
$('#studentSearch').on('input', function () {
    filterTable(
        $(this),
        $('#studentTable tbody tr'),
        $('#studentNoResult')
    );
});

/* STUDENT EDIT BUTTON */
$('#studentTable').on('click', '.editStudentBtn', function() {
    let row = $(this).closest('tr');

    $('#editStudentId').val(row.find('.s-id').text());
    $('#editStudentName').val(row.find('.s-name').text());
    $('#editStudentID').val(row.find('.s-id').text());
    $('#editStudentCourse').val(row.find('td:nth-child(3)').text());
    $('#editStudentYear').val(row.find('td:nth-child(4)').text());
    $('#editStudentSection').val(row.find('td:nth-child(5)').text());
    $('#editStudentEmail').val(row.find('td:nth-child(6)').text());

    $('#editStudentModal').modal('show');
});

/* CLEAR STUDENT MODAL ON CLOSE */
$('#editStudentModal').on('hidden.bs.modal', function () {
    $(this).find('form')[0].reset();
});
</script>

<?php
$content = ob_get_clean();
include 'admin_layout.php';
