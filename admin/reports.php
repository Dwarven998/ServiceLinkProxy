<?php
require_once '../config/session.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is admin or superadmin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_role'], ['admin', 'superadmin'], true)) {
    header('Location: ../login.php');
    exit;
}

// Get filters
$search = trim($_GET['search'] ?? '');

$department_filter = $_GET['department'] ?? '';
$status_filter = $_GET['status'] ?? '';
$priority_filter = $_GET['priority'] ?? '';

// Default date range
$date_from = '2000-01-01';
$date_to   = date('Y-m-d');

// Detect if search contains a date/month/year
if (!empty($search)) {

    // Try to convert natural language date
    $parsed_date = strtotime($search);

    // Case 1: Exact Date (YYYY-MM-DD or other valid full date)
    if (
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $search) ||
        preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $search) ||
        preg_match('/^\d{1,2}\s+[A-Za-z]+\s+\d{4}$/', $search)
    ) {

        if ($parsed_date !== false) {
            $date_from = date('Y-m-d', $parsed_date);
            $date_to   = date('Y-m-d', $parsed_date);
        }
    }

    // Case 2: Month (YYYY-MM)
    elseif (preg_match('/^\d{4}-\d{2}$/', $search)) {
        $date_from = $search . '-01';
        $date_to   = date('Y-m-t', strtotime($date_from));
    }

    // Case 3: Year only (YYYY)
    elseif (preg_match('/^\d{4}$/', $search)) {
        $date_from = $search . '-01-01';
        $date_to   = $search . '-12-31';
    }

    // Case 4: Month name + year (Feb 2026, February 2026)
    elseif (preg_match('/^[A-Za-z]+\s+\d{4}$/', $search)) {
        $parsed_date = strtotime("1 " . $search);
        if ($parsed_date !== false) {
            $date_from = date('Y-m-01', $parsed_date);
            $date_to   = date('Y-m-t', $parsed_date);
        }
    }

    // Case 5: Any valid date format PHP understands
    elseif ($parsed_date !== false) {
        $date_from = date('Y-m-d', $parsed_date);
        $date_to   = date('Y-m-d', $parsed_date);
    }
}

// Build query conditions
$where_conditions = ["DATE(t.created_at) BETWEEN ? AND ?"];
$params = [$date_from, $date_to];

// Department filter
if ($department_filter) {
    $where_conditions[] = "t.department_id = ?";
    $params[] = $department_filter;
}

// Status filter
if ($status_filter) {
    $where_conditions[] = "t.status = ?";
    $params[] = $status_filter;
}

// Priority filter
if ($priority_filter) {
    $where_conditions[] = "t.priority = ?";
    $params[] = $priority_filter;
}

// If search is NOT a date-only search, also apply keyword matching
if (!empty($search)) {

    // If it does NOT look like pure date/year/month
    if (
        !preg_match('/^\d{4}(-\d{2}(-\d{2})?)?$/', $search) &&
        !preg_match('/^[A-Za-z]+\s+\d{4}$/', $search)
    ) {

        $where_conditions[] = "(t.title LIKE ? 
            OR t.description LIKE ? 
            OR t.ticket_number LIKE ? 
            OR CONCAT(u.first_name, ' ', u.last_name) LIKE ?)";

        $search_param = "%$search%";
        $params = array_merge($params, [
            $search_param,
            $search_param,
            $search_param,
            $search_param
        ]);
    }
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Get report data
try {
    // Overall statistics (FIXED: Added t. prefix to avoid ambiguous created_at column)
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(t.id) as total_tickets,
            SUM(CASE WHEN t.status = 'new' THEN 1 ELSE 0 END) as new_tickets,
            SUM(CASE WHEN t.status IN ('new', 'pending') THEN 1 ELSE 0 END) as open_tickets,
            SUM(CASE WHEN t.status = 'pending' THEN 1 ELSE 0 END) as pending_tickets,
            SUM(CASE WHEN t.status = 'assigned' THEN 1 ELSE 0 END) as assigned_tickets,
            SUM(CASE WHEN t.status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_tickets,
            SUM(CASE WHEN t.status = 'on_hold' THEN 1 ELSE 0 END) as on_hold_tickets,
            SUM(CASE WHEN t.status = 'resolved' THEN 1 ELSE 0 END) as resolved_tickets,
            SUM(CASE WHEN t.status = 'closed' THEN 1 ELSE 0 END) as closed_tickets,
            SUM(CASE WHEN t.status = 'reopen' THEN 1 ELSE 0 END) as reopen_tickets,
            SUM(CASE WHEN t.priority = 'emergency' THEN 1 ELSE 0 END) as emergency_tickets,
            SUM(CASE WHEN t.priority = 'high' THEN 1 ELSE 0 END) as high_priority_tickets,
            AVG(CASE WHEN t.resolved_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, t.created_at, t.resolved_at) END) as avg_resolution_time
        FROM tickets t
        LEFT JOIN users u ON t.requester_id = u.id
        $where_clause
    ");
    $stmt->execute($params);
    $overview = $stmt->fetch();

    // Department performance (FIXED: Moved ticket conditions to the ON clause so 0-ticket departments don't vanish)
    $dept_params = [$date_from, $date_to];
    $ticket_join_conditions = ["DATE(t.created_at) BETWEEN ? AND ?"];

    if (!empty($search) && isset($search_param)) {
        $ticket_join_conditions[] = "(t.title LIKE ? OR t.description LIKE ? OR t.ticket_number LIKE ?)";
        $dept_params = array_merge($dept_params, [$search_param, $search_param, $search_param]);
    }

    $ticket_join_sql = implode(" AND ", $ticket_join_conditions);

    $stmt = $pdo->prepare("
        SELECT d.name as department_name, 
               COUNT(t.id) as ticket_count,
               SUM(CASE WHEN t.status = 'resolved' THEN 1 ELSE 0 END) as resolved_count,
               SUM(CASE WHEN t.status IN ('new','pending','assigned','in_progress','on_hold','reopen') THEN 1 ELSE 0 END) as open_count,
               AVG(CASE WHEN t.resolved_at IS NOT NULL 
                   THEN TIMESTAMPDIFF(HOUR, t.created_at, t.resolved_at) 
               END) as avg_resolution_time
        FROM departments d
        LEFT JOIN tickets t ON d.id = t.department_id AND $ticket_join_sql
        WHERE d.is_active = 1
        GROUP BY d.id, d.name
        ORDER BY ticket_count DESC
    ");
    $stmt->execute($dept_params);
    $by_department = $stmt->fetchAll();

    // Recent tickets (include category)
    $stmt = $pdo->prepare("
        SELECT t.*, 
               CONCAT(u.first_name, ' ', u.last_name) as requester_name,
               d.name as department_name,
               sc.name as category_name,
               CONCAT(a.first_name, ' ', a.last_name) as assigned_name
        FROM tickets t
        LEFT JOIN users u ON t.requester_id = u.id
        LEFT JOIN departments d ON t.department_id = d.id
        LEFT JOIN service_categories sc ON t.category_id = sc.id
        LEFT JOIN users a ON t.assigned_to = a.id
        $where_clause
        ORDER BY t.created_at DESC
        LIMIT 20
    ");
    $stmt->execute($params);
    $recent_tickets = $stmt->fetchAll();
} catch (PDOException $e) {
    // Capture the error so we can show it on the page!
    $db_error = $e->getMessage();

    $overview = [
        'total_tickets' => 0,
        'open_tickets' => 0,
        'in_progress_tickets' => 0,
        'resolved_tickets' => 0,
        'closed_tickets' => 0,
        'emergency_tickets' => 0,
        'high_priority_tickets' => 0,
        'avg_resolution_time' => 0
    ];
    $by_department = [];
    $recent_tickets = [];
}

// Get departments for filter
$departments = [];
try {
    $stmt = $pdo->query("SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name");
    $departments = $stmt->fetchAll();
} catch (PDOException $e) {
    $departments = [];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Reports - ServiceLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --sidebar-width: 260px;
            --navbar-height: 70px;
            --primary-color: #5a4ad1;
            --bg-color: #f4f7fa;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-color);
            margin: 0;
            padding: 0;
            overflow-x: hidden;
        }

        .navbar {
            height: var(--navbar-height);
            position: fixed;
            top: 0;
            right: 0;
            left: 0;
            z-index: 1030;
            background: rgba(255, 255, 255, 0.95) !important;
            backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }

        .dashboard-content {
            margin-top: var(--navbar-height);
            margin-left: var(--sidebar-width);
            padding: 1.25rem 1.5rem;
            transition: margin-left 0.3s ease;
        }

        /* Desktop specific styles for non-scrollable body, inner scrolling */
        @media (min-width: 992px) {
            body {
                overflow: hidden;
                height: 100vh;
            }

            .dashboard-content {
                height: calc(100vh - var(--navbar-height));
                overflow: hidden;
                display: flex;
                flex-direction: column;
            }

            .scrollable-wrapper {
                flex-grow: 1;
                overflow-y: auto;
                min-height: 0;
                padding-right: 4px;
            }
        }

        @media (max-width: 991.98px) {
            .dashboard-content {
                margin-left: 0;
                padding: 1rem;
                height: auto;
            }

            .scrollable-wrapper {
                overflow-y: visible;
            }
        }

        /* Custom scrollbar for the scrollable wrapper and inner tables */
        .custom-scrollbar::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .custom-scrollbar::-webkit-scrollbar-track {
            background: transparent;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: rgba(0, 0, 0, 0.1);
            border-radius: 10px;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: rgba(0, 0, 0, 0.2);
        }

        .card {
            border-radius: 0.75rem;
            border: none;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.04);
        }

        .table-custom th {
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.5px;
            color: #6c757d;
            border-bottom: 2px solid #f0f2f5;
            background-color: #f8f9fa;
        }

        .table-custom td {
            vertical-align: middle;
            border-bottom: 1px solid #f0f2f5;
            font-size: 0.875rem;
        }

        .table-custom tbody tr:hover {
            background-color: #f8f9fa;
        }

        .form-control,
        .form-select {
            border-radius: 0.5rem;
            border: 1px solid #dee2e6;
            font-size: 0.875rem;
            padding: 0.5rem 0.75rem;
        }

        .form-control:focus,
        .form-select:focus {
            box-shadow: 0 0 0 0.25rem rgba(90, 74, 209, 0.25);
            border-color: var(--primary-color);
        }
    </style>
</head>

<body>
    <?php include '../includes/top_nav.php'; ?>

    <div class="container-fluid p-0">
        <?php include '../includes/sidebar.php'; ?>

        <main class="dashboard-content">
            <!-- Header (Fixed) -->
            <div class="d-flex justify-content-between align-items-center mb-3 flex-shrink-0">
                <h1 class="h4 fw-bold text-dark mb-0 d-flex align-items-center">
                    <i class="fas fa-chart-line text-success me-2"></i>
                    System Reports & Analytics
                </h1>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-success rounded-3 shadow-sm d-flex align-items-center fw-medium px-3" onclick="exportReport('excel')">
                        <i class="fas fa-file-excel me-2"></i> Export Excel
                    </button>
                    <button type="button" class="btn btn-sm btn-danger rounded-3 shadow-sm d-flex align-items-center fw-medium px-3" onclick="exportReport('pdf')">
                        <i class="fas fa-file-pdf me-2"></i> Export PDF
                    </button>
                </div>
            </div>

            <?php if (isset($db_error)): ?>
                <div class="alert alert-danger shadow-sm border-0 rounded-3 mb-3 flex-shrink-0">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <strong>Database Error:</strong> <?php echo htmlspecialchars($db_error); ?>
                </div>
            <?php endif; ?>

            <!-- Filters (Fixed) -->
            <div class="card border-0 shadow-sm mb-3 flex-shrink-0">
                <div class="card-body p-3">
                    <form method="GET" class="row g-2 align-items-end">
                        <div class="col-md-9 col-sm-12">
                            <label for="search" class="form-label text-muted small fw-semibold mb-1">Search Tickets or Date</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-end-0 text-muted"><i class="fas fa-search"></i></span>
                                <input type="text" class="form-control border-start-0 ps-0" id="search" name="search"
                                    placeholder="Enter Keyword, Ticket #, or Date (e.g., 2026, Feb 2026, 2026-02-15)..."
                                    value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                        </div>

                        <div class="col-md-3 col-sm-12 d-flex justify-content-end gap-2">
                            <button type="submit" class="btn btn-sm btn-success rounded-3 fw-medium px-4">
                                <i class="fas fa-search me-1"></i> Search
                            </button>
                            <a href="?" class="btn btn-sm btn-light border rounded-3 text-secondary px-3" title="Clear Filters">
                                <i class="fas fa-times me-1"></i> Clear
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Scrollable Area for Reports -->
            <div class="scrollable-wrapper custom-scrollbar d-flex flex-column gap-3 pb-3">

                <!-- Overview Statistics -->
                <div class="card border-0 shadow-sm flex-shrink-0">
                    <div class="card-header bg-white border-bottom-0 pt-3 pb-2 px-4">
                        <h6 class="fw-bold mb-0 text-dark">
                            <i class="fas fa-info-circle text-primary me-2"></i>
                            Period Overview
                        </h6>
                    </div>
                    <div class="card-body p-3 pt-0">
                        <div class="row g-2">
                            <div class="col-lg-2 col-md-4 col-6">
                                <div class="p-2 bg-primary bg-opacity-10 rounded-3 border border-primary border-opacity-25 text-center h-100">
                                    <div class="h4 text-primary fw-bold mb-0"><?php echo number_format($overview['total_tickets'] ?? 0); ?></div>
                                    <div class="text-primary opacity-75 fw-semibold mt-1" style="font-size: 0.7rem; text-transform: uppercase;">Total Tickets</div>
                                </div>
                            </div>
                            <div class="col-lg-2 col-md-4 col-6">
                                <div class="p-2 bg-warning bg-opacity-10 rounded-3 border border-warning border-opacity-25 text-center h-100">
                                    <div class="h4 text-warning fw-bold mb-0"><?php echo number_format($overview['open_tickets'] ?? 0); ?></div>
                                    <div class="text-warning opacity-75 fw-semibold mt-1" style="font-size: 0.7rem; text-transform: uppercase;">Open</div>
                                </div>
                            </div>
                            <div class="col-lg-2 col-md-4 col-6">
                                <div class="p-2 bg-info bg-opacity-10 rounded-3 border border-info border-opacity-25 text-center h-100">
                                    <div class="h4 text-info fw-bold mb-0"><?php echo number_format($overview['in_progress_tickets'] ?? 0); ?></div>
                                    <div class="text-info opacity-75 fw-semibold mt-1" style="font-size: 0.7rem; text-transform: uppercase;">In Progress</div>
                                </div>
                            </div>
                            <div class="col-lg-2 col-md-4 col-6">
                                <div class="p-2 bg-success bg-opacity-10 rounded-3 border border-success border-opacity-25 text-center h-100">
                                    <div class="h4 text-success fw-bold mb-0"><?php echo number_format($overview['resolved_tickets'] ?? 0); ?></div>
                                    <div class="text-success opacity-75 fw-semibold mt-1" style="font-size: 0.7rem; text-transform: uppercase;">Resolved</div>
                                </div>
                            </div>
                            <div class="col-lg-2 col-md-4 col-6">
                                <div class="p-2 bg-danger bg-opacity-10 rounded-3 border border-danger border-opacity-25 text-center h-100">
                                    <div class="h4 text-danger fw-bold mb-0"><?php echo number_format($overview['emergency_tickets'] ?? 0); ?></div>
                                    <div class="text-danger opacity-75 fw-semibold mt-1" style="font-size: 0.7rem; text-transform: uppercase;">Emergency</div>
                                </div>
                            </div>
                            <div class="col-lg-2 col-md-4 col-6">
                                <div class="p-2 bg-secondary bg-opacity-10 rounded-3 border border-secondary border-opacity-25 text-center h-100">
                                    <div class="h4 text-secondary fw-bold mb-0"><?php echo round($overview['avg_resolution_time'] ?? 0, 1); ?>h</div>
                                    <div class="text-secondary opacity-75 fw-semibold mt-1" style="font-size: 0.7rem; text-transform: uppercase;">Avg Resolution</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Department Performance -->
                <div class="card border-0 shadow-sm flex-shrink-0">
                    <div class="card-header bg-white border-bottom-0 pt-3 pb-2 px-4">
                        <h6 class="fw-bold mb-0 text-dark">
                            <i class="fas fa-building text-success me-2"></i>
                            Department Performance
                        </h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive custom-scrollbar" style="max-height: 400px; overflow-y: auto;">
                            <table class="table table-custom mb-0">
                                <thead style="position: sticky; top: 0; z-index: 1;">
                                    <tr>
                                        <th class="ps-4">Department</th>
                                        <th>Total Tickets</th>
                                        <th>Open</th>
                                        <th>Resolved</th>
                                        <th>Resolution Rate</th>
                                        <th class="pe-4">Avg Resolution Time</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($by_department)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-5">
                                                <i class="fas fa-chart-pie fa-2x text-muted mb-2 opacity-50"></i>
                                                <p class="text-muted small mb-0">No data available for the selected period</p>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($by_department as $dept): ?>
                                            <tr>
                                                <td class="ps-4 fw-medium text-dark"><?php echo htmlspecialchars($dept['department_name']); ?></td>
                                                <td><?php echo $dept['ticket_count']; ?></td>
                                                <td>
                                                    <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 rounded-pill px-2">
                                                        <?php echo $dept['open_count']; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 rounded-pill px-2">
                                                        <?php echo $dept['resolved_count']; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php
                                                    $rate = $dept['ticket_count'] > 0 ?
                                                        round(($dept['resolved_count'] / $dept['ticket_count']) * 100, 1) : 0;
                                                    $color = $rate >= 80 ? 'success' : ($rate >= 60 ? 'warning' : 'danger');
                                                    ?>
                                                    <span class="badge bg-<?php echo $color; ?>"><?php echo $rate; ?>%</span>
                                                </td>
                                                <td class="pe-4 text-muted"><?php echo round($dept['avg_resolution_time'], 1); ?>h</td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Recent Tickets -->
                <div class="card border-0 shadow-sm flex-shrink-0 mb-2">
                    <div class="card-header bg-white border-bottom-0 pt-3 pb-2 px-4">
                        <h6 class="fw-bold mb-0 text-dark">
                            <i class="fas fa-clock text-info me-2"></i>
                            Recent Tickets (Period Match)
                        </h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive custom-scrollbar" style="max-height: 400px; overflow-y: auto;">
                            <table class="table table-custom mb-0">
                                <thead style="position: sticky; top: 0; z-index: 1;">
                                    <tr>
                                        <th class="ps-4">Ticket #</th>
                                        <th>Title & Category</th>
                                        <th>Requester</th>
                                        <th>Department</th>
                                        <th>Status</th>
                                        <th>Priority</th>
                                        <th class="pe-4">Created</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($recent_tickets)): ?>
                                        <tr>
                                            <td colspan="7" class="text-center py-5">
                                                <i class="fas fa-ticket-alt fa-2x text-muted mb-2 opacity-50"></i>
                                                <p class="text-muted small mb-0">No tickets found</p>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($recent_tickets as $ticket): ?>
                                            <tr>
                                                <td class="ps-4">
                                                    <a href="view.php?id=<?php echo $ticket['id']; ?>" class="badge bg-light text-primary border text-decoration-none px-2 py-1">
                                                        <?php echo htmlspecialchars($ticket['ticket_number']); ?>
                                                    </a>
                                                </td>
                                                <td>
                                                    <div class="fw-medium text-dark">
                                                        <?php echo htmlspecialchars(substr($ticket['title'], 0, 40)); ?>
                                                        <?php echo strlen($ticket['title']) > 40 ? '...' : ''; ?>
                                                    </div>
                                                    <div class="text-muted" style="font-size: 0.75rem; margin-top: 2px;">
                                                        <?php echo htmlspecialchars($ticket['category_name'] ?? 'General'); ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="fw-medium text-dark"><?php echo htmlspecialchars($ticket['requester_name']); ?></div>
                                                </td>
                                                <td class="text-muted small">
                                                    <i class="fas fa-building me-1 opacity-50"></i><?php echo htmlspecialchars($ticket['department_name'] ?? 'N/A'); ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php echo getStatusColor($ticket['status']); ?> rounded-pill">
                                                        <?php echo ucfirst(str_replace('_', ' ', $ticket['status'])); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php echo getPriorityColor($ticket['priority']); ?> bg-opacity-10 text-<?php echo getPriorityColor($ticket['priority']); ?> border border-<?php echo getPriorityColor($ticket['priority']); ?> border-opacity-25 rounded-pill px-2">
                                                        <?php echo ucfirst($ticket['priority']); ?>
                                                    </span>
                                                </td>
                                                <td class="pe-4 text-muted small">
                                                    <?php echo timeAgo($ticket['created_at']); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Prevent body from scrolling
            document.body.style.overflow = 'hidden';
            document.documentElement.style.overflow = 'hidden';
        });

        function exportReport(type) {
            const search = document.getElementById('search').value || '';
            const params = new URLSearchParams();
            params.set('export', type);
            // Passing 'search' here so the export script can use the same date detection logic
            params.set('search', search);
            window.open('export.php?' + params.toString(), '_blank');
        }
    </script>
</body>

</html>