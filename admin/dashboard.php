<?php
require_once '../config/session.php'; // Include session config FIRST
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is admin or superadmin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_role'], ['admin', 'superadmin'], true)) {
    header('Location: ../login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];
$department_id = $_SESSION['department_id'];

// Get admin-specific statistics
$stats = getUserDashboardStats($pdo, $user_id, $user_role, $department_id);

// Get recent tickets for admin (all tickets)
$recent_tickets = getRecentTickets($pdo, $user_id, $user_role, $department_id, 5);

// Get notifications
$notifications = getUnreadNotifications($pdo, $user_id, 5);

// Dashboard chart data
$chart = [
    'status' => ['labels' => [], 'counts' => []],
    'priority' => ['labels' => [], 'counts' => []],
];
try {
    $stmt = $pdo->query("
        SELECT status, COUNT(*) AS c
        FROM tickets
        GROUP BY status
        ORDER BY c DESC
    ");
    foreach ($stmt->fetchAll() as $row) {
        $chart['status']['labels'][] = $row['status'];
        $chart['status']['counts'][] = (int)$row['c'];
    }

    $stmt = $pdo->query("
        SELECT priority, COUNT(*) AS c
        FROM tickets
        GROUP BY priority
        ORDER BY FIELD(priority, 'emergency','high','medium','low')
    ");
    foreach ($stmt->fetchAll() as $row) {
        $chart['priority']['labels'][] = $row['priority'];
        $chart['priority']['counts'][] = (int)$row['c'];
    }
} catch (PDOException $e) {
    // Keep empty chart data on failure
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - ServiceLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
</head>

<body>
    <?php include '../includes/top_nav.php'; ?>

    <div class="container-fluid p-0">
        <!-- Sidebar -->
        <?php include '../includes/sidebar.php'; ?>

        <!-- Main Content -->
        <main class="dashboard-content">
            <!-- Header -->
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-cogs text-success me-2"></i>
                    Admin Dashboard
                </h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <div class="btn-group me-2">
                        <a href="tickets.php" class="btn btn-success">
                            <i class="fas fa-tasks me-1"></i>
                            Manage Tickets
                        </a>
                        <a href="reports.php" class="btn btn-outline-success">
                            <i class="fas fa-chart-bar me-1"></i>
                            Generate Reports
                        </a>
                        <button type="button" class="btn btn-outline-secondary" onclick="refreshDashboard()">
                            <i class="fas fa-sync-alt"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Welcome Message -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="alert alert-success border-0 shadow-sm">
                        <h4 class="alert-heading">
                            <i class="fas fa-shield-alt me-2"></i>
                            Welcome back, Administrator <?php echo htmlspecialchars($_SESSION['user_name']); ?>!
                        </h4>
                        <p class="mb-0">
                            You have full system access. Monitor all tickets, manage users, and oversee the entire platform.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Admin Statistics Cards -->
            <div class="row mb-4">
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                        Total Tickets
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        <?php echo $stats['total_tickets']; ?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-ticket-alt fa-2x text-primary"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                        Pending
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        <?php echo $stats['open_tickets']; ?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-exclamation-triangle fa-2x text-warning"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                        In Progress
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        <?php echo $stats['in_progress_tickets'] ?? 0; ?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-cog fa-2x text-info"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">
                                        High Priority
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        <?php echo $stats['high_priority_tickets'] ?? 0; ?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-fire fa-2x text-danger"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Visualization (no tables) -->
            <div class="row">
                <div class="col-lg-6 mb-4">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-chart-pie text-success me-2"></i>
                                Tickets by Status
                            </h5>
                            <a href="tickets.php" class="btn btn-sm btn-outline-success">Open Tickets</a>
                        </div>
                        <div class="card-body">
                            <canvas id="statusChart" height="140"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6 mb-4">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-chart-bar text-success me-2"></i>
                                Tickets by Priority
                            </h5>
                            <a href="reports.php" class="btn btn-sm btn-outline-success">Generate Report</a>
                        </div>
                        <div class="card-body">
                            <canvas id="priorityChart" height="140"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Admin Quick Actions -->
            <div class="row">
                <div class="col-12">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-white border-0">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-bolt text-success me-2"></i>
                                Admin Quick Actions
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-3 mb-3">
                                    <a href="users.php" class="btn btn-outline-primary w-100 h-100 d-flex flex-column align-items-center justify-content-center">
                                        <i class="fas fa-users fa-2x mb-2"></i>
                                        <span>Manage Users</span>
                                    </a>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <a href="departments.php" class="btn btn-outline-success w-100 h-100 d-flex flex-column align-items-center justify-content-center">
                                        <i class="fas fa-building fa-2x mb-2"></i>
                                        <span>Departments</span>
                                    </a>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <a href="reports.php" class="btn btn-outline-info w-100 h-100 d-flex flex-column align-items-center justify-content-center">
                                        <i class="fas fa-chart-bar fa-2x mb-2"></i>
                                        <span>Reports</span>
                                    </a>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <a href="settings.php" class="btn btn-outline-secondary w-100 h-100 d-flex flex-column align-items-center justify-content-center">
                                        <i class="fas fa-cog fa-2x mb-2"></i>
                                        <span>Settings</span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function refreshDashboard() {
            location.reload();
        }

        const statusData = <?php echo json_encode($chart['status']); ?>;
        const priorityData = <?php echo json_encode($chart['priority']); ?>;

        const palette = [
            '#28a745', '#17a2b8', '#ffc107', '#dc3545', '#6c757d', '#6610f2', '#20c997', '#0d6efd'
        ];

        function titleCase(s) {
            return (s || '').toString().replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
        }

        if (document.getElementById('statusChart')) {
            new Chart(document.getElementById('statusChart'), {
                type: 'doughnut',
                data: {
                    labels: (statusData.labels || []).map(titleCase),
                    datasets: [{
                        data: statusData.counts || [],
                        backgroundColor: palette,
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
        }

        if (document.getElementById('priorityChart')) {
            new Chart(document.getElementById('priorityChart'), {
                type: 'bar',
                data: {
                    labels: (priorityData.labels || []).map(titleCase),
                    datasets: [{
                        label: 'Tickets',
                        data: priorityData.counts || [],
                        backgroundColor: ['#212529', '#dc3545', '#ffc107', '#28a745'],
                        borderRadius: 8
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0
                            }
                        }
                    }
                }
            });
        }
    </script>
</body>

</html>