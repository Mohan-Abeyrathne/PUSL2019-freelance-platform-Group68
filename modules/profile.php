<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

global $conn;
global $isLoggedIn;

$basePath = "../";
include "../config/db.php";
include "../includes/header.php";

$message = "";
$error = "";

// check logged in
if (!$isLoggedIn || empty($_SESSION["user_id"])) {
    ?>
    <div class="row justify-content-center">
        <div class="col-lg-6">
            <div class="card glass-card border-0 shadow-sm">
                <div class="card-body p-4 text-center">
                    <h2 class="h5 fw-bold mb-2">Login Required</h2>
                    <p class="text-muted mb-3">Please sign in to view and update your profile details.</p>
                    <a href="<?php echo htmlspecialchars($basePath, ENT_QUOTES, "UTF-8"); ?>login.php" class="btn btn-primary btn-sm">Go to Login</a>
                </div>
            </div>
        </div>
    </div>
    <?php
    include "../includes/footer.php";
    exit;
}

$userId = (int) $_SESSION["user_id"];

// get current user details
$user = null;
$stmt = mysqli_prepare($conn, "SELECT user_id, full_name, email, password_hash, phone, role, account_status, created_at FROM users WHERE user_id = ? LIMIT 1");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($result) {
        $user = mysqli_fetch_assoc($result);
    }
    mysqli_stmt_close($stmt);
}

if (!$user) {
    ?>
    <div class="alert alert-danger">User account could not be found.</div>
    <?php
    include "../includes/footer.php";
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = trim((string) ($_POST["action"] ?? ""));

    if ($action === "update_profile") {
        $message = "";
        $error = "";

        $fullName = trim((string) ($_POST["full_name"] ?? ""));
        $email = trim((string) ($_POST["email"] ?? ""));
        $phone = trim((string) ($_POST["phone"] ?? ""));

        if ($fullName === "" || strlen($fullName) > 100) {
            $error = "Full name is required and must be 100 characters or fewer.";
        } elseif ($email === "" || strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address (up to 120 characters).";
        } elseif (strlen($phone) > 25) {
            $error = "Phone number must be 25 characters or fewer.";
        } else {
            // Check if email already exists
            $emailTaken = false;
            $checkStmt = mysqli_prepare($conn, "SELECT user_id FROM users WHERE email = ? AND user_id != ? LIMIT 1");
            if ($checkStmt) {
                mysqli_stmt_bind_param($checkStmt, "si", $email, $userId);
                mysqli_stmt_execute($checkStmt);
                $checkRes = mysqli_stmt_get_result($checkStmt);
                if ($checkRes && mysqli_num_rows($checkRes) > 0) {
                    $emailTaken = true;
                }
                mysqli_stmt_close($checkStmt);
            }

            if ($emailTaken) {
                $error = "That email address is already used by another account.";
            } else {
                $phoneParam = ($phone === "") ? null : $phone;
                $updStmt = mysqli_prepare($conn, "UPDATE users SET full_name = ?, email = ?, phone = ? WHERE user_id = ?");
                if ($updStmt) {
                    mysqli_stmt_bind_param($updStmt, "sssi", $fullName, $email, $phoneParam, $userId);
                    if (mysqli_stmt_execute($updStmt)) {
                        $_SESSION["full_name"] = $fullName;
                        $_SESSION["name"] = $fullName;
                        $_SESSION["email"] = $email;
                        $message = "Profile details updated successfully.";
                    } else {
                        $error = "Could not update profile details.";
                    }
                    mysqli_stmt_close($updStmt);
                } else {
                    $error = "Failed to prepare profile update query.";
                }
            }
        }
    } elseif ($action === "change_password") {
        $message = "";
        $error = "";

        $currentPassword = (string) ($_POST["current_password"] ?? "");
        $newPassword = (string) ($_POST["new_password"] ?? "");
        $confirmPassword = (string) ($_POST["confirm_password"] ?? "");
        $storedHash = (string) ($user["password_hash"] ?? "");

        if ($currentPassword === "" || $newPassword === "" || $confirmPassword === "") {
            $error = "Please fill in current password, new password, and confirm password.";
        } elseif ($storedHash === "" || !password_verify($currentPassword, $storedHash)) {
            $error = "Current password is incorrect.";
        } elseif (strlen($newPassword) < 6) {
            $error = "New password must be at least 6 characters long.";
        } elseif ($newPassword !== $confirmPassword) {
            $error = "New password and confirm password do not match.";
        } else {
            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $pwStmt = mysqli_prepare($conn, "UPDATE users SET password_hash = ? WHERE user_id = ?");
            if ($pwStmt) {
                mysqli_stmt_bind_param($pwStmt, "si", $newHash, $userId);
                if (mysqli_stmt_execute($pwStmt) && mysqli_stmt_affected_rows($pwStmt) > 0) {
                    $message = "Password updated successfully.";
                } else {
                    $error = "Could not update password.";
                }
                mysqli_stmt_close($pwStmt);
            } else {
                $error = "Failed to prepare password update query.";
            }
        }
    }

    // latest user row after attempt
    $reloadStmt = mysqli_prepare($conn, "SELECT user_id, full_name, email, password_hash, phone, role, account_status, created_at FROM users WHERE user_id = ? LIMIT 1");
    if ($reloadStmt) {
        mysqli_stmt_bind_param($reloadStmt, "i", $userId);
        mysqli_stmt_execute($reloadStmt);
        $reloadRes = mysqli_stmt_get_result($reloadStmt);
        if ($reloadRes && ($refreshed = mysqli_fetch_assoc($reloadRes))) {
            $user = $refreshed;
        }
        mysqli_stmt_close($reloadStmt);
    }
}

$displayName = (string) ($user["full_name"] ?? "");
$displayEmail = (string) ($user["email"] ?? "");
$displayPhone = (string) ($user["phone"] ?? "");
$displayRole = (string) ($user["role"] ?? "");
$displayStatus = (string) ($user["account_status"] ?? "");
$displayCreatedAt = (string) ($user["created_at"] ?? "");

$statusBadgeClass = "bg-secondary";
if ($displayStatus === "Active") {
    $statusBadgeClass = "bg-success";
} elseif ($displayStatus === "Suspended") {
    $statusBadgeClass = "bg-danger";
} elseif ($displayStatus === "Inactive") {
    $statusBadgeClass = "bg-warning text-dark";
}
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">My Profile</h1>
        <p class="text-muted mb-0">View and update your personal account details and password.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($displayRole === "Freelancer") { ?>
            <a href="<?php echo htmlspecialchars($basePath, ENT_QUOTES, "UTF-8"); ?>modules/freelancer_profile.php" class="btn btn-outline-primary btn-sm">
                Freelancer Workspace
            </a>
        <?php } ?>
        <a href="<?php echo htmlspecialchars($basePath, ENT_QUOTES, "UTF-8"); ?>index.php" class="btn btn-outline-secondary btn-sm">
            Back to Overview
        </a>
    </div>
</div>

<?php if ($message !== "") { ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php } ?>

<?php if ($error !== "") { ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?php echo htmlspecialchars($error, ENT_QUOTES, "UTF-8"); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php } ?>

<!-- Account Overview Card -->
<div class="card glass-card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <div class="row align-items-center g-3">
            <div class="col-md-7">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h2 class="h4 fw-bold mb-0"><?php echo htmlspecialchars($displayName, ENT_QUOTES, "UTF-8"); ?></h2>
                    
                    <span class="badge <?php echo htmlspecialchars($statusBadgeClass, ENT_QUOTES, "UTF-8"); ?>">
                        <?php echo htmlspecialchars($displayStatus, ENT_QUOTES, "UTF-8"); ?>
                    </span>
                </div>
                <div class="text-muted small"><?php echo htmlspecialchars($displayEmail, ENT_QUOTES, "UTF-8"); ?></div>
            </div>
            <div class="col-md-5 text-md-end small text-muted">
                <span class="badge bg-primary"><?php echo htmlspecialchars($displayRole, ENT_QUOTES, "UTF-8"); ?></span>
                <div>Phone: <strong class="text-dark"><?php echo $displayPhone !== "" ? htmlspecialchars($displayPhone, ENT_QUOTES, "UTF-8") : "Not set"; ?></strong></div>
            </div>
        </div>
    </div>
</div>

<?php
// Role summary cards (Freelancer & Client only)
$freelancerStats = array(
    "completed_projects" => 0,
    "accepted_proposals" => 0,
    "total_earnings" => 0.00
);

$clientStats = array(
    "posted_projects" => 0,
    "active_projects" => 0,
    "total_spent" => 0.00
);

if ($displayRole === "Freelancer") {
    //Accepted proposals count
    $accStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM proposals WHERE freelancer_id = ? AND proposal_status = 'Accepted'");
    if ($accStmt) {
        mysqli_stmt_bind_param($accStmt, "i", $userId);
        mysqli_stmt_execute($accStmt);
        $accRes = mysqli_stmt_get_result($accStmt);
        if ($accRes && ($row = mysqli_fetch_assoc($accRes))) {
            $freelancerStats["accepted_proposals"] = (int) ($row["cnt"] ?? 0);
        }
        mysqli_stmt_close($accStmt);
    }

    //Completed assignments/projects count-freelancer
    $compStmt = mysqli_prepare($conn, "
        SELECT COUNT(*) AS cnt
        FROM project_assignments
        WHERE freelancer_id = ? AND assignment_status = 'Completed'
    ");
    if ($compStmt) {
        mysqli_stmt_bind_param($compStmt, "i", $userId);
        mysqli_stmt_execute($compStmt);
        $compRes = mysqli_stmt_get_result($compStmt);
        if ($compRes && ($row = mysqli_fetch_assoc($compRes))) {
            $freelancerStats["completed_projects"] = (int) ($row["cnt"] ?? 0);
        }
        mysqli_stmt_close($compStmt);
    }

    //Total net earnings via UDF fn_CalculateNetPayout
    $earnStmt = mysqli_prepare($conn, "
        SELECT COALESCE(SUM(fn_CalculateNetPayout(pay.amount, pay.platform_fee)), 0) AS total_net
        FROM payments pay
        INNER JOIN project_assignments pa ON pay.assignment_id = pa.assignment_id
        WHERE pa.freelancer_id = ? AND pay.payment_status = 'Completed'
    ");
    if ($earnStmt) {
        mysqli_stmt_bind_param($earnStmt, "i", $userId);
        mysqli_stmt_execute($earnStmt);
        $earnRes = mysqli_stmt_get_result($earnStmt);
        if ($earnRes && ($row = mysqli_fetch_assoc($earnRes))) {
            $freelancerStats["total_earnings"] = (float) ($row["total_net"] ?? 0);
        }
        mysqli_stmt_close($earnStmt);
    }
} elseif ($displayRole === "Client") {
    // Total posted projects and active projects
    $projStmt = mysqli_prepare($conn, "
        SELECT
            COUNT(*) AS total_posted,
            COALESCE(SUM(CASE WHEN project_status IN ('Open', 'In Progress') THEN 1 ELSE 0 END), 0) AS total_active
        FROM projects
        WHERE client_id = ?
    ");
    if ($projStmt) {
        mysqli_stmt_bind_param($projStmt, "i", $userId);
        mysqli_stmt_execute($projStmt);
        $projRes = mysqli_stmt_get_result($projStmt);
        if ($projRes && ($row = mysqli_fetch_assoc($projRes))) {
            $clientStats["posted_projects"] = (int) ($row["total_posted"] ?? 0);
            $clientStats["active_projects"] = (int) ($row["total_active"] ?? 0);
        }
        mysqli_stmt_close($projStmt);
    }

    // Total spent- client
    $spentStmt = mysqli_prepare($conn, "
        SELECT COALESCE(SUM(pay.amount), 0) AS total_spent
        FROM payments pay
        INNER JOIN project_assignments pa ON pay.assignment_id = pa.assignment_id
        INNER JOIN projects p ON pa.project_id = p.project_id
        WHERE p.client_id = ? AND pay.payment_status = 'Completed'
    ");
    if ($spentStmt) {
        mysqli_stmt_bind_param($spentStmt, "i", $userId);
        mysqli_stmt_execute($spentStmt);
        $spentRes = mysqli_stmt_get_result($spentStmt);
        if ($spentRes && ($row = mysqli_fetch_assoc($spentRes))) {
            $clientStats["total_spent"] = (float) ($row["total_spent"] ?? 0);
        }
        mysqli_stmt_close($spentStmt);
    }
}
?>

<?php if ($displayRole === "Freelancer") { ?>
    <!-- Freelancer Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card glass-card border-0 shadow-sm h-100">
                <div class="card-body p-3">
                    <div class="text-muted small mb-1">Completed Projects</div>
                    <div class="h4 fw-bold mb-0"><?php echo (int) $freelancerStats["completed_projects"]; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card glass-card border-0 shadow-sm h-100">
                <div class="card-body p-3">
                    <div class="text-muted small mb-1">Accepted Proposals</div>
                    <div class="h4 fw-bold mb-0"><?php echo (int) $freelancerStats["accepted_proposals"]; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card glass-card border-0 shadow-sm h-100">
                <div class="card-body p-3">
                    <div class="text-muted small mb-1">Total Earnings (Net)</div>
                    <div class="h4 fw-bold mb-0">$<?php echo number_format((float) $freelancerStats["total_earnings"], 2); ?></div>
                </div>
            </div>
        </div>
    </div>
<?php } elseif ($displayRole === "Client") { ?>
    <!-- Client Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card glass-card border-0 shadow-sm h-100">
                <div class="card-body p-3">
                    <div class="text-muted small mb-1">Posted Projects</div>
                    <div class="h4 fw-bold mb-0"><?php echo (int) $clientStats["posted_projects"]; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card glass-card border-0 shadow-sm h-100">
                <div class="card-body p-3">
                    <div class="text-muted small mb-1">Active Projects</div>
                    <div class="h4 fw-bold mb-0"><?php echo (int) $clientStats["active_projects"]; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card glass-card border-0 shadow-sm h-100">
                <div class="card-body p-3">
                    <div class="text-muted small mb-1">Total Spent</div>
                    <div class="h4 fw-bold mb-0">$<?php echo number_format((float) $clientStats["total_spent"], 2); ?></div>
                </div>
            </div>
        </div>
    </div>
<?php } ?>

<div class="row g-4">
    <!-- Personal Details -->
    <div class="col-lg-6">
        <div class="card glass-card border-0 shadow-sm h-100">
            <div class="card-header bg-transparent border-bottom py-3">
                <h2 class="h6 fw-bold mb-0">Personal Details</h2>
            </div>
            <div class="card-body p-4">
                <form method="post" action="">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="mb-3">
                        <label for="full_name" class="form-label small fw-semibold">Full Name</label>
                        <input
                            type="text"
                            class="form-control"
                            id="full_name"
                            name="full_name"
                            maxlength="100"
                            value="<?php echo htmlspecialchars($displayName, ENT_QUOTES, "UTF-8"); ?>"
                            required
                        >
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label small fw-semibold">Email Address</label>
                        <input
                            type="email"
                            class="form-control"
                            id="email"
                            name="email"
                            maxlength="120"
                            value="<?php echo htmlspecialchars($displayEmail, ENT_QUOTES, "UTF-8"); ?>"
                            required
                        >
                    </div>
                    <div class="mb-3">
                        <label for="phone" class="form-label small fw-semibold">Phone Number</label>
                        <input
                            type="text"
                            class="form-control"
                            id="phone"
                            name="phone"
                            maxlength="25"
                            value="<?php echo htmlspecialchars($displayPhone, ENT_QUOTES, "UTF-8"); ?>"
                            placeholder="Optional"
                        >
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">Save Profile</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Change Password -->
    <div class="col-lg-6">
        <div class="card glass-card border-0 shadow-sm h-100">
            <div class="card-header bg-transparent border-bottom py-3">
                <h2 class="h6 fw-bold mb-0">Change Password</h2>
            </div>
            <div class="card-body p-4">
                <form method="post" action="">
                    <input type="hidden" name="action" value="change_password">

                    <div class="mb-3">
                        <label for="current_password" class="form-label small fw-semibold">Current Password</label>
                        <input
                            type="password"
                            class="form-control"
                            id="current_password"
                            name="current_password"
                            required
                        >
                    </div>

                    <div class="mb-3">
                        <label for="new_password" class="form-label small fw-semibold">New Password</label>
                        <input
                            type="password"
                            class="form-control"
                            id="new_password"
                            name="new_password"
                            minlength="6"
                            required
                        >
                    </div>

                    <div class="mb-3">
                        <label for="confirm_password" class="form-label small fw-semibold">Confirm New Password</label>
                        <input
                            type="password"
                            class="form-control"
                            id="confirm_password"
                            name="confirm_password"
                            minlength="6"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">Update Password</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include "../includes/footer.php"; ?>


