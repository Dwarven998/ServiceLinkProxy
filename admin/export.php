<?php
require_once '../config/session.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is admin or superadmin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_role'], ['admin', 'superadmin'], true)) {
    header('Location: ../login.php');
    exit;
}

$export_type = $_GET['export'] ?? 'excel'; // 'pdf' or 'excel'
$month = $_GET['month'] ?? date('Y-m');
$ticket_id = $_GET['ticket_id'] ?? null; // For single ticket export

// Parse month to get date range
$date_from = $month . '-01';
$date_to = date('Y-m-t', strtotime($date_from));

// Build query conditions
$where_conditions = ["DATE(t.created_at) BETWEEN ? AND ?"];
$params = [$date_from, $date_to];

if ($ticket_id) {
    $where_conditions = ["t.id = ?"];
    $params = [$ticket_id];
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Get tickets with all details including campus
try {
    $stmt = $pdo->prepare("
        SELECT t.*,
               CONCAT(u.first_name, ' ', u.last_name) as requester_name,
               u.email as requester_email,
               u.phone_number as requester_phone,
               d.name as department_name,
               sc.name as category_name,
               ssc.name as subcategory_name,
               l.name as location_name,
               l.building, l.floor, l.room,
               c.name as campus_name,
               CONCAT(a.first_name, ' ', a.last_name) as assigned_name,
               a.email as assigned_email,
               t.estimated_days_to_solve,
               CASE 
                   WHEN t.resolved_at IS NOT NULL THEN TIMESTAMPDIFF(DAY, t.created_at, t.resolved_at)
                   ELSE DATEDIFF(CURDATE(), t.created_at)
               END as days_taken,
               t.resolution_type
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
    $stmt->execute($params);
    $tickets = $stmt->fetchAll();
} catch (PDOException $e) {
    $tickets = [];
}

if ($export_type === 'pdf') {
    // PDF Export using TCPDF or similar
    require_once '../vendor/autoload.php'; // If using Composer
    
    // Simple HTML to PDF approach (you may need to install TCPDF or use a library)
    header('Content-Type: text/html');
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Ticket Report - <?php echo $month; ?></title>
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; }
            table { width: 100%; border-collapse: collapse; margin-top: 20px; }
            th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
            th { background-color: #28a745; color: white; }
            .header { text-align: center; margin-bottom: 20px; }
        </style>
    </head>
    <body>
        <div class="header">
            <h1>ServiceLink Ticket Report</h1>
            <p>Period: <?php echo date('F Y', strtotime($date_from)); ?></p>
            <p>Generated: <?php echo date('Y-m-d H:i:s'); ?></p>
        </div>
        <table>
            <thead>
                <tr>
                    <th>Ticket #</th>
                    <th>Title</th>
                    <th>Requester</th>
                    <th>Department</th>
                    <th>Campus</th>
                    <th>Category</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Resolution Type</th>
                    <th>Est. Days</th>
                    <th>Days Taken</th>
                    <th>Created</th>
                    <th>Resolved</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tickets as $ticket): ?>
                <tr>
                    <td><?php echo htmlspecialchars($ticket['ticket_number']); ?></td>
                    <td><?php echo htmlspecialchars($ticket['title']); ?></td>
                    <td><?php echo htmlspecialchars($ticket['requester_name']); ?></td>
                    <td><?php echo htmlspecialchars($ticket['department_name'] ?? 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($ticket['campus_name'] ?? 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($ticket['category_name'] ?? 'N/A'); ?></td>
                    <td><?php echo ucfirst($ticket['priority']); ?></td>
                    <td><?php echo ucfirst(str_replace('_', ' ', $ticket['status'])); ?></td>
                    <td><?php echo ucfirst($ticket['resolution_type'] ?? 'N/A'); ?></td>
                    <td><?php echo $ticket['estimated_days_to_solve'] ?? 'N/A'; ?></td>
                    <td><?php echo $ticket['days_taken'] ?? 'N/A'; ?></td>
                    <td><?php echo date('Y-m-d', strtotime($ticket['created_at'])); ?></td>
                    <td><?php echo $ticket['resolved_at'] ? date('Y-m-d', strtotime($ticket['resolved_at'])) : 'N/A'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </body>
    </html>
    <?php
    // Note: For actual PDF generation, use a library like TCPDF, FPDF, or DomPDF
    exit;
}

// Excel Export
if ($export_type === 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="ticket_report_' . $month . '.xls"');
    
    echo "ServiceLink Ticket Report\n";
    echo "Period: " . date('F Y', strtotime($date_from)) . "\n";
    echo "Generated: " . date('Y-m-d H:i:s') . "\n\n";
    
    echo "Ticket Number\t";
    echo "Title\t";
    echo "Requester Name\t";
    echo "Requester Email\t";
    echo "Department\t";
    echo "Campus\t";
    echo "Category\t";
    echo "Subcategory\t";
    echo "Location\t";
    echo "Building\t";
    echo "Floor\t";
    echo "Room\t";
    echo "Priority\t";
    echo "Status\t";
    echo "Resolution Type\t";
    echo "Estimated Days\t";
    echo "Days Taken\t";
    echo "Assigned To\t";
    echo "Created Date\t";
    echo "Resolved Date\t";
    echo "Description\n";
    
    foreach ($tickets as $ticket) {
        echo htmlspecialchars($ticket['ticket_number']) . "\t";
        echo htmlspecialchars($ticket['title']) . "\t";
        echo htmlspecialchars($ticket['requester_name'] ?? '') . "\t";
        echo htmlspecialchars($ticket['requester_email'] ?? '') . "\t";
        echo htmlspecialchars($ticket['department_name'] ?? 'N/A') . "\t";
        echo htmlspecialchars($ticket['campus_name'] ?? 'N/A') . "\t";
        echo htmlspecialchars($ticket['category_name'] ?? 'N/A') . "\t";
        echo htmlspecialchars($ticket['subcategory_name'] ?? 'N/A') . "\t";
        echo htmlspecialchars($ticket['location_name'] ?? 'N/A') . "\t";
        echo htmlspecialchars($ticket['building'] ?? 'N/A') . "\t";
        echo htmlspecialchars($ticket['floor'] ?? 'N/A') . "\t";
        echo htmlspecialchars($ticket['room'] ?? 'N/A') . "\t";
        echo ucfirst($ticket['priority']) . "\t";
        echo ucfirst(str_replace('_', ' ', $ticket['status'])) . "\t";
        echo ucfirst($ticket['resolution_type'] ?? 'N/A') . "\t";
        echo ($ticket['estimated_days_to_solve'] ?? 'N/A') . "\t";
        echo ($ticket['days_taken'] ?? 'N/A') . "\t";
        echo htmlspecialchars($ticket['assigned_name'] ?? 'Unassigned') . "\t";
        echo date('Y-m-d', strtotime($ticket['created_at'])) . "\t";
        echo ($ticket['resolved_at'] ? date('Y-m-d', strtotime($ticket['resolved_at'])) : 'N/A') . "\t";
        echo htmlspecialchars(str_replace(["\n", "\r", "\t"], ' ', $ticket['description'])) . "\n";
    }
    exit;
}
