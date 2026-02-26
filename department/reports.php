<?php
require_once '../config/session.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is department admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 'department_admin') {
    header('Location: ../login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];
$department_id = $_SESSION['department_id'];

// Get the single Smart Search parameter
$q = trim($_GET['q'] ?? '');

// Default values for date range (current month)
$date_from = date('Y-m-01');
$date_to   = date('Y-m-d');
$search = '';

// Smart Parsing for Date or Keyword
if (!empty($q)) {
    if (preg_match('/^\d{4}$/', $q)) {
        $date_from = $q . '-01-01';
        $date_to   = $q . '-12-31';
    } elseif (preg_match('/^\d{4}-\d{2}$/', $q)) {
        $date_from = $q . '-01';
        $date_to   = date('Y-m-t', strtotime($date_from));
    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $q)) {
        $date_from = $q;
        $date_to   = $q;
    } else {
        $search = $q;
    }
}

// Build WHERE clause strictly for OWN tickets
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
    // 1. Personal request overview (My Requests) - FIXED with COALESCE to prevent NULL
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(t.id) as total_tickets,
            COALESCE(SUM(CASE WHEN t.status IN ('new', 'pending', 'assigned', 'reopen') THEN 1 ELSE 0 END), 0) as open_tickets,
            COALESCE(SUM(CASE WHEN t.status = 'in_progress' THEN 1 ELSE 0 END), 0) as in_progress_tickets,
            COALESCE(SUM(CASE WHEN t.status IN ('resolved', 'closed') THEN 1 ELSE 0 END), 0) as resolved_tickets,
            COALESCE(SUM(CASE WHEN t.priority = 'emergency' THEN 1 ELSE 0 END), 0) as emergency_tickets,
            COALESCE(AVG(CASE WHEN t.resolved_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, t.created_at, t.resolved_at) END), 0) as avg_resolution_time
        FROM tickets t
        $where_clause
    ");
    $stmt->execute($params);
    $overview = $stmt->fetch();

    // 2. Performance Comparison: My Stats vs Department Average - FIXED with COALESCE
    $stmt = $pdo->prepare("
        SELECT 
            'My Performance' as category, 
            COUNT(t.id) as ticket_count, 
            COALESCE(SUM(CASE WHEN t.status IN ('resolved', 'closed') THEN 1 ELSE 0 END), 0) as resolved_count, 
            COALESCE(AVG(CASE WHEN t.resolved_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, t.created_at, t.resolved_at) END), 0) as avg_resolution_time
        FROM tickets t
        WHERE t.requester_id = ? AND DATE(t.created_at) BETWEEN ? AND ?
        UNION ALL
        SELECT 
            'Department Average' as category, 
            COUNT(t.id) as ticket_count, 
            COALESCE(SUM(CASE WHEN t.status IN ('resolved', 'closed') THEN 1 ELSE 0 END), 0) as resolved_count, 
            COALESCE(AVG(CASE WHEN t.resolved_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, t.created_at, t.resolved_at) END), 0) as avg_resolution_time
        FROM tickets t
        WHERE t.department_id = ? AND DATE(t.created_at) BETWEEN ? AND ?
    ");
    $stmt->execute([$user_id, $date_from, $date_to, $department_id, $date_from, $date_to]);
    $performance_comparison = $stmt->fetchAll();
} catch (PDOException $e) {
    $db_error = $e->getMessage();
    $overview = ['total_tickets' => 0, 'open_tickets' => 0, 'in_progress_tickets' => 0, 'resolved_tickets' => 0, 'emergency_tickets' => 0, 'avg_resolution_time' => 0];
    $performance_comparison = [];
}

// Get department name
$department_name = 'Department';
try {
    $stmt = $pdo->prepare("SELECT name FROM departments WHERE id = ?");
    $stmt->execute([$department_id]);
    $dept = $stmt->fetch();
    if ($dept) $department_name = $dept['name'];
} catch (PDOException $e) {
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Reports - Admin</title>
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

        @media (max-width: 991.98px) {
            .dashboard-content {
                margin-left: 0;
            }
        }
    </style>
</head>

<body>
    <?php include '../includes/top_nav.php'; ?>
    <div class="container-fluid p-0">
        <?php include '../includes/sidebar.php'; ?>
        <main class="dashboard-content">
            <!-- Header -->
            <div class="d-flex justify-content-between align-items-center mb-3 flex-shrink-0">
                <h1 class="h4 fw-bold text-dark mb-0 d-flex align-items-center">
                    <i class="fas fa-chart-bar text-success me-2"></i> My Reports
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

            <!-- Smart Filter -->
            <div class="card border-0 shadow-sm mb-3 flex-shrink-0">
                <div class="card-body p-3">
                    <form method="GET" class="row g-2 align-items-center">
                        <div class="col-md-11">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-end-0 text-muted"><i class="fas fa-search"></i></span>
                                <input type="text" class="form-control border-start-0 ps-0" id="q" name="q"
                                    value="<?php echo htmlspecialchars($q); ?>"
                                    placeholder="Filter my requests by title, ticket #, or date (YYYY, YYYY-MM, or YYYY-MM-DD)...">
                                <button class="btn btn-success px-4 fw-medium" type="submit">Update Report</button>
                            </div>
                        </div>
                        <div class="col-md-1 d-flex">
                            <a href="reports.php" class="btn btn-sm btn-light border w-100 rounded-3 text-secondary d-flex align-items-center justify-content-center" title="Reset" style="height: 31px;">
                                <i class="fas fa-times"></i>
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="scrollable-wrapper custom-scrollbar pb-3">
                <!-- Summary Stats -->
                <div class="row g-3 mb-4">
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-primary bg-opacity-10 border-primary border-opacity-25">
                            <div class="h4 fw-bold text-primary mb-0"><?php echo number_format($overview['total_tickets'] ?? 0); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">My Total</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-warning bg-opacity-10 border-warning border-opacity-25">
                            <div class="h4 fw-bold text-warning mb-0"><?php echo number_format($overview['open_tickets'] ?? 0); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">My Open</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-info bg-opacity-10 border-info border-opacity-25">
                            <div class="h4 fw-bold text-info mb-0"><?php echo number_format($overview['in_progress_tickets'] ?? 0); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">Processing</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-success bg-opacity-10 border-success border-opacity-25">
                            <div class="h4 fw-bold text-success mb-0"><?php echo number_format($overview['resolved_tickets'] ?? 0); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">Solved</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-danger bg-opacity-10 border-danger border-opacity-25">
                            <div class="h4 fw-bold text-danger mb-0"><?php echo number_format($overview['emergency_tickets'] ?? 0); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">Emergency</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-secondary bg-opacity-10 border-secondary border-opacity-25">
                            <div class="h4 fw-bold text-secondary mb-0"><?php echo round($overview['avg_resolution_time'] ?? 0, 1); ?>h</div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">Avg Wait</div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <!-- Performance Comparison -->
                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white pt-3 pb-2 px-4">
                                <h6 class="fw-bold mb-0 text-dark"><i class="fas fa-trophy text-warning me-2"></i>My Resolution vs. Dept</h6>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive px-4 pb-3">
                                    <table class="table table-custom mb-0">
                                        <thead>
                                            <tr>
                                                <th>Context</th>
                                                <th>Total</th>
                                                <th>Solved</th>
                                                <th>Rate</th>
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
                                            <?php if (empty($performance_comparison)): ?>
                                                <tr>
                                                    <td colspan="4" class="text-center text-muted small py-4">No performance data found for this period.</td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Quick Info -->
                    <div class="col-lg-6">
                        <div class="card border-0 bg-primary bg-opacity-10 h-100">
                            <div class="card-body d-flex flex-column justify-content-center p-4">
                                <h6 class="fw-bold text-primary mb-2">Report Context</h6>
                                <p class="text-primary small mb-0 opacity-75">
                                    This report provides a detailed overview of service requests submitted by you personally.
                                    It evaluates the response time of technical staff assigned to your tickets and tracks your overall request volume within <strong><?php echo htmlspecialchars($department_name); ?></strong>.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Layout maintenance
            document.body.style.overflow = 'hidden';
            document.documentElement.style.overflow = 'hidden';

            // Smooth page transition effect
            document.body.style.opacity = '0';
            document.body.style.transition = 'opacity 0.3s ease-in-out';
            setTimeout(function() {
                document.body.style.opacity = '1';
            }, 50);
        });

        function exportReport(type) {
            const params = new URLSearchParams(window.location.search);
            params.set('export', type);
            window.open('export.php?' + params.toString(), '_blank');
        }
    </script>
</body>

</html>