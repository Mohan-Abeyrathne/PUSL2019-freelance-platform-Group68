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
if (file_exists(__DIR__ . "/includes/header.php")) {
    include __DIR__ . "/includes/header.php";
} elseif (file_exists(__DIR__ . "/../includes/header.php")) {
    include __DIR__ . "/../includes/header.php";
}

$pendingPayments = [];
$completedPayments = [];
$completedAssignmentsAll = [];
$reviewsGiven = [];
$reviewsReceived = [];
$allReviewsOversight = [];
$reviewedByMeAssignmentIds = [];

try {
    if ($userRole === 'Freelancer') {
        $stmt = mysqli_prepare($conn, "
            SELECT
                pa.assignment_id,
                pa.project_id,
                pa.freelancer_id,
                pa.agreed_amount,
                pa.assigned_date,
                pa.completion_date,
                pa.assignment_status,
                p.title AS project_title,
                p.client_id,
                u.full_name AS counterpart_name,
                pay.payment_id,
                pay.amount AS payment_amount,
                pay.platform_fee,
                pay.payment_method,
                pay.payment_status,
                pay.payment_date,
                fn_CalculateNetPayout(pay.amount, pay.platform_fee) AS net_payout
            FROM project_assignments pa
            INNER JOIN projects p ON pa.project_id = p.project_id
            INNER JOIN users u ON p.client_id = u.user_id
            LEFT JOIN payments pay ON pay.assignment_id = pa.assignment_id
            WHERE pa.freelancer_id = ?
            ORDER BY pa.assignment_id DESC
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $userId);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            while ($res && ($row = mysqli_fetch_assoc($res))) {
                if (!empty($row['payment_id'])) {
                    $completedPayments[] = $row;
                } elseif ($row['assignment_status'] !== 'Cancelled') {
                    $pendingPayments[] = $row;
                }
                if ($row['assignment_status'] === 'Completed') {
                    $completedAssignmentsAll[] = $row;
                }
            }
            if ($res) {
                mysqli_free_result($res);
            }
            mysqli_stmt_close($stmt);
        }
    } elseif ($userRole === 'Client') {
        $stmt = mysqli_prepare($conn, "
            SELECT
                pa.assignment_id,
                pa.project_id,
                pa.freelancer_id,
                pa.agreed_amount,
                pa.assigned_date,
                pa.completion_date,
                pa.assignment_status,
                p.title AS project_title,
                p.client_id,
                u.full_name AS counterpart_name,
                pay.payment_id,
                pay.amount AS payment_amount,
                pay.platform_fee,
                pay.payment_method,
                pay.payment_status,
                pay.payment_date,
                fn_CalculateNetPayout(pay.amount, pay.platform_fee) AS net_payout
            FROM project_assignments pa
            INNER JOIN projects p ON pa.project_id = p.project_id
            INNER JOIN users u ON pa.freelancer_id = u.user_id
            LEFT JOIN payments pay ON pay.assignment_id = pa.assignment_id
            WHERE p.client_id = ?
            ORDER BY pa.assignment_id DESC
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $userId);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            while ($res && ($row = mysqli_fetch_assoc($res))) {
                if (!empty($row['payment_id'])) {
                    $completedPayments[] = $row;
                } elseif ($row['assignment_status'] !== 'Cancelled') {
                    $pendingPayments[] = $row;
                }
                if ($row['assignment_status'] === 'Completed') {
                    $completedAssignmentsAll[] = $row;
                }
            }
            if ($res) {
                mysqli_free_result($res);
            }
            mysqli_stmt_close($stmt);
        }
    } else {
        // Admin / Manager read-only oversight
        $res = mysqli_query($conn, "
            SELECT
                pa.assignment_id,
                pa.project_id,
                pa.freelancer_id,
                pa.agreed_amount,
                pa.assigned_date,
                pa.completion_date,
                pa.assignment_status,
                p.title AS project_title,
                p.client_id,
                uf.full_name AS freelancer_name,
                uc.full_name AS client_name,
                pay.payment_id,
                pay.amount AS payment_amount,
                pay.platform_fee,
                pay.payment_method,
                pay.payment_status,
                pay.payment_date,
                fn_CalculateNetPayout(pay.amount, pay.platform_fee) AS net_payout
            FROM project_assignments pa
            INNER JOIN projects p ON pa.project_id = p.project_id
            INNER JOIN users uf ON pa.freelancer_id = uf.user_id
            INNER JOIN users uc ON p.client_id = uc.user_id
            LEFT JOIN payments pay ON pay.assignment_id = pa.assignment_id
            ORDER BY pa.assignment_id DESC
        ");
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            if (!empty($row['payment_id'])) {
                $completedPayments[] = $row;
            } elseif ($row['assignment_status'] !== 'Cancelled') {
                $pendingPayments[] = $row;
            }
            if ($row['assignment_status'] === 'Completed') {
                $completedAssignmentsAll[] = $row;
            }
        }
        if ($res) {
            mysqli_free_result($res);
        }
    }

    // Load reviews linked to assignments and projects using reviewed_at
    $revRes = mysqli_query($conn, "
        SELECT
            r.review_id,
            r.assignment_id,
            r.reviewer_id,
            r.reviewee_id,
            r.rating,
            r.comment,
            r.reviewed_at,
            ur.full_name AS reviewer_name,
            ur.role AS reviewer_role,
            ue.full_name AS reviewee_name,
            ue.role AS reviewee_role,
            pa.project_id,
            p.title AS project_title
        FROM reviews r
        INNER JOIN users ur ON r.reviewer_id = ur.user_id
        INNER JOIN users ue ON r.reviewee_id = ue.user_id
        INNER JOIN project_assignments pa ON r.assignment_id = pa.assignment_id
        INNER JOIN projects p ON pa.project_id = p.project_id
        ORDER BY r.review_id DESC
    ");
    while ($revRes && ($rRow = mysqli_fetch_assoc($revRes))) {
        $reviewerId = (int) $rRow['reviewer_id'];
        $revieweeId = (int) $rRow['reviewee_id'];
        $asgId = (int) $rRow['assignment_id'];

        if ($reviewerId === $userId) {
            $reviewsGiven[] = $rRow;
            $reviewedByMeAssignmentIds[$asgId] = true;
        }
        if ($revieweeId === $userId) {
            $reviewsReceived[] = $rRow;
        }
        if ($isReadOnlyOversight) {
            $allReviewsOversight[] = $rRow;
        }
    }
    if ($revRes) {
        mysqli_free_result($revRes);
    }
} catch (Throwable $e) {
    $errorMessage = 'Could not load payments and reviews: ' . $e->getMessage();
}

// Completed assignments still needing a review from the current user
$pendingReviewAssignments = [];
foreach ($completedAssignmentsAll as $cAsg) {
    $cAsgId = (int) $cAsg['assignment_id'];
    if ($isReadOnlyOversight || empty($reviewedByMeAssignmentIds[$cAsgId])) {
        $pendingReviewAssignments[] = $cAsg;
    }
}
?>

<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h3 mb-1">Payments &amp; Reviews</h1>
            <p class="text-muted mb-0">
                Role: <strong><?php echo htmlspecialchars($userRole, ENT_QUOTES, 'UTF-8'); ?></strong>
                <?php if ($isReadOnlyOversight) { ?>
                    &middot; <span class="badge bg-info text-dark">View Only</span>
                <?php } ?>
            </p>
        </div>

        <ul class="nav nav-pills">
            <li class="nav-item">
                <a class="nav-link <?php echo $activeTab === 'payments' ? 'active' : ''; ?>"
                href="?tab=payments">
                    Payments (<?php echo count($pendingPayments) + count($completedPayments); ?>)
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $activeTab === 'reviews' ? 'active' : ''; ?>"
                href="?tab=reviews">
                    Reviews (<?php echo count($pendingReviewAssignments); ?>)
                </a>
            </li>
        </ul>
    </div>

    <?php if ($successMessage !== '') { ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php } ?>
    <?php if ($errorMessage !== '') { ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php } ?>

    <?php if ($activeTab === 'payments') { ?>
        <!-- Pending Payments (Always Open) -->
        <div class="mb-4">
            <h2 class="h5 pb-2 mb-3 border-bottom">
                Pending Payments
                <span class="badge bg-warning text-dark ms-1"><?php echo count($pendingPayments); ?></span>
            </h2>

            <?php if (empty($pendingPayments)) { ?>
                <p class="text-muted small mb-0">No pending payments.</p>
            <?php } else { ?>
                <div class="row g-3">
                    <?php foreach ($pendingPayments as $item) { ?>
                        <?php
                        $asgId = (int) $item['assignment_id'];
                        $projId = (int) $item['project_id'];
                        $projTitle = htmlspecialchars((string) ($item['project_title'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $asgStatus = htmlspecialchars((string) ($item['assignment_status'] ?? 'Active'), ENT_QUOTES, 'UTF-8');
                        $agreedFormatted = number_format((float) $item['agreed_amount'], 2);
                        $agreedRaw = htmlspecialchars((string) $item['agreed_amount'], ENT_QUOTES, 'UTF-8');
                        $partyText = $isReadOnlyOversight
                            ? 'Client: <strong>' . htmlspecialchars((string) ($item['client_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                                . ' &middot; Freelancer: <strong>' . htmlspecialchars((string) ($item['freelancer_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                            : (($userRole === 'Client')
                                ? 'Freelancer: <strong>' . htmlspecialchars((string) ($item['counterpart_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                                : 'Client: <strong>' . htmlspecialchars((string) ($item['counterpart_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>');
                        ?>
                        <div class="col-md-6">
                            <div class="card border-0 shadow-sm h-100">
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <div>
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                            <div>
                                                <span class="badge bg-warning text-dark">Pending Payment</span>
                                                <span class="badge bg-light text-dark border ms-1"><?php echo $asgStatus; ?></span>
                                                <span class="badge bg-light text-dark border ms-1"><?php echo $projTitle; ?> #<?php echo $projId; ?></span>
                                            </div>
                                            <span class="fw-bold text-success">$<?php echo $agreedFormatted; ?></span>
                                        </div>
                                        <div class="text-muted small mb-3">
                                            <?php echo $partyText; ?> &middot; Assignment #<?php echo $asgId; ?>
                                        </div>
                                    </div>

                                    <?php if ($userRole === 'Client') { ?>
                                        <form method="POST" action="?tab=payments" class="row g-2 align-items-end border-top pt-2">
                                            <input type="hidden" name="action" value="record_payment">
                                            <input type="hidden" name="assignment_id" value="<?php echo $asgId; ?>">

                                            <div class="col-5">
                                                <label class="form-label small mb-1">Amount ($)</label>
                                                <input type="number" step="0.01" min="1" name="amount"
                                                    class="form-control form-control-sm"
                                                    value="<?php echo $agreedRaw; ?>" required>
                                            </div>

                                            <div class="col-4">
                                                <label class="form-label small mb-1">Method</label>
                                                <select name="payment_method" class="form-select form-select-sm">
                                                    <option value="Bank Transfer">Bank Transfer</option>
                                                    <option value="Card">Card</option>
                                                    <option value="Escrow">Escrow</option>
                                                    <option value="Wallet">Wallet</option>
                                                </select>
                                            </div>

                                            <div class="col-3">
                                                <button type="submit" class="btn btn-sm btn-primary w-100">Pay Now</button>
                                            </div>
                                        </form>
                                    <?php } ?>
                                </div>
                            </div>
                        </div>
                    <?php } ?>
                </div>
            <?php } ?>
        </div>

        <!-- Completed Payments (Expandable Accordion) -->
        <div class="accordion" id="completedPaymentsAccordion">
            <div class="accordion-item border-0 shadow-sm">
                <h2 class="accordion-header" id="headingCompletedPayments">
                    <button class="accordion-button" type="button"
                            data-bs-toggle="collapse" data-bs-target="#collapseCompletedPayments"
                            aria-expanded="true" aria-controls="collapseCompletedPayments">
                        Completed Payments
                        <span class="badge bg-success ms-2"><?php echo count($completedPayments); ?></span>
                    </button>
                </h2>
                <div id="collapseCompletedPayments" class="accordion-collapse collapse show"
                    aria-labelledby="headingCompletedPayments" data-bs-parent="#completedPaymentsAccordion">
                    <div class="accordion-body">
                        <?php if (empty($completedPayments)) { ?>
                            <p class="text-muted small mb-0">No completed payments yet.</p>
                        <?php } else { ?>
                            <div class="row g-3">
                                <?php foreach ($completedPayments as $paidItem) { ?>
                                    <?php
                                    $asgId = (int) $paidItem['assignment_id'];
                                    $projId = (int) $paidItem['project_id'];
                                    $projTitle = htmlspecialchars((string) ($paidItem['project_title'] ?? ''), ENT_QUOTES, 'UTF-8');
                                    $paidAmt = number_format((float) ($paidItem['payment_amount'] ?? 0), 2);
                                    $feeAmt = number_format((float) ($paidItem['platform_fee'] ?? 0), 2);
                                    $netAmt = number_format((float) ($paidItem['net_payout'] ?? 0), 2);
                                    $method = htmlspecialchars((string) ($paidItem['payment_method'] ?? ''), ENT_QUOTES, 'UTF-8');
                                    $payDate = htmlspecialchars((string) ($paidItem['payment_date'] ?? ''), ENT_QUOTES, 'UTF-8');
                                    $partyText = $isReadOnlyOversight
                                        ? 'Client: <strong>' . htmlspecialchars((string) ($paidItem['client_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                                            . ' &middot; Freelancer: <strong>' . htmlspecialchars((string) ($paidItem['freelancer_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                                        : (($userRole === 'Client')
                                            ? 'Freelancer: <strong>' . htmlspecialchars((string) ($paidItem['counterpart_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                                            : 'Client: <strong>' . htmlspecialchars((string) ($paidItem['counterpart_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>');
                                    ?>
                                    <div class="col-md-6">
                                        <div class="card border h-100">
                                            <div class="card-body">
                                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                                    <div>
                                                        <span class="badge bg-success">Completed</span>
                                                        <span class="badge bg-light text-dark border ms-1"><?php echo $projTitle; ?> #<?php echo $projId; ?></span>
                                                    </div>
                                                    <span class="fw-bold text-success">$<?php echo $paidAmt; ?></span>
                                                </div>
                                                <div class="text-muted small mb-2">
                                                    <?php echo $partyText; ?> &middot; Assignment #<?php echo $asgId; ?>
                                                    <?php if ($payDate !== '') { ?>
                                                        &middot; <span><?php echo $payDate; ?></span>
                                                    <?php } ?>
                                                </div>
                                                <div class="border rounded p-2 bg-light small">
                                                    <div>Method: <strong><?php echo $method; ?></strong> &middot; Platform Fee: <strong>$<?php echo $feeAmt; ?></strong></div>
                                                    <div>Net Payout: <strong class="text-success">$<?php echo $netAmt; ?></strong></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php } ?>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>



    <?php } else { ?>
        <!-- Completed Projects for Reviews -->
        <div class="mb-4">
            <h2 class="h5 pb-2 mb-3 border-bottom">
                Completed Projects for Reviews
                <span class="badge bg-primary ms-1"><?php echo count($pendingReviewAssignments); ?></span>
            </h2>

            <?php if (empty($pendingReviewAssignments)) { ?>
                <p class="text-muted small mb-0">No pending completed projects left to review.</p>
            <?php } else { ?>
                <div class="row g-3">
                    <?php foreach ($pendingReviewAssignments as $revAsg) { ?>
                        <?php
                        $asgId = (int) $revAsg['assignment_id'];
                        $projId = (int) $revAsg['project_id'];
                        $projTitle = htmlspecialchars((string) ($revAsg['project_title'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $agreed = number_format((float) $revAsg['agreed_amount'], 2);
                        $targetName = htmlspecialchars((string) ($revAsg['counterpart_name'] ?? 'Counterpart'), ENT_QUOTES, 'UTF-8');
                        $targetRoleLabel = ($userRole === 'Client') ? 'Freelancer' : 'Client';
                        $partySummary = $isReadOnlyOversight
                            ? 'Client: <strong>' . htmlspecialchars((string) ($revAsg['client_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                                . ' &middot; Freelancer: <strong>' . htmlspecialchars((string) ($revAsg['freelancer_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                            : $targetRoleLabel . ': <strong>' . $targetName . '</strong>';
                        ?>
                        <div class="col-md-6">
                            <div class="card border-0 shadow-sm h-100">
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <div>
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                            <div>
                                                <span class="badge bg-success">Completed</span>
                                                <span class="badge bg-light text-dark border ms-1"><?php echo $projTitle; ?> #<?php echo $projId; ?></span>
                                            </div>
                                            <span class="fw-bold text-success">$<?php echo $agreed; ?></span>
                                        </div>
                                        <div class="text-muted small mb-3">
                                            <?php echo $partySummary; ?> &middot; Assignment #<?php echo $asgId; ?>
                                        </div>
                                    </div>

                                    <?php if (!$isReadOnlyOversight) { ?>
                                        <form method="POST" action="?tab=reviews" class="border-top pt-3">
                                            <input type="hidden" name="action" value="submit_review">
                                            <input type="hidden" name="assignment_id" value="<?php echo $asgId; ?>">

                                            <div class="mb-2">
                                                <label class="form-label small mb-1">
                                                    Rate <?php echo $targetRoleLabel; ?> (<?php echo $targetName; ?>)
                                                </label>
                                                <select name="rating" class="form-select form-select-sm" required>
                                                    <option value="">Choose rating...</option>
                                                    <option value="5">5 - Excellent</option>
                                                    <option value="4">4 - Good</option>
                                                    <option value="3">3 - Average</option>
                                                    <option value="2">2 - Poor</option>
                                                    <option value="1">1 - Very Poor</option>
                                                </select>
                                            </div>

                                            <div class="mb-2">
                                                <label class="form-label small mb-1">Comment</label>
                                                <textarea name="comment" rows="2" class="form-control form-control-sm"
                                                        placeholder="Share feedback on this completed project..." required></textarea>
                                            </div>

                                            <button type="submit" class="btn btn-sm btn-primary">Submit Review</button>
                                        </form>
                                    <?php } ?>
                                </div>
                            </div>
                        </div>
                    <?php } ?>
                </div>
            <?php } ?>
        </div>
        <!-- Expandable Sections: Reviews We Give & Reviews We Get -->
        <?php if ($isReadOnlyOversight) { ?>
            <div class="accordion" id="oversightReviewsAccordion">
                <div class="accordion-item border-0 shadow-sm">
                    <h2 class="accordion-header" id="headingAllReviews">
                        <button class="accordion-button collapsed" type="button"
                                data-bs-toggle="collapse" data-bs-target="#collapseAllReviews"
                                aria-expanded="false" aria-controls="collapseAllReviews">
                            All Platform Reviews
                            <span class="badge bg-info text-dark ms-2"><?php echo count($allReviewsOversight); ?></span>
                        </button>
                    </h2>
                    <div id="collapseAllReviews" class="accordion-collapse collapse"
                        aria-labelledby="headingAllReviews" data-bs-parent="#oversightReviewsAccordion">
                        <div class="accordion-body">
                            <?php if (empty($allReviewsOversight)) { ?>
                                <p class="text-muted small mb-0">No reviews submitted yet.</p>
                            <?php } else { ?>
                                <div class="row g-3">
                                    <?php foreach ($allReviewsOversight as $rv) { ?>
                                        <div class="col-md-6">
                                            <div class="card border h-100">
                                                <div class="card-body">
                                                    <div class="d-flex justify-content-between align-items-start mb-1">
                                                        <strong><?php echo htmlspecialchars((string) $rv['project_title'], ENT_QUOTES, 'UTF-8'); ?> #<?php echo (int) $rv['project_id']; ?></strong>
                                                        <span class="text-warning fw-bold"><?php echo (int) $rv['rating']; ?> / 5 &#9733;</span>
                                                    </div>
                                                    <div class="text-muted small mb-2">
                                                        From <strong><?php echo htmlspecialchars((string) $rv['reviewer_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                        to <strong><?php echo htmlspecialchars((string) $rv['reviewee_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                    </div>
                                                    <p class="small text-secondary mb-0"><?php echo htmlspecialchars((string) $rv['comment'], ENT_QUOTES, 'UTF-8'); ?></p>
                                                </div>
                                            </div>
                                        </div>
                                    <?php } ?>
                                </div>
                            <?php } ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php } else { ?>
            <div class="accordion" id="userReviewsAccordion">
                <!-- Reviews We Give -->
                <div class="accordion-item border-0 shadow-sm mb-3">
                    <h2 class="accordion-header" id="headingReviewsGiven">
                        <button class="accordion-button collapsed" type="button"
                                data-bs-toggle="collapse" data-bs-target="#collapseReviewsGiven"
                                aria-expanded="false" aria-controls="collapseReviewsGiven">
                            Reviews We Give
                            <span class="badge bg-secondary ms-2"><?php echo count($reviewsGiven); ?></span>
                        </button>
                    </h2>
                    <div id="collapseReviewsGiven" class="accordion-collapse collapse"
                        aria-labelledby="headingReviewsGiven" data-bs-parent="#userReviewsAccordion">
                        <div class="accordion-body">
                            <?php if (empty($reviewsGiven)) { ?>
                                <p class="text-muted small mb-0">You have not given any reviews yet.</p>
                            <?php } else { ?>
                                <div class="row g-3">
                                    <?php foreach ($reviewsGiven as $rv) { ?>
                                        <div class="col-md-6">
                                            <div class="card border h-100">
                                                <div class="card-body">
                                                    <div class="d-flex justify-content-between align-items-start mb-1">
                                                        <strong><?php echo htmlspecialchars((string) $rv['project_title'], ENT_QUOTES, 'UTF-8'); ?> #<?php echo (int) $rv['project_id']; ?></strong>
                                                        <span class="text-warning fw-bold"><?php echo (int) $rv['rating']; ?> / 5 &#9733;</span>
                                                    </div>
                                                    <div class="text-muted small mb-2">
                                                        To: <strong><?php echo htmlspecialchars((string) $rv['reviewee_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                    </div>
                                                    <p class="small text-secondary mb-0"><?php echo htmlspecialchars((string) $rv['comment'], ENT_QUOTES, 'UTF-8'); ?></p>
                                                </div>
                                            </div>
                                        </div>
                                    <?php } ?>
                                </div>
                            <?php } ?>
                        </div>
                    </div>
                </div>

                <!-- Reviews We Get -->
                <div class="accordion-item border-0 shadow-sm">
                    <h2 class="accordion-header" id="headingReviewsReceived">
                        <button class="accordion-button collapsed" type="button"
                                data-bs-toggle="collapse" data-bs-target="#collapseReviewsReceived"
                                aria-expanded="false" aria-controls="collapseReviewsReceived">
                            Reviews We Get
                            <span class="badge bg-success ms-2"><?php echo count($reviewsReceived); ?></span>
                        </button>
                    </h2>
                    <div id="collapseReviewsReceived" class="accordion-collapse collapse"
                        aria-labelledby="headingReviewsReceived" data-bs-parent="#userReviewsAccordion">
                        <div class="accordion-body">
                            <?php if (empty($reviewsReceived)) { ?>
                                <p class="text-muted small mb-0">You have not received any reviews yet.</p>
                            <?php } else { ?>
                                <div class="row g-3">
                                    <?php foreach ($reviewsReceived as $rv) { ?>
                                        <div class="col-md-6">
                                            <div class="card border h-100">
                                                <div class="card-body">
                                                    <div class="d-flex justify-content-between align-items-start mb-1">
                                                        <strong><?php echo htmlspecialchars((string) $rv['project_title'], ENT_QUOTES, 'UTF-8'); ?> #<?php echo (int) $rv['project_id']; ?></strong>
                                                        <span class="text-warning fw-bold"><?php echo (int) $rv['rating']; ?> / 5 &#9733;</span>
                                                    </div>
                                                    <div class="text-muted small mb-2">
                                                        From: <strong><?php echo htmlspecialchars((string) $rv['reviewer_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                    </div>
                                                    <p class="small text-secondary mb-0"><?php echo htmlspecialchars((string) $rv['comment'], ENT_QUOTES, 'UTF-8'); ?></p>
                                                </div>
                                            </div>
                                        </div>
                                    <?php } ?>
                                </div>
                            <?php } ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php } ?>
    <?php } ?>
</div>

<?php
if (file_exists(__DIR__ . "/includes/footer.php")) {
    include __DIR__ . "/includes/footer.php";
} elseif (file_exists(__DIR__ . "/../includes/footer.php")) {
    include __DIR__ . "/../includes/footer.php";
}
?>




