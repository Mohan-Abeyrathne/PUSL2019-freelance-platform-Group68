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
