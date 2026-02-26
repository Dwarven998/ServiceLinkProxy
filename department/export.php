<?php
require_once '../config/session.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is authorized (Added department_admin and staff)
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_role'], ['admin', 'superadmin', 'department_admin', 'staff'], true)) {
    header('Location: ../login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];
$user_dept_id = $_SESSION['department_id'] ?? null;

$export_type = $_GET['export'] ?? 'excel'; // 'pdf' or 'excel'
$search = trim($_GET['search'] ?? '');
$ticket_id = $_GET['ticket_id'] ?? null;

// Capture Filters from URL
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to   = $_GET['date_to'] ?? date('Y-m-d');
$status_filter = $_GET['status'] ?? '';
$priority_filter = $_GET['priority'] ?? '';
$assigned_filter = $_GET['assigned'] ?? '';

// Build query conditions
$where_conditions = ["DATE(t.created_at) BETWEEN ? AND ?"];
$params = [$date_from, $date_to];

// Role-based restrictions
if ($user_role === 'department_admin') {
    // Dept Admin only sees their department
    $where_conditions[] = "t.department_id = ?";
    $params[] = $user_dept_id;
} elseif ($user_role === 'staff') {
    // Staff logic (matches the staff reports.php logic)
    $where_conditions[] = "t.department_id = ?";
    $params[] = $user_dept_id;

    // In staff reports, the 'assignment' filter determines if they see just theirs or all dept tickets
    $assignment_scope = $_GET['assignment'] ?? 'assigned';
    if ($assignment_scope === 'assigned') {
        $where_conditions[] = "t.assigned_to = ?";
        $params[] = $user_id;
    }
}

// Apply Specific Filters
if ($status_filter) {
    if ($status_filter === 'open') {
        $where_conditions[] = "t.status IN ('new', 'pending')";
    } else {
        $where_conditions[] = "t.status = ?";
        $params[] = $status_filter;
    }
}

if ($priority_filter) {
    $where_conditions[] = "t.priority = ?";
    $params[] = $priority_filter;
}

if ($assigned_filter && $user_role !== 'staff') {
    $where_conditions[] = "t.assigned_to = ?";
    $params[] = $assigned_filter;
}

if ($ticket_id) {
    $where_conditions = ["t.id = ?"];
    $params = [$ticket_id];
} elseif (!empty($search)) {
    $where_conditions[] = "(t.title LIKE ? OR t.description LIKE ? OR t.ticket_number LIKE ? OR CONCAT(u.first_name, ' ', u.last_name) LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Get tickets with all details
try {
    $stmt = $pdo->prepare("
        SELECT t.*,
               CONCAT(u.first_name, ' ', u.last_name) as requester_name,
               u.email as requester_email,
               d.name as department_name,
               sc.name as category_name,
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
        LEFT JOIN locations l ON t.location_id = l.id
        LEFT JOIN campuses c ON l.campus_id = c.id
        LEFT JOIN users a ON t.assigned_to = a.id
        $where_clause
        ORDER BY t.created_at DESC
    ");
    $stmt->execute($params);
    $tickets = $stmt->fetchAll();
} catch (PDOException $e) {
    $tickets = [];
}

// PDF Export (Print View)
if ($export_type === 'pdf') {
    header('Content-Type: text/html');
    $report_title = "Report: " . $date_from . " to " . $date_to;
?>
    <!DOCTYPE html>
    <html>

    <head>
        <title>ServiceLink Report</title>
        <style>
            body {
                font-family: 'Inter', Arial, sans-serif;
                margin: 30px;
                font-size: 12px;
                color: #333;
            }

            .header {
                text-align: center;
                margin-bottom: 30px;
                border-bottom: 2px solid #28a745;
                padding-bottom: 10px;
            }

            table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 20px;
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
                text-transform: uppercase;
                font-size: 10px;
            }

            .no-print {
                margin-bottom: 20px;
                text-align: right;
            }

            @media print {
                .no-print {
                    display: none;
                }
            }
        </style>
    </head>

    <body onload="window.print()">
        <div class="no-print">
            <button onclick="window.print()" style="padding: 8px 16px; background: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer;">Print to PDF</button>
        </div>
        <div class="header">
            <h1 style="margin:0; color: #198754;">ServiceLink Support System</h1>
            <p style="margin:5px 0;"><strong><?php echo htmlspecialchars($department_name); ?> Ticket Report</strong></p>
            <p style="margin:0; color: #666;"><?php echo $report_title; ?> | Generated: <?php echo date('Y-m-d H:i'); ?></p>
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
                    <th>Assigned To</th>
                    <th>Created</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tickets as $ticket): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($ticket['ticket_number']); ?></strong></td>
                        <td><?php echo htmlspecialchars($ticket['title']); ?></td>
                        <td><?php echo htmlspecialchars($ticket['requester_name']); ?></td>
                        <td><?php echo htmlspecialchars($ticket['category_name'] ?? 'N/A'); ?></td>
                        <td><?php echo ucfirst($ticket['priority']); ?></td>
                        <td><?php echo ucfirst(str_replace('_', ' ', $ticket['status'])); ?></td>
                        <td><?php echo htmlspecialchars($ticket['assigned_name'] ?? 'Unassigned'); ?></td>
                        <td><?php echo date('Y-m-d', strtotime($ticket['created_at'])); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($tickets)): ?>
                    <tr>
                        <td colspan="8" style="text-align: center; padding: 20px;">No records found for the selected criteria.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </body>

    </html>
<?php
    exit;
}

// Excel Export
if ($export_type === 'excel') {
    $filename = "ServiceLink_Report_" . date('Ymd_His') . ".xls";
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    echo "ServiceLink Ticket Report\n";
    echo "Generated: " . date('Y-m-d H:i:s') . "\n";
    echo "Period: " . $date_from . " to " . $date_to . "\n\n";

    $headers = ["Ticket #", "Title", "Requester", "Requester Email", "Dept", "Campus", "Category", "Priority", "Status", "Days", "Assigned To", "Created", "Resolved"];
    echo implode("\t", $headers) . "\n";

    foreach ($tickets as $t) {
        $row = [
            $t['ticket_number'],
            $t['title'],
            $t['requester_name'],
            $t['requester_email'],
            $t['department_name'] ?? 'N/A',
            $t['campus_name'] ?? 'N/A',
            $t['category_name'] ?? 'N/A',
            ucfirst($t['priority']),
            ucfirst(str_replace('_', ' ', $t['status'])),
            $t['days_taken'],
            $t['assigned_name'] ?? 'Unassigned',
            date('Y-m-d', strtotime($t['created_at'])),
            $t['resolved_at'] ? date('Y-m-d', strtotime($t['resolved_at'])) : 'N/A'
        ];
        // Clean strings of tabs/newlines
        $row = array_map(function ($v) {
            return str_replace(["\t", "\r", "\n"], " ", (string)$v);
        }, $row);
        echo implode("\t", $row) . "\n";
    }
    exit;
}
