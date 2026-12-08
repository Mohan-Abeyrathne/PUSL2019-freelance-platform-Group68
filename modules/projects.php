<?php
session_start();

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header('Location: ../login.php');
    exit;
}

global $conn;

$basePath = "../";
include "../config/db.php";
include "../includes/header.php";

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header('Location: ../login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$userRole = (string) $_SESSION['role'];

$minBudgetRaw = isset($_GET['min_budget']) ? trim((string) $_GET['min_budget']) : '';
$statusFilter = isset($_GET['status']) ? trim((string) $_GET['status']) : '';
$searchQuery = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

$allowedStatuses = ['', 'Open', 'In Progress', 'Completed', 'Cancelled'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

$minBudget = (is_numeric($minBudgetRaw) && (float) $minBudgetRaw > 0)
    ? round((float) $minBudgetRaw, 2)
    : null;

$successMessage = '';
$errorMessage = '';

function fetchAllAndClear(mysqli $conn, ?mysqli_result $res): array {
    $rows = [];
    if ($res instanceof mysqli_result) {
        while ($row = mysqli_fetch_assoc($res)) {
            $rows[] = $row;
        }
        mysqli_free_result($res);
    }
    while (mysqli_more_results($conn)) {
        mysqli_next_result($conn);
        $extra = mysqli_store_result($conn);
        if ($extra instanceof mysqli_result) {
            mysqli_free_result($extra);
        }
    }
    return $rows;
}

// Handle POST actions for Client
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $userRole === 'Client') {
    $action = isset($_POST['action']) ? trim((string) $_POST['action']) : '';

    if ($action === 'create_project') {
        $title = isset($_POST['title']) ? trim((string) $_POST['title']) : '';
        $description = isset($_POST['description']) ? trim((string) $_POST['description']) : '';
        $budgetVal = isset($_POST['budget']) ? (float) $_POST['budget'] : 0.0;
        $deadline = isset($_POST['deadline']) ? trim((string) $_POST['deadline']) : '';

        if ($title === '' || $description === '' || $budgetVal <= 0 || $deadline === '') {
            $errorMessage = 'Please fill in title, description, a positive budget, and a valid deadline.';
        } else {
            $checkClient = mysqli_prepare($conn, "SELECT client_id FROM clients WHERE client_id = ? LIMIT 1");
            if ($checkClient) {
                mysqli_stmt_bind_param($checkClient, "i", $userId);
                mysqli_stmt_execute($checkClient);
                $clientRes = mysqli_stmt_get_result($checkClient);
                $hasClientRow = ($clientRes && mysqli_num_rows($clientRes) > 0);
                mysqli_stmt_close($checkClient);

                if (!$hasClientRow) {
                    $errorMessage = 'Your client profile is not set up yet. Complete your client profile before posting.';
                } else {
                    $insStmt = mysqli_prepare($conn, "
                        INSERT INTO projects (client_id, title, description, budget, deadline, project_status)
                        VALUES (?, ?, ?, ?, ?, 'Open')
                    ");
                    if ($insStmt) {
                        $roundedBudget = round($budgetVal, 2);
                        mysqli_stmt_bind_param($insStmt, "issds", $userId, $title, $description, $roundedBudget, $deadline);
                        if (mysqli_stmt_execute($insStmt)) {
                            $successMessage = 'Project posted successfully.';
                        } else {
                            $errorMessage = 'Failed to post project: ' . mysqli_stmt_error($insStmt);
                        }
                        mysqli_stmt_close($insStmt);
                    }
                }
            }
        }
    } elseif ($action === 'cancel_project') {
        $projectId = isset($_POST['project_id']) ? (int) $_POST['project_id'] : 0;
        if ($projectId > 0) {
            $updStmt = mysqli_prepare($conn, "
                UPDATE projects
                SET project_status = 'Cancelled'
                WHERE project_id = ? AND client_id = ? AND project_status = 'Open'
            ");
            if ($updStmt) {
                mysqli_stmt_bind_param($updStmt, "ii", $projectId, $userId);
                if (mysqli_stmt_execute($updStmt) && mysqli_stmt_affected_rows($updStmt) > 0) {
                    $successMessage = 'Project #' . $projectId . ' has been cancelled.';
                } else {
                    $errorMessage = 'Only your own Open projects can be cancelled.';
                }
                mysqli_stmt_close($updStmt);
            }
        }
    } elseif ($action === 'award_proposal') {
        $projectId = isset($_POST['project_id']) ? (int) $_POST['project_id'] : -1;
        $proposalId = isset($_POST['proposal_id']) ? (int) $_POST['proposal_id'] : -1;

        if ($projectId < 0 || $proposalId < 0) {
            $errorMessage = 'Invalid project or proposal selection.';
        } else {
            $verifyStmt = mysqli_prepare($conn, "
                SELECT
                    p.project_id,
                    p.client_id,
                    p.project_status,
                    pr.proposal_id,
                    pr.freelancer_id,
                    pr.bid_amount,
                    pr.proposal_status,
                    pa.assignment_id
                FROM projects p
                LEFT JOIN proposals pr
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

                if (!$row) {
                    $errorMessage = 'Project #' . $projectId . ' was not found.';
                } elseif ((int) $row['client_id'] !== $userId) {
                    $errorMessage = 'This project belongs to client #' . (int) $row['client_id'] . ', not your account (#' . $userId . ').';
                } elseif ($row['project_status'] !== 'Open') {
                    $errorMessage = 'Project status is currently "' . $row['project_status'] . '" (must be "Open").';
                } elseif (!empty($row['assignment_id'])) {
                    $errorMessage = 'This project already has assignment #' . (int) $row['assignment_id'] . '.';
                } elseif (empty($row['proposal_id'])) {
                    $errorMessage = 'Proposal #' . $proposalId . ' was not found on Project #' . $projectId . '.';
                } elseif ($row['proposal_status'] !== 'Pending') {
                    $errorMessage = 'Proposal status is "' . $row['proposal_status'] . '" (must be "Pending").';
                } else {
                    $freelancerId = (int) $row['freelancer_id'];
                    $agreedAmount = round((float) $row['bid_amount'], 2);
                    $assignedDate = date('Y-m-d');

                    // trg_AfterInsert_Assignment updates projects.project_status = 'In Progress' and proposals.proposal_status = 'Accepted'
                    $insAssign = mysqli_prepare($conn, "
                        INSERT INTO project_assignments
                            (project_id, freelancer_id, proposal_id, agreed_amount, assigned_date, assignment_status)
                        VALUES (?, ?, ?, ?, ?, 'Active')
                    ");
                    if ($insAssign) {
                        mysqli_stmt_bind_param($insAssign, "iiids", $projectId, $freelancerId, $proposalId, $agreedAmount, $assignedDate);
                        if (mysqli_stmt_execute($insAssign)) {
                            // Reject any other competing Pending proposals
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
                            $errorMessage = 'Failed to award proposal: ' . mysqli_stmt_error($insAssign);
                        }
                        mysqli_stmt_close($insAssign);
                    }
                }
            }
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $userRole === 'Freelancer') {
    $action = isset($_POST['action']) ? trim((string) $_POST['action']) : '';

    if ($action === 'submit_proposal') {
        $projectId = isset($_POST['project_id']) ? (int) $_POST['project_id'] : 0;
        $bidAmount = isset($_POST['bid_amount']) ? (float) $_POST['bid_amount'] : 0.0;
        $estimatedDays = isset($_POST['estimated_days']) ? (int) $_POST['estimated_days'] : 0;
        $coverLetter = isset($_POST['cover_letter']) ? trim((string) $_POST['cover_letter']) : '';

        if ($projectId <= 0 || $bidAmount <= 0 || $estimatedDays <= 0 || $coverLetter === '') {
            $errorMessage = 'Please provide a valid bid amount, estimated days, and cover letter.';
        } else {
            // 1. Confirm logged-in user has a freelancers profile row
            $checkFree = mysqli_prepare($conn, "SELECT freelancer_id FROM freelancers WHERE freelancer_id = ? LIMIT 1");
            $hasFreeRow = false;
            if ($checkFree) {
                mysqli_stmt_bind_param($checkFree, "i", $userId);
                mysqli_stmt_execute($checkFree);
                $freeRes = mysqli_stmt_get_result($checkFree);
                $hasFreeRow = ($freeRes && mysqli_num_rows($freeRes) > 0);
                mysqli_stmt_close($checkFree);
            }

            if (!$hasFreeRow) {
                $errorMessage = 'Your freelancer profile is not set up yet. Complete your freelancer profile before bidding.';
            } else {
                // 2. Confirm project exists and is still Open
                $projCheck = mysqli_prepare($conn, "SELECT project_status FROM projects WHERE project_id = ? LIMIT 1");
                $projStatus = null;
                if ($projCheck) {
                    mysqli_stmt_bind_param($projCheck, "i", $projectId);
                    mysqli_stmt_execute($projCheck);
                    $pRes = mysqli_stmt_get_result($projCheck);
                    $pRow = $pRes ? mysqli_fetch_assoc($pRes) : null;
                    $projStatus = $pRow['project_status'] ?? null;
                    mysqli_stmt_close($projCheck);
                }

                if ($projStatus !== 'Open') {
                    $errorMessage = 'Proposals can only be submitted on Open projects.';
                } else {
                    // 3. Check if THIS freelancer already bid on THIS project
                    $dupCheck = mysqli_prepare($conn, "
                        SELECT proposal_id FROM proposals
                        WHERE project_id = ? AND freelancer_id = ?
                        LIMIT 1
                    ");
                    $alreadyBid = false;
                    if ($dupCheck) {
                        mysqli_stmt_bind_param($dupCheck, "ii", $projectId, $userId);
                        mysqli_stmt_execute($dupCheck);
                        $dRes = mysqli_stmt_get_result($dupCheck);
                        $alreadyBid = ($dRes && mysqli_num_rows($dRes) > 0);
                        mysqli_stmt_close($dupCheck);
                    }

                    if ($alreadyBid) {
                        $errorMessage = 'You have already submitted a proposal for Project #' . $projectId . '.';
                    } else {
                        $propStmt = mysqli_prepare($conn, "
                            INSERT INTO proposals (project_id, freelancer_id, bid_amount, estimated_days, cover_letter, proposal_status)
                            VALUES (?, ?, ?, ?, ?, 'Pending')
                        ");
                        if ($propStmt) {
                            $roundedBid = round($bidAmount, 2);
                            mysqli_stmt_bind_param($propStmt, "iidis", $projectId, $userId, $roundedBid, $estimatedDays, $coverLetter);
                            if (mysqli_stmt_execute($propStmt)) {
                                $successMessage = 'Proposal submitted for Project #' . $projectId . '.';
                            } else {
                                $errorMessage = 'Could not submit proposal: ' . mysqli_stmt_error($propStmt);
                            }
                            mysqli_stmt_close($propStmt);
                        }
                    }
                }
            }
        }
    }
}

// get projects using views and stored procedure
$projects = [];
try {
    if ($minBudget !== null && $minBudget === 1500.00) {
        $sql = "
            SELECT
                hb.project_id,
                hb.title,
                COALESCE(pd.client_name, 'Client') AS client_name,
                hb.budget,
                hb.deadline,
                hb.project_status,
                p.client_id
            FROM vw_HighBudgetProjects hb
            LEFT JOIN vw_ProjectDetails pd ON hb.project_id = pd.project_id
            LEFT JOIN projects p ON hb.project_id = p.project_id
            ORDER BY hb.budget DESC, hb.deadline ASC
        ";
        $res = mysqli_query($conn, $sql);
        if (!$res) {
            throw new Exception(mysqli_error($conn));
        }
        $projects = fetchAllAndClear($conn, $res);
    } elseif ($minBudget !== null) {
        $stmt = mysqli_prepare($conn, "CALL sp_GetProjectsByMinBudget(?)");
        if (!$stmt) {
            throw new Exception(mysqli_error($conn));
        }
        mysqli_stmt_bind_param($stmt, "d", $minBudget);
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception(mysqli_stmt_error($stmt));
        }
        $res = mysqli_stmt_get_result($stmt);
        $rawRows = fetchAllAndClear($conn, $res);
        mysqli_stmt_close($stmt);

        $metaMap = [];
        $metaRes = mysqli_query($conn, "
            SELECT p.project_id, p.client_id, pd.client_name
            FROM projects p
            LEFT JOIN vw_ProjectDetails pd ON p.project_id = pd.project_id
        ");
        if ($metaRes) {
            while ($m = mysqli_fetch_assoc($metaRes)) {
                $metaMap[(int) $m['project_id']] = $m;
            }
            mysqli_free_result($metaRes);
        }

        foreach ($rawRows as $r) {
            $pid = (int) $r['project_id'];
            $r['client_id'] = isset($metaMap[$pid]['client_id']) ? (int) $metaMap[$pid]['client_id'] : null;
            $r['client_name'] = $metaMap[$pid]['client_name'] ?? 'Client';
            $projects[] = $r;
        }
    } else {
        $sql = "
            SELECT
                pd.project_id,
                pd.title,
                pd.client_name,
                pd.budget,
                pd.deadline,
                pd.project_status,
                p.client_id
            FROM vw_ProjectDetails pd
            LEFT JOIN projects p ON pd.project_id = p.project_id
            ORDER BY pd.project_id DESC
        ";
        $res = mysqli_query($conn, $sql);
        if (!$res) {
            throw new Exception(mysqli_error($conn));
        }
        $projects = fetchAllAndClear($conn, $res);
    }

    if ($statusFilter !== '' || $searchQuery !== '') {
        $needle = mb_strtolower($searchQuery);
        $projects = array_values(array_filter($projects, static function (array $item) use ($statusFilter, $searchQuery, $needle): bool {
            if ($statusFilter !== '' && (($item['project_status'] ?? '') !== $statusFilter)) {
                return false;
            }
            if ($searchQuery !== '') {
                $title = mb_strtolower((string) ($item['title'] ?? ''));
                $client = mb_strtolower((string) ($item['client_name'] ?? ''));
                if (mb_strpos($title, $needle) === false && mb_strpos($client, $needle) === false) {
                    return false;
                }
            }
            return true;
        }));
    }
} catch (Throwable $e) {
    $errorMessage = 'Could not load projects: ' . $e->getMessage();
}

$myProposalsByProject = [];
if ($userRole === 'Freelancer' && $errorMessage === '') {
    $pStmt = mysqli_prepare($conn, "
        SELECT project_id, proposal_status, bid_amount, estimated_days
        FROM proposals
        WHERE freelancer_id = ?
    ");
    if ($pStmt) {
        mysqli_stmt_bind_param($pStmt, "i", $userId);
        mysqli_stmt_execute($pStmt);
        $pRes = mysqli_stmt_get_result($pStmt);
        if ($pRes) {
            while ($pr = mysqli_fetch_assoc($pRes)) {
                $myProposalsByProject[(int) $pr['project_id']] = $pr;
            }
            mysqli_free_result($pRes);
        }
        mysqli_stmt_close($pStmt);
    }
}

$proposalsByProject = [];
if ($userRole === 'Client' && $errorMessage === '') {
    $cPropStmt = mysqli_prepare($conn, "
        SELECT
            pr.proposal_id,
            pr.project_id,
            pr.freelancer_id,
            pr.bid_amount,
            pr.estimated_days,
            pr.cover_letter,
            pr.proposal_status,
            u.full_name AS freelancer_name,
            f.headline,
            fn_FreelancerAvgRating(pr.freelancer_id) AS avg_rating,
            CASE WHEN pa.assignment_id IS NULL THEN 0 ELSE 1 END AS has_assignment,
            pa.assignment_id
        FROM proposals pr
        INNER JOIN projects p ON pr.project_id = p.project_id
        INNER JOIN freelancers f ON pr.freelancer_id = f.freelancer_id
        INNER JOIN users u ON f.freelancer_id = u.user_id
        LEFT JOIN project_assignments pa ON pa.project_id = p.project_id
        WHERE p.client_id = ?
        ORDER BY pr.submitted_at DESC, pr.proposal_id DESC
    ");
    if ($cPropStmt) {
        mysqli_stmt_bind_param($cPropStmt, "i", $userId);
        mysqli_stmt_execute($cPropStmt);
        $cPropRes = mysqli_stmt_get_result($cPropStmt);
        if ($cPropRes) {
            while ($row = mysqli_fetch_assoc($cPropRes)) {
                $proposalsByProject[(int) $row['project_id']][] = $row;
            }
            mysqli_free_result($cPropRes);
        }
        mysqli_stmt_close($cPropStmt);
    }
}
?>

<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h3 mb-1">AI Projects</h1>
            <p class="text-muted mb-0">
                Role: <strong><?php echo htmlspecialchars($userRole, ENT_QUOTES, 'UTF-8'); ?></strong>
                &middot; Showing <strong><?php echo count($projects); ?></strong> project(s)
            </p>
        </div>

        <?php if ($userRole === 'Client') { ?>
            <a href="#post-project-form" class="btn btn-primary">+ Post a Project</a>
        <?php } ?>
    </div>

    <?php if ($successMessage !== '') { ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php } ?>
    <?php if ($errorMessage !== '') { ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php } ?>

    <!-- Filter Bar -->
    <form method="GET" action="" class="card border-0 shadow-sm mb-4">
        <div class="card-body row g-3 align-items-end">
            <div class="col-md-4">
                <label for="q" class="form-label small text-muted">Search Title or Client</label>
                <input type="text" name="q" id="q" class="form-control"
                    value="<?php echo htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8'); ?>"
                    placeholder="RAG, OCR, FinTech...">
            </div>

            <div class="col-md-3">
                <label for="status" class="form-label small text-muted">Status</label>
                <select name="status" id="status" class="form-select">
                    <option value="">All Statuses</option>
                    <option value="Open" <?php echo $statusFilter === 'Open' ? 'selected' : ''; ?>>Open</option>
                    <option value="In Progress" <?php echo $statusFilter === 'In Progress' ? 'selected' : ''; ?>>In Progress</option>
                    <option value="Completed" <?php echo $statusFilter === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                    <option value="Cancelled" <?php echo $statusFilter === 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                </select>
            </div>

            <div class="col-md-3">
                <label for="min_budget" class="form-label small text-muted">Minimum Budget ($)</label>
                <input type="number" step="0.01" min="0" name="min_budget" id="min_budget"
                    class="form-control" value="<?php echo htmlspecialchars($minBudgetRaw, ENT_QUOTES, 'UTF-8'); ?>"
                    placeholder="e.g. 1500">
            </div>

            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">Filter</button>
                <a href="projects.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </div>
    </form>

    <!-- Project Cards -->
    <?php if (empty($projects) && $errorMessage === '') { ?>
        <div class="alert alert-info">No projects matched your current filter.</div>
    <?php } else { ?>
        <div class="row g-3 mb-5">
            <?php foreach ($projects as $proj) { ?>
                <?php
                $pid = (int) ($proj['project_id'] ?? 0);
                $ownerId = isset($proj['client_id']) ? (int) $proj['client_id'] : 0;
                $title = (string) ($proj['title'] ?? 'Untitled Project');
                $clientName = (string) ($proj['client_name'] ?? 'Client');
                $budget = number_format((float) ($proj['budget'] ?? 0), 2);
                $deadline = htmlspecialchars((string) ($proj['deadline'] ?? ''), ENT_QUOTES, 'UTF-8');
                $status = (string) ($proj['project_status'] ?? 'Open');
                ?>
                <div class="col-md-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <span class="badge bg-secondary"><?php echo htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="fw-bold text-success">$<?php echo $budget; ?></span>
                                </div>
                                <h2 class="h5 card-title mb-1"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h2>
                                <div class="text-muted small mb-3">
                                    Client: <strong><?php echo htmlspecialchars($clientName, ENT_QUOTES, 'UTF-8'); ?></strong>
                                    &middot; Deadline: <strong><?php echo $deadline; ?></strong>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                <span class="text-muted small">#<?php echo $pid; ?></span>

                                <?php if ($userRole === 'Client' && $ownerId === $userId && $status === 'Open') { ?>
                                    <form method="POST" action="" class="d-inline"
                                        onsubmit="return confirm('Cancel this Open project?');">
                                        <input type="hidden" name="action" value="cancel_project">
                                        <input type="hidden" name="project_id" value="<?php echo $pid; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Cancel Project</button>
                                    </form>
                                <?php } elseif ($userRole === 'Freelancer' && $status === 'Open') { ?>
                                    <?php if (isset($myProposalsByProject[$pid])) { ?>
                                        <span class="badge bg-info text-dark">
                                            Bid: <?php echo htmlspecialchars((string) $myProposalsByProject[$pid]['proposal_status'], ENT_QUOTES, 'UTF-8'); ?>
                                            ($<?php echo number_format((float) $myProposalsByProject[$pid]['bid_amount'], 2); ?>)
                                        </span>
                                    <?php } else { ?>
                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                                data-bs-toggle="collapse" data-bs-target="#proposal-form-<?php echo $pid; ?>">
                                            Submit Proposal
                                        </button>
                                    <?php } ?>
                                <?php } ?>
                            </div>

                            <?php if ($userRole === 'Freelancer' && $status === 'Open' && !isset($myProposalsByProject[$pid])) { ?>
                                <div class="collapse mt-3" id="proposal-form-<?php echo $pid; ?>">
                                    <form method="POST" action="" class="border-top pt-3">
                                        <input type="hidden" name="action" value="submit_proposal">
                                        <input type="hidden" name="project_id" value="<?php echo $pid; ?>">

                                        <div class="row g-2 mb-2">
                                            <div class="col-6">
                                                <label class="form-label small mb-1">Bid Amount ($)</label>
                                                <input type="number" step="0.01" min="1" name="bid_amount" class="form-control form-control-sm" required>
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label small mb-1">Est. Days</label>
                                                <input type="number" min="1" name="estimated_days" class="form-control form-control-sm" required>
                                            </div>
                                        </div>

                                        <div class="mb-2">
                                            <label class="form-label small mb-1">Cover Letter</label>
                                            <textarea name="cover_letter" rows="2" class="form-control form-control-sm" required
                                                    placeholder="Briefly explain your approach and relevant experience..."></textarea>
                                        </div>

                                        <button type="submit" class="btn btn-sm btn-primary">Send Proposal</button>
                                    </form>
                                </div>
                            <?php } ?>

                            <?php if ($userRole === 'Client' && $ownerId === $userId) { ?>
                                <?php $projProposals = $proposalsByProject[$pid] ?? []; ?>
                                <div class="mt-3 pt-3 border-top">
                                    <div class="small fw-semibold mb-2">
                                        Proposals (<?php echo count($projProposals); ?>)
                                    </div>

                                    <?php if (empty($projProposals)) { ?>
                                        <div class="text-muted small">No proposals received yet.</div>
                                    <?php } else { ?>
                                        <?php foreach ($projProposals as $prop) { ?>
                                            <?php
                                            $propId = (int) $prop['proposal_id'];
                                            $propStatus = (string) $prop['proposal_status'];
                                            $freeName = htmlspecialchars((string) $prop['freelancer_name'], ENT_QUOTES, 'UTF-8');
                                            $headline = htmlspecialchars((string) ($prop['headline'] ?? ''), ENT_QUOTES, 'UTF-8');
                                            $rating = number_format((float) ($prop['avg_rating'] ?? 0), 2);
                                            $bid = number_format((float) $prop['bid_amount'], 2);
                                            $days = (int) $prop['estimated_days'];
                                            $letter = htmlspecialchars((string) $prop['cover_letter'], ENT_QUOTES, 'UTF-8');
                                            ?>
                                            <div class="border rounded p-2 mb-2 bg-light">
                                                <div class="d-flex justify-content-between align-items-start gap-2">
                                                    <div>
                                                        <strong class="small"><?php echo $freeName; ?></strong>
                                                        <span class="text-muted small">(&#9733; <?php echo $rating; ?>)</span>
                                                        <span class="badge bg-secondary ms-1"><?php echo htmlspecialchars($propStatus, ENT_QUOTES, 'UTF-8'); ?></span>
                                                        <?php if ($headline !== '') { ?>
                                                            <div class="text-muted small"><?php echo $headline; ?></div>
                                                        <?php } ?>
                                                    </div>
                                                    <div class="small fw-semibold text-end">
                                                        $<?php echo $bid; ?><br>
                                                        <span class="text-muted fw-normal"><?php echo $days; ?>d</span>
                                                    </div>
                                                </div>
                                                <p class="small text-muted mb-2 mt-1"><?php echo $letter; ?></p>

                                                <?php if ($status === 'Open' && $propStatus === 'Pending') { ?>
                                                    <form method="POST" action="" class="d-inline"
                                                        onsubmit="return confirm('Award Project #<?php echo $pid; ?> to <?php echo $freeName; ?> for $<?php echo $bid; ?>?');">
                                                        <input type="hidden" name="action" value="award_proposal">
                                                        <input type="hidden" name="project_id" value="<?php echo $pid; ?>">
                                                        <input type="hidden" name="proposal_id" value="<?php echo $propId; ?>">
                                                        <button type="submit" class="btn btn-sm btn-success">Award Proposal</button>
                                                    </form>
                                                <?php } ?>
                                            </div>
                                        <?php } ?>
                                    <?php } ?>
                                </div>
                            <?php } ?>
                        </div>
                    </div>
                </div>
            <?php } ?>
        </div>
    <?php } ?>

    <!-- Client Create Project Form -->
    <?php if ($userRole === 'Client') { ?>
        <div id="post-project-form" class="card border-0 shadow-sm">
            <div class="card-body">
                <h2 class="h5 mb-3">Post a New AI Project</h2>
                <form method="POST" action="" class="row g-3">
                    <input type="hidden" name="action" value="create_project">

                    <div class="col-md-6">
                        <label for="title" class="form-label">Project Title</label>
                        <input type="text" name="title" id="title" class="form-control" required
                            placeholder="e.g. Demand Forecasting Pipeline">
                    </div>

                    <div class="col-md-3">
                        <label for="budget" class="form-label">Budget ($)</label>
                        <input type="number" step="0.01" min="1" name="budget" id="budget" class="form-control" required>
                    </div>

                    <div class="col-md-3">
                        <label for="deadline" class="form-label">Deadline</label>
                        <input type="date" name="deadline" id="deadline" class="form-control" required>
                    </div>

                    <div class="col-12">
                        <label for="description" class="form-label">Project Description</label>
                        <textarea name="description" id="description" rows="3" class="form-control" required
                                placeholder="Describe scope, data readiness, and expected deliverables..."></textarea>
                    </div>

                    <div class="col-12">
                        <button type="submit" class="btn btn-primary">Publish Project</button>
                    </div>
                </form>
            </div>
        </div>
    <?php } ?>
</div>

<?php
$footerPath = __DIR__ . '/../includes/footer.php';
if (file_exists($footerPath)) {
    include $footerPath;
}
?>