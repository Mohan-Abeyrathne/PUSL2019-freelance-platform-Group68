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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isReadOnlyOversight) {
    $action = isset($_POST['action']) ? trim((string) $_POST['action']) : '';

    if ($action === 'withdraw_proposal' && $userRole === 'Freelancer') {
        $proposalId = isset($_POST['proposal_id']) ? (int) $_POST['proposal_id'] : 0;
        if ($proposalId > 0) {
            $wStmt = mysqli_prepare($conn, "
                UPDATE proposals
                SET proposal_status = 'Withdrawn'
                WHERE proposal_id = ? AND freelancer_id = ? AND proposal_status = 'Pending'
            ");
            if ($wStmt) {
                mysqli_stmt_bind_param($wStmt, "ii", $proposalId, $userId);
                if (mysqli_stmt_execute($wStmt) && mysqli_stmt_affected_rows($wStmt) > 0) {
                    $successMessage = 'Proposal #' . $proposalId . ' has been withdrawn.';
                } else {
                    $errorMessage = 'Only your own Pending proposals can be withdrawn.';
                }
                mysqli_stmt_close($wStmt);
            }
        }
        $activeTab = 'proposals';
    } elseif ($action === 'award_proposal' && $userRole === 'Client') {
        $projectId = isset($_POST['project_id']) ? (int) $_POST['project_id'] : 0;
        $proposalId = isset($_POST['proposal_id']) ? (int) $_POST['proposal_id'] : 0;

        if ($projectId > 0 && $proposalId > 0) {
            $verifyStmt = mysqli_prepare($conn, "
                SELECT
                    p.project_id,
                    p.client_id,
                    p.project_status,
                    pr.freelancer_id,
                    pr.bid_amount,
                    pr.proposal_status,
                    pa.assignment_id
                FROM projects p
                INNER JOIN proposals pr
                    ON pr.proposal_id = ? AND pr.project_id = p.project_id
                LEFT JOIN project_assignments pa
                    ON pa.project_id = p.project_id
                WHERE p.project_id = ?
                LIMIT 1
            ");
            if ($verifyStmt) {
                mysqli_stmt_bind_param($verifyStmt, "ii", $proposalId, $projectId);
                mysqli_stmt_execute($verifyStmt);
                $vRes = mysqli_stmt_get_result($verifyStmt);
                $row = $vRes ? mysqli_fetch_assoc($vRes) : null;
                mysqli_stmt_close($verifyStmt);

                if (!$row || (int) $row['client_id'] !== $userId) {
                    $errorMessage = 'Invalid project or proposal ownership.';
                } elseif ($row['project_status'] !== 'Open') {
                    $errorMessage = 'Project is already ' . $row['project_status'] . '.';
                } elseif (!empty($row['assignment_id'])) {
                    $errorMessage = 'Project already has assignment #' . (int) $row['assignment_id'] . '.';
                } elseif ($row['proposal_status'] !== 'Pending') {
                    $errorMessage = 'Only Pending proposals can be awarded.';
                } else {
                    $freelancerId = (int) $row['freelancer_id'];
                    $agreedAmount = round((float) $row['bid_amount'], 2);
                    $assignedDate = date('Y-m-d');

                    // trg_AfterInsert_Assignment updates project and winning proposal status
                    $insAssign = mysqli_prepare($conn, "
                        INSERT INTO project_assignments
                            (project_id, freelancer_id, proposal_id, agreed_amount, assigned_date, assignment_status)
                        VALUES (?, ?, ?, ?, ?, 'Active')
                    ");
                    if ($insAssign) {
                        mysqli_stmt_bind_param($insAssign, "iiids", $projectId, $freelancerId, $proposalId, $agreedAmount, $assignedDate);
                        if (mysqli_stmt_execute($insAssign)) {
                            $rejStmt = mysqli_prepare($conn, "
                                UPDATE proposals
                                SET proposal_status = 'Rejected'
                                WHERE project_id = ? AND proposal_id <> ? AND proposal_status = 'Pending'
                            ");
                            if ($rejStmt) {
                                mysqli_stmt_bind_param($rejStmt, "ii", $projectId, $proposalId);
                                mysqli_stmt_execute($rejStmt);
                                mysqli_stmt_close($rejStmt);
                            }
                            $successMessage = 'Proposal #' . $proposalId . ' awarded! Project #' . $projectId . ' is now In Progress.';
                        } else {
                            $errorMessage = 'Could not award proposal: ' . mysqli_stmt_error($insAssign);
                        }
                        mysqli_stmt_close($insAssign);
                    }
                }
            }
        }
        $activeTab = 'proposals';
    }
}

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
        <?php if (empty($proposals)) { ?>
            <div class="alert alert-info">No proposals found for your account.</div>
        <?php } else { ?>
            <!-- Pending Proposals (Expanded by default) -->
            <div class="mb-4">
                <h2 class="h5 pb-2 mb-3 border-bottom">
                    Pending Proposals
                    <span class="badge bg-warning text-dark ms-1"><?php echo count($proposalBuckets['Pending']); ?></span>
                </h2>
                <?php if (empty($proposalBuckets['Pending'])) { ?>
                    <p class="text-muted small mb-0">No pending proposals right now.</p>
                <?php } else { ?>
                    <div class="row g-3">
                        <?php foreach ($proposalBuckets['Pending'] as $pr) { ?>
                            <?php
                            $propId = (int) $pr['proposal_id'];
                            $projId = (int) $pr['project_id'];
                            $propStatus = (string) $pr['proposal_status'];
                            $projStatus = (string) $pr['project_status'];
                            $hasAssignment = !empty($pr['assignment_id']);
                            $projTitle = htmlspecialchars((string) ($pr['project_title'] ?? ''), ENT_QUOTES, 'UTF-8');
                            $bid = number_format((float) $pr['bid_amount'], 2);
                            $days = (int) $pr['estimated_days'];
                            $letter = htmlspecialchars((string) $pr['cover_letter'], ENT_QUOTES, 'UTF-8');
                            $submittedAt = htmlspecialchars((string) ($pr['submitted_at'] ?? ''), ENT_QUOTES, 'UTF-8');
                            $partyLabel = ($userRole === 'Freelancer')
                                ? 'Client: <strong>' . htmlspecialchars((string) ($pr['client_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                                : (($userRole === 'Client')
                                    ? 'Freelancer: <strong>' . htmlspecialchars((string) ($pr['freelancer_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                                        . ' (&#9733; ' . number_format((float) ($pr['avg_rating'] ?? 0), 2) . ')'
                                    : 'Client: <strong>' . htmlspecialchars((string) ($pr['client_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                                        . ' &middot; Freelancer: <strong>' . htmlspecialchars((string) ($pr['freelancer_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                                        . ' (&#9733; ' . number_format((float) ($pr['avg_rating'] ?? 0), 2) . ')');
                            ?>
                            <div class="col-md-6">
                                <div class="card border-0 shadow-sm h-100 selectable-card" id="proposal-card-<?php echo $propId; ?>">
                                    <div class="card-body d-flex flex-column justify-content-between">
                                        <div>
                                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                                <div>
                                                    <span class="badge bg-warning text-dark"><?php echo htmlspecialchars($propStatus, ENT_QUOTES, 'UTF-8'); ?></span>
                                                    <span class="badge bg-light text-dark border ms-1"><?php echo $projTitle; ?> #<?php echo $projId; ?></span>
                                                </div>
                                                <div class="fw-bold text-success text-end">
                                                    $<?php echo $bid; ?>
                                                    <span class="text-muted fw-normal small">(&#8776; <?php echo $days; ?>d)</span>
                                                </div>
                                            </div>
                                            <div class="text-muted small mb-2">
                                                <?php echo $partyLabel; ?>
                                                <?php if ($submittedAt !== '') { ?>
                                                    &middot; <span><?php echo $submittedAt; ?></span>
                                                <?php } ?>
                                            </div>
                                            <p class="small text-secondary mb-3"><?php echo $letter; ?></p>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                            <span class="text-muted small">Proposal #<?php echo $propId; ?></span>
                                            <div class="d-flex align-items-center gap-2">
                                                <?php if ($userRole === 'Client' && $projStatus === 'Open' && !$hasAssignment) { ?>
                                                    <form method="POST" action="?tab=proposals" class="d-inline"
                                                        onsubmit="return confirm('Award Project #<?php echo $projId; ?> for $<?php echo $bid; ?>?');">
                                                        <input type="hidden" name="action" value="award_proposal">
                                                        <input type="hidden" name="project_id" value="<?php echo $projId; ?>">
                                                        <input type="hidden" name="proposal_id" value="<?php echo $propId; ?>">
                                                        <button type="submit" class="btn btn-sm btn-success">Award Proposal</button>
                                                    </form>
                                                <?php } elseif ($userRole === 'Freelancer' && $projStatus === 'Open') { ?>
                                                    <form method="POST" action="?tab=proposals" class="d-inline"
                                                        onsubmit="return confirm('Withdraw Proposal #<?php echo $propId; ?>?');">
                                                        <input type="hidden" name="action" value="withdraw_proposal">
                                                        <input type="hidden" name="proposal_id" value="<?php echo $propId; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-warning">Withdraw</button>
                                                    </form>
                                                <?php } ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>

            <!-- Expandable Sections: Accepted & Rejected Proposals -->
            <div class="accordion" id="proposalOutcomeAccordion">
                <?php foreach (['Accepted' => 'bg-success', 'Rejected' => 'bg-danger'] as $bucketName => $badgeClass) { ?>
                    <?php
                    $collapseId = 'collapseProposal' . $bucketName;
                    $headingId  = 'headingProposal' . $bucketName;
                    $bucketRows = $proposalBuckets[$bucketName];
                    ?>
                    <div class="accordion-item border-0 shadow-sm mb-3">
                        <h2 class="accordion-header" id="<?php echo $headingId; ?>">
                            <button class="accordion-button collapsed" type="button"
                                    data-bs-toggle="collapse" data-bs-target="#<?php echo $collapseId; ?>"
                                    aria-expanded="false" aria-controls="<?php echo $collapseId; ?>">
                                <?php echo htmlspecialchars($bucketName, ENT_QUOTES, 'UTF-8'); ?> Proposals
                                <span class="badge <?php echo $badgeClass; ?> ms-2"><?php echo count($bucketRows); ?></span>
                            </button>
                        </h2>
                        <div id="<?php echo $collapseId; ?>" class="accordion-collapse collapse"
                            aria-labelledby="<?php echo $headingId; ?>" data-bs-parent="#proposalOutcomeAccordion">
                            <div class="accordion-body">
                                <?php if (empty($bucketRows)) { ?>
                                    <p class="text-muted small mb-0">No <?php echo strtolower($bucketName); ?> proposals.</p>
                                <?php } else { ?>
                                    <div class="row g-3">
                                        <?php foreach ($bucketRows as $pr) { ?>
                                            <?php
                                            $propId = (int) $pr['proposal_id'];
                                            $projId = (int) $pr['project_id'];
                                            $propStatus = (string) $pr['proposal_status'];
                                            $projTitle = htmlspecialchars((string) ($pr['project_title'] ?? ''), ENT_QUOTES, 'UTF-8');
                                            $bid = number_format((float) $pr['bid_amount'], 2);
                                            $days = (int) $pr['estimated_days'];
                                            $letter = htmlspecialchars((string) $pr['cover_letter'], ENT_QUOTES, 'UTF-8');
                                            $targetEmail = '';
                                            if ($userRole === 'Freelancer' && !empty($pr['client_email'])) {
                                                $targetEmail = trim((string) $pr['client_email']);
                                            } elseif ($userRole === 'Client' && !empty($pr['freelancer_email'])) {
                                                $targetEmail = trim((string) $pr['freelancer_email']);
                                            }
                                            $isAccepted = ($propStatus === 'Accepted');
                                            $subjectText = rawurlencode('Project #' . $projId . ': ' . ($pr['project_title'] ?? ''));
                                            $partyLabel = ($userRole === 'Freelancer')
                                                ? 'Client: <strong>' . htmlspecialchars((string) ($pr['client_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                                                : (($userRole === 'Client')
                                                    ? 'Freelancer: <strong>' . htmlspecialchars((string) ($pr['freelancer_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                                                        . ' (&#9733; ' . number_format((float) ($pr['avg_rating'] ?? 0), 2) . ')'
                                                    : 'Client: <strong>' . htmlspecialchars((string) ($pr['client_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>'
                                                        . ' &middot; Freelancer: <strong>' . htmlspecialchars((string) ($pr['freelancer_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</strong>');
                                            ?>
                                            <div class="col-md-6">
                                                <div class="card border h-100">
                                                    <div class="card-body d-flex flex-column justify-content-between">
                                                        <div>
                                                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                                                <div>
                                                                    <span class="badge <?php echo $badgeClass; ?>"><?php echo htmlspecialchars($propStatus, ENT_QUOTES, 'UTF-8'); ?></span>
                                                                    <span class="badge bg-light text-dark border ms-1"><?php echo $projTitle; ?> #<?php echo $projId; ?></span>
                                                                </div>
                                                                <div class="fw-bold text-success text-end">
                                                                    $<?php echo $bid; ?>
                                                                    <span class="text-muted fw-normal small">(&#8776; <?php echo $days; ?>d)</span>
                                                                </div>
                                                            </div>
                                                            <div class="text-muted small mb-2"><?php echo $partyLabel; ?></div>
                                                            <p class="small text-secondary mb-3"><?php echo $letter; ?></p>
                                                        </div>
                                                        <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                                            <span class="text-muted small">Proposal #<?php echo $propId; ?></span>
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
                <?php } ?>
            </div>
        <?php } ?>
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