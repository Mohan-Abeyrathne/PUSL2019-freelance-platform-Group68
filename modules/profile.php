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
