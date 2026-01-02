<?php
// submit_evaluation.php
// Handles student submission of an evaluation (with answers)
// Expected POST:
//  - teacher_id (int)
//  - comment (string, optional)
//  - q_<question_id> => rating (1-5)

require_once 'functions.php';
require_student(); // ensures $_SESSION['student_id'] is set

try {
    $teacher_id = intval($_POST['teacher_id'] ?? 0);
    $comment = trim($_POST['comment'] ?? '');
    $student_id = (int)($_SESSION['student_id'] ?? 0);

    if ($teacher_id <= 0) {
        header('Location: student_dashboard.php?msg=invalid_teacher');
        exit;
    }
    if ($student_id <= 0) {
        header('Location: student_dashboard.php?msg=not_logged_in');
        exit;
    }

    // Prevent duplicate evaluation by same student for same teacher
    $chk = $conn->prepare('SELECT id FROM evaluations WHERE student_id = ? AND teacher_id = ? LIMIT 1');
    $chk->execute([$student_id, $teacher_id]);
    if ($chk->fetch()) {
        header('Location: student_dashboard.php?msg=already_submitted');
        exit;
    }

    // Collect answers from POST (q_<id> => rating)
    $answers = [];
    foreach ($_POST as $k => $v) {
        if (strpos($k, 'q_') === 0) {
            $qid = intval(substr($k, 2));
            $rating = intval($v);
            if ($qid > 0 && $rating >= 1 && $rating <= 5) {
                $answers[] = ['question_id' => $qid, 'rating' => $rating];
            } else {
                // still allow saving with 0 (or skip) - here we skip invalid ratings
            }
        }
    }

    // Must have at least one answer (optional rule; remove if not desired)
    if (empty($answers)) {
        // you may allow empty answers; adjust behavior as needed
        header('Location: student_dashboard.php?msg=no_answers');
        exit;
    }

    // Insert evaluation + answers in a transaction
    if (!$conn->inTransaction()) $conn->beginTransaction();
    try {
        $ins = $conn->prepare('INSERT INTO evaluations (student_id, teacher_id, comment, submitted_at) VALUES (?, ?, ?, NOW())');
        $ins->execute([$student_id, $teacher_id, $comment]);
        $eval_id = $conn->lastInsertId();

        $insAns = $conn->prepare('INSERT INTO evaluation_answers (evaluation_id, question_id, rating) VALUES (?, ?, ?)');
        foreach ($answers as $ans) {
            $insAns->execute([$eval_id, $ans['question_id'], $ans['rating']]);
        }

        $conn->commit();
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $e;
    }

    // Audit log (assumes audit($conn, $type, $user_id, $action, $details) exists)
    if (function_exists('audit')) {
        audit($conn, 'student', $student_id, 'submitted_evaluation', 'teacher:' . $teacher_id . '; eval_id:' . $eval_id);
    }

    header('Location: student_dashboard.php?submitted=1');
    exit;

} catch (Exception $e) {
    // Log or set flash as needed
    // For safety don't expose raw exception to user; send a generic error
    error_log('[submit_evaluation] ' . $e->getMessage());
    header('Location: student_dashboard.php?msg=error');
    exit;
}
