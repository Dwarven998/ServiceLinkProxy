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
$user_role = $_SESSION['user_role'];

// Get the single Smart Filter parameter
$q = trim($_GET['q'] ?? '');

// Initialize filter variables
$search_keyword = '';
$date_from = null;
$date_to = null;

// Smart Parsing for Dashboard Stats & Activity
if (!empty($q)) {
    if (preg_match('/^\d{4}$/', $q)) {
        // Year
        $date_from = $q . '-01-01';
        $date_to   = $q . '-12-31';
    } elseif (preg_match('/^\d{4}-\d{2}$/', $q)) {
        // Month
        $date_from = $q . '-01';
        $date_to   = date('Y-m-t', strtotime($date_from));
    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $q)) {
        // Exact Date
        $date_from = $q;
        $date_to   = $q;
    } else {
        // Keyword
        $search_keyword = $q;
    }
}

// Build WHERE conditions for personal requests only
$where_conditions = ["t.requester_id = ?"];
$params = [$user_id];

if ($date_from && $date_to) {
    $where_conditions[] = "DATE(t.created_at) BETWEEN ? AND ?";
    $params[] = $date_from;
    $params[] = $date_to;
}

if ($search_keyword) {
    $where_conditions[] = "(t.title LIKE ? OR t.description LIKE ? OR t.ticket_number LIKE ?)";
    $kw = "%$search_keyword%";
    $params = array_merge($params, [$kw, $kw, $kw]);
}

$where_clause = "WHERE " . implode(' AND ', $where_conditions);

// 1. Get filtered personal statistics for the cards and charts
try {
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_tickets,
            SUM(CASE WHEN status IN ('new', 'pending', 'assigned', 'reopen') THEN 1 ELSE 0 END) as open_tickets,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_tickets,
            SUM(CASE WHEN status IN ('resolved', 'closed') THEN 1 ELSE 0 END) as resolved_tickets
        FROM tickets t
        $where_clause
    ");
    $stmt->execute($params);
    $stats = $stmt->fetch();
} catch (PDOException $e) {
    $stats = ['total_tickets' => 0, 'open_tickets' => 0, 'in_progress_tickets' => 0, 'resolved_tickets' => 0];
}

// 2. Get filtered recent tickets (My Requests only)
$recent_tickets = [];
try {
    $stmt = $pdo->prepare("
        SELECT t.*, sc.name as category_name, d.name as department_name,
               CONCAT(staff.first_name, ' ', staff.last_name) as assigned_staff_name
        FROM tickets t 
        LEFT JOIN service_categories sc ON t.category_id = sc.id
        LEFT JOIN departments d ON t.department_id = d.id
        LEFT JOIN users staff ON t.assigned_to = staff.id
        $where_clause
        ORDER BY t.created_at DESC 
        LIMIT 5
    ");
    $stmt->execute($params);
    $recent_tickets = $stmt->fetchAll();
} catch (PDOException $e) {
    $recent_tickets = [];
}

// 3. Get unread notifications count - Strictly filtered by user_id AND own requests only
$unread_notifications = 0;
try {
    // We join with tickets to ensure we only count unread alerts where the user is the requester
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count 
        FROM notifications n
        JOIN tickets t ON n.ticket_id = t.id
        WHERE n.user_id = ? AND n.is_read = 0 AND t.requester_id = ?
    ");
    $stmt->execute([$user_id, $user_id]);
    $unread_notifications = (int)$stmt->fetch()['count'];
} catch (PDOException $e) {
    $unread_notifications = 0;
}

// Prepare Chart Data based on filtered stats
$chartData = [
    'pending' => (int)($stats['open_tickets'] ?? 0),
    'in_progress' => (int)($stats['in_progress_tickets'] ?? 0),
    'resolved' => (int)($stats['resolved_tickets'] ?? 0)
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard - ServiceLink</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Chart.js for visualization -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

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
            transition: margin-left 0.3s ease;
            height: calc(100vh - var(--navbar-height));
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        @media (max-width: 991.98px) {
            .dashboard-content {
                margin-left: 0;
                padding: 1rem;
            }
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
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border-radius: 0.75rem;
            flex-shrink: 0;
        }

        .action-icon {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 0.75rem;
        }

        .quick-action-card {
            text-decoration: none;
            color: inherit;
            display: flex;
            align-items: center;
            padding: 0.75rem;
            border-radius: 0.75rem;
            border: 1px solid rgba(0, 0, 0, 0.05);
            background: #ffffff;
            transition: all 0.2s ease;
        }

        .quick-action-card:hover {
            background: var(--bg-color);
            border-color: rgba(0, 0, 0, 0.1);
            transform: translateY(-2px);
        }

        .chart-wrapper {
            position: relative;
            flex-grow: 1;
            height: 100%;
            width: 100%;
            min-height: 0;
        }

        .dashboard-main-grid {
            flex-grow: 1;
            display: flex;
            flex-direction: column;
            min-height: 0;
            gap: 1rem;
        }

        .analytics-row {
            flex-grow: 1;
            min-height: 0;
        }

        .input-group-search {
            max-width: 400px;
        }

        .list-group-activity {
            overflow-y: auto;
            max-height: 100%;
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 5px;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: rgba(0, 0, 0, 0.1);
            border-radius: 10px;
        }
    </style>
</head>

<body>
    <?php include 'includes/top_nav.php'; ?>

    <div class="container-fluid p-0">
        <?php include 'includes/sidebar.php'; ?>

        <main class="dashboard-content">

            <!-- Header (Fixed) -->
            <div class="d-flex justify-content-between align-items-center mb-3 flex-shrink-0">
                <div class="d-flex align-items-center gap-3">
                    <h1 class="h4 fw-bold text-dark mb-0 d-flex align-items-center">
                        <i class="fas fa-tachometer-alt text-success me-2"></i>
                        User Dashboard
                    </h1>
                    <!-- Smart Filter -->
                    <form method="GET" class="input-group input-group-sm input-group-search ms-3 d-none d-md-flex shadow-sm rounded-3 overflow-hidden border">
                        <span class="input-group-text bg-white border-0 text-muted pe-1"><i class="fas fa-search"></i></span>
                        <input type="text" name="q" class="form-control border-0 px-2" placeholder="Keyword or date..." value="<?php echo htmlspecialchars($q); ?>">
                        <button type="submit" class="btn btn-success border-0 px-3">Filter</button>
                        <?php if ($q): ?>
                            <a href="dashboard.php" class="btn btn-light border-0 border-start text-secondary" title="Clear"><i class="fas fa-times"></i></a>
                        <?php endif; ?>
                    </form>
                </div>
                <div class="d-flex gap-2">
                    <a href="create.php" class="btn btn-sm btn-success rounded-3 shadow-sm d-flex align-items-center fw-medium px-3">
                        <i class="fas fa-plus me-2"></i> New Request
                    </a>
                </div>
            </div>

            <!-- Fixed Layout Grid -->
            <div class="dashboard-main-grid">

                <!-- Welcome Banner -->
                <div class="welcome-banner p-3 shadow-sm d-flex align-items-center">
                    <div class="d-none d-md-flex align-items-center justify-content-center rounded-circle bg-white bg-opacity-25 me-3" style="width: 45px; height: 45px;">
                        <i class="fas fa-user-tie text-white"></i>
                    </div>
                    <div>
                        <h6 class="mb-1 fw-bold">Welcome back, <?php echo htmlspecialchars($_SESSION['user_name']); ?>!</h6>
                        <p class="mb-0 text-white-50 small">
                            Personal request overview. You have <strong><?php echo $unread_notifications; ?></strong> unread alerts.
                        </p>
                    </div>
                </div>

                <!-- Statistics Cards -->
                <div class="row g-3 flex-shrink-0">
                    <div class="col-xl-3 col-md-6">
                        <div class="card stat-card p-1">
                            <div class="card-body d-flex align-items-center justify-content-between p-2">
                                <div>
                                    <h6 class="text-muted fw-semibold mb-1" style="font-size: 0.75rem;">Total Requests</h6>
                                    <h4 class="fw-bold mb-0 text-dark"><?php echo $stats['total_tickets'] ?? 0; ?></h4>
                                </div>
                                <div class="action-icon bg-primary bg-opacity-10 text-primary m-0" style="width: 35px; height: 35px;">
                                    <i class="fas fa-ticket-alt" style="font-size: 0.9rem;"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <div class="card stat-card p-1">
                            <div class="card-body d-flex align-items-center justify-content-between p-2">
                                <div>
                                    <h6 class="text-muted fw-semibold mb-1" style="font-size: 0.75rem;">Pending</h6>
                                    <h4 class="fw-bold mb-0 text-dark"><?php echo $stats['open_tickets'] ?? 0; ?></h4>
                                </div>
                                <div class="action-icon bg-warning bg-opacity-10 text-warning m-0" style="width: 35px; height: 35px;">
                                    <i class="fas fa-clock" style="font-size: 0.9rem;"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <div class="card stat-card p-1">
                            <div class="card-body d-flex align-items-center justify-content-between p-2">
                                <div>
                                    <h6 class="text-muted fw-semibold mb-1" style="font-size: 0.75rem;">In Progress</h6>
                                    <h4 class="fw-bold mb-0 text-dark"><?php echo $stats['in_progress_tickets'] ?? 0; ?></h4>
                                </div>
                                <div class="action-icon bg-info bg-opacity-10 text-info m-0" style="width: 35px; height: 35px;">
                                    <i class="fas fa-cog" style="font-size: 0.9rem;"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <div class="card stat-card p-1">
                            <div class="card-body d-flex align-items-center justify-content-between p-2">
                                <div>
                                    <h6 class="text-muted fw-semibold mb-1" style="font-size: 0.75rem;">Resolved</h6>
                                    <h4 class="fw-bold mb-0 text-dark"><?php echo $stats['resolved_tickets'] ?? 0; ?></h4>
                                </div>
                                <div class="action-icon bg-success bg-opacity-10 text-success m-0" style="width: 35px; height: 35px;">
                                    <i class="fas fa-check-circle" style="font-size: 0.9rem;"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 analytics-row">
                    <!-- Analytics Graphs -->
                    <div class="col-lg-8 d-flex flex-column gap-3 min-vh-0">
                        <div class="row g-3 flex-grow-1 min-vh-0">
                            <div class="col-md-6 d-flex">
                                <div class="card shadow-sm border-0 flex-grow-1 d-flex flex-column">
                                    <div class="card-header bg-white border-bottom-0 pt-3 pb-0 px-3">
                                        <h6 class="fw-bold mb-0 text-dark" style="font-size: 0.85rem;"><i class="fas fa-chart-pie text-success me-1"></i> Status</h6>
                                    </div>
                                    <div class="card-body p-2 d-flex align-items-center justify-content-center flex-grow-1 min-vh-0">
                                        <?php if ($stats['total_tickets'] == 0): ?>
                                            <small class="text-muted">No data</small>
                                        <?php else: ?>
                                            <div class="chart-wrapper">
                                                <canvas id="statusDoughnutChart"></canvas>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 d-flex">
                                <div class="card shadow-sm border-0 flex-grow-1 d-flex flex-column">
                                    <div class="card-header bg-white border-bottom-0 pt-3 pb-0 px-3">
                                        <h6 class="fw-bold mb-0 text-dark" style="font-size: 0.85rem;"><i class="fas fa-chart-bar text-success me-1"></i> My Progress</h6>
                                    </div>
                                    <div class="card-body p-2 d-flex align-items-center justify-content-center flex-grow-1 min-vh-0">
                                        <?php if ($stats['total_tickets'] == 0): ?>
                                            <small class="text-muted">No data</small>
                                        <?php else: ?>
                                            <div class="chart-wrapper">
                                                <canvas id="statusBarChart"></canvas>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Shortcuts -->
                        <div class="row g-2 flex-shrink-0">
                            <div class="col-md-4">
                                <a href="tickets.php" class="quick-action-card shadow-sm">
                                    <div class="action-icon bg-primary bg-opacity-10 text-primary" style="width:30px; height:30px;"><i class="fas fa-list" style="font-size:0.7rem;"></i></div>
                                    <span class="fw-bold text-dark" style="font-size:0.75rem;">My Requests</span>
                                </a>
                            </div>
                            <div class="col-md-4">
                                <a href="notifications.php" class="quick-action-card shadow-sm">
                                    <div class="action-icon bg-warning bg-opacity-10 text-warning" style="width:30px; height:30px;"><i class="fas fa-bell" style="font-size:0.7rem;"></i></div>
                                    <span class="fw-bold text-dark" style="font-size:0.75rem;">Alerts</span>
                                </a>
                            </div>
                            <div class="col-md-4">
                                <a href="profile.php" class="quick-action-card shadow-sm">
                                    <div class="action-icon bg-secondary bg-opacity-10 text-secondary" style="width:30px; height:30px;"><i class="fas fa-user-cog" style="font-size:0.7rem;"></i></div>
                                    <span class="fw-bold text-dark" style="font-size:0.75rem;">Settings</span>
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Right Sidebar Activity -->
                    <div class="col-lg-4 d-flex">
                        <div class="card border-0 shadow-sm flex-grow-1 d-flex flex-column min-vh-0">
                            <div class="card-header bg-white border-bottom-0 pt-3 pb-2 px-3">
                                <h6 class="fw-bold mb-0 text-dark" style="font-size: 0.85rem;">
                                    <i class="fas fa-clock text-secondary me-2"></i> Recent Activity
                                </h6>
                            </div>
                            <div class="card-body p-0 flex-grow-1 min-vh-0 d-flex flex-column">
                                <div class="list-group list-group-flush list-group-activity custom-scrollbar">
                                    <?php if (empty($recent_tickets)): ?>
                                        <div class="p-4 text-center text-muted small italic">No matching activity.</div>
                                        <?php else: foreach ($recent_tickets as $ticket): ?>
                                            <a href="view.php?id=<?php echo $ticket['id']; ?>" class="list-group-item list-group-item-action py-2 px-3 border-light">
                                                <div class="d-flex justify-content-between align-items-center">
                                                    <span class="badge bg-light text-dark border" style="font-size:0.65rem;"><?php echo htmlspecialchars($ticket['ticket_number']); ?></span>
                                                    <span class="text-muted" style="font-size: 0.6rem;"><?php echo timeAgo($ticket['created_at']); ?></span>
                                                </div>
                                                <div class="fw-bold text-dark text-truncate small mt-1"><?php echo htmlspecialchars($ticket['title']); ?></div>
                                                <div class="text-muted" style="font-size: 0.7rem;">
                                                    Status: <span class="text-<?php echo getStatusColor($ticket['status']); ?> fw-medium"><?php echo ucfirst($ticket['status']); ?></span>
                                                </div>
                                            </a>
                                    <?php endforeach;
                                    endif; ?>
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
        document.addEventListener('DOMContentLoaded', function() {
            // Chart rendering
            const chartLabels = ['Pending', 'In Progress', 'Resolved'];
            const chartData = [<?php echo $chartData['pending']; ?>, <?php echo $chartData['in_progress']; ?>, <?php echo $chartData['resolved']; ?>];
            const chartColors = ['#ffc107', '#0dcaf0', '#198754'];

            if (document.getElementById('statusDoughnutChart')) {
                new Chart(document.getElementById('statusDoughnutChart'), {
                    type: 'doughnut',
                    data: {
                        labels: chartLabels,
                        datasets: [{
                            data: chartData,
                            backgroundColor: chartColors,
                            borderWidth: 0
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: {
                                    boxWidth: 8,
                                    font: {
                                        size: 9
                                    }
                                }
                            }
                        },
                        cutout: '75%'
                    }
                });
            }

            if (document.getElementById('statusBarChart')) {
                new Chart(document.getElementById('statusBarChart'), {
                    type: 'bar',
                    data: {
                        labels: chartLabels,
                        datasets: [{
                            data: chartData,
                            backgroundColor: chartColors,
                            borderRadius: 4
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
                                        size: 9
                                    }
                                },
                                grid: {
                                    display: false
                                }
                            },
                            x: {
                                ticks: {
                                    font: {
                                        size: 9
                                    }
                                },
                                grid: {
                                    display: false
                                }
                            }
                        }
                    }
                });
            }

            document.body.style.opacity = '1';
        });
    </script>
</body>

</html>