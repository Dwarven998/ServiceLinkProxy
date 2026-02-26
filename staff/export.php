<?php
require_once '../config/session.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is staff, admin or superadmin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_role'], ['admin', 'superadmin', 'staff'], true)) {
    header('Location: ../login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];
$department_id = $_SESSION['department_id'] ?? null;

$export_type = $_GET['export'] ?? 'excel';
$search = trim($_GET['search'] ?? '');
$date_input = trim($_GET['date_input'] ?? '');
$assignment_filter = $_GET['assignment'] ?? 'assigned';
$ticket_id = $_GET['ticket_id'] ?? null;

// Initialize date range
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to   = $_GET['date_to'] ?? date('Y-m-d');

// Smart Date Parsing if date_input is provided (Matches reports.php JS logic)
if (!empty($date_input)) {
    if (preg_match('/^\d{4}$/', $date_input)) {
        // Year
        $date_from = $date_input . '-01-01';
        $date_to   = $date_input . '-12-31';
    } elseif (preg_match('/^\d{4}-\d{2}$/', $date_input)) {
        // Month
        $date_from = $date_input . '-01';
        $date_to   = date('Y-m-t', strtotime($date_from));
    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_input)) {
        // Exact Day
        $date_from = $date_input;
        $date_to   = $date_input;
    }
}

// Build query conditions
$where_conditions = ["DATE(t.created_at) BETWEEN ? AND ?"];
$query_params = [$date_from, $date_to];

// Enforce scope for staff
if ($user_role === 'staff') {
    $where_conditions[] = "t.department_id = ?";
    $query_params[] = $department_id;

    if ($assignment_filter === 'assigned') {
        $where_conditions[] = "t.assigned_to = ?";
        $query_params[] = $user_id;
    }
}

if ($ticket_id) {
    $where_conditions = ["t.id = ?"];
    $query_params = [$ticket_id];
} elseif (!empty($search)) {
    $where_conditions[] = "(t.title LIKE ? OR t.description LIKE ? OR t.ticket_number LIKE ? OR CONCAT(u.first_name, ' ', u.last_name) LIKE ?)";
    $search_param = "%$search%";
    $query_params = array_merge($query_params, [$search_param, $search_param, $search_param, $search_param]);
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

try {
    $stmt = $pdo->prepare("
        SELECT t.*,
               CONCAT(u.first_name, ' ', u.last_name) as requester_name,
               u.email as requester_email,
               d.name as department_name,
               sc.name as category_name,
               ssc.name as subcategory_name,
               l.name as location_name,
               c.name as campus_name,
               CONCAT(a.first_name, ' ', a.last_name) as assigned_name,
               CASE 
                   WHEN t.resolved_at IS NOT NULL THEN TIMESTAMPDIFF(DAY, t.created_at, t.resolved_at)
                   ELSE DATEDIFF(CURDATE(), t.created_at)
               END as days_taken
        FROM tickets t
        LEFT JOIN users u ON t.requester_id = u.id
        LEFT JOIN departments d ON t.department_id = d.id
        LEFT JOIN service_categories sc ON t.category_id = sc.id
        LEFT JOIN service_subcategories ssc ON t.subcategory_id = ssc.id
        LEFT JOIN locations l ON t.location_id = l.id
        LEFT JOIN campuses c ON l.campus_id = c.id
        LEFT JOIN users a ON t.assigned_to = a.id
        $where_clause
        ORDER BY t.created_at DESC
    ");
    $stmt->execute($query_params);
    $tickets = $stmt->fetchAll();
} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

if ($export_type === 'pdf') {
    $report_title = !empty($date_input) ? $date_input : date('F Y');
?>
    <!DOCTYPE html>
    <html lang="en">

    <head>
        <meta charset="UTF-8">
        <title>Ticket Report - <?php echo htmlspecialchars($report_title); ?></title>
        <style>
            body {
                font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                margin: 30px;
                color: #333;
            }

            .header {
                text-align: center;
                border-bottom: 2px solid #28a745;
                padding-bottom: 10px;
                margin-bottom: 20px;
            }

            table {
                width: 100%;
                border-collapse: collapse;
                font-size: 11px;
            }

            th,
            td {
                border: 1px solid #dee2e6;
                padding: 8px;
                text-align: left;
            }

            th {
                background-color: #f8f9fa;
                color: #198754;
                font-weight: bold;
            }

            .badge {
                padding: 3px 6px;
                border-radius: 4px;
                font-size: 10px;
                font-weight: bold;
                text-transform: uppercase;
            }

            @media print {
                .no-print {
                    display: none;
                }
            }
        </style>
    </head>

    <body onload="window.print()">
        <div class="header">
            <h2 style="margin:0;">ServiceLink Ticket Report</h2>
            <p style="margin:5px 0; color: #666;">
                <?php echo ($user_role === 'staff') ? "Staff: " . htmlspecialchars($_SESSION['user_name']) : "System Administrator Report"; ?>
            </p>
            <p style="margin:0; font-size: 0.9rem;">Period: <?php echo htmlspecialchars($report_title); ?> | Generated: <?php echo date('Y-m-d H:i'); ?></p>
        </div>

        <div class="no-print" style="margin-bottom: 20px; text-align: right;">
            <button onclick="window.print()" style="padding: 8px 16px; background: #28a745; color: #fff; border: none; border-radius: 4px; cursor: pointer;">Print Report</button>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Ticket #</th>
                    <th>Title</th>
                    <th>Requester</th>
                    <th>Category</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Days</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tickets as $t): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($t['ticket_number']); ?></strong></td>
                        <td><?php echo htmlspecialchars($t['title']); ?></td>
                        <td><?php echo htmlspecialchars($t['requester_name']); ?></td>
                        <td><?php echo htmlspecialchars($t['category_name'] ?? 'N/A'); ?></td>
                        <td><?php echo ucfirst($t['priority']); ?></td>
                        <td><?php echo ucfirst(str_replace('_', ' ', $t['status'])); ?></td>
                        <td><?php echo date('Y-m-d', strtotime($t['created_at'])); ?></td>
                        <td><?php echo $t['days_taken']; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($tickets)): ?>
                    <tr>
                        <td colspan="8" style="text-align:center; padding: 20px;">No tickets found for this criteria.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </body>

    </html>
<?php
    exit;
}

if ($export_type === 'excel') {
    $filename = "ServiceLink_Report_" . date('Ymd_His') . ".xls";
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    echo "ServiceLink Ticket Report\n";
    echo "Generated by: " . htmlspecialchars($_SESSION['user_name']) . " (" . ucfirst($user_role) . ")\n";
    echo "Period: " . ($date_input ?: "Current Month") . "\n";
    echo "Generated: " . date('Y-m-d H:i:s') . "\n\n";

    $headers = ["Ticket #", "Title", "Requester", "Department", "Campus", "Category", "Subcategory", "Location", "Priority", "Status", "Days Taken", "Assigned To", "Created Date", "Resolved Date"];
    echo implode("\t", $headers) . "\n";

    foreach ($tickets as $t) {
        $row = [
            $t['ticket_number'],
            $t['title'],
            $t['requester_name'],
            $t['department_name'] ?? 'N/A',
            $t['campus_name'] ?? 'N/A',
            $t['category_name'] ?? 'N/A',
            $t['subcategory_name'] ?? 'N/A',
            $t['location_name'] ?? 'N/A',
            ucfirst($t['priority']),
            ucfirst(str_replace('_', ' ', $t['status'])),
            $t['days_taken'],
            $t['assigned_name'] ?? 'Unassigned',
            date('Y-m-d', strtotime($t['created_at'])),
            $t['resolved_at'] ? date('Y-m-d', strtotime($t['resolved_at'])) : 'N/A'
        ];
        // Clean data for tab-separated format
        $row = array_map(function ($v) {
            return str_replace(["\t", "\n", "\r"], " ", (string)$v);
        }, $row);
        echo implode("\t", $row) . "\n";
    }
    exit;
}
