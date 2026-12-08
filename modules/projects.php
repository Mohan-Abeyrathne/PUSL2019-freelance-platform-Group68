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

// Load projects using the project details view
$projects = [];
try {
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

    <!-- Project Cards -->
    <?php if (empty($projects) && $errorMessage === '') { ?>
        <div class="alert alert-info">No projects available.</div>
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