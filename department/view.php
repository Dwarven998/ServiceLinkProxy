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
$ticket_id = $_GET['id'] ?? null;

if (!$ticket_id) {
    header('Location: tickets.php');
    exit;
}

// Get ticket details - department admin can access tickets in their department
$ticket = null;
try {
    $stmt = $pdo->prepare("
        SELECT t.*, sc.name as category_name, ssc.name as subcategory_name, d.name as department_name,
               l.name as location_name, l.building, l.floor, l.room, c.name as campus_name,
               CONCAT(requester.first_name, ' ', requester.last_name) as requester_name,
               requester.email as requester_email, requester.phone_number as requester_phone,
               requester.user_number, requester.year_level,
               requester.profile_picture as requester_profile,
               CONCAT(staff.first_name, ' ', staff.last_name) as assigned_staff_name,
               staff.email as assigned_staff_email
        FROM tickets t 
        LEFT JOIN service_categories sc ON t.category_id = sc.id
        LEFT JOIN service_subcategories ssc ON t.subcategory_id = ssc.id
        LEFT JOIN departments d ON t.department_id = d.id
        LEFT JOIN locations l ON t.location_id = l.id
        LEFT JOIN campuses c ON l.campus_id = c.id
        LEFT JOIN users requester ON t.requester_id = requester.id
        LEFT JOIN users staff ON t.assigned_to = staff.id
        WHERE t.id = ? AND t.department_id = ?
    ");
    $stmt->execute([$ticket_id, $department_id]);
    $ticket = $stmt->fetch();

    if (!$ticket) {
        header('Location: tickets.php');
        exit;
    }
} catch (PDOException $e) {
    header('Location: tickets.php');
    exit;
}

// Get ticket attachments
$attachments = [];
try {
    $stmt = $pdo->prepare("
        SELECT ta.*, CONCAT(u.first_name, ' ', u.last_name) as uploaded_by_name
        FROM ticket_attachments ta
        LEFT JOIN users u ON ta.uploaded_by = u.id
        WHERE ta.ticket_id = ? AND ta.uploaded_by = ?
        ORDER BY ta.created_at ASC
    ");
    $stmt->execute([$ticket_id, $ticket['requester_id']]);
    $attachments = $stmt->fetchAll();
} catch (PDOException $e) {
    $attachments = [];
}

$proof_attachments = [];
try {
    $stmt = $pdo->prepare("
        SELECT ta.*, CONCAT(u.first_name, ' ', u.last_name) as uploaded_by_name, u.role
        FROM ticket_attachments ta
        LEFT JOIN users u ON ta.uploaded_by = u.id
        WHERE ta.ticket_id = ? AND ta.uploaded_by != ?
        ORDER BY ta.created_at DESC
    ");
    $stmt->execute([$ticket_id, $ticket['requester_id']]);
    $proof_attachments = $stmt->fetchAll();
} catch (PDOException $e) {
    $proof_attachments = [];
}

// Get ticket comments
$comments = [];
try {
    $stmt = $pdo->prepare("
        SELECT tc.*, CONCAT(u.first_name, ' ', u.last_name) as user_name, u.role as user_role,
               u.profile_picture
        FROM ticket_comments tc
        JOIN users u ON tc.user_id = u.id
        WHERE tc.ticket_id = ? AND (tc.is_internal = 0 OR ? IN ('admin', 'department_admin', 'staff'))
        ORDER BY tc.created_at ASC
    ");
    $stmt->execute([$ticket_id, $user_role]);
    $comments = $stmt->fetchAll();
} catch (PDOException $e) {
    $comments = [];
}

// Handle comment submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['comment'])) {
    $comment = trim($_POST['comment']);
    $is_internal = isset($_POST['is_internal']) ? 1 : 0;
    if (!empty($comment)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO ticket_comments (ticket_id, user_id, comment, is_internal, created_at) VALUES (?, ?, ?, ?, NOW())");
            $stmt->execute([$ticket_id, $user_id, $comment, $is_internal]);
            header("Location: view.php?id=$ticket_id");
            exit;
        } catch (PDOException $e) {
            $error = "Error adding comment: " . $e->getMessage();
        }
    }
}

// Handle status update (Removed manual assignment logic)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_status'])) {
    $new_status = $_POST['status'];
    $notes = trim($_POST['notes'] ?? '');
    $new_priority = $_POST['priority'] ?? $ticket['priority'];

    try {
        $stmt = $pdo->prepare("UPDATE tickets SET status = ?, priority = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$new_status, $new_priority, $ticket_id]);

        $stmt = $pdo->prepare("INSERT INTO ticket_status_history (ticket_id, old_status, new_status, changed_by, notes, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$ticket_id, $ticket['status'], $new_status, $user_id, $notes]);

        header("Location: view.php?id=$ticket_id");
        exit;
    } catch (PDOException $e) {
        $error = "Error updating ticket: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Control - Ticket #<?php echo htmlspecialchars($ticket['ticket_number']); ?></title>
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

        .scrollable-area {
            flex-grow: 1;
            overflow-y: auto;
            min-height: 0;
            padding-right: 5px;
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

        .comment-bubble {
            background: #fff;
            border-radius: 1rem;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
            max-width: 85%;
        }

        .comment-bubble.own {
            background: #f0fdf4;
            margin-left: auto;
            border: 1px solid #dcfce7;
        }

        .comment-meta {
            font-size: 0.75rem;
            color: #6c757d;
            margin-top: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-control,
        .form-select {
            border-radius: 0.5rem;
            font-size: 0.875rem;
        }

        @media (max-width: 991.98px) {
            .dashboard-content {
                margin-left: 0;
            }
        }
    </style>
</head>

<body>
    <?php include 'includes/top_nav.php'; ?>
    <div class="container-fluid p-0">
        <?php include 'includes/sidebar.php'; ?>
        <main class="dashboard-content">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-shrink-0">
                <h1 class="h4 fw-bold text-dark mb-0 d-flex align-items-center">
                    <i class="fas fa-shield-alt text-success me-2"></i> Admin Control
                </h1>
                <div class="d-flex gap-2">
                    <a href="tickets.php" class="btn btn-sm btn-light border rounded-3 text-secondary fw-medium px-3"><i class="fas fa-arrow-left me-1"></i> Back to Log</a>
                </div>
            </div>

            <?php if (isset($error)): ?>
                <div class="alert alert-danger border-0 shadow-sm rounded-3 mb-3 flex-shrink-0"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <div class="scrollable-area custom-scrollbar">
                <div class="row g-4">
                    <div class="col-lg-8">
                        <!-- Ticket Summary -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-body p-4">
                                <div class="d-flex justify-content-between border-bottom pb-3 mb-3 align-items-start">
                                    <div>
                                        <h4 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($ticket['title']); ?></h4>
                                        <div class="text-muted small">Ticket Number: <span class="fw-bold text-primary">#<?php echo htmlspecialchars($ticket['ticket_number']); ?></span></div>
                                    </div>
                                    <div class="text-end">
                                        <span class="badge bg-<?php echo getStatusColor($ticket['status']); ?> rounded-pill px-3"><?php echo ucfirst(str_replace('_', ' ', $ticket['status'])); ?></span>
                                    </div>
                                </div>
                                <h6 class="text-muted small fw-bold text-uppercase mb-2">Description</h6>
                                <p class="text-dark lh-base small mb-4" style="white-space: pre-wrap;"><?php echo htmlspecialchars($ticket['description']); ?></p>
                                <div class="row g-3 p-3 bg-light rounded-3 border">
                                    <div class="col-md-4">
                                        <div class="text-muted small fw-bold text-uppercase">Campus</div>
                                        <div class="text-dark small fw-medium"><?php echo htmlspecialchars($ticket['campus_name'] ?: 'N/A'); ?></div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="text-muted small fw-bold text-uppercase">Room</div>
                                        <div class="text-dark small fw-medium"><?php echo htmlspecialchars($ticket['location_name'] ?: 'N/A'); ?></div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="text-muted small fw-bold text-uppercase">Category</div>
                                        <div class="text-dark small fw-medium"><?php echo htmlspecialchars($ticket['category_name'] ?: 'N/A'); ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Attachments -->
                        <?php if (!empty($attachments) || !empty($proof_attachments)): ?>
                            <div class="card shadow-sm mb-4">
                                <div class="card-header bg-white border-0">
                                    <h6 class="mb-0 fw-bold small text-uppercase">Files & Evidence</h6>
                                </div>
                                <div class="card-body p-4 pt-1">
                                    <div class="row g-3">
                                        <?php foreach (array_merge($attachments, $proof_attachments) as $att): ?>
                                            <div class="col-sm-4 col-md-3">
                                                <div class="card h-100 border bg-light text-center p-2 rounded-3" onclick="showImageModal('../<?php echo htmlspecialchars($att['file_path']); ?>', '<?php echo htmlspecialchars($att['original_filename']); ?>')" style="cursor: pointer;">
                                                    <?php if ($att['attachment_type'] == 'image'): ?>
                                                        <img src="../<?php echo htmlspecialchars($att['file_path']); ?>" class="img-fluid rounded mb-2" style="height: 60px; object-fit: cover;">
                                                    <?php else: ?><i class="fas fa-file-alt fa-2x text-muted mb-2 pt-2"></i><?php endif; ?>
                                                    <div class="small text-truncate text-dark fw-medium" style="font-size: 0.65rem;"><?php echo htmlspecialchars($att['original_filename']); ?></div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Thread -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white border-0">
                                <h6 class="mb-0 fw-bold small text-uppercase">Communication Thread</h6>
                            </div>
                            <div class="card-body bg-light bg-opacity-50 p-4">
                                <?php foreach ($comments as $comment): $is_own = $comment['user_id'] == $user_id; ?>
                                    <div class="comment-bubble <?php echo $is_own ? 'own' : ''; ?>">
                                        <div class="text-dark small"><?php echo nl2br(htmlspecialchars($comment['comment'])); ?></div>
                                        <div class="comment-meta">
                                            <?php if (!$is_own): ?><strong><?php echo htmlspecialchars($comment['user_name']); ?></strong><?php endif; ?>
                                            <span><?php echo timeAgo($comment['created_at']); ?></span>
                                            <?php if ($comment['is_internal']): ?><span class="badge bg-warning text-dark px-2">Internal Note</span><?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                <form method="POST" class="mt-4 pt-3 border-top">
                                    <textarea class="form-control mb-2" name="comment" rows="2" placeholder="Post an update..." required></textarea>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="form-check form-switch"><input type="checkbox" class="form-check-input" id="is_internal" name="is_internal"><label class="form-check-label small fw-medium" for="is_internal">Internal Note</label></div>
                                        <button type="submit" class="btn btn-sm btn-primary px-4 rounded-pill">Submit Reply</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <!-- Administrative Actions (Removed Assignment as per request) -->
                        <div class="card shadow-sm mb-4 border-top border-4 border-success">
                            <div class="card-header bg-white border-0">
                                <h6 class="mb-0 fw-bold small text-uppercase"><i class="fas fa-tasks text-success me-2"></i>Actions</h6>
                            </div>
                            <div class="card-body p-4 pt-1">
                                <form method="POST">
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold">Ticket Priority</label>
                                        <select class="form-select" name="priority">
                                            <option value="low" <?php echo $ticket['priority'] == 'low' ? 'selected' : ''; ?>>Low</option>
                                            <option value="medium" <?php echo $ticket['priority'] == 'medium' ? 'selected' : ''; ?>>Medium</option>
                                            <option value="high" <?php echo $ticket['priority'] == 'high' ? 'selected' : ''; ?>>High</option>
                                            <option value="emergency" <?php echo $ticket['priority'] == 'emergency' ? 'selected' : ''; ?>>Emergency</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold">Update Status</label>
                                        <select class="form-select" name="status">
                                            <?php $s = ['new', 'pending', 'assigned', 'on_hold', 'reopen', 'in_progress', 'resolved', 'closed']; ?>
                                            <?php foreach ($s as $st): ?>
                                                <option value="<?php echo $st; ?>" <?php echo ($ticket['status'] == $st) ? 'selected' : ''; ?>><?php echo ucfirst(str_replace('_', ' ', $st)); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold">Admin Notes</label>
                                        <textarea class="form-control" name="notes" rows="2" placeholder="Internal log notes..."></textarea>
                                    </div>
                                    <button type="submit" name="update_status" class="btn btn-success w-100 fw-bold rounded-3 py-2 shadow-sm">Save Changes</button>
                                </form>
                            </div>
                        </div>

                        <!-- Requester Information -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-body text-center p-4">
                                <div class="mb-3">
                                    <?php if ($ticket['requester_profile']): ?>
                                        <img src="../<?php echo htmlspecialchars($ticket['requester_profile']); ?>" class="rounded-circle shadow-sm" style="width: 60px; height: 60px; object-fit: cover;">
                                    <?php else: ?><div class="bg-success bg-opacity-10 text-success rounded-circle d-inline-flex align-items-center justify-content-center shadow-sm" style="width: 60px; height: 60px;"><i class="fas fa-user fa-lg"></i></div><?php endif; ?>
                                </div>
                                <h6 class="fw-bold text-dark mb-1 small"><?php echo htmlspecialchars($ticket['requester_name']); ?></h6>
                                <p class="text-muted extra-small mb-3"><?php echo htmlspecialchars($ticket['requester_email']); ?></p>
                                <div class="text-start extra-small border-top pt-3">
                                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Staff/User ID:</span><span class="fw-medium">#<?php echo htmlspecialchars($ticket['user_number'] ?: 'N/A'); ?></span></div>
                                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Phone:</span><span class="fw-medium"><?php echo htmlspecialchars($ticket['requester_phone'] ?: 'N/A'); ?></span></div>
                                    <div class="d-flex justify-content-between"><span class="text-muted">Department:</span><span class="fw-medium"><?php echo htmlspecialchars($ticket['department_name']); ?></span></div>
                                </div>
                            </div>
                        </div>

                        <!-- Status History -->
                        <div class="card shadow-sm">
                            <div class="card-header bg-white border-0">
                                <h6 class="mb-0 fw-bold small text-uppercase">Status History</h6>
                            </div>
                            <div class="card-body p-0">
                                <div class="list-group list-group-flush" style="max-height: 250px; overflow-y: auto;">
                                    <?php
                                    $stmt = $pdo->prepare("SELECT tsh.*, CONCAT(u.first_name, ' ', u.last_name) as name FROM ticket_status_history tsh LEFT JOIN users u ON tsh.changed_by = u.id WHERE tsh.ticket_id = ? ORDER BY tsh.created_at DESC");
                                    $stmt->execute([$ticket_id]);
                                    $history = $stmt->fetchAll();
                                    foreach ($history as $h): ?>
                                        <div class="list-group-item px-3 py-2 border-light">
                                            <div class="d-flex justify-content-between small"><span class="fw-bold text-success"><?php echo ucfirst($h['new_status']); ?></span><span class="text-muted" style="font-size: 0.6rem;"><?php echo date('M j, g:i A', strtotime($h['created_at'])); ?></span></div>
                                            <div class="extra-small text-muted">By: <?php echo htmlspecialchars($h['name']); ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Image Modal -->
    <div class="modal fade" id="imageModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0">
                <div class="modal-header border-0">
                    <h5 class="modal-title" id="imageModalTitle"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center"><img id="imageModalImg" src="" class="img-fluid rounded"></div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function showImageModal(src, title) {
            document.getElementById('imageModalImg').src = src;
            document.getElementById('imageModalTitle').textContent = title;
            new bootstrap.Modal(document.getElementById('imageModal')).show();
        }
        document.addEventListener('DOMContentLoaded', () => {
            document.body.style.opacity = '1';
        });
    </script>
</body>

</html>