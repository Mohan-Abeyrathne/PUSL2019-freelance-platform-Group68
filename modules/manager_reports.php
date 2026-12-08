<?php
// echo "Manager Reports Page";
$basePath = "../";
include "../config/db.php";
include "../includes/header.php";

global $conn;
$error = "";

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] != "Manager" && $_SESSION["role"] != "Admin")) {
    $error = "Access denied. Please log in with a Manager or Admin account to view reports.";
}

// Summary counters
$totalProjects = 0;
$totalAssignments = 0;
$totalServices = 0;
$openDisputes = 0;
$grossPayments = 0.00;
$totalFees = 0.00;
$netPayouts = 0.00;

$minBudgetFilter = "";
if (isset($_GET["min_budget"]) && trim($_GET["min_budget"]) != "") {
    $minBudgetFilter = (float) $_GET["min_budget"];
}

$statusFilter = "All";
$allowedProjectStatuses = array("All", "Open", "In Progress", "Completed", "Cancelled");
if (isset($_GET["project_status"]) && in_array($_GET["project_status"], $allowedProjectStatuses, true)) {
    $statusFilter = $_GET["project_status"];
}

if ($error == "") {
    // get activity counts
    $r1 = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM projects");
    if ($r1) { $row1 = mysqli_fetch_assoc($r1); 
    $totalProjects = (int) $row1["cnt"]; 
    }

    $r2 = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM project_assignments");
    if ($r2) { $row2 = mysqli_fetch_assoc($r2); 
    $totalAssignments = (int) $row2["cnt"]; 
    }

    $r3 = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM ai_services WHERE is_active = 1");
    if ($r3) { $row3 = mysqli_fetch_assoc($r3); 
    $totalServices = (int) $row3["cnt"]; 
    }

    $r4 = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM disputes WHERE dispute_status != 'Resolved'");
    if ($r4) { $row4 = mysqli_fetch_assoc($r4); 
    $openDisputes = (int) $row4["cnt"]; 
    }
    // Financial summary using udf fn_CalculateNetPayout
    $paySumSql = "SELECT
                    COALESCE(SUM(amount), 0) AS gross_amt,
                    COALESCE(SUM(platform_fee), 0) AS fee_amt,
                    COALESCE(SUM(fn_CalculateNetPayout(amount, platform_fee)), 0) AS net_amt
                    FROM payments
                    WHERE payment_status = 'Completed'";
    $r5 = mysqli_query($conn, $paySumSql);
    if ($r5) {
        $row5 = mysqli_fetch_assoc($r5);
        $grossPayments = (float) $row5["gross_amt"];
        $totalFees = (float) $row5["fee_amt"];
        $netPayouts = (float) $row5["net_amt"];
    }

    }

?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-1">Manager Reports & Analytics</h1>
        <p class="text-muted mb-0">Platform Overview</p>
    </div>
</div>

<?php if ($error != "") { ?>
    <div class="alert alert-danger"><?php echo $error; ?></div>
<?php } else { ?>

    <!-- Activity Cards  -->
    <div class="row g-3 mb-4">
        <h3 class="h5 mb-1">Platform Activities</h3>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Total Projects</div>
                    <div class="h4 mb-0"><?php echo $totalProjects; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Active AI Services</div>
                    <div class="h4 mb-0"><?php echo $totalServices; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Project Assignments</div>
                    <div class="h4 mb-0"><?php echo $totalAssignments; ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Open / Pending Disputes</div>
                    <div class="h4 mb-0"><?php echo $openDisputes; ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Revenue & Payout summary cards -->
    <div class="row g-3 mb-4">
        <h3 class="h5 mb-1">Revenue & Payout Summary</h3>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Completed Gross Payments</div>
                    <div class="h4 mb-0">$<?php echo number_format($grossPayments, 2); ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Platform Fees Collected</div>
                    <div class="h4 mb-0">$<?php echo number_format($totalFees, 2); ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Net Freelancer Payouts</div>
                    <div class="h4 mb-0">$<?php echo number_format($netPayouts, 2); ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Projects & Budget Report (vw_ProjectDetails + sp_GetProjectsByMinBudget) -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h5 mb-0">Projects & Budget Report</h2>
                <form method="GET" action="manager_reports.php" class="d-flex gap-2">
                    <input type="number" step="0.01" name="min_budget" class="form-control form-control-sm"
                            value="<?php echo htmlspecialchars($minBudgetFilter); ?>"
                            placeholder="Min budget ($)...">
                    <!--Status filter dropdown -->
                    <select name="project_status" class="form-select form-select-sm" style="width: auto;">
                        <?php foreach ($allowedProjectStatuses as $stOpt) { ?>
                            <option value="<?php echo htmlspecialchars($stOpt); ?>" <?php if ($statusFilter == $stOpt) { echo "selected"; } ?>>
                                <?php echo ($stOpt == "All") ? "All Statuses" : htmlspecialchars($stOpt); ?>
                            </option>
                        <?php } ?>
                    </select>
                    <button type="submit" class="btn btn-sm btn-dark">Filter</button>
                    <?php if ($minBudgetFilter !== "" || $statusFilter != "All") { ?>
                        <a href="manager_reports.php" class="btn btn-sm btn-outline-secondary">Reset</a>
                    <?php } ?>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Project Title</th>
                            <th>Client</th>
                            <th>Budget ($)</th>
                            <th>Status</th>
                            <th>Deadline</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $projRows = array();

                        if ($minBudgetFilter !== "") {
                            // Call stored procedure sp_GetProjectsByMinBudget
                            $spRes = mysqli_query($conn, "CALL sp_GetProjectsByMinBudget($minBudgetFilter)");
                            if ($spRes) {
                                while ($r = mysqli_fetch_assoc($spRes)) {
                                    $projRows[] = $r;
                                }
                                mysqli_free_result($spRes);
                                while (mysqli_more_results($conn) && mysqli_next_result($conn)) {
                                    $extra = mysqli_use_result($conn);
                                    if ($extra) { mysqli_free_result($extra); }
                                }
                            }
                        } else {
                            // query vw_ProjectDetails for default values
                            $vwRes = mysqli_query($conn, "SELECT * FROM vw_ProjectDetails ORDER BY project_id DESC");
                            if ($vwRes) {
                                while ($r = mysqli_fetch_assoc($vwRes)) {
                                    $projRows[] = $r;
                                }
                            }
                        }

                        if (count($projRows) > 0 && $statusFilter != "All") {
                        $filteredProjRows = array();
                        foreach ($projRows as $r) {
                            $rowStatus = $r["project_status"] ?? "";
                            if ($rowStatus == $statusFilter) {
                                $filteredProjRows[] = $r;
                            }
                        }
                        $projRows = $filteredProjRows;
                    }

                        if (count($projRows) > 0) {
                            foreach ($projRows as $pRow) {
                                $pId       = $pRow["project_id"] ?? "-";
                                $pTitle    = $pRow["title"] ?? $pRow["project_title"] ?? "-";
                                // $pClient   = $pRow["client_name"] ?? "-";
                                $pBudget   = (float)($pRow["budget"] ?? 0);
                                $pStatus   = $pRow["project_status"] ?? "-";
                                $pDeadline = $pRow["deadline"] ?? "-";

                                $pClient = $pRow["client_name"] ?? "";
                                if ($pClient == "") {
                                    if (isset($pRow["client_id"]) && (int)$pRow["client_id"] > 0) {
                                        $cid = (int)$pRow["client_id"];
                                        $cRes = mysqli_query($conn, "SELECT u.full_name FROM users u WHERE u.user_id = $cid LIMIT 1");
                                        if ($cRes && mysqli_num_rows($cRes) == 1) {
                                            $cRow = mysqli_fetch_assoc($cRes);
                                            $pClient = $cRow["full_name"];
                                        }
                                    } elseif ((int)$pId > 0) {
                                        $pidInt = (int)$pId;
                                        $cRes = mysqli_query($conn, "SELECT u.full_name
                                                                    FROM projects p
                                                                    JOIN users u ON p.client_id = u.user_id
                                                                    WHERE p.project_id = $pidInt
                                                                    LIMIT 1");
                                        if ($cRes && mysqli_num_rows($cRes) == 1) {
                                            $cRow = mysqli_fetch_assoc($cRes);
                                            $pClient = $cRow["full_name"];
                                        }
                                    }
                                }
                                if ($pClient == "") {
                                    $pClient = "-";
                                }

                        $projBadge = "bg-secondary";
                        if ($pStatus == "Open") {
                            $projBadge = "bg-primary";
                        } elseif ($pStatus == "In Progress") {
                            $projBadge = "bg-warning text-dark";
                        } elseif ($pStatus == "Completed") {
                            $projBadge = "bg-success";
                        } elseif ($pStatus == "Cancelled" || $pStatus == "Disputed") {
                            $projBadge = "bg-danger";
                        }
                        ?>
                            <tr>
                                <td><?php echo $pId; ?></td>
                                <td><?php echo htmlspecialchars($pTitle); ?></td>
                                <td><?php echo htmlspecialchars($pClient); ?></td>
                                <td>$<?php echo number_format($pBudget, 2); ?></td>
                                <td><span class="badge <?php echo $projBadge; ?>"><?php echo htmlspecialchars($pStatus); ?></span></td> 
                                <td><?php echo htmlspecialchars($pDeadline); ?></td>
                            </tr>
                        <?php
                            }
                        } else {
                        ?>
                            <tr><td colspan="6" class="text-center text-muted">No projects found matching this criteria.</td></tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Freelancers & Clients Reports -->
    <!-- Freelancers -->
<div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <?php
                $freeRows = array();
                $freeSql = "SELECT u.user_id, u.full_name, f.hourly_rate, f.availability_status
                            FROM freelancers f
                            JOIN users u ON f.freelancer_id = u.user_id
                            ORDER BY u.user_id ASC";
                $freeRes = mysqli_query($conn, $freeSql);
                if ($freeRes && mysqli_num_rows($freeRes) > 0) {
                    while ($fRow = mysqli_fetch_assoc($freeRes)) {
                        $freeRows[] = $fRow;
                    }
                }
                ?>
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center"
                    role="button" data-bs-toggle="collapse" data-bs-target="#collapseFreelancersReport"
                    aria-expanded="false">
                    <h2 class="h5 mb-0">Freelancers & Ratings Report</h2>
                    <span class="badge bg-primary"><?php echo count($freeRows); ?> Freelancers</span>
                </div>
                <div id="collapseFreelancersReport" class="collapse">
                    <div class="card-body border-top">
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Freelancer</th>
                                        <th>Rate ($/hr)</th>
                                        <th>Availability</th>
                                        <th>Avg Rating</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    if (count($freeRows) > 0) {
                                        foreach ($freeRows as $fRow) {
                                            $uid = (int) $fRow["user_id"];
                                            $avail = (string) ($fRow["availability_status"] ?? "");
                                            $availBadge = "bg-secondary";
                                            if (strcasecmp($avail, "Available") == 0 || strcasecmp($avail, "Active") == 0) {
                                                $availBadge = "bg-success";
                                            } elseif (strcasecmp($avail, "Busy") == 0 || strcasecmp($avail, "Assigned") == 0) {
                                                $availBadge = "bg-warning text-dark";
                                            } elseif (strcasecmp($avail, "Unavailable") == 0 || strcasecmp($avail, "Offline") == 0) {
                                                $availBadge = "bg-danger";
                                            }

                                            $avgRatingText = "N/A";
                                            $rateRes = mysqli_query($conn, "SELECT fn_FreelancerAvgRating($uid) AS avg_r"); //using fn_FreelancerAvgRating
                                            if ($rateRes && mysqli_num_rows($rateRes) == 1) {
                                                $rObj = mysqli_fetch_assoc($rateRes);
                                                if ($rObj["avg_r"] !== NULL) {
                                                    $avgRatingText = number_format((float) $rObj["avg_r"], 1) . " / 5";
                                                }
                                            }
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($fRow["full_name"]); ?></td>
                                            <td>$<?php echo number_format((float) $fRow["hourly_rate"], 2); ?></td>
                                            <td><span class="badge <?php echo $availBadge; ?>"><?php echo htmlspecialchars($avail); ?></span></td>
                                            <td><?php echo $avgRatingText; ?></td>
                                        </tr>
                                    <?php
                                        }
                                    } else {
                                    ?>
                                        <tr><td colspan="4" class="text-center text-muted">No freelancers found.</td></tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Clients & Organizations -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <?php
                $cliRows = array();
                $cliSql = "SELECT u.full_name, c.client_type, c.organization_name, c.country,
                            COUNT(p.project_id) AS project_count
                            FROM clients c
                            JOIN users u ON c.client_id = u.user_id
                            LEFT JOIN projects p ON c.client_id = p.client_id
                            GROUP BY c.client_id, u.full_name, c.client_type, c.organization_name, c.country
                            ORDER BY project_count DESC, u.full_name ASC";
                $cliRes = mysqli_query($conn, $cliSql);
                if ($cliRes && mysqli_num_rows($cliRes) > 0) {
                    while ($cRow = mysqli_fetch_assoc($cliRes)) {
                        $cliRows[] = $cRow;
                    }
                }
                ?>
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center"
                    role="button" data-bs-toggle="collapse" data-bs-target="#collapseClientsReport"
                    aria-expanded="false">
                    <h2 class="h5 mb-0">Clients & Organizations Report</h2>
                    <span class="badge bg-info text-dark"><?php echo count($cliRows); ?> Clients</span>
                </div>
                <div id="collapseClientsReport" class="collapse">
                    <div class="card-body border-top">
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Client / Organization</th>
                                        <th>Type</th>
                                        <th>Country</th>
                                        <th>Projects</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    if (count($cliRows) > 0) {
                                        foreach ($cliRows as $cRow) {
                                            $displayClient = $cRow["full_name"];
                                            if ($cRow["organization_name"] != "") {
                                                $displayClient .= " (" . $cRow["organization_name"] . ")";
                                            }
                                            $cType = (string) ($cRow["client_type"] ?? "");
                                            $typeBadge = "bg-secondary";
                                            if (strcasecmp($cType, "Organization") == 0 || strcasecmp($cType, "Company") == 0) {
                                                $typeBadge = "bg-primary";
                                            } elseif (strcasecmp($cType, "Individual") == 0) {
                                                $typeBadge = "bg-light text-dark border";
                                            }
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($displayClient); ?></td>
                                            <td><span class="badge <?php echo $typeBadge; ?>"><?php echo htmlspecialchars($cType); ?></span></td>
                                            <td><?php echo htmlspecialchars((string) $cRow["country"]); ?></td>
                                            <td><?php echo (int) $cRow["project_count"]; ?></td>
                                        </tr>
                                    <?php
                                        }
                                    } else {
                                    ?>
                                        <tr><td colspan="4" class="text-center text-muted">No clients found.</td></tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!--AI Services & Payments -->
<div class="row g-4">
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <?php
                $srvRows = array();
                $srvSql = "SELECT s.service_title, u.full_name AS freelancer_name,
                                s.base_price, s.delivery_days
                        FROM ai_services s
                        JOIN freelancers f ON s.freelancer_id = f.freelancer_id
                        JOIN users u ON f.freelancer_id = u.user_id
                        WHERE s.is_active = 1
                        ORDER BY s.service_id DESC";
                $srvRes = mysqli_query($conn, $srvSql);
                if ($srvRes && mysqli_num_rows($srvRes) > 0) {
                    while ($sRow = mysqli_fetch_assoc($srvRes)) {
                        $srvRows[] = $sRow;
                    }
                }
                ?>
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center"
                    role="button" data-bs-toggle="collapse" data-bs-target="#collapseServicesReport"
                    aria-expanded="false">
                    <h2 class="h5 mb-0">AI Services Catalog Report</h2>
                    <span class="badge bg-success"><?php echo count($srvRows); ?> Services</span>
                </div>
                <div id="collapseServicesReport" class="collapse">
                    <div class="card-body border-top">
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Service</th>
                                        <th>Freelancer</th>
                                        <th>Price ($)</th>
                                        <th>Delivery</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    if (count($srvRows) > 0) {
                                        foreach ($srvRows as $sRow) {
                                            $days = (int) $sRow["delivery_days"];
                                            $delBadge = "bg-info text-dark";
                                            if ($days <= 3) {
                                                $delBadge = "bg-success";
                                            } elseif ($days > 14) {
                                                $delBadge = "bg-warning text-dark";
                                            }
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($sRow["service_title"]); ?></td>
                                            <td><?php echo htmlspecialchars($sRow["freelancer_name"]); ?></td>
                                            <td>$<?php echo number_format((float) $sRow["base_price"], 2); ?></td>
                                            <td><span class="badge <?php echo $delBadge; ?>"><?php echo $days; ?> days</span></td>
                                        </tr>
                                    <?php
                                        }
                                    } else {
                                    ?>
                                        <tr><td colspan="4" class="text-center text-muted">No active AI services found.</td></tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <?php
                $payRows = array();
                // Using fn_CalculateNetPayout
                $paySql = "SELECT payment_id, assignment_id, amount, platform_fee,
                                fn_CalculateNetPayout(amount, platform_fee) AS net_payout,
                                payment_status
                            FROM payments
                            ORDER BY payment_id DESC";
                $payRes = mysqli_query($conn, $paySql);
                if ($payRes && mysqli_num_rows($payRes) > 0) {
                    while ($payRow = mysqli_fetch_assoc($payRes)) {
                        $payRows[] = $payRow;
                    }
                }
                ?>
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center"
                    role="button" data-bs-toggle="collapse" data-bs-target="#collapsePaymentsReport"
                    aria-expanded="false">
                    <h2 class="h5 mb-0">Payments & Payouts Report</h2>
                    <span class="badge bg-dark"><?php echo count($payRows); ?> Payments</span>
                </div>
                <div id="collapsePaymentsReport" class="collapse">
                    <div class="card-body border-top">
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Pay #</th>
                                        <th>Assign #</th>
                                        <th>Amount</th>
                                        <th>Fee</th>
                                        <th>Net Payout</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    if (count($payRows) > 0) {
                                        foreach ($payRows as $payRow) {
                                            $pSt = (string) ($payRow["payment_status"] ?? "");
                                            $payBadge = "bg-secondary";
                                            if (strcasecmp($pSt, "Completed") == 0 || strcasecmp($pSt, "Paid") == 0) {
                                                $payBadge = "bg-success";
                                            } elseif (strcasecmp($pSt, "Pending") == 0 || strcasecmp($pSt, "Processing") == 0) {
                                                $payBadge = "bg-warning text-dark";
                                            } elseif (strcasecmp($pSt, "Failed") == 0 || strcasecmp($pSt, "Refunded") == 0 || strcasecmp($pSt, "Cancelled") == 0) {
                                                $payBadge = "bg-danger";
                                            }
                                    ?>
                                        <tr>
                                            <td><?php echo (int) $payRow["payment_id"]; ?></td>
                                            <td><?php echo (int) $payRow["assignment_id"]; ?></td>
                                            <td>$<?php echo number_format((float) $payRow["amount"], 2); ?></td>
                                            <td>$<?php echo number_format((float) $payRow["platform_fee"], 2); ?></td>
                                            <td>$<?php echo number_format((float) $payRow["net_payout"], 2); ?></td>
                                            <td><span class="badge <?php echo $payBadge; ?>"><?php echo htmlspecialchars($pSt); ?></span></td>
                                        </tr>
                                    <?php
                                        }
                                    } else {
                                    ?>
                                        <tr><td colspan="6" class="text-center text-muted">No payments found.</td></tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<!-- Reviews Report -->
    <div class="row g-4 mt-1">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <?php
                $revRows = array();
                $revSql = "SELECT
                                r.review_id,
                                r.assignment_id,
                                r.rating,
                                r.comment,
                                r.reviewed_at,
                                ur.full_name AS reviewer_name,
                                ur.role AS reviewer_role,
                                ue.full_name AS reviewee_name,
                                ue.role AS reviewee_role,
                                p.project_id,
                                p.title AS project_title
                            FROM reviews r
                            JOIN users ur ON r.reviewer_id = ur.user_id
                            JOIN users ue ON r.reviewee_id = ue.user_id
                            LEFT JOIN project_assignments pa ON r.assignment_id = pa.assignment_id
                            LEFT JOIN projects p ON pa.project_id = p.project_id
                            ORDER BY r.review_id DESC";
                $revRes = mysqli_query($conn, $revSql);
                if ($revRes && mysqli_num_rows($revRes) > 0) {
                    while ($rvRow = mysqli_fetch_assoc($revRes)) {
                        $revRows[] = $rvRow;
                    }
                }
                ?>
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center"
                    role="button" data-bs-toggle="collapse" data-bs-target="#collapseReviewsReport"
                    aria-expanded="false">
                    <h2 class="h5 mb-0">Reviews &amp; Ratings Report</h2>
                    <span class="badge bg-warning text-dark"><?php echo count($revRows); ?> Reviews</span>
                </div>
                <div id="collapseReviewsReport" class="collapse">
                    <div class="card-body border-top">
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Rev #</th>
                                        <th>Project / Assign #</th>
                                        <th>Given By (Reviewer)</th>
                                        <th>Reviewed (Reviewee)</th>
                                        <th>Rating</th>
                                        <th>Comment</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    if (count($revRows) > 0) {
                                        foreach ($revRows as $rvRow) {
                                            $stars = (int) ($rvRow["rating"] ?? 0);
                                            $rateBadge = "bg-secondary";
                                            if ($stars >= 4) {
                                                $rateBadge = "bg-success";
                                            } elseif ($stars == 3) {
                                                $rateBadge = "bg-warning text-dark";
                                            } elseif ($stars > 0 && $stars <= 2) {
                                                $rateBadge = "bg-danger";
                                            }

                                            $projLabel = !empty($rvRow["project_title"])
                                                ? htmlspecialchars((string) $rvRow["project_title"]) . " (#" . (int) $rvRow["assignment_id"] . ")"
                                                : "Assign #" . (int) $rvRow["assignment_id"];
                                            $givenBy = htmlspecialchars((string) ($rvRow["reviewer_name"] ?? "-"));
                                            if (!empty($rvRow["reviewer_role"])) {
                                                $givenBy .= " (" . htmlspecialchars((string) $rvRow["reviewer_role"]) . ")";
                                            }

                                            $reviewedWho = htmlspecialchars((string) ($rvRow["reviewee_name"] ?? "-"));
                                            if (!empty($rvRow["reviewee_role"])) {
                                                $reviewedWho .= " (" . htmlspecialchars((string) $rvRow["reviewee_role"]) . ")";
                                            }
                                    ?>
                                        <tr>
                                            <td><?php echo (int) $rvRow["review_id"]; ?></td>
                                            <td><?php echo $projLabel; ?></td>
                                            <td><?php echo $givenBy; ?></td>
                                            <td><?php echo $reviewedWho; ?></td>
                                            <td><span class="badge <?php echo $rateBadge; ?>"><?php echo $stars; ?> / 5</span></td>
                                            <td><?php echo htmlspecialchars((string) ($rvRow["comment"] ?? "")); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($rvRow["reviewed_at"] ?? "")); ?></td>
                                        </tr>
                                    <?php
                                        }
                                    } else {
                                    ?>
                                        <tr><td colspan="7" class="text-center text-muted">No reviews found.</td></tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php } ?>

<?php
include "../includes/footer.php";
?>
