<?php
// manage_teachers.php (UPDATED: Department + Section support + Clean Modal Style)
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'functions.php';
require_admin();

// CSRF
if (empty($_SESSION['csrf_token'])) {
    try { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }
    catch (Exception $e) { $_SESSION['csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32)); }
}

// Ensure subjects table exists (safe)
try {
    $conn->exec("
      CREATE TABLE IF NOT EXISTS subjects (
        id INT AUTO_INCREMENT PRIMARY KEY,
        subject_code VARCHAR(100) NOT NULL,
        subject_title VARCHAR(255) NOT NULL,
        course VARCHAR(100) NOT NULL,
        year VARCHAR(16) NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY ux_subject_code_course_year (subject_code, course, year)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Exception $e) {}

// Ensure teacher_subjects exists (safe, include section)
try {
    $conn->exec("
      CREATE TABLE IF NOT EXISTS teacher_subjects (
        id INT AUTO_INCREMENT PRIMARY KEY,
        teacher_id INT NOT NULL,
        subject_id INT NOT NULL,
        section VARCHAR(16) DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY ux_teacher_subject_section (teacher_id, subject_id, section)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Exception $e) {}

// Helper: check/add column safely
function ensure_column(PDO $conn, string $table, string $column, string $definition) {
    $stmt = $conn->prepare("
        SELECT 1 FROM information_schema.COLUMNS
        WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column LIMIT 1
    ");
    $stmt->execute([':table' => $table, ':column' => $column]);
    if (!$stmt->fetchColumn()) {
        $conn->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
    }
}

// Ensure teachers table has department column
try { ensure_column($conn, 'teachers', 'department', "VARCHAR(100) DEFAULT ''"); } catch(Exception $e){error_log($e->getMessage());}

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), $posted)) {
        $_SESSION['flash'] = ['message'=>'Invalid CSRF','success'=>false];
        header('Location: manage_teachers.php'); exit;
    }

    try {
        $act = $_POST['action'] ?? '';
        if ($act === 'add' || $act === 'edit') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $department = trim((string)($_POST['department'] ?? ''));
            $course = strtoupper(trim((string)($_POST['course'] ?? '')));
            $year = trim((string)($_POST['year'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $desc = trim((string)($_POST['description'] ?? ''));
            $subject_ids = $_POST['subjects'] ?? [];

            if ($name === '' || ($act==='edit' && $id<=0)) throw new Exception('Invalid input.');

            // Insert or Update teacher
            $cols = 'name, course, year, description, email, created_at';
            $vals = ':n,:c,:y,:d,:e,NOW()';
            $updateSql = '';
            try {
                $check = $conn->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE table_schema=DATABASE() AND table_name='teachers' AND column_name='department' LIMIT 1");
                $check->execute();
                if ($check->fetchColumn()) {
                    $cols = 'name, department, course, year, description, email, created_at';
                    $vals=':n,:dept,:c,:y,:d,:e,NOW()';
                    $updateSql = 'UPDATE teachers SET name=:n, department=:dept, course=:c, year=:y, description=:d, email=:e WHERE id=:id';
                } else {
                    $updateSql = 'UPDATE teachers SET name=:n, course=:c, year=:y, description=:d, email=:e WHERE id=:id';
                }
            } catch (Exception $ex) {}

            if ($act==='add') {
                $stmt = $conn->prepare("INSERT INTO teachers ({$cols}) VALUES ({$vals})");
                $params = [':n'=>$name, ':c'=>$course?:null, ':y'=>$year?:null, ':d'=>$desc?:null, ':e'=>$email?:null];
                if (strpos($cols,'department') !== false) $params[':dept']=$department?:null;
                $stmt->execute($params);
                $tid = (int)$conn->lastInsertId();
            } else {
                $stmt = $conn->prepare($updateSql);
                $params = [':n'=>$name, ':c'=>$course?:null, ':y'=>$year?:null, ':d'=>$desc?:null, ':e'=>$email?:null, ':id'=>$id];
                if (strpos($updateSql,'department')!==false) $params[':dept']=$department?:null;
                $stmt->execute($params);
                $tid = $id;
            }

            // Map subjects with section
            $conn->beginTransaction();
            $conn->prepare('DELETE FROM teacher_subjects WHERE teacher_id=:tid')->execute([':tid'=>$tid]);
            if (!empty($subject_ids) && is_array($subject_ids)) {
                $ins = $conn->prepare('INSERT IGNORE INTO teacher_subjects (teacher_id, subject_id, section) VALUES (:tid, :sid, :section)');
                foreach ($subject_ids as $sub_id => $info) {
                    if (!empty($info['selected'])) {
                        $ins->execute([':tid'=>$tid,':sid'=>(int)$sub_id,':section'=>$info['section']??'']);
                    }
                }
            }
            $conn->commit();

            $log = $conn->prepare("INSERT INTO audit_logs (user_type,user_id,action,details,ip,created_at) VALUES ('admin',:uid,:act,:det,:ip,NOW())");
            $log->execute([':uid'=>$_SESSION['user_id']??null, ':act'=>($act==='add'?'add_teacher':'edit_teacher'), ':det'=>"Teacher: {$name}", ':ip'=>$_SERVER['REMOTE_ADDR']??null]);

            $_SESSION['flash'] = ['message'=>"Teacher ".($act==='add'?'added':'updated'),'success'=>true];
            header('Location: manage_teachers.php'); exit;
        }

        if ($act==='delete') {
            $id=(int)($_POST['id']??0);
            if($id<=0) throw new Exception('Invalid ID.');

            try {
                $chk = $conn->prepare('SELECT COUNT(*) FROM evaluations WHERE teacher_id=:id');
                $chk->execute([':id'=>$id]);
                if($chk->fetchColumn()>0){
                    $_SESSION['flash']=['message'=>'Cannot delete teacher with existing evaluations','success'=>false];
                    header('Location: manage_teachers.php'); exit;
                }
            } catch(Exception $e){}

            $conn->prepare('DELETE FROM teacher_subjects WHERE teacher_id=:id')->execute([':id'=>$id]);
            $conn->prepare('DELETE FROM teachers WHERE id=:id')->execute([':id'=>$id]);

            $log=$conn->prepare("INSERT INTO audit_logs (user_type,user_id,action,details,ip,created_at) VALUES ('admin',:uid,'delete_teacher',:det,:ip,NOW())");
            $log->execute([':uid'=>$_SESSION['user_id']??null, ':det'=>"Deleted teacher #{$id}", ':ip'=>$_SERVER['REMOTE_ADDR']??null]);

            $_SESSION['flash']=['message'=>'Teacher deleted','success'=>true];
            header('Location: manage_teachers.php'); exit;
        }

    } catch(Exception $e){
        if($conn->inTransaction()) $conn->rollBack();
        $_SESSION['flash']=['message'=>$e->getMessage(),'success'=>false];
        header('Location: manage_teachers.php'); exit;
    }
}

// Fetch teachers + subjects with section
$hasDept=false;
try{$chk=$conn->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE table_schema=DATABASE() AND table_name='teachers' AND column_name='department' LIMIT 1"); $chk->execute(); $hasDept=(bool)$chk->fetchColumn();}catch(Exception $e){}

$selCols='id, name, course, year, email, description, created_at';
if($hasDept) $selCols='id, name, department, course, year, email, description, created_at';

$teachers=$conn->query("SELECT {$selCols} FROM teachers ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$subjects=$conn->query('SELECT id, subject_code, subject_title, course, year FROM subjects ORDER BY course, year, subject_code')->fetchAll(PDO::FETCH_ASSOC);

$maps=[];
$rows=$conn->query('SELECT ts.teacher_id, s.subject_code, s.subject_title, s.id AS subject_id, s.course, s.year, ts.section FROM teacher_subjects ts JOIN subjects s ON s.id=ts.subject_id')->fetchAll(PDO::FETCH_ASSOC);
foreach($rows as $r){ $maps[$r['teacher_id']][]=$r; }

$page_title="Manage Teachers"; $active="teachers";
ob_start();
?>

<div class="card p-3">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="mb-0">Manage Teachers</h5>
    <div>
      <a class="btn btn-outline-secondary btn-sm me-2" href="manage_subjects.php"><i class="bi bi-list-ul"></i> Manage Subjects</a>
      <button id="addTeacherBtn" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addTeacherModal"><i class="bi bi-plus-lg"></i> Add Teacher</button>
    </div>
  </div>

  <?php if(!empty($_SESSION['flash'])): ?>
    <div class="alert <?php echo ($_SESSION['flash']['success']??false)?'alert-success':'alert-danger'; ?>">
      <?php echo htmlspecialchars($_SESSION['flash']['message']??''); ?>
    </div>
    <?php unset($_SESSION['flash']); endif; ?>

  <div class="table-responsive">
    <table class="table table-hover">
      <thead>
        <tr>
          <th>Name</th>
          <th>Department</th>
          <th>Subjects</th>
          <th>Email</th>
          <th>Added</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if(empty($teachers)): ?>
          <tr><td colspan="6" class="text-center py-3">No teachers found.</td></tr>
        <?php else: foreach($teachers as $t): ?>
          <tr>
            <td><?php echo htmlspecialchars($t['name']); ?></td>
            <td><?php echo htmlspecialchars($t['department']??''); ?></td>
            <td>
              <?php
                $list=$maps[$t['id']]??[];
                $out=array_map(function($it){ return htmlspecialchars($it['subject_code'].' — '.$it['subject_title'].' (Section: '.$it['section'].')'); }, $list);
                echo implode('<br>',$out);
              ?>
            </td>
            <td><?php echo htmlspecialchars($t['email']); ?></td>
            <td><?php echo htmlspecialchars($t['created_at']); ?></td>
            <td class="text-end">
              <button class="btn btn-sm btn-outline-secondary editTeacherBtn"
                      type="button"
                      data-id="<?php echo (int)$t['id']; ?>"
                      data-name="<?php echo htmlspecialchars($t['name'],ENT_QUOTES); ?>"
                      data-department="<?php echo htmlspecialchars($t['department']??'',ENT_QUOTES); ?>"
                      data-email="<?php echo htmlspecialchars($t['email']??'',ENT_QUOTES); ?>"
                      data-desc="<?php echo htmlspecialchars($t['description']??'',ENT_QUOTES); ?>"
                      data-subjects="<?php echo htmlspecialchars(json_encode($maps[$t['id']]??[]),ENT_QUOTES); ?>">
                Edit
              </button>

              <form method="post" action="manage_teachers.php" style="display:inline" onsubmit="return confirm('Delete teacher? This action cannot be undone.');">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
                <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add/Edit Teacher Modal -->
<div class="modal fade" id="addTeacherModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <form method="post" action="manage_teachers.php" class="modal-content p-3">
      <div class="modal-header border-bottom">
        <h5 class="modal-title">Add Teacher</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="action" value="add">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Name</label>
            <input name="name" class="form-control" required>
          </div>
          <div class="col-md-6">
            <label class="form-label">Department</label>
            <input name="department" class="form-control" required>
          </div>
          <div class="col-12">
            <label class="form-label">Email</label>
            <input name="email" type="email" class="form-control">
          </div>
          <div class="col-12">
            <label class="form-label">Description</label>
            <textarea name="description" class="form-control" rows="2"></textarea>
          </div>

          <div class="col-12">
            <label class="form-label">Assign Subjects (Code — Title + Section)</label>
            <div class="p-2 border rounded" style="max-height:220px; overflow:auto; background:#f8f9fa;">
              <?php foreach($subjects as $s): ?>
                <div class="d-flex align-items-center mb-2">
                  <div class="form-check me-2 flex-grow-1">
                    <input class="form-check-input" type="checkbox" name="subjects[<?php echo $s['id']; ?>][selected]" value="1" id="s_add_<?php echo $s['id']; ?>">
                    <label class="form-check-label" for="s_add_<?php echo $s['id']; ?>">
                      <?php echo htmlspecialchars($s['subject_code'].' — '.$s['subject_title'].' ('.$s['course'].' Y'.$s['year'].')'); ?>
                    </label>
                  </div>
                  <input type="text" name="subjects[<?php echo $s['id']; ?>][section]" class="form-control form-control-sm w-auto" placeholder="Section e.g. A">
                </div>
              <?php endforeach; ?>
            </div>
          </div>

        </div>
      </div>
      <div class="modal-footer border-top">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Add</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Teacher Modal (same style as Add) -->
<div class="modal fade" id="editTeacherModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <form id="editTeacherForm" method="post" action="manage_teachers.php" class="modal-content p-3">
      <div class="modal-header border-bottom">
        <h5 class="modal-title">Edit Teacher</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="action" value="edit">
        <input id="edit-id" type="hidden" name="id" value="">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Name</label>
            <input id="edit-name" name="name" class="form-control" required>
          </div>
          <div class="col-md-6">
            <label class="form-label">Department</label>
            <input id="edit-dept" name="department" class="form-control" required>
          </div>
          <div class="col-12">
            <label class="form-label">Email</label>
            <input id="edit-email" name="email" type="email" class="form-control">
          </div>
          <div class="col-12">
            <label class="form-label">Description</label>
            <textarea id="edit-desc" name="description" class="form-control" rows="2"></textarea>
          </div>

          <div class="col-12">
            <label class="form-label">Assign Subjects (Code — Title + Section)</label>
            <div id="edit-subjects-list" class="p-2 border rounded" style="max-height:220px; overflow:auto; background:#f8f9fa;">
              <?php foreach($subjects as $s): ?>
                <div class="d-flex align-items-center mb-2">
                  <div class="form-check me-2 flex-grow-1">
                    <input class="form-check-input edit-sub-checkbox" type="checkbox" name="subjects[<?php echo $s['id']; ?>][selected]" value="1" id="s_edit_<?php echo $s['id']; ?>">
                    <label class="form-check-label" for="s_edit_<?php echo $s['id']; ?>">
                      <?php echo htmlspecialchars($s['subject_code'].' — '.$s['subject_title'].' ('.$s['course'].' Y'.$s['year'].')'); ?>
                    </label>
                  </div>
                  <input type="text" class="form-control form-control-sm w-auto edit-sub-section" name="subjects[<?php echo $s['id']; ?>][section]" placeholder="Section e.g. A">
                </div>
              <?php endforeach; ?>
            </div>
          </div>

        </div>
      </div>
      <div class="modal-footer border-top">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

<?php
$content = ob_get_clean();
include 'admin_layout.php';
?>

<script>
(function(){
  function ensureBootstrapLoaded(cb){
    if(typeof window.bootstrap!=='undefined') return cb();
    var s=document.getElementById('bootstrap-bundle-cdn');
    if(s){ var check=setInterval(function(){ if(typeof window.bootstrap!=='undefined'){clearInterval(check);cb();} },50); return; }
    s=document.createElement('script'); s.id='bootstrap-bundle-cdn'; s.src='https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js'; s.crossOrigin='anonymous';
    s.onload=function(){cb();}; s.onerror=function(){cb();}; document.body.appendChild(s);
  }

  ensureBootstrapLoaded(function(){
    document.querySelectorAll('.editTeacherBtn').forEach(function(btn){
      btn.addEventListener('click', function(){
        var id = btn.getAttribute('data-id');
        var name = btn.getAttribute('data-name')||'';
        var department = btn.getAttribute('data-department')||'';
        var email = btn.getAttribute('data-email')||'';
        var desc = btn.getAttribute('data-desc')||'';
        var subjJson = btn.getAttribute('data-subjects')||'[]';
        var subjList = JSON.parse(subjJson||'[]');

        document.getElementById('edit-id').value=id;
        document.getElementById('edit-name').value=name;
        document.getElementById('edit-dept').value=department;
        document.getElementById('edit-email').value=email;
        document.getElementById('edit-desc').value=desc;

        // uncheck all first
        document.querySelectorAll('#edit-subjects-list .edit-sub-checkbox').forEach(function(cb){ cb.checked=false; cb.closest('.d-flex').querySelector('input[type="text"]').value=''; });
        subjList.forEach(function(s){
          var cb=document.getElementById('s_edit_'+s.subject_id);
          if(cb){ cb.checked=true; cb.closest('.d-flex').querySelector('input[type="text"]').value=s.section||''; }
        });

        var modalEl=document.getElementById('editTeacherModal');
        var inst=bootstrap.Modal.getInstance(modalEl)||new bootstrap.Modal(modalEl);
        inst.show();
      });
    });

    var addBtn=document.getElementById('addTeacherBtn');
    if(addBtn) addBtn.addEventListener('click',function(){ var modalEl=document.getElementById('addTeacherModal'); var inst=bootstrap.Modal.getInstance(modalEl)||new bootstrap.Modal(modalEl); inst.show(); });
  });
})();
</script>
