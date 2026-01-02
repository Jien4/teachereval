<?php
// manage_users_modals.php
// Attached modals for Manage Users page (Admins & Students)
?>

<!-- =============== ADD ADMIN =============== -->
<div class="modal fade" id="addAdminModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" style="max-width:420px;">
    <form method="post" action="manage_users.php" class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Add Admin</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="target" value="admin">
        <input type="hidden" name="action" value="add">

        <div class="mb-3">
          <label class="form-label">Fullname</label>
          <input name="fullname" class="form-control" required>
        </div>

        <div class="mb-3">
          <label class="form-label">Username</label>
          <input name="username" class="form-control" required autocomplete="off">
        </div>

        <div class="small text-muted">
          Default password is <strong>password</strong>. Please change it after login.
        </div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Cancel</button>
        <button class="btn btn-primary" type="submit">Add</button>
      </div>
    </form>
  </div>
</div>

<!-- =============== EDIT ADMIN =============== -->
<div class="modal fade" id="editAdminModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" style="max-width:500px;">
    <form method="post" action="manage_users.php" class="modal-content" id="editAdminForm">
      <div class="modal-header">
        <h5 class="modal-title">Edit Admin</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="target" value="admin">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" id="edit-admin-id" name="id">

        <div class="mb-3">
          <label class="form-label">Fullname</label>
          <input id="edit-admin-fullname" name="fullname" class="form-control" required>
        </div>

        <div class="mb-3">
          <label class="form-label">Username</label>
          <input id="edit-admin-username" name="username" class="form-control" required autocomplete="off">
        </div>

        <div class="mb-3">
          <label class="form-label">New Password <small class="text-muted">(optional)</small></label>
          <input id="edit-admin-password" name="password" type="password" class="form-control" autocomplete="new-password">
        </div>

        <div class="mb-3">
          <label class="form-label">Confirm Password</label>
          <input id="edit-admin-password-confirm" name="password_confirm" type="password" class="form-control" autocomplete="new-password">
        </div>

        <div class="small text-muted">
          Leave blank if you do not want to change password.
        </div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Cancel</button>
        <button class="btn btn-primary" type="submit">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- =============== ADD STUDENT (NO PASSWORD SHOWN) =============== -->
<div class="modal fade" id="addStudentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" style="max-width:450px;">
    <form method="post" action="manage_users.php?tab=students" class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Add Student</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="target" value="student">
        <input type="hidden" name="action" value="add">

        <div class="mb-3">
          <label class="form-label">Fullname</label>
          <input name="fullname" class="form-control" required>
        </div>

        <div class="mb-3">
          <label class="form-label">School ID</label>
          <input name="school_id" class="form-control" required autocomplete="off">
        </div>

        <div class="mb-3">
          <label class="form-label">Course</label>
          <input name="course" class="form-control" required>
        </div>

        <div class="small text-muted">
          Default password is <strong>password</strong>. Students can change it on their own profile.
        </div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Cancel</button>
        <button class="btn btn-success" type="submit">Add</button>
      </div>
    </form>
  </div>
</div>

<!-- =============== EDIT STUDENT (NO PASSWORD) =============== -->
<div class="modal fade" id="editStudentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" style="max-width:500px;">
    <form method="post" action="manage_users.php?tab=students" class="modal-content" id="editStudentForm">
      <div class="modal-header">
        <h5 class="modal-title">Edit Student</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="target" value="student">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" id="edit-student-id" name="id">

        <div class="mb-3">
          <label class="form-label">Fullname</label>
          <input id="edit-student-fullname" name="fullname" class="form-control" required>
        </div>

        <div class="mb-3">
          <label class="form-label">School ID</label>
          <input id="edit-student-school-id" name="school_id" class="form-control" required autocomplete="off">
        </div>

        <div class="mb-3">
          <label class="form-label">Course</label>
          <input id="edit-student-course" name="course" class="form-control" required>
        </div>

        <div class="small text-muted">
          🔒 Students manage their own passwords. Admins cannot change it.
        </div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Cancel</button>
        <button class="btn btn-success" type="submit">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- SCRIPT TO POPULATE FORMS -->
<script>
document.querySelectorAll('.editAdminBtn').forEach(btn=>{
  btn.addEventListener('click', ()=>{
    document.getElementById('edit-admin-id').value = btn.dataset.id;
    document.getElementById('edit-admin-fullname').value = btn.dataset.fullname;
    document.getElementById('edit-admin-username').value = btn.dataset.username;
    document.getElementById('edit-admin-password').value = "";
    document.getElementById('edit-admin-password-confirm').value = "";
    var modal = new bootstrap.Modal(document.getElementById('editAdminModal'));
    modal.show();
  });
});

document.querySelectorAll('.editStudentBtn').forEach(btn=>{
  btn.addEventListener('click', ()=>{
    document.getElementById('edit-student-id').value = btn.dataset.id;
    document.getElementById('edit-student-fullname').value = btn.dataset.fullname;
    document.getElementById('edit-student-school-id').value = btn.dataset.school_id;
    document.getElementById('edit-student-course').value = btn.dataset.course;
    var modal = new bootstrap.Modal(document.getElementById('editStudentModal'));
    modal.show();
  });
});
</script>
