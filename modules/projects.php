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

                            </div>

                        </div>
                    </div>
                </div>
            <?php } ?>
        </div>
    <?php } ?>

</div>

<?php
$footerPath = __DIR__ . '/../includes/footer.php';
if (file_exists($footerPath)) {
    include $footerPath;
}
?>