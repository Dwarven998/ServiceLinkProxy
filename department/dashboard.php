<?php
require_once '../config/session.php'; // Include session config FIRST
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

// Get department admin-specific statistics
$stats = getUserDashboardStats($pdo, $user_id, $user_role, $department_id);

// Get recent tickets for department admin
$recent_tickets = getRecentTickets($pdo, $user_id, $user_role, $department_id, 5);

// Get Chart Data (Specific to Department)
$chart = [
    'status' => ['labels' => [], 'counts' => []],
    'priority' => ['labels' => [], 'counts' => []],
];
try {
    $stmt = $pdo->prepare("
        SELECT status, COUNT(*) AS c 
        FROM tickets 
        WHERE department_id = ? 
        GROUP BY status 
        ORDER BY c DESC
    ");
    $stmt->execute([$department_id]);
    foreach ($stmt->fetchAll() as $row) {
        $chart['status']['labels'][] = $row['status'];
        $chart['status']['counts'][] = (int)$row['c'];
    }

    $stmt = $pdo->prepare("
        SELECT priority, COUNT(*) AS c 
        FROM tickets 
        WHERE department_id = ? 
        GROUP BY priority 
        ORDER BY FIELD(priority, 'emergency','high','medium','low')
    ");
    $stmt->execute([$department_id]);
    foreach ($stmt->fetchAll() as $row) {
        $chart['priority']['labels'][] = $row['priority'];
        $chart['priority']['counts'][] = (int)$row['c'];
    }
} catch (PDOException $e) {
    // Fail silently for charts
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Department Dashboard - ServiceLink</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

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
        }

        /* Custom scrollbar */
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
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 0.25rem 0.5rem rgba(0, 0, 0, 0.08);
        }

        .welcome-banner {
            background: linear-gradient(135deg, #198754 0%, #146c43 100%);
            color: white;
            border-radius: 0.75rem;
        }

        .action-card {
            text-decoration: none;
            color: inherit;
            display: flex;
            align-items: center;
            padding: 0.85rem 1rem;
            border-radius: 0.75rem;
            border: 1px solid rgba(0, 0, 0, 0.05);
            background: #ffffff;
            transition: all 0.2s ease;
        }

        .action-card:hover {
            background: var(--bg-color);
            border-color: rgba(0, 0, 0, 0.1);
            transform: translateY(-2px);
        }

        .action-icon {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 0.75rem;
        }

        .chart-wrapper {
            position: relative;
            flex-grow: 1;
            height: 100%;
            min-height: 200px;
            width: 100%;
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
                    <i class="fas fa-building text-success me-2"></i>
                    Admin Dashboard
                </h1>
                <div class="d-flex gap-2">
                    <a href="tickets.php" class="btn btn-sm btn-success rounded-3 shadow-sm d-flex align-items-center fw-medium px-3">
                        <i class="fas fa-tasks me-2"></i> Manage Tickets
                    </a>
                    <button type="button" class="btn btn-sm btn-light rounded-3 shadow-sm border" onclick="refreshDashboard()">
                        <i class="fas fa-sync-alt text-secondary"></i>
                    </button>
                </div>
            </div>

            <!-- Scrollable Area -->
            <div class="scrollable-wrapper custom-scrollbar pb-3">

                <!-- Welcome Banner -->
                <div class="welcome-banner p-3 mb-3 shadow-sm d-flex align-items-center">
                    <div class="d-none d-md-flex align-items-center justify-content-center rounded-circle bg-white bg-opacity-25 me-3" style="width: 45px; height: 45px;">
                        <i class="fas fa-user-cog text-white"></i>
                    </div>
                    <div>
                        <h6 class="mb-1 fw-bold">Welcome back, <?php echo htmlspecialchars($_SESSION['user_name']); ?>!</h6>
                        <p class="mb-0 text-white-50 small">Manage tickets and staff in your department. Oversee service delivery and team performance.</p>
                    </div>
                </div>

                <!-- Statistics Cards -->
                <div class="row mb-3 g-3">
                    <div class="col-xl-3 col-md-6">
                        <div class="card stat-card h-100 p-2">
                            <div class="card-body d-flex align-items-center justify-content-between p-2">
                                <div>
                                    <h6 class="text-muted fw-semibold mb-1" style="font-size: 0.8rem;">Dept. Tickets</h6>
                                    <h3 class="fw-bold mb-0 text-dark"><?php echo $stats['total_tickets']; ?></h3>
                                </div>
                                <div class="action-icon bg-primary bg-opacity-10 text-primary m-0">
                                    <i class="fas fa-ticket-alt"></i>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6">
                        <div class="card stat-card h-100 p-2">
                            <div class="card-body d-flex align-items-center justify-content-between p-2">
                                <div>
                                    <h6 class="text-muted fw-semibold mb-1" style="font-size: 0.8rem;">Pending</h6>
                                    <h3 class="fw-bold mb-0 text-dark"><?php echo $stats['open_tickets']; ?></h3>
                                </div>
                                <div class="action-icon bg-warning bg-opacity-10 text-warning m-0">
                                    <i class="fas fa-exclamation-triangle"></i>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6">
                        <div class="card stat-card h-100 p-2">
                            <div class="card-body d-flex align-items-center justify-content-between p-2">
                                <div>
                                    <h6 class="text-muted fw-semibold mb-1" style="font-size: 0.8rem;">In Progress</h6>
                                    <h3 class="fw-bold mb-0 text-dark"><?php echo $stats['in_progress_tickets'] ?? 0; ?></h3>
                                </div>
                                <div class="action-icon bg-info bg-opacity-10 text-info m-0">
                                    <i class="fas fa-cog"></i>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6">
                        <div class="card stat-card h-100 p-2">
                            <div class="card-body d-flex align-items-center justify-content-between p-2">
                                <div>
                                    <h6 class="text-muted fw-semibold mb-1" style="font-size: 0.8rem;">High Priority</h6>
                                    <h3 class="fw-bold mb-0 text-dark"><?php echo $stats['high_priority_tickets'] ?? 0; ?></h3>
                                </div>
                                <div class="action-icon bg-danger bg-opacity-10 text-danger m-0">
                                    <i class="fas fa-fire"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Graphs Area -->
                <div class="row g-3 mb-3">
                    <div class="col-lg-6 d-flex flex-column">
                        <div class="card h-100 shadow-sm border-0 d-flex flex-column">
                            <div class="card-header bg-white border-bottom-0 pt-3 pb-1 px-3 d-flex justify-content-between align-items-center">
                                <h6 class="fw-bold mb-0 text-dark">
                                    <i class="fas fa-chart-pie text-success me-1"></i> Dept. Tickets by Status
                                </h6>
                            </div>
                            <div class="card-body px-3 pb-3 pt-1 d-flex flex-column">
                                <div class="chart-wrapper">
                                    <canvas id="statusChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6 d-flex flex-column">
                        <div class="card h-100 shadow-sm border-0 d-flex flex-column">
                            <div class="card-header bg-white border-bottom-0 pt-3 pb-1 px-3 d-flex justify-content-between align-items-center">
                                <h6 class="fw-bold mb-0 text-dark">
                                    <i class="fas fa-chart-bar text-success me-1"></i> Dept. Tickets by Priority
                                </h6>
                            </div>
                            <div class="card-body px-3 pb-3 pt-1 d-flex flex-column">
                                <div class="chart-wrapper">
                                    <canvas id="priorityChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="row g-3 mb-1">
                    <div class="col-md-3">
                        <a href="staff.php" class="action-card text-primary shadow-sm">
                            <div class="action-icon bg-primary bg-opacity-10">
                                <i class="fas fa-user-tie"></i>
                            </div>
                            <span class="fw-semibold text-dark small">Manage User</span>
                        </a>
                    </div>
                    <div class="col-md-3">
                        <a href="tickets.php?status=new" class="action-card text-warning shadow-sm">
                            <div class="action-icon bg-warning bg-opacity-10">
                                <i class="fas fa-clock"></i>
                            </div>
                            <span class="fw-semibold text-dark small">Open Tickets</span>
                        </a>
                    </div>
                    <div class="col-md-3">
                        <a href="reports.php" class="action-card text-info shadow-sm">
                            <div class="action-icon bg-info bg-opacity-10">
                                <i class="fas fa-chart-bar"></i>
                            </div>
                            <span class="fw-semibold text-dark small">Reports</span>
                        </a>
                    </div>
                    <div class="col-md-3">
                        <a href="profile.php" class="action-card text-secondary shadow-sm">
                            <div class="action-icon bg-secondary bg-opacity-10">
                                <i class="fas fa-cog"></i>
                            </div>
                            <span class="fw-semibold text-dark small">Settings</span>
                        </a>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function refreshDashboard() {
            const btn = document.querySelector('.fa-sync-alt');
            btn.classList.add('fa-spin');
            setTimeout(() => {
                location.reload();
            }, 300);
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
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'right',
                            labels: {
                                boxWidth: 12,
                                font: {
                                    size: 11
                                }
                            }
                        }
                    },
                    layout: {
                        padding: 10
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
                        borderRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0,
                                font: {
                                    size: 10
                                }
                            }
                        },
                        x: {
                            ticks: {
                                font: {
                                    size: 11
                                }
                            }
                        }
                    },
                    layout: {
                        padding: 10
                    }
                }
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            document.body.style.opacity = '0';
            document.body.style.transition = 'opacity 0.3s ease-in-out';
            setTimeout(() => {
                document.body.style.opacity = '1';
            }, 50);
        });
    </script>
</body>

</html>