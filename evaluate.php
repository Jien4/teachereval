<?php
// evaluate.php - WITH PROFESSIONAL STYLE (UI only)
// PHP logic unchanged from original functional version
if (session_status() === PHP_SESSION_NONE) session_start();

require_once 'functions.php';

// ensure student logged in
if (function_exists('require_student')) {
    require_student();
} else {
    if (empty($_SESSION['student_id'])) {
        header('Location: login.php');
        exit;
    }
}

$student_id = (int)($_SESSION['student_id'] ?? 0);
if ($student_id <= 0) { header('Location: login.php'); exit; }

// CSRF
if (empty($_SESSION['csrf_token'])) {
    try { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }
    catch (Exception $e) { $_SESSION['csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32)); }
}

// Evaluation period
$today = date('Y-m-d');
$activePeriod = null;
$periodError = null;
try {
    $ps = $conn->prepare("SELECT id, start_date, end_date, closed FROM evaluation_periods WHERE closed=0 ORDER BY id DESC LIMIT 1");
    $ps->execute();
    $activePeriod = $ps->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $activePeriod = null;
}
if (!$activePeriod) $periodError = 'Evaluation is not available at this time.';
else {
    if ($today < $activePeriod['start_date']) $periodError = 'Evaluation will open on '.date('F d, Y', strtotime($activePeriod['start_date'])).'.';
    elseif ($today > $activePeriod['end_date']) $periodError = 'The evaluation period has ended.';
}

// Student course/year
$student_course = trim((string)($_SESSION['student_course'] ?? ''));
$student_year   = trim((string)($_SESSION['student_year'] ?? ''));
if ($student_course === '' || $student_year === '') {
    $s = $conn->prepare('SELECT course, year FROM students WHERE id=:id LIMIT 1');
    $s->execute([':id'=>$student_id]);
    if ($row=$s->fetch(PDO::FETCH_ASSOC)) {
        $student_course = trim($row['course']);
        $student_year   = trim($row['year']);
        $_SESSION['student_course'] = $student_course;
        $_SESSION['student_year'] = $student_year;
    }
}
$student_course_norm = strtoupper($student_course);
$student_year_norm = $student_year;

// Teacher
$teacher_id = (int)($_GET['teacher_id'] ?? 0);
if ($teacher_id <= 0) { header('Location: student_dashboard.php'); exit; }
$tstmt = $conn->prepare('SELECT id, name, course, year, description FROM teachers WHERE id=:id LIMIT 1');
$tstmt->execute([':id'=>$teacher_id]);
$teacher = $tstmt->fetch(PDO::FETCH_ASSOC);
if (!$teacher) { header('Location: student_dashboard.php'); exit; }

// Authorization
$check = $conn->prepare("
    SELECT COUNT(*) FROM teacher_subjects ts
    JOIN subjects s ON s.id = ts.subject_id
    WHERE ts.teacher_id = :tid
      AND UPPER(TRIM(s.course)) = :course
      AND TRIM(s.year) = :year
");
$check->execute([':tid'=>$teacher_id, ':course'=>$student_course_norm, ':year'=>$student_year_norm]);
if ((int)$check->fetchColumn() === 0) { header('Location: student_dashboard.php'); exit; }

// Already evaluated
$chk2 = $conn->prepare('SELECT id FROM evaluations WHERE student_id=:sid AND teacher_id=:tid LIMIT 1');
$chk2->execute([':sid'=>$student_id, ':tid'=>$teacher_id]);
$already = (bool)$chk2->fetchColumn();

// Handle POST
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!empty($periodError)) { $_SESSION['flash']=['message'=>$periodError,'success'=>false]; header('Location: student_dashboard.php'); exit; }
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token']??''))) { header('Location: student_dashboard.php'); exit; }
    if ($already) { header('Location: student_dashboard.php'); exit; }

    $qrows = $conn->query('SELECT id FROM evaluation_questions ORDER BY ordering, id')->fetchAll(PDO::FETCH_COLUMN);
    if (empty($qrows)) { header('Location: student_dashboard.php'); exit; }

    $answers = [];
    foreach ($qrows as $qid) {
        $key='q_'.$qid;
        if (!isset($_POST[$key])) { header("Location: evaluate.php?teacher_id=".$teacher_id); exit; }
        $val=(int)$_POST[$key];
        if ($val<1||$val>5) { header("Location: evaluate.php?teacher_id=".$teacher_id); exit; }
        $answers[$qid]=$val;
    }

    $comment=trim((string)($_POST['comment']??''));

    $conn->beginTransaction();
    $ins=$conn->prepare('INSERT INTO evaluations (student_id, teacher_id, comment, submitted_at) VALUES (:sid,:tid,:c,NOW())');
    $ins->execute([':sid'=>$student_id, ':tid'=>$teacher_id, ':c'=>$comment]);
    $evalId=$conn->lastInsertId();
    $ins2=$conn->prepare('INSERT INTO evaluation_answers (evaluation_id, question_id, rating) VALUES (:eid,:qid,:r)');
    foreach ($answers as $qid=>$r) { $ins2->execute([':eid'=>$evalId, ':qid'=>$qid, ':r'=>$r]); }
    $conn->commit();

    $_SESSION['flash']=['message'=>'Thank you — your evaluation has been submitted.','success'=>true];
    header('Location: student_dashboard.php'); exit;
}

// Questions for display
$questions_rows = $conn->query('SELECT id, group_title, question_text, ordering FROM evaluation_questions ORDER BY ordering, id')->fetchAll(PDO::FETCH_ASSOC);
$grouped=[];
foreach ($questions_rows as $r) {
    $g=trim((string)($r['group_title']??''));
    if ($g===''||strcasecmp($g,'general')===0) $g='';
    $grouped[$g][]=$r;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Evaluate <?php echo htmlspecialchars($teacher['name']); ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
/* Professional style from your latest hero version */
:root{
  --hero-top:#3b8ff5; --hero-bottom:#2a6ed1; --panel-bg-alpha:rgba(255,255,255,0.02);
  --panel-border-light:rgba(255,255,255,0.10); --panel-border-strong:rgba(255,255,255,0.18);
  --text-on-hero:#fff; --muted-on-hero:rgba(255,255,255,0.92);
  --textarea-bg-alpha:transparent; --textarea-border:rgba(255,255,255,0.12);
  --placeholder-color:rgba(255,255,255,0.72);
}
body{margin:0;font-family:"Helvetica Neue",Helvetica,Arial,sans-serif;}
.hero{min-height:100vh;background:linear-gradient(180deg,var(--hero-top),var(--hero-bottom));padding:28px 18px;position:relative;}
.hero::before,.hero::after{content:"";position:absolute;left:-8%;right:-8%;height:38%;transform:rotate(-6deg);pointer-events:none;}
.hero::before{top:6%;background:linear-gradient(90deg,rgba(255,255,255,0.02),rgba(0,0,0,0));opacity:0.9;}
.hero::after{bottom:12%;background:linear-gradient(90deg,rgba(255,255,255,0.01),rgba(0,0,0,0));opacity:0.9;}
.overlay-shape{position:absolute;right:-22%;top:30%;width:85%;height:50%;background:linear-gradient(135deg,rgba(255,255,255,0.02),rgba(0,0,0,0.02));transform:skewY(-6deg);pointer-events:none;opacity:0.5;}
.container{max-width:980px;margin:0 auto;position:relative;z-index:5;}
.panel{background:var(--panel-bg-alpha);color:var(--text-on-hero);border:1px solid var(--panel-border-light);border-radius:10px;box-shadow:0 6px 18px rgba(2,6,23,0.04);}
.panel.border-primary{border-color:var(--panel-border-strong)!important;}
.p-24{padding:24px;} .mb-3{margin-bottom:1rem;}
.btn-back{color:var(--text-on-hero);text-decoration:none;display:inline-flex;align-items:center;gap:8px;margin-bottom:12px;}
.panel .header{display:flex;flex-direction:column;gap:6px;padding-bottom:12px;border-bottom:1px solid rgba(255,255,255,0.06);}
.panel .title{font-weight:700;font-size:1.125rem;color:var(--text-on-hero);}
.panel .subtitle{color:var(--muted-on-hero);font-size:0.95rem;}
.instructions{display:flex;gap:16px;align-items:flex-start;padding-top:12px;}
.instructions .icon{min-width:36px;height:36px;display:flex;align-items:center;justify-content:center;background: rgba(169,209,255,0.12); color:#a9d1ff;border-radius:999px;font-size:18px;margin-top:4px;}
.instructions .body{flex:1;color:var(--muted-on-hero);}
.instructions .body ul{margin:0;padding-left:18px;line-height:1.6;}
.group-title{font-weight:700;margin:16px 0 8px 0;color:var(--text-on-hero);}
.rating-row{display:flex;gap:16px;align-items:center;justify-content:space-between;flex-wrap:wrap;}
.question-text{flex:1 1 60%;min-width:220px;color:var(--text-on-hero);}
.rating-group{display:flex;gap:8px;align-items:center;justify-content:flex-end;flex:0 0 36%;min-width:140px;}
.rating-input{position:absolute;opacity:0;pointer-events:none;}
.rating-label{display:inline-grid;place-items:center;width:36px;height:36px;border-radius:999px;border:2px solid rgba(0,0,0,0.08);cursor:pointer;font-weight:700;font-size:0.95rem;background:#fff;color:#0f172a;box-shadow:0 2px 6px rgba(2,6,23,0.06);}
.rating-label:hover{transform:translateY(-2px);border-color:rgba(0,0,0,0.18);}
.rating-input:checked + .rating-label,
.rating-label.selected{background:linear-gradient(180deg,#1f6feb 0%,#155bd6 100%);color:#fff;border-color: rgba(0,0,0,0.08);box-shadow:0 8px 22px rgba(17,24,39,0.12);transform:translateY(-1px);}
textarea.form-control,textarea.form-control:focus,textarea.form-control:enabled{background:var(--textarea-bg-alpha)!important;border:1px solid var(--textarea-border)!important;border-radius:10px!important;box-shadow:none!important;color:var(--text-on-hero)!important;-webkit-text-fill-color:var(--text-on-hero)!important;caret-color:var(--text-on-hero)!important;padding:12px;min-height:84px;resize:vertical;}
textarea.form-control::placeholder{color:var(--placeholder-color)!important;}
textarea.form-control:focus{outline:none;background:var(--textarea-bg-alpha)!important;border-color:rgba(255,255,255,0.28)!important;box-shadow:0 6px 18px rgba(21,91,214,0.06)!important;}
textarea:-webkit-autofill,textarea:-webkit-autofill:focus{-webkit-text-fill-color:var(--text-on-hero)!important;background-color:transparent!important;}
.btn-primary{background:linear-gradient(180deg,#1f6feb 0%,#155bd6 100%);border-color:#155bd6;color:#fff;}
.btn-secondary{background:#6c757d;color:#fff;border-color:#6c757d;}
.small-muted{color:var(--muted-on-hero);font-size:0.92rem;}
</style>
</head>
<body>
<div class="hero">
<div class="overlay-shape" aria-hidden="true"></div>
<div class="container">
<a href="student_dashboard.php" class="btn-back"><i class="bi bi-arrow-left"></i> Back</a>

<div class="panel border-primary p-24 mb-3">
<div class="header">
<div class="title">Evaluate: <?php echo htmlspecialchars($teacher['name']); ?></div>
<div class="subtitle"><?php echo htmlspecialchars($teacher['course'].' — Year '.$teacher['year']); ?></div>
<?php if (!empty($teacher['description'])): ?><div class="small-muted mt-2"><?php echo htmlspecialchars($teacher['description']); ?></div><?php endif; ?>
</div>
</div>

<?php if ($already): ?>
<div class="mb-3"><div class="alert alert-info">You have already evaluated this teacher. Thank you.</div></div>
<?php else: ?>
<form method="post" action="evaluate.php?teacher_id=<?php echo urlencode($teacher_id); ?>" id="evalForm">
<input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

<?php foreach ($grouped as $group=>$qs): ?>
  <?php if ($group!==''): ?><div class="group-title"><?php echo htmlspecialchars($group); ?></div><?php endif; ?>
  <div class="panel border-primary p-24 mb-3">
    <?php foreach ($qs as $q): $qid=(int)$q['id']; ?>
      <div class="mb-3">
        <div class="rating-row" role="group">
          <div class="question-text"><strong><?php echo htmlspecialchars($q['question_text']); ?></strong></div>
          <div class="rating-group">
            <?php for ($val=5;$val>=1;$val--):
              $rid="q_{$qid}_{$val}"; ?>
              <input class="rating-input" type="radio" name="q_<?php echo $qid; ?>" id="<?php echo $rid; ?>" value="<?php echo $val; ?>">
              <label class="rating-label" for="<?php echo $rid; ?>"><?php echo $val; ?></label>
            <?php endfor; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>

<div class="mb-3">
<label class="form-label">Optional Comment</label>
<textarea name="comment" class="form-control" rows="4" placeholder="(optional) write anything you'd like"></textarea>
</div>

<div class="d-flex justify-content-end gap-2">
<button type="button" class="btn btn-secondary" onclick="location.href='student_dashboard.php'">Cancel</button>
<button type="submit" class="btn btn-primary">Submit Evaluation</button>
</div>

</form>
<?php endif; ?>

</div>
</div>

<script>
// Rating selection highlighting
document.addEventListener('change',function(e){
  if(!e.target.classList.contains('rating-input')) return;
  var name=e.target.name;
  document.querySelectorAll('input[name="'+name+'"]').forEach(function(r){document.querySelector('label[for="'+r.id+'"]').classList.remove('selected');});
  document.querySelector('label[for="'+e.target.id+'"]').classList.add('selected');
});

// Restore selected from autofill
document.querySelectorAll('.rating-input:checked').forEach(function(r){
  var lab=document.querySelector('label[for="'+r.id+'"]'); if(lab) lab.classList.add('selected');
});

// Require all ratings before submit
var form=document.getElementById('evalForm');
if(form) form.addEventListener('submit',function(e){
  var groups={};
  document.querySelectorAll('.rating-input').forEach(function(r){groups[r.name]=true;});
  for(var name in groups){
    if(!document.querySelector('input[name="'+name+'"]:checked')){
      e.preventDefault(); alert('Please answer all questions before submitting.'); return false;
    }
  }
});
</script>

</body>
</html>
