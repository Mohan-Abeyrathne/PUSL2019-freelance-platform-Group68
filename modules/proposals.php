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

if (file_exists(__DIR__ . "/includes/header.php")) {
    include __DIR__ . "/includes/header.php";
} elseif (file_exists(__DIR__ . "/../includes/header.php")) {
    include __DIR__ . "/../includes/header.php";
}

$userId = (int) $_SESSION['user_id'];
$userRole = (string) $_SESSION['role'];
$isReadOnlyOversight = ($userRole === 'Admin' || $userRole === 'Manager');

$activeTab = (isset($_GET['tab']) && $_GET['tab'] === 'assignments') ? 'assignments' : 'proposals';
$successMessage = '';
$errorMessage = '';

$proposals = [];
$assignments = [];

try {
    if ($userRole === 'Freelancer') {
        $pStmt = mysqli_prepare($conn, "
            SELECT
                pr.proposal_id,
                pr.project_id,
                pr.bid_amount,
                pr.estimated_days,
                pr.cover_letter,
                pr.proposal_status,
                pr.submitted_at,
                p.title AS project_title,
                p.budget AS project_budget,
                p.project_status,
                u.full_name AS client_name,
                u.email AS client_email
            FROM proposals pr
            INNER JOIN projects p ON pr.project_id = p.project_id
            INNER JOIN users u ON p.client_id = u.user_id
            WHERE pr.freelancer_id = ?
            ORDER BY pr.project_id DESC, pr.submitted_at DESC, pr.proposal_id DESC
        ");
        if ($pStmt) {
            mysqli_stmt_bind_param($pStmt, "i", $userId);
            mysqli_stmt_execute($pStmt);
            $pRes = mysqli_stmt_get_result($pStmt);
            while ($pRes && ($row = mysqli_fetch_assoc($pRes))) {
                $proposals[] = $row;
            }
            if ($pRes) {
                mysqli_free_result($pRes);
            }
            mysqli_stmt_close($pStmt);
        }

        $aStmt = mysqli_prepare($conn, "
            SELECT
                pa.assignment_id,
                pa.project_id,
                pa.proposal_id,
                pa.freelancer_id,
                pa.agreed_amount,
                pa.assigned_date,
                pa.completion_date,
                pa.assignment_status,
                p.title AS project_title,
                p.budget AS project_budget,
                p.project_status,
                u.full_name AS counterpart_name,
                u.email AS counterpart_email,
                pay.payment_id,
                pay.amount AS payment_amount,
                pay.platform_fee,
                pay.payment_status,
                fn_CalculateNetPayout(pay.amount, pay.platform_fee) AS net_payout
            FROM project_assignments pa
            INNER JOIN projects p ON pa.project_id = p.project_id
            INNER JOIN users u ON p.client_id = u.user_id
            LEFT JOIN payments pay ON pay.assignment_id = pa.assignment_id
            WHERE pa.freelancer_id = ?
            ORDER BY pa.project_id DESC, pa.assignment_id DESC
        ");
        if ($aStmt) {
            mysqli_stmt_bind_param($aStmt, "i", $userId);
            mysqli_stmt_execute($aStmt);
            $aRes = mysqli_stmt_get_result($aStmt);
            while ($aRes && ($row = mysqli_fetch_assoc($aRes))) {
                $assignments[] = $row;
            }
            if ($aRes) {
                mysqli_free_result($aRes);
            }
            mysqli_stmt_close($aStmt);
        }
    } elseif ($userRole === 'Client') {
        $pStmt = mysqli_prepare($conn, "
            SELECT
                pr.proposal_id,
                pr.project_id,
                pr.freelancer_id,
                pr.bid_amount,
                pr.estimated_days,
                pr.cover_letter,
                pr.proposal_status,
                pr.submitted_at,
                p.title AS project_title,
                p.budget AS project_budget,
                p.project_status,
                u.full_name AS freelancer_name,
                u.email AS freelancer_email,
                fn_FreelancerAvgRating(pr.freelancer_id) AS avg_rating,
                pa.assignment_id
            FROM proposals pr
            INNER JOIN projects p ON pr.project_id = p.project_id
            INNER JOIN users u ON pr.freelancer_id = u.user_id
            LEFT JOIN project_assignments pa ON pa.project_id = p.project_id
            WHERE p.client_id = ?
            ORDER BY pr.project_id DESC, pr.submitted_at DESC, pr.proposal_id DESC
        ");
        if ($pStmt) {
            mysqli_stmt_bind_param($pStmt, "i", $userId);
            mysqli_stmt_execute($pStmt);
            $pRes = mysqli_stmt_get_result($pStmt);
            while ($pRes && ($row = mysqli_fetch_assoc($pRes))) {
                $proposals[] = $row;
            }
            if ($pRes) {
                mysqli_free_result($pRes);
            }
            mysqli_stmt_close($pStmt);
        }

        $aStmt = mysqli_prepare($conn, "
            SELECT
                pa.assignment_id,
                pa.project_id,
                pa.proposal_id,
                pa.freelancer_id,
                pa.agreed_amount,
                pa.assigned_date,
                pa.completion_date,
                pa.assignment_status,
                p.title AS project_title,
                p.budget AS project_budget,
                p.project_status,
                u.full_name AS counterpart_name,
                u.email AS counterpart_email,
                pay.payment_id,
                pay.amount AS payment_amount,
                pay.platform_fee,
                pay.payment_status,
                fn_CalculateNetPayout(pay.amount, pay.platform_fee) AS net_payout
            FROM project_assignments pa
            INNER JOIN projects p ON pa.project_id = p.project_id
            INNER JOIN users u ON pa.freelancer_id = u.user_id
            LEFT JOIN payments pay ON pay.assignment_id = pa.assignment_id
            WHERE p.client_id = ?
            ORDER BY pa.project_id DESC, pa.assignment_id DESC
        ");
        if ($aStmt) {
            mysqli_stmt_bind_param($aStmt, "i", $userId);
            mysqli_stmt_execute($aStmt);
            $aRes = mysqli_stmt_get_result($aStmt);
            while ($aRes && ($row = mysqli_fetch_assoc($aRes))) {
                $assignments[] = $row;
            }
            if ($aRes) {
                mysqli_free_result($aRes);
            }
            mysqli_stmt_close($aStmt);
        }
    } else {
        // Admin / Manager read-only oversight
        $pRes = mysqli_query($conn, "
            SELECT
                pr.proposal_id,
                pr.project_id,
                pr.freelancer_id,
                pr.bid_amount,
                pr.estimated_days,
                pr.cover_letter,
                pr.proposal_status,
                pr.submitted_at,
                p.title AS project_title,
                p.budget AS project_budget,
                p.project_status,
                uf.full_name AS freelancer_name,
                uf.email AS freelancer_email,
                uc.full_name AS client_name,
                uc.email AS client_email,
                fn_FreelancerAvgRating(pr.freelancer_id) AS avg_rating
            FROM proposals pr
            INNER JOIN projects p ON pr.project_id = p.project_id
            INNER JOIN users uf ON pr.freelancer_id = uf.user_id
            INNER JOIN users uc ON p.client_id = uc.user_id
            ORDER BY pr.project_id DESC, pr.submitted_at DESC, pr.proposal_id DESC
        ");
        while ($pRes && ($row = mysqli_fetch_assoc($pRes))) {
            $proposals[] = $row;
        }
        if ($pRes) {
            mysqli_free_result($pRes);
        }

        $aRes = mysqli_query($conn, "
            SELECT
                pa.assignment_id,
                pa.project_id,
                pa.proposal_id,
                pa.freelancer_id,
                pa.agreed_amount,
                pa.assigned_date,
                pa.completion_date,
                pa.assignment_status,
                p.title AS project_title,
                p.budget AS project_budget,
                p.project_status,
                uf.full_name AS freelancer_name,
                uf.email AS freelancer_email,
                uc.full_name AS client_name,
                uc.email AS client_email,
                pay.payment_id,
                pay.amount AS payment_amount,
                pay.platform_fee,
                pay.payment_status,
                fn_CalculateNetPayout(pay.amount, pay.platform_fee) AS net_payout
            FROM project_assignments pa
            INNER JOIN projects p ON pa.project_id = p.project_id
            INNER JOIN users uf ON pa.freelancer_id = uf.user_id
            INNER JOIN users uc ON p.client_id = uc.user_id
            LEFT JOIN payments pay ON pay.assignment_id = pa.assignment_id
            ORDER BY pa.project_id DESC, pa.assignment_id DESC
        ");
        while ($aRes && ($row = mysqli_fetch_assoc($aRes))) {
            $assignments[] = $row;
        }
        if ($aRes) {
            mysqli_free_result($aRes);
        }
    }
} catch (Throwable $e) {
    $errorMessage = 'Could not load proposals and assignments: ' . $e->getMessage();
}

$proposalBuckets = [
    'Pending'  => [],
    'Accepted' => [],
    'Rejected' => [],
];
foreach ($proposals as $pr) {
    $st = (string) ($pr['proposal_status'] ?? 'Pending');
    if ($st === 'Accepted') {
        $proposalBuckets['Accepted'][] = $pr;
    } elseif ($st === 'Rejected' || $st === 'Withdrawn') {
        $proposalBuckets['Rejected'][] = $pr;
    } else {
        $proposalBuckets['Pending'][] = $pr;
    }
}

$assignmentBuckets = [
    'Active'          => [],
    'CompletedUnpaid' => [],
    'Paid'            => [],
];
foreach ($assignments as $asg) {
    $hasPay = !empty($asg['payment_id']);
    $aStat  = (string) ($asg['assignment_status'] ?? 'Active');
    if ($hasPay) {
        $assignmentBuckets['Paid'][] = $asg;
    } elseif ($aStat === 'Completed') {
        $assignmentBuckets['CompletedUnpaid'][] = $asg;
    } else {
        $assignmentBuckets['Active'][] = $asg;
    }
}
?>

<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h3 mb-1">Proposals &amp; Assignments</h1>
            <p class="text-muted mb-0">
                Role: <strong><?php echo htmlspecialchars($userRole, ENT_QUOTES, 'UTF-8'); ?></strong>
                <?php if ($isReadOnlyOversight) { ?>
                    &middot; <span class="badge bg-info text-dark">View Only</span>
                <?php } ?>
            </p>
        </div>

        <ul class="nav nav-pills">
            <li class="nav-item">
                <a class="nav-link <?php echo $activeTab === 'proposals' ? 'active' : ''; ?>"
                href="?tab=proposals">
                    Proposals (<?php echo count($proposals); ?>)
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo $activeTab === 'assignments' ? 'active' : ''; ?>"
                href="?tab=assignments">
                    Assignments (<?php echo count($assignments); ?>)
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

    <?php if ($activeTab === 'proposals') { ?>
        <div class="alert alert-info">Proposals available: <?php echo count($proposals); ?></div>
    <?php } else { ?>
        <div class="alert alert-info">Assignments available: <?php echo count($assignments); ?></div>
    <?php } ?>
</div>


<?php
if (file_exists(__DIR__ . "/includes/footer.php")) {
    include __DIR__ . "/includes/footer.php";
} elseif (file_exists(__DIR__ . "/../includes/footer.php")) {
    include __DIR__ . "/../includes/footer.php";
}
?>