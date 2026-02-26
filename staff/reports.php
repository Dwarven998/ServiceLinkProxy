<?php
require_once '../config/session.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is staff
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 'staff') {
    header('Location: ../login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$department_id = $_SESSION['department_id'];

// Get the single Smart Filter parameter
$q = trim($_GET['q'] ?? '');

// Default values for existing logic
$search = '';
$date_from = date('Y-m-01'); // Default to current month
$date_to   = date('Y-m-d');

// Smart Parsing: If q is provided, determine if it's a date or a keyword
if (!empty($q)) {
    if (preg_match('/^\d{4}$/', $q)) {
        // Year only (YYYY)
        $date_from = $q . '-01-01';
        $date_to   = $q . '-12-31';
    } elseif (preg_match('/^\d{4}-\d{2}$/', $q)) {
        // Month (YYYY-MM)
        $date_from = $q . '-01';
        $date_to   = date('Y-m-t', strtotime($date_from));
    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $q)) {
        // Exact Date (YYYY-MM-DD)
        $date_from = $q;
        $date_to   = $q;
    } else {
        // Treat as keyword search
        $search = $q;
    }
}

// Build query conditions - Strictly fetch data from the user's own requests
$where_conditions = ["DATE(t.created_at) BETWEEN ? AND ?", "t.requester_id = ?"];
$params = [$date_from, $date_to, $user_id];

if ($search) {
    $where_conditions[] = "(t.title LIKE ? OR t.description LIKE ? OR t.ticket_number LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Get report data
try {
    // Personal request statistics (My Requests Only)
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_tickets,
            SUM(CASE WHEN status IN ('new', 'pending', 'assigned', 'reopen') THEN 1 ELSE 0 END) as open_tickets,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_tickets,
            SUM(CASE WHEN status IN ('resolved', 'closed') THEN 1 ELSE 0 END) as resolved_tickets,
            SUM(CASE WHEN priority = 'emergency' THEN 1 ELSE 0 END) as emergency_tickets,
            SUM(CASE WHEN priority = 'high' THEN 1 ELSE 0 END) as high_priority_tickets,
            AVG(CASE WHEN resolved_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, created_at, resolved_at) END) as avg_resolution_time
        FROM tickets t
        $where_clause
    ");
    $stmt->execute($params);
    $overview = $stmt->fetch();

    // Personal volume vs Department total volume
    $stmt = $pdo->prepare("
        SELECT 
            'My Requests' as category, 
            COUNT(*) as ticket_count, 
            SUM(CASE WHEN status IN ('resolved', 'closed') THEN 1 ELSE 0 END) as resolved_count, 
            AVG(CASE WHEN resolved_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, created_at, resolved_at) END) as avg_resolution_time
        FROM tickets t
        WHERE requester_id = ? AND DATE(created_at) BETWEEN ? AND ?
        UNION ALL
        SELECT 
            'Dept. Requests' as category, 
            COUNT(*) as ticket_count, 
            SUM(CASE WHEN status IN ('resolved', 'closed') THEN 1 ELSE 0 END) as resolved_count, 
            AVG(CASE WHEN resolved_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, created_at, resolved_at) END) as avg_resolution_time
        FROM tickets t
        WHERE department_id = ? AND DATE(created_at) BETWEEN ? AND ?
    ");
    $stmt->execute([$user_id, $date_from, $date_to, $department_id, $date_from, $date_to]);
    $performance_comparison = $stmt->fetchAll();

    // Recent tickets (My Requests Only) - Fixed missing department join
    $stmt = $pdo->prepare("
        SELECT t.*, CONCAT(u.first_name, ' ', u.last_name) as requester_name, 
               sc.name as category_name, d.name as department_name
        FROM tickets t
        LEFT JOIN users u ON t.requester_id = u.id
        LEFT JOIN service_categories sc ON t.category_id = sc.id
        LEFT JOIN departments d ON t.department_id = d.id
        $where_clause
        ORDER BY t.created_at DESC
        LIMIT 20
    ");
    $stmt->execute($params);
    $recent_tickets = $stmt->fetchAll();

    // Priority breakdown (My Requests Only)
    $stmt = $pdo->prepare("
        SELECT priority, COUNT(*) as count 
        FROM tickets t 
        $where_clause
        GROUP BY priority 
        ORDER BY FIELD(priority, 'emergency', 'high', 'medium', 'low')
    ");
    $stmt->execute($params);
    $priority_breakdown = $stmt->fetchAll();
} catch (PDOException $e) {
    $overview = ['total_tickets' => 0, 'open_tickets' => 0, 'in_progress_tickets' => 0, 'resolved_tickets' => 0, 'emergency_tickets' => 0, 'avg_resolution_time' => 0];
    $performance_comparison = [];
    $recent_tickets = [];
    $priority_breakdown = [];
}

// Get department name
$department_name = '';
try {
    $stmt = $pdo->prepare("SELECT name FROM departments WHERE id = ?");
    $stmt->execute([$department_id]);
    $dept = $stmt->fetch();
    $department_name = $dept ? $dept['name'] : 'Department';
} catch (PDOException $e) {
    $department_name = 'Department';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Reports - ServiceLink</title>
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

        html,
        body {
            height: 100%;
            overflow: hidden;
            background-color: var(--bg-color);
        }

        body {
            font-family: 'Inter', sans-serif;
            margin: 0;
            padding: 0;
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
            height: calc(100vh - var(--navbar-height));
            display: flex;
            flex-direction: column;
            overflow: hidden;
            transition: margin-left 0.3s ease;
        }

        @media (max-width: 991.98px) {
            .dashboard-content {
                margin-left: 0;
                padding: 1rem;
            }
        }

        .scrollable-wrapper {
            flex-grow: 1;
            overflow-y: auto;
            min-height: 0;
            padding-right: 4px;
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 5px;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: rgba(0, 0, 0, 0.1);
            border-radius: 10px;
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

        .stat-box {
            background: #fff;
            border-radius: 0.75rem;
            padding: 1rem;
            text-align: center;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: center;
            border: 1px solid rgba(0, 0, 0, 0.05);
        }

        .form-control {
            border-radius: 0.5rem;
            border: 1px solid #dee2e6;
            font-size: 0.875rem;
            padding: 0.5rem 0.75rem;
        }
    </style>
</head>

<body>
    <?php include '../includes/top_nav.php'; ?>
    <div class="container-fluid p-0">
        <?php include '../includes/sidebar.php'; ?>
        <main class="dashboard-content">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-shrink-0">
                <h1 class="h4 fw-bold text-dark mb-0 d-flex align-items-center"><i class="fas fa-chart-bar text-success me-2"></i>My Performance Reports</h1>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-success rounded-3 shadow-sm d-flex align-items-center fw-medium px-3" onclick="exportReport('excel')"><i class="fas fa-file-excel me-2"></i> Export Excel</button>
                    <button type="button" class="btn btn-sm btn-danger rounded-3 shadow-sm d-flex align-items-center fw-medium px-3" onclick="exportReport('pdf')"><i class="fas fa-file-pdf me-2"></i> Export PDF</button>
                </div>
            </div>

            <!-- Single Field Smart Filter (Fixed) -->
            <div class="card border-0 shadow-sm mb-3 flex-shrink-0">
                <div class="card-body p-3">
                    <form method="GET" class="row g-2 align-items-center" id="filterForm">
                        <div class="col-md-11">
                            <label for="q" class="form-label text-muted small fw-semibold mb-1">Smart Search (Keywords or Dates: YYYY, YYYY-MM, or YYYY-MM-DD)</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-end-0 text-muted"><i class="fas fa-search"></i></span>
                                <input type="text" class="form-control border-start-0 ps-0" id="q" name="q" placeholder="Filter by date, month, year, or search by text..." value="<?php echo htmlspecialchars($q); ?>">
                                <button class="btn btn-success px-4 fw-medium" type="submit">Update Report</button>
                            </div>
                        </div>
                        <div class="col-md-1 d-flex">
                            <a href="reports.php" class="btn btn-sm btn-light border w-100 rounded-3 text-secondary d-flex align-items-center justify-content-center" title="Reset" style="height: 31px; margin-top: 25px;"><i class="fas fa-times"></i></a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="scrollable-wrapper custom-scrollbar pb-3">
                <!-- Summary Stats -->
                <div class="row g-3 mb-4">
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-primary bg-opacity-10 border-primary border-opacity-25">
                            <div class="h4 fw-bold text-primary mb-0"><?php echo number_format($overview['total_tickets']); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">My Total</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-warning bg-opacity-10 border-warning border-opacity-25">
                            <div class="h4 fw-bold text-warning mb-0"><?php echo number_format($overview['open_tickets']); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">My Open</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-info bg-opacity-10 border-info border-opacity-25">
                            <div class="h4 fw-bold text-info mb-0"><?php echo number_format($overview['in_progress_tickets']); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">In Progress</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-success bg-opacity-10 border-success border-opacity-25">
                            <div class="h4 fw-bold text-success mb-0"><?php echo number_format($overview['resolved_tickets']); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">Solved</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-danger bg-opacity-10 border-danger border-opacity-25">
                            <div class="h4 fw-bold text-danger mb-0"><?php echo number_format($overview['emergency_tickets'] + $overview['high_priority_tickets']); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">Critical</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-secondary bg-opacity-10 border-secondary border-opacity-25">
                            <div class="h4 fw-bold text-secondary mb-0"><?php echo round($overview['avg_resolution_time'] ?: 0, 1); ?>h</div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">Avg Time</div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white pt-3 pb-2 px-4">
                                <h6 class="fw-bold mb-0 text-dark"><i class="fas fa-trophy text-warning me-2"></i>My Activity vs. Dept</h6>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive px-4 pb-3">
                                    <table class="table table-custom mb-0">
                                        <thead>
                                            <tr>
                                                <th>Metric</th>
                                                <th>Submitted</th>
                                                <th>Resolved</th>
                                                <th>Completion</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($performance_comparison as $perf): ?>
                                                <tr>
                                                    <td class="fw-medium text-dark"><?php echo $perf['category']; ?></td>
                                                    <td><?php echo $perf['ticket_count']; ?></td>
                                                    <td><?php echo $perf['resolved_count']; ?></td>
                                                    <td>
                                                        <?php $rate = $perf['ticket_count'] > 0 ? round(($perf['resolved_count'] / $perf['ticket_count']) * 100, 1) : 0; ?>
                                                        <span class="badge bg-<?php echo $rate >= 70 ? 'success' : 'warning'; ?> rounded-pill"><?php echo $rate; ?>%</span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white pt-3 pb-2 px-4">
                                <h6 class="fw-bold mb-0 text-dark"><i class="fas fa-flag text-danger me-2"></i>My Priority Distribution</h6>
                            </div>
                            <div class="card-body px-4 pt-2">
                                <?php if (empty($priority_breakdown)): ?>
                                    <div class="text-center py-4 text-muted small italic">No data available</div>
                                    <?php else: foreach ($priority_breakdown as $priority): $pct = $overview['total_tickets'] > 0 ? round(($priority['count'] / $overview['total_tickets']) * 100, 1) : 0; ?>
                                        <div class="mb-3">
                                            <div class="d-flex justify-content-between mb-1"><span class="small fw-medium"><?php echo ucfirst($priority['priority']); ?></span><span class="small text-muted"><?php echo $priority['count']; ?> (<?php echo $pct; ?>%)</span></div>
                                            <div class="progress" style="height: 6px;">
                                                <div class="progress-bar bg-<?php echo getPriorityColor($priority['priority']); ?>" style="width: <?php echo $pct; ?>%"></div>
                                            </div>
                                        </div>
                                <?php endforeach;
                                endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white pt-3 pb-2 px-4">
                        <h6 class="fw-bold mb-0 text-dark"><i class="fas fa-history text-info me-2"></i>My Activity Log</h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive px-4 pb-4">
                            <table class="table table-custom mb-0">
                                <thead>
                                    <tr>
                                        <th>Ticket #</th>
                                        <th>Subject</th>
                                        <th>Dept</th>
                                        <th>Status</th>
                                        <th class="text-end">Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($recent_tickets)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-5 text-muted">No personal requests found matching your search.</td>
                                        </tr>
                                        <?php else: foreach ($recent_tickets as $rt): ?>
                                            <tr>
                                                <td><span class="badge bg-light text-dark border px-2 py-1"><?php echo htmlspecialchars($rt['ticket_number']); ?></span></td>
                                                <td>
                                                    <div class="text-dark fw-medium text-truncate" style="max-width: 250px;"><?php echo htmlspecialchars($rt['title']); ?></div>
                                                </td>
                                                <td class="small"><?php echo htmlspecialchars($rt['department_name'] ?? 'N/A'); ?></td>
                                                <td><span class="badge bg-<?php echo getStatusColor($rt['status']); ?> rounded-pill px-2"><?php echo ucfirst(str_replace('_', ' ', $rt['status'])); ?></span></td>
                                                <td class="text-end text-muted small"><?php echo timeAgo($rt['created_at']); ?></td>
                                            </tr>
                                    <?php endforeach;
                                    endif; ?>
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
            document.body.style.opacity = '1';
        });

        function exportReport(type) {
            const params = new URLSearchParams(window.location.search);
            params.set('export', type);
            window.open('export.php?' + params.toString(), '_blank');
        }
    </script>
</body>

</html>