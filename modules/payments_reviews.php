<?php
session_start();

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header('Location: login.php');
    exit;
}

global $conn;

$basePath = "";
if (file_exists(__DIR__ . "/config/db.php")) {
    include __DIR__ . "/config/db.php";
} elseif (file_exists(__DIR__ . "/../config/db.php")) {
    $basePath = "../";
    include __DIR__ . "/../config/db.php";
}

$userId = (int) $_SESSION['user_id'];
$userRole = (string) $_SESSION['role'];
$isReadOnlyOversight = ($userRole === 'Admin' || $userRole === 'Manager');

$activeTab = (isset($_GET['tab']) && $_GET['tab'] === 'reviews') ? 'reviews' : 'payments';
$successMessage = '';
$errorMessage = '';

if (!empty($_SESSION['flash_success'])) {
    $successMessage = (string) $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}
if (!empty($_SESSION['flash_error'])) {
    $errorMessage = (string) $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isReadOnlyOversight) {
    $action = isset($_POST['action']) ? trim((string) $_POST['action']) : '';

    if ($action === 'record_payment' && $userRole === 'Client') {
        $assignmentId = isset($_POST['assignment_id']) ? (int) $_POST['assignment_id'] : 0;
        $amountVal = isset($_POST['amount']) ? (float) $_POST['amount'] : 0.0;
        $paymentMethod = isset($_POST['payment_method']) ? trim((string) $_POST['payment_method']) : 'Bank Transfer';

        $allowedMethods = ['Bank Transfer', 'Card', 'Escrow', 'Wallet'];
        if (!in_array($paymentMethod, $allowedMethods, true)) {
            $paymentMethod = 'Bank Transfer';
        }

        if ($assignmentId <= 0 || $amountVal <= 0) {
            $_SESSION['flash_error'] = 'Please enter a valid payment amount.';
        } else {
            $checkStmt = mysqli_prepare($conn, "
                SELECT pa.assignment_id, pa.assignment_status, p.client_id, pay.payment_id
                FROM project_assignments pa
                INNER JOIN projects p ON pa.project_id = p.project_id
                LEFT JOIN payments pay ON pay.assignment_id = pa.assignment_id
                WHERE pa.assignment_id = ? AND p.client_id = ?
                LIMIT 1
            ");
            if ($checkStmt) {
                mysqli_stmt_bind_param($checkStmt, "ii", $assignmentId, $userId);
                mysqli_stmt_execute($checkStmt);
                $cRes = mysqli_stmt_get_result($checkStmt);
                $row = $cRes ? mysqli_fetch_assoc($cRes) : null;
                mysqli_stmt_close($checkStmt);

                if (!$row) {
                    $_SESSION['flash_error'] = 'Assignment not found or does not belong to your account.';
                } elseif (!empty($row['payment_id'])) {
                    $_SESSION['flash_error'] = 'Payment has already been completed for Assignment #' . $assignmentId . '.';
                } elseif ($row['assignment_status'] === 'Cancelled') {
                    $_SESSION['flash_error'] = 'Cancelled assignments cannot be paid.';
                } else {
                    // trg_BeforeInsert_Payment calculates platform_fee and payment_date
                    $roundedAmount = round($amountVal, 2);
                    $payDate = date('Y-m-d');
                    $insStmt = mysqli_prepare($conn, "
                        INSERT INTO payments
                            (assignment_id, amount, platform_fee, payment_method, payment_status, payment_date)
                        VALUES (?, ?, 0.00, ?, 'Completed', ?)
                    ");
                    if ($insStmt) {
                        mysqli_stmt_bind_param($insStmt, "idss", $assignmentId, $roundedAmount, $paymentMethod, $payDate);
                        if (mysqli_stmt_execute($insStmt)) {
                            $_SESSION['flash_success'] = 'Payment completed for Assignment #' . $assignmentId . '.';
                        } else {
                            $_SESSION['flash_error'] = 'Could not record payment: ' . mysqli_stmt_error($insStmt);
                        }
                        mysqli_stmt_close($insStmt);
                    }
                }
            }
        }
        header('Location: payments_reviews.php?tab=payments');
        exit;
    } elseif ($action === 'submit_review' && ($userRole === 'Client' || $userRole === 'Freelancer')) {
        $assignmentId = isset($_POST['assignment_id']) ? (int) $_POST['assignment_id'] : 0;
        $rating = isset($_POST['rating']) ? (int) $_POST['rating'] : 0;
        $comment = isset($_POST['comment']) ? trim((string) $_POST['comment']) : '';

        if ($assignmentId <= 0 || $rating < 1 || $rating > 5) {
            $_SESSION['flash_error'] = 'Please select a star rating between 1 and 5.';
        } elseif ($comment === '') {
            $_SESSION['flash_error'] = 'Please write a short review comment.';
        } else {
            $asgStmt = mysqli_prepare($conn, "
                SELECT
                    pa.assignment_id,
                    pa.freelancer_id,
                    pa.assignment_status,
                    p.client_id
                FROM project_assignments pa
                INNER JOIN projects p ON pa.project_id = p.project_id
                WHERE pa.assignment_id = ?
                LIMIT 1
            ");
            if ($asgStmt) {
                mysqli_stmt_bind_param($asgStmt, "i", $assignmentId);
                mysqli_stmt_execute($asgStmt);
                $aRes = mysqli_stmt_get_result($asgStmt);
                $asgRow = $aRes ? mysqli_fetch_assoc($aRes) : null;
                mysqli_stmt_close($asgStmt);

                $clientId = $asgRow ? (int) $asgRow['client_id'] : 0;
                $freelancerId = $asgRow ? (int) $asgRow['freelancer_id'] : 0;
                $isParticipant = ($userRole === 'Client' && $clientId === $userId)
                    || ($userRole === 'Freelancer' && $freelancerId === $userId);
                $revieweeId = ($userRole === 'Client') ? $freelancerId : $clientId;

                if (!$asgRow || !$isParticipant) {
                    $_SESSION['flash_error'] = 'You can only review completed assignments you participated in.';
                } elseif ($asgRow['assignment_status'] !== 'Completed') {
                    $_SESSION['flash_error'] = 'Reviews are only available once the project assignment is Completed.';
                } else {
                    $dupStmt = mysqli_prepare($conn, "
                        SELECT review_id
                        FROM reviews
                        WHERE assignment_id = ? AND reviewer_id = ?
                        LIMIT 1
                    ");
                    $alreadyReviewed = false;
                    if ($dupStmt) {
                        mysqli_stmt_bind_param($dupStmt, "ii", $assignmentId, $userId);
                        mysqli_stmt_execute($dupStmt);
                        $dRes = mysqli_stmt_get_result($dupStmt);
                        if ($dRes && mysqli_fetch_assoc($dRes)) {
                            $alreadyReviewed = true;
                        }
                        mysqli_stmt_close($dupStmt);
                    }

                    if ($alreadyReviewed) {
                        $_SESSION['flash_error'] = 'You have already submitted a review for Assignment #' . $assignmentId . '.';
                    } else {
                        $revStmt = mysqli_prepare($conn, "
                            INSERT INTO reviews
                                (assignment_id, reviewer_id, reviewee_id, rating, comment)
                            VALUES (?, ?, ?, ?, ?)
                        ");
                        if ($revStmt) {
                            mysqli_stmt_bind_param($revStmt, "iiiis", $assignmentId, $userId, $revieweeId, $rating, $comment);
                            if (mysqli_stmt_execute($revStmt)) {
                                $_SESSION['flash_success'] = 'Review submitted for Assignment #' . $assignmentId . '.';
                            } else {
                                $_SESSION['flash_error'] = 'Could not save review: ' . mysqli_stmt_error($revStmt);
                            }
                            mysqli_stmt_close($revStmt);
                        }
                    }
                }
            }
        }
        header('Location: payments_reviews.php?tab=reviews');
        exit;
    }
}



