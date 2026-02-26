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
$department_id = $_SESSION['department_id'];

// Get the single Smart Filter parameter
$q = trim($_GET['q'] ?? '');
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 10;
$offset = ($page - 1) * $per_page;

// Build WHERE clause based on user role and filters
$where_conditions = [];
$params = [];

// Staff can see their own tickets (they are the requester)
$where_conditions[] = "t.requester_id = ?";
$params[] = $user_id;

// Implement Smart Filtering Logic (One field for everything)
if ($q !== '') {
    if (preg_match('/^\d{4}$/', $q)) {
        // Year only (YYYY)
        $where_conditions[] = "YEAR(t.created_at) = ?";
        $params[] = $q;
    } elseif (preg_match('/^\d{4}-\d{2}$/', $q)) {
        // Month (YYYY-MM)
        $where_conditions[] = "DATE_FORMAT(t.created_at, '%Y-%m') = ?";
        $params[] = $q;
    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $q)) {
        // Exact Date (YYYY-MM-DD)
        $where_conditions[] = "DATE(t.created_at) = ?";
        $params[] = $q;
    } else {
        // Treat as keyword search (Title, Description, or Ticket Number)
        $where_conditions[] = "(t.title LIKE ? OR t.description LIKE ? OR t.ticket_number LIKE ?)";
        $search_term = "%$q%";
        $params[] = $search_term;
        $params[] = $search_term;
        $params[] = $search_term;
    }
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Get total count for pagination
try {
    $count_stmt = $pdo->prepare("SELECT COUNT(*) as total FROM tickets t $where_clause");
    $count_stmt->execute($params);
    $total_tickets = $count_stmt->fetch()['total'];
    $total_pages = ceil($total_tickets / $per_page);
} catch (PDOException $e) {
    $total_tickets = 0;
    $total_pages = 0;
}

// Get tickets
$tickets = [];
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
        LIMIT $per_page OFFSET $offset
    ");
    $stmt->execute($params);
    $tickets = $stmt->fetchAll();
} catch (PDOException $e) {
    $tickets = [];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Service Requests - ServiceLink</title>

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
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Inter', sans-serif;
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

        @media (min-width: 992px) {
            .table-container {
                flex-grow: 1;
                overflow-y: auto;
                min-height: 0;
            }
        }

        @media (max-width: 991.98px) {
            .dashboard-content {
                margin-left: 0;
                padding: 1rem;
                height: auto;
                overflow-y: auto;
            }
        }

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

        .table-custom thead th {
            position: sticky;
            top: 0;
            z-index: 1;
        }

        .form-control {
            border-radius: 0.5rem;
            border: 1px solid #dee2e6;
            font-size: 0.875rem;
            padding: 0.5rem 0.75rem;
        }

        .form-control:focus {
            box-shadow: 0 0 0 0.25rem rgba(90, 74, 209, 0.25);
            border-color: var(--primary-color);
        }

        .pagination .page-link {
            border-radius: 0.5rem;
            margin: 0 2px;
            color: var(--primary-color);
            border: 1px solid #eee;
        }

        .pagination .page-item.active .page-link {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
            color: white;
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
                <div>
                    <h1 class="h4 fw-bold text-dark mb-0 d-flex align-items-center">
                        <i class="fas fa-ticket-alt text-success me-2"></i>
                        My Service Requests
                    </h1>
                </div>
                <div class="d-flex gap-2">
                    <a href="create.php" class="btn btn-sm btn-success rounded-3 shadow-sm d-flex align-items-center fw-medium px-3">
                        <i class="fas fa-plus me-2"></i> New Request
                    </a>
                    <button type="button" class="btn btn-sm btn-light rounded-3 shadow-sm border" onclick="location.reload()" title="Refresh">
                        <i class="fas fa-sync-alt text-secondary"></i>
                    </button>
                </div>
            </div>

            <!-- Error Message Display -->
            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-3 flex-shrink-0" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <?php
                    echo htmlspecialchars($_SESSION['error_message']);
                    unset($_SESSION['error_message']);
                    ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <!-- Smart Filter (Fixed) -->
            <div class="card border-0 shadow-sm mb-3 flex-shrink-0">
                <div class="card-body p-3">
                    <form method="GET" class="row g-2 align-items-center">
                        <div class="col-md-11">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-end-0 text-muted"><i class="fas fa-search"></i></span>
                                <input type="text" class="form-control border-start-0 ps-0" id="q" name="q"
                                    value="<?php echo htmlspecialchars($q); ?>"
                                    placeholder="Search by ticket #, subject, or filter by date (YYYY, YYYY-MM, or YYYY-MM-DD)...">
                                <button class="btn btn-success px-4 fw-medium" type="submit">Filter My Tickets</button>
                            </div>
                        </div>
                        <div class="col-md-1 d-flex">
                            <a href="tickets.php" class="btn btn-sm btn-light border w-100 rounded-3 text-secondary d-flex align-items-center justify-content-center" title="Clear Filters" style="height: 31px;">
                                <i class="fas fa-times"></i>
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Tickets List (Scrollable Area) -->
            <div class="card border-0 shadow-sm flex-grow-1 d-flex flex-column min-vh-0">
                <div class="card-header bg-white border-bottom-0 pt-3 pb-2 px-4 flex-shrink-0">
                    <h6 class="fw-bold mb-0 text-dark">
                        Request History <span class="badge bg-light text-secondary border ms-2 fw-normal"><?php echo $total_tickets; ?> total</span>
                    </h6>
                </div>

                <div class="card-body p-0 d-flex flex-column min-vh-0">
                    <div class="table-container w-100 custom-scrollbar">
                        <table class="table table-custom mb-0">
                            <thead>
                                <tr>
                                    <th class="ps-4">Request #</th>
                                    <th>Subject & Department</th>
                                    <th>Category</th>
                                    <th>Status</th>
                                    <th>Assigned To</th>
                                    <th>Created</th>
                                    <th class="text-end pe-4">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($tickets)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-5">
                                            <i class="fas fa-inbox fa-3x text-muted mb-3 opacity-50"></i>
                                            <p class="text-muted mb-0">No service requests found matching your search.</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($tickets as $ticket): ?>
                                        <tr>
                                            <td class="ps-4">
                                                <span class="badge bg-light text-dark border px-2 py-1">
                                                    <?php echo htmlspecialchars($ticket['ticket_number']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="fw-medium text-dark">
                                                    <?php echo htmlspecialchars(substr($ticket['title'], 0, 45)); ?>
                                                    <?php echo strlen($ticket['title']) > 45 ? '...' : ''; ?>
                                                </div>
                                                <div class="text-muted" style="font-size: 0.75rem; margin-top: 2px;">
                                                    <i class="fas fa-building me-1 opacity-50"></i>
                                                    <?php echo htmlspecialchars($ticket['department_name'] ?? 'General'); ?>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="text-secondary fw-medium">
                                                    <?php echo htmlspecialchars($ticket['category_name'] ?? 'Uncategorized'); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo getStatusColor($ticket['status']); ?> rounded-pill">
                                                    <?php echo ucfirst(str_replace('_', ' ', $ticket['status'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($ticket['assigned_staff_name']): ?>
                                                    <div class="text-dark fw-medium small">
                                                        <i class="fas fa-user-tie text-muted me-1"></i>
                                                        <?php echo htmlspecialchars($ticket['assigned_staff_name']); ?>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-muted small italic">Pending Assignment</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="text-dark fw-medium"><?php echo date('M j, Y', strtotime($ticket['created_at'])); ?></div>
                                                <div class="text-muted small" style="font-size: 0.7rem;"><?php echo date('g:i A', strtotime($ticket['created_at'])); ?></div>
                                            </td>
                                            <td class="text-end pe-4">
                                                <a href="view.php?id=<?php echo $ticket['id']; ?>" class="btn btn-sm btn-light text-success border shadow-sm rounded-circle" style="width: 32px; height: 32px; padding: 0; line-height: 30px;" title="View Details">
                                                    <i class="fas fa-arrow-right"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="card-footer bg-white border-top-0 py-3 flex-shrink-0">
                        <nav aria-label="Page navigation">
                            <ul class="pagination pagination-sm justify-content-center mb-0">
                                <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1, 'q' => $q])); ?>"><i class="fas fa-chevron-left"></i></a>
                                </li>
                                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i, 'q' => $q])); ?>"><?php echo $i; ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1, 'q' => $q])); ?>"><i class="fas fa-chevron-right"></i></a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Non-scrollable layout maintenance
            document.body.style.overflow = 'hidden';
            document.documentElement.style.overflow = 'hidden';

            // Smooth page transition
            document.body.style.opacity = '0';
            document.body.style.transition = 'opacity 0.3s ease-in-out';
            setTimeout(function() {
                document.body.style.opacity = '1';
            }, 50);
        });
    </script>
</body>

</html>